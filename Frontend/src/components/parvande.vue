<template>
  <div class="patient-page">

    <section v-if="openingRequestedProfile && !profileViewOpen" class="direct-profile-loading">
      <span class="direct-profile-spinner"></span>
      <strong>در حال باز کردن مستقیم پرونده...</strong>
    </section>

    <section v-if="!profileViewOpen && !openingRequestedProfile && can('patients.create')" class="card create-card">
      <div class="section-header">
        <h3>تشکیل پرونده</h3>
        <button type="button" class="patient-import-entry" @click="showPatientImportWizard = true">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.6"/><path d="M14 3v5h5M9 13h6M9 17h4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          ورود از اکسل
        </button>
      </div>

      <div class="create-grid">
        <input
          v-model="form.first_name"
          name="patient_first_name"
          type="text"
          autocomplete="given-name"
          :placeholder="`نام${patientRequiredFields.first_name ? ' *' : ''}`"
        />
        <input
          v-model="form.last_name"
          name="patient_last_name"
          type="text"
          autocomplete="family-name"
          :placeholder="`نام خانوادگی${patientRequiredFields.last_name ? ' *' : ''}`"
        />
        
        <input 
          v-model="form.phone" 
          type="text" 
          :placeholder="`شماره تماس${patientRequiredFields.phone ? ' *' : ''} (۱۱ رقم)`"
          maxlength="11"
        />
        <div
          class="file-number-field"
          :class="[`is-${fileNumberAvailability}`, { 'is-locked': patientFileNumberLocked }]"
          :title="patientFileNumberLocked ? 'برای ورود دستی شماره پرونده، از تنظیمات ← داخلی ← پرونده، گزینه «قفل شماره پرونده در تشکیل پرونده» را غیرفعال کنید.' : ''"
        >
          <input
            v-model="form.file_number"
            type="text"
            inputmode="numeric"
            name="patient_file_number"
            autocomplete="off"
            :readonly="patientFileNumberLocked"
            :title="patientFileNumberLocked ? 'برای ورود دستی شماره پرونده، از تنظیمات ← داخلی ← پرونده، گزینه «قفل شماره پرونده در تشکیل پرونده» را غیرفعال کنید.' : 'شماره پرونده را به‌صورت دستی وارد کنید'"
            :placeholder="`شماره پرونده (خودکار یا دستی)${patientRequiredFields.file_number ? ' *' : ''}`"
            required
            @blur="checkFileNumberAvailability"
          />
          <span v-if="patientFileNumberLocked" class="file-number-lock-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
          </span>
          <template v-if="!patientFileNumberLocked">
            <small v-if="fileNumberAvailability === 'checking'" class="file-number-availability-note">در حال بررسی…</small>
            <small v-else-if="fileNumberAvailability === 'taken'" class="file-number-availability-note">این شماره پرونده قبلاً ثبت شده است</small>
            <small v-else class="file-number-availability-note">{{ lastRegisteredFileNumberHint }}</small>
          </template>
        </div>

        <select v-model="form.gender">
          <option value="" disabled>{{ `جنسیت${patientRequiredFields.gender ? ' *' : ''}` }}</option>
          <option>زن</option>
          <option>مرد</option>
        </select>

        <jalali-date-input
          v-if="!showMediaModal"
          v-model="form.birth_date"
          format="jYYYY-jMM-jDD"
          display-format="jYYYY-jMM-jDD"
          view="year"
          input-class="birthdate-picker"
          :placeholder="`تاریخ تولد${patientRequiredFields.birth_date ? ' *' : ''}`"
          auto-submit
          color="#0f766e"
        />

        <Multiselect
          v-if="activeProfileFields.city"
          v-model="selectedCity"
          class="city-select"
          :options="cityOptions"
          label="displayName"
          track-by="id"
          :placeholder="`انتخاب شهر${patientRequiredFields.city ? ' *' : ''}`"
          :searchable="true"
          :allow-empty="false"
          :show-labels="false"
          @select="selectCity"
        />

        <select v-model="form.financial_status">
          <option value="" disabled>{{ `وضعیت مالی${patientRequiredFields.financial_status ? ' *' : ''}` }}</option>
          <option>ضعیف</option>
          <option>متوسط</option>
          <option>خوب</option>
          <option>عالی</option>
        </select>

        <Multiselect
          v-model="selectedSource"
          class="city-select source-select"
          :options="channelOptions"
          label="name"
          track-by="name"
          :placeholder="channelsLoading ? 'در حال بارگذاری نحوه آشنایی...' : 'نحوه آشنایی'"
          :searchable="true"
          :allow-empty="true"
          :show-labels="false"
          :disabled="channelsLoading"
          :custom-label="channelOptionLabel"
          @select="selectSource"
          @remove="clearSource"
        />
        <small v-if="channelsLoadError" class="field-error">{{ channelsLoadError }}</small>

        <input
          v-if="activeProfileFields.national_id"
          v-model="form.national_id"
          type="text"
          :placeholder="`کد ملی${patientRequiredFields.national_id ? ' *' : ''}`"
        />

        <input
          v-if="activeProfileFields.foreign_national_code"
          v-model="form.foreign_national_code"
          type="text"
          :placeholder="`کد اتباع${patientRequiredFields.foreign_national_code ? ' *' : ''}`"
        />

        <input
          v-if="activeProfileFields.father_name"
          v-model="form.father_name"
          type="text"
          :placeholder="`نام پدر${patientRequiredFields.father_name ? ' *' : ''}`"
        />

        <select v-if="activeProfileFields.marital_status" v-model="form.marital_status">
          <option value="" disabled>{{ `وضعیت تأهل${patientRequiredFields.marital_status ? ' *' : ''}` }}</option>
          <option value="مجرد">مجرد</option>
          <option value="متاهل">متأهل</option>
        </select>

        <jalali-date-input
          v-if="activeProfileFields.marriage_date && !showMediaModal"
          v-model="form.marriage_date"
          format="jYYYY-jMM-jDD"
          display-format="jYYYY-jMM-jDD"
          input-class="birthdate-picker"
          :placeholder="`تاریخ ازدواج${patientRequiredFields.marriage_date ? ' *' : ''}`"
          auto-submit
          color="#0f766e"
        />

        <select
          v-if="activeProfileFields.education" 
          v-model="form.education" 
        >
          <option value="" disabled>{{ `تحصیلات${patientRequiredFields.education ? ' *' : ''}` }}</option>
          <option v-for="option in educationOptions" :key="option" :value="option">{{ option }}</option>
        </select>

        <input
          v-if="activeProfileFields.weight"
          v-model.trim="form.weight"
          type="text"
          inputmode="decimal"
          maxlength="6"
          :placeholder="`وزن (کیلوگرم)${patientRequiredFields.weight ? ' *' : ''}`"
        />

        <input 
          v-if="activeProfileFields.second_phone" 
          v-model="form.second_phone" 
          type="text" 
          :placeholder="`شماره تماس دوم${patientRequiredFields.second_phone ? ' *' : ''}`"
          maxlength="11"
        />

        <textarea v-model="form.patient_history" :placeholder="`تیپ شخصیتی${patientRequiredFields.patient_history ? ' *' : ''}`"></textarea>
        <textarea v-model="form.medical_history" :placeholder="`سوابق پزشکی${patientRequiredFields.medical_history ? ' *' : ''}`"></textarea>
        
        <textarea 
          v-if="activeProfileFields.address" 
          v-model="form.address" 
          :placeholder="`آدرس محل سکونت${patientRequiredFields.address ? ' *' : ''}`"
        ></textarea>

        <button class="primary-btn" @click="submitForm">
          ثبت پرونده
        </button>
      </div>
    </section>

    <section v-if="!profileViewOpen && can('patients.search')" class="card search-card">
      <div class="section-header">
        <h3>جستجو</h3>
      </div>

      <div class="search-grid">
        <input
          v-model.trim="search.q"
          type="text"
          placeholder="نام یا نام خانوادگی"
          @keydown.enter.prevent="performSearch"
        />

        <input
          v-model="search.file_number"
          type="text"
          placeholder="شماره پرونده"
          @keydown.enter.prevent="performSearch"
        />
        <input
          v-model="search.phone"
          type="text"
          placeholder="شماره تماس"
          @keydown.enter.prevent="performSearch"
        />
        <input
          v-if="activeProfileFields.national_id"
          v-model.trim="search.national_id"
          type="text"
          placeholder="کد ملی"
          @keydown.enter.prevent="performSearch"
        />

        <button type="button" class="secondary-btn search-btn" :disabled="searchLoading" @click="performSearch">
          <span v-if="searchLoading" class="btn-spinner"></span>
          <span>{{ searchLoading ? 'در حال جستجو...' : 'جستجو' }}</span>
        </button>
      </div>

      <div v-if="searchLoading" class="search-loading-line">
        <span class="btn-spinner dark"></span>
        <span>در حال دریافت اطلاعات پرونده...</span>
      </div>
    </section>

    <section v-if="searchResults.length && !profileViewOpen" class="card result-card">
      <div class="section-header result-header">
        <h3>
          نتایج جستجو
          <span class="result-count">
            {{ searchResults.length }} مورد
          </span>
        </h3>
      </div>

      <div class="patient-result-cards">
        <article
          v-for="row in searchResults"
          :key="row.id"
          class="patient-result-card"
          :class="{
            'is-openable': can('patients.open'),
            [customerLevelClass(row.customer_level && visibleCustomerLevel(row.customer_level))]: true
          }"
          :role="can('patients.open') ? 'button' : undefined"
          :tabindex="can('patients.open') ? 0 : undefined"
          :title="can('patients.open') ? 'باز کردن پرونده' : undefined"
          @click="can('patients.open') && openPatientProfile(row)"
          @keydown.enter.prevent="can('patients.open') && openPatientProfile(row)"
          @keydown.space.prevent="can('patients.open') && openPatientProfile(row)"
        >
          <PatientAvatar
            :patient="row"
            :size="72"
            :clickable="can('patients.open')"
            @click.stop="can('patients.open') && openPatientProfile(row)"
          />
          <strong class="patient-result-card-name">{{ patientFullName(row) }}</strong>
          <span class="patient-result-card-meta">شماره پرونده {{ row.file_number || '-' }}</span>
          <span class="patient-result-card-meta" dir="ltr">{{ displayPatientPhone(row.phone) || '-' }}</span>
          <button
            v-if="permissions.includes('patients.delete')"
            type="button"
            class="delete-patient-btn patient-result-card-delete"
            :disabled="deletingPatientId === row.id"
            :aria-label="deletingPatientId === row.id ? 'در حال حذف پرونده' : 'حذف پرونده'"
            :title="deletingPatientId === row.id ? 'در حال حذف پرونده' : 'حذف پرونده'"
            @click.stop="deletePatient(row)"
          >
            <span v-if="deletingPatientId === row.id" class="delete-patient-spinner" aria-hidden="true"></span>
            <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m5 4v6m4-6v6" />
            </svg>
          </button>
        </article>
      </div>
    </section>

    <section v-if="profileViewOpen && activePatientProfile" class="patient-profile-view">
      <div class="profile-topbar">
        <button type="button" class="profile-back-btn" @click="closePatientProfile">
          ‹ بازگشت
        </button>
      </div>

      <div class="profile-shell">
        <section class="profile-main-card">
          <div class="profile-main-layout">
          <div class="profile-hero">
            <PatientAvatar
              :patient="activePatientProfile"
              :size="112"
              original
              :clickable="canUseGallery && canViewProfilePhotos"
              @click="canViewProfilePhotos && openMediaModal(activePatientProfile)"
            />
            <h1>{{ patientFullName(activePatientProfile) }}</h1>
            <div v-if="showProfileCustomerLevelBadge" class="profile-customer-level">
              <span :class="['customer-level-badge', customerLevelClass(activePatientProfile.customer_level)]">
                {{ customerLevelLabel(activePatientProfile.customer_level) }}
              </span>
              <button v-if="false" type="button" class="customer-level-change-btn" @click="openCustomerLevelModal(activePatientProfile)">
                تغییر نوع مشتری
              </button>
            </div>
            <nav v-if="profileShortcuts.length" class="profile-shortcuts" :style="{ '--shortcut-columns': profileShortcutColumns }" aria-label="میان‌برهای پرونده">
              <button v-for="item in profileShortcuts" :key="item.key" type="button" :title="item.title" @click="item.run()">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path v-for="path in item.paths" :key="path" :d="path" /></svg>
                <span>{{ item.label }}</span>
              </button>
            </nav>
            <label
              v-if="can('patients.update')"
              class="problematic-profile-toggle"
              :class="{ active: activePatientProfile.customer_level === 'problematic' }"
            >
              <input
                type="checkbox"
                :checked="activePatientProfile.customer_level === 'problematic'"
                :disabled="customerLevelSaving"
                @click.prevent="toggleProblematicCustomer"
              />
              <span>{{ customerLevelSaving ? 'در حال ذخیره...' : 'مشتری دردسرساز' }}</span>
            </label>
          </div>

          <div v-if="profileUnifiedFields.length" class="profile-info-grid profile-unified-grid">
            <div
              v-for="field in profileUnifiedFields"
              :key="field.key"
              class="profile-info-row"
              :class="{
                wide: field.wide,
                'profile-debt-warning': field.warning
              }"
            >
              <span class="profile-info-icon" :data-icon="field.key" aria-hidden="true"></span>
              <b>{{ field.label }}</b>
              <strong :class="{ empty: !field.hasValue, 'green-value': field.tone === 'green' }">{{ field.displayValue }}</strong>
            </div>
          </div>
          </div>
        </section>

        <section v-if="can('patients.profile.summary')" class="profile-report-card">
          <div class="profile-stats-grid">
            <article
              v-for="card in profileStatCards"
              :key="card.key"
              class="profile-stat-box"
              :style="{ '--stat-accent': card.accent, '--stat-percent': card.percent }"
            >
              <div class="stat-chart" :aria-label="card.title">
                <span>{{ Math.round(card.percent) }}%</span>
              </div>
              <div class="stat-body">
                <small>{{ card.title }}</small>
                <button
                  v-if="card.key === 'referrals' && profileReferralPeople.length"
                  type="button"
                  class="stat-details"
                  :aria-expanded="profileReferralOpen"
                  aria-controls="profile-referral-people"
                  @click="profileReferralOpen = !profileReferralOpen"
                ><strong>{{ card.value }}</strong><em>{{ profileReferralOpen ? 'بستن' : 'جزئیات' }}</em></button>
                <strong v-else>{{ card.value }}</strong>
                <div class="stat-line">
                  <i></i>
                </div>
              </div>
            </article>
          </div>
          <div v-if="profileReferralOpen && profileReferralPeople.length" id="profile-referral-people" class="profile-referral-card">
            <div class="profile-card-title">
              <h3>افراد معرفی‌شده</h3>
              <span>{{ profileReferralPeople.length.toLocaleString('fa-IR') }} نفر</span>
            </div>
            <ul class="profile-referral-list">
              <li v-for="person in profileReferralPeople" :key="person.key">
                <b>{{ person.name }}</b>
                <strong>{{ formatMoneyValue(person.amount) }}</strong>
              </li>
            </ul>
            <div class="profile-referral-total">
              <span>جمع درآمد از معرفی</span>
              <strong>{{ formatMoneyValue(profileReferralTotal) }}</strong>
            </div>
          </div>
        </section>

        <section v-if="can('patients.profile.auto_reports') && moduleOn('auto_sms')" ref="profileAutomaticSmsCard" class="profile-automatic-sms-card" :class="{ 'is-collapsed': !profileAutomaticSmsExpanded }" @click="profileAutomaticSmsExpanded || (profileAutomaticSmsExpanded = true)">
          <div class="profile-auto-sms-head" :class="{ expanded: profileAutomaticSmsExpanded }">
            <div class="profile-auto-sms-heading">
              <h3>پیامک اتوماتیک</h3>
              <p>{{ profileAutomaticSmsItems.length.toLocaleString('fa-IR') }} پیامک در {{ profileAutomaticSmsGroups.length.toLocaleString('fa-IR') }} سناریو · {{ profileAutomaticSmsStats.active.toLocaleString('fa-IR') }} پیامک فعال</p>
            </div>
            <button type="button" class="profile-auto-sms-toggle" :aria-expanded="profileAutomaticSmsExpanded" :aria-label="profileAutomaticSmsExpanded ? 'بستن پیامک‌های اتوماتیک' : 'نمایش پیامک‌های اتوماتیک'" @click.stop="profileAutomaticSmsExpanded = !profileAutomaticSmsExpanded">
              <svg class="profile-auto-sms-chevron" :class="{ expanded: profileAutomaticSmsExpanded }" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
            </button>
            <div v-if="profileAutomaticSmsExpanded" class="profile-auto-sms-tools">
              <div class="profile-auto-sms-legend"><span class="sent"><i></i>ارسال شده</span><span class="queued"><i></i>در صف</span><span class="cancelled"><i></i>لغو شده</span><span class="skipped"><i></i>ارسال نشده</span></div>
              <select v-model="profileAutomaticSmsFilter"><option value="all">همه سناریوها</option><option value="running">در جریان</option><option value="done">تمام‌شده</option><option value="cancelled">لغو شده</option></select>
              <button v-if="profileAutomaticSmsStats.active" type="button" class="profile-auto-sms-cancel-all" @click="disableAllProfileAutomaticSms">لغو همه پیامک‌ها</button>
            </div>
          </div>

          <div v-if="profileAutomaticSmsExpanded && filteredProfileAutomaticSmsGroups.length" class="profile-automatic-sms-scenarios">
            <article v-for="group in filteredProfileAutomaticSmsGroups" :key="group.key" class="profile-auto-sms-scenario" :class="'scenario-' + group.kind">
              <header>
                <div class="profile-auto-sms-scenario-title"><strong>{{ group.title }}</strong><span>{{ group.service }}</span><i></i><small>شروع: {{ group.startDate }}</small><em :class="group.kind">{{ profileAutomaticSmsGroupStatus(group) }}</em><b>{{ group.sentCount.toLocaleString('fa-IR') }} از {{ group.items.length.toLocaleString('fa-IR') }} ارسال شده</b></div>
                <div class="profile-auto-sms-scenario-action"><span>{{ profileAutomaticSmsNextLabel(group) }}</span><button v-if="group.activeCount" type="button" @click="disableProfileAutomaticSmsGroup(group)">لغو کل سناریو</button></div>
              </header>
              <div class="profile-auto-sms-progress"><i :style="{ width: group.progress + '%' }"></i></div>
              <div class="profile-auto-sms-steps">
                <template v-for="(entry, stepIndex) in group.items" :key="entry.item.id">
                  <div class="profile-auto-sms-step" :class="'step-' + automaticSmsVisualStatus(entry.item)">
                    <div class="profile-auto-sms-step-tabs"><span>{{ automaticSmsStepDate(entry.item, entry.appointment) }}</span><time>{{ automaticSmsStepTime(entry.item) }}</time></div>
                    <div class="profile-auto-sms-step-body">
                      <span class="profile-auto-sms-step-number">{{ (stepIndex + 1).toLocaleString('fa-IR') }}</span>
                      <div class="profile-auto-sms-step-status"><span><i></i>{{ automaticSmsStatusLabel(entry.item.status) }}</span><button v-if="entry.item.status !== 'sent'" type="button" :class="entry.item.is_enabled ? 'cancel' : 'restore'" :disabled="automaticSmsSavingIds.includes(entry.item.id)" :title="entry.item.is_enabled ? 'لغو این پیامک' : 'فعال‌سازی مجدد این پیامک'" :aria-label="entry.item.is_enabled ? 'لغو این پیامک' : 'فعال‌سازی مجدد این پیامک'" @click.stop="toggleProfileAutomaticSms(entry.appointment, entry.item, !entry.item.is_enabled)">{{ automaticSmsSavingIds.includes(entry.item.id) ? '…' : (entry.item.is_enabled ? '×' : '↺') }}</button></div>
                      <strong dir="ltr">{{ entry.item.sms_template || entry.item.inventory_tag }}</strong>
                      <div class="profile-auto-sms-step-delay"><b>{{ Number(entry.item.days_after || 0).toLocaleString('fa-IR') }} روز بعد</b><span>از انجام خدمت</span></div>
                    </div>
                  </div>
                  <span v-if="stepIndex < group.items.length - 1" class="profile-auto-sms-arrow">←</span>
                </template>
              </div>
            </article>
          </div>
          <div v-else-if="profileAutomaticSmsExpanded" class="profile-empty-history">{{ profileAutomaticSmsItems.length ? 'سناریویی با این فیلتر وجود ندارد.' : 'برای نوبت‌های این پرونده پیامک خودکاری ثبت نشده است.' }}</div>
        </section>

        <section v-if="can('patients.profile.services')" class="profile-history-card">
          <div class="profile-card-title">
            <h3>سوابق خدمات</h3>
            <span>{{ filteredAppointmentResults.length }} / {{ appointmentResults.length }} مورد</span>
          </div>

          <div v-if="appointmentLoading" class="profile-loading-line">
            <span class="btn-spinner dark"></span>
            <span>در حال دریافت سوابق...</span>
          </div>

          <div v-else-if="appointmentResults.length" class="profile-table-wrap">
            <div v-if="dueCheckRows.length" class="profile-check-alert">
              <strong>هشدار چک</strong>
              <span>{{ dueCheckRows.length }} چک سررسید گذشته، امروز یا فردا دارد.</span>
            </div>
            <table class="profile-services-table">
              <thead>
                <tr>
                  <th v-for="column in appointmentFilterColumns" :key="column.key" :class="{ 'filtered-cell': column.filterable && isAppointmentFiltered(column.key) }">
                    <div class="profile-filter-head">
                      <span>{{ column.label }}</span>
                      <button
                        v-if="column.filterable"
                        type="button"
                        title="فیلتر"
                        @click.stop="toggleAppointmentFilter(column.key)"
                      >⚙</button>
                    </div>
                    <div v-if="column.filterable && activeAppointmentFilter === column.key" class="profile-filter-menu" @click.stop>
                      <label v-for="value in appointmentFilterValues(column.key)" :key="value">
                        <input
                          type="checkbox"
                          :checked="selectedAppointmentFilters[column.key]?.includes(value)"
                          @change="toggleAppointmentFilterValue(column.key, value)"
                        >
                        <span>{{ value }}</span>
                      </label>
                      <button v-if="isAppointmentFiltered(column.key)" type="button" @click="clearAppointmentFilter(column.key)">پاک کردن</button>
                    </div>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(item, index) in filteredAppointmentResults"
                  :key="`profile-history-${item.id || index}`"
                  :class="{ 'profile-check-warning-row': appointmentCheckAlert(item) }"
                  :title="appointmentRegistrationTooltip(item)"
                >
                  <td class="profile-date-cell">
                    <b>{{ appointmentDateLabel(item) }}</b>
                    <small v-if="item.time">{{ toPersianDigits(item.time) }}</small>
                  </td>
                  <td>{{ formatServices(item.services) }}</td>
                  <td class="profile-quantity-cell">
                    <div v-if="appointmentServiceQuantities(item).length" class="profile-section-list">
                      <span v-for="(entry, entryIndex) in appointmentServiceQuantities(item)" :key="`quantity-${entryIndex}`" :title="entry.name">{{ entry.label }}</span>
                    </div>
                    <span v-else>-</span>
                  </td>
                  <td>
                    <div v-if="appointmentSectionPaths(item).length" class="profile-section-list">
                      <span v-for="(path, pathIndex) in appointmentSectionPaths(item)" :key="`section-${pathIndex}`">{{ path.section }}</span>
                    </div>
                    <span v-else>-</span>
                  </td>
                  <td>
                    <div v-if="appointmentSectionPaths(item).length" class="profile-section-list">
                      <span v-for="(path, pathIndex) in appointmentSectionPaths(item)" :key="`subsection-${pathIndex}`">{{ path.subsection || '-' }}</span>
                    </div>
                    <span v-else>-</span>
                  </td>
                  <td>{{ appointmentDoctors(item) }}</td>
                  <td>{{ appointmentConsultants(item) }}</td>
                  <td>{{ formatMoneyValue(item.amount) }}</td>
                  <td>
                    <span class="profile-payment-summary">{{ paymentSummary(item) }}</span>
                    <span
                      v-if="hasAppointmentCheck(item)"
                      class="profile-check-icon"
                      :class="{ urgent: appointmentCheckAlert(item) }"
                      :title="appointmentCheckText(item)"
                    >
                      چک
                    </span>
                  </td>
                  <td>{{ item.status || '-' }}</td>
                  <td>{{ formatAppointmentTrackingTime(item.arrived_at) }}</td>
                  <td>{{ formatDoneWork(item) }}</td>
                  <td>{{ formatAppointmentTrackingTime(item.completed_at) }}</td>
                  <td><button v-if="item.automatic_sms?.total_count" type="button" class="profile-auto-sms-badge" @click="scrollToProfileAutomaticSms">{{ Number(item.automatic_sms.active_count || 0).toLocaleString('fa-IR') }} فعال / {{ Number(item.automatic_sms.sent_count || 0).toLocaleString('fa-IR') }} ارسال</button><span v-else>-</span></td>
                  <td>{{ formatDebtValue(item.debt) }}</td>
                </tr>
                <tr v-if="!filteredAppointmentResults.length">
                  <td :colspan="appointmentFilterColumns.length" class="profile-empty-row">موردی با این فیلترها پیدا نشد.</td>
                </tr>
              </tbody>
            </table>
            <table v-if="false" class="profile-services-table">
              <thead>
                <tr>
                  <th>ردیف</th>
                  <th>خدمت انجام شده</th>
                  <th>مبلغ</th>
                  <th>تاریخ</th>
                  <th>پزشک / مشاور</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(item, index) in appointmentResults" :key="item.id || index">
                  <td>{{ index + 1 }}</td>
                  <td>{{ formatServices(item.services) }}</td>
                  <td>{{ formatMoneyValue(item.amount) }}</td>
                  <td>{{ formatAppointmentDate(item) }}</td>
                  <td>{{ appointmentDoctors(item) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-else class="profile-empty-history">
            هنوز خدمتی برای این پرونده ثبت نشده است.
          </div>
        </section>

        <section v-if="can('patients.profile.satisfaction')" class="profile-rating-card profile-satisfaction-card">
          <button
            type="button"
            class="profile-satisfaction-overview"
            :class="{ 'is-open': satisfactionExpanded }"
            :aria-expanded="satisfactionExpanded"
            @click="satisfactionExpanded = !satisfactionExpanded"
          >
            <div class="rating-bars">
              <div
                v-for="question in satisfactionQuestionSummaries"
                :key="question.key"
                class="rating-bar-row rating-question-row"
              >
                <span :title="question.question">
                  {{ question.question }}
                  <small v-if="question.optionLabel">{{ question.optionLabel }}</small>
                </span>
                <div><i :style="{ width: question.width }"></i></div>
                <b>
                  <em>{{ toPersianDigits(question.average) }} / ۵</em>
                  <small>{{ toPersianDigits(question.count) }} پاسخ</small>
                </b>
              </div>
              <p v-if="!satisfactionQuestionSummaries.length" class="rating-bars-empty">
                هنوز سؤال امتیازدار ثبت نشده است.
              </p>
            </div>
            <div class="rating-summary">
              <h3>میزان رضایت‌مندی</h3>
              <strong>{{ satisfactionAverage() }}</strong>
              <div class="rating-stars">★ ★ ★ ★ ★</div>
              <span class="profile-satisfaction-toggle">
                {{ satisfactionExpanded ? 'بستن جزئیات' : 'مشاهده جزئیات' }}
                <i>⌄</i>
              </span>
            </div>
          </button>

          <div v-if="satisfactionExpanded" class="profile-satisfaction-details">
            <div v-if="satisfactionLoading" class="profile-loading-line">
              در حال دریافت نظرات...
            </div>
            <div v-else-if="satisfactionError" class="profile-satisfaction-error">{{ satisfactionError }}</div>
            <div v-else-if="!satisfactionResponses.length" class="profile-empty-history">
              هنوز نظری برای این مراجعه‌کننده ثبت نشده است.
            </div>
            <div v-else class="profile-satisfaction-list">
              <article v-for="response in satisfactionResponses" :key="response.id" class="profile-satisfaction-item">
                <header>
                  <div>
                    <b>{{ response.appointment ? `نوبت ${formatAppointmentDate(response.appointment)}` : 'نظر ثبت‌شده' }}</b>
                    <span class="profile-satisfaction-meta">
                      <em>شماره فرم: {{ Number(response.form_number || response.id).toLocaleString('fa-IR') }}</em>
                      <em>تاریخ تکمیل: {{ formatMediaDate(response.submitted_at || response.created_at) }}</em>
                    </span>
                  </div>
                  <span v-if="response.average_score" class="profile-satisfaction-score">{{ response.average_score }} از ۵</span>
                </header>
                <div class="profile-satisfaction-answers">
                  <div v-for="answer in response.answers" :key="answer.id" class="profile-satisfaction-answer" :class="{ 'is-text': !answer.score }">
                    <span>{{ answer.question }}</span>
                    <strong>{{ answer.answer || 'بدون پاسخ' }}</strong>
                    <small v-if="answer.score">{{ answer.score }} از ۵</small>
                  </div>
                </div>
              </article>
            </div>
          </div>
        </section>
      </div>
    </section>

    <section v-if="false" class="card result-card services-history-card">
      <div class="section-header result-header">
        <h3>
          خدمات انجام شده
          <span class="result-count">
            {{ appointmentResults.length }} مورد
          </span>
        </h3>
      </div>

      <div class="result-table-wrap">
        <table class="result-table">
          <thead>
            <tr>
              <th>ماه</th>
              <th>روز</th>
              <th>نام بیمار</th>
              <th>شماره تماس</th>
              <th>شماره پرونده</th>
              <th>ساعت</th>
              <th>وضعیت</th>
              <th>انجام کار</th>
              <th>نحوه آشنایی</th>
              <th>خدمات</th>
              <th>مبلغ</th>
              <th>بدهکار</th>
              <th>توضیحات</th>
              <th>تاریخ ثبت</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in appointmentResults" :key="item.id">
              <td>{{ item.month || '-' }}</td>
              <td>{{ item.day_num || '-' }}</td>
              <td>{{ item.lastname || '-' }}</td>
              <td>{{ displayPatientPhone(item.phone) || '-' }}</td>
              <td>{{ item.file_number || '-' }}</td>
              <td>{{ item.time || '-' }}</td>
              <td>{{ item.status || '-' }}</td>
              <td>{{ item.done || '-' }}</td>
              <td>{{ item.source || '-' }}</td>
              <td>{{ formatServices(item.services) }}</td>
              <td>{{ formatMoneyValue(item.amount) }}</td>
              <td>{{ formatMoneyValue(item.debt) }}</td>
              <td>{{ item.description || '-' }}</td>
              <td>{{ formatCellValue('created_at', item.created_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="!searchResults.length && searchSearched && !profileViewOpen" class="card result-card">
      <div class="empty-result">
        موردی یافت نشد
      </div>
    </section>

    <div v-if="showEditModal" class="modal-overlay edit-modal-overlay" @click.self="showEditModal = false">
      <div class="edit-modal" @click.stop>
        <h3>ویرایش پرونده</h3>

        <div class="edit-grid">
          <Multiselect
            v-if="activeProfileFields.city"
            v-model="selectedEditCity"
            class="city-select edit-city-select"
            :options="cityOptions"
            label="displayName"
            track-by="id"
            placeholder="انتخاب شهر"
            :searchable="true"
            :allow-empty="false"
            :show-labels="false"
            @select="selectEditCity"
          />
          <input v-model="editPatient.first_name" name="edit_patient_first_name" autocomplete="given-name" placeholder="نام" />
          <input v-model="editPatient.last_name" name="edit_patient_last_name" autocomplete="family-name" placeholder="نام خانوادگی" />
          <input
            v-if="canViewPatientPhone"
            v-model="editPatient.phone"
            placeholder="شماره تماس"
            maxlength="11"
          />
          <input
            v-else
            :value="displayPatientPhone(editPatient.phone)"
            placeholder="شماره تماس"
            readonly
          />
          <div class="edit-file-number-field">
            <input v-model="editPatient.file_number" placeholder="شماره پرونده" inputmode="numeric" maxlength="50" :readonly="patientFileNumberLocked" />
            <small v-if="patientFileNumberLocked">برای ویرایش شماره، «قفل شماره پرونده» را در تنظیمات داخلی غیرفعال کنید.</small>
            <small v-else>شمارهٔ جدید باید تکراری نباشد؛ سابقهٔ نوبت‌ها و خدمات همراه آن به‌روز می‌شود.</small>
          </div>

          <select v-model="editPatient.gender">
            <option value="">انتخاب جنسیت</option>
            <option value="زن">زن</option>
            <option value="مرد">مرد</option>
          </select>

          <jalali-date-input
            v-model="editPatient.birth_date"
            format="jYYYY-jMM-jDD"
            display-format="jYYYY-jMM-jDD"
            view="year"
            input-class="birthdate-picker"
            placeholder="تاریخ تولد"
            auto-submit
            color="#0f766e"
          />
          <input v-model="editPatient.area" placeholder="محدوده سکونت" />
          <select v-model="editPatient.financial_status">
            <option value="">انتخاب وضعیت مالی</option>
            <option value="ضعیف">وضعیت مالی: ضعیف</option>
            <option value="متوسط">وضعیت مالی: متوسط</option>
            <option value="خوب">وضعیت مالی: خوب</option>
            <option value="عالی">وضعیت مالی: عالی</option>
          </select>

          <Multiselect
            v-model="selectedEditSource"
            class="city-select source-select edit-source-select"
            :options="channelOptions"
            label="name"
            track-by="name"
            :placeholder="channelsLoading ? 'در حال بارگذاری نحوه آشنایی...' : 'نحوه آشنایی'"
            :searchable="true"
            :allow-empty="true"
            :show-labels="false"
            :disabled="channelsLoading"
            :custom-label="channelOptionLabel"
            @select="selectEditSource"
            @remove="clearEditSource"
          />
          <small v-if="channelsLoadError" class="field-error">{{ channelsLoadError }}</small>

          <input v-if="activeProfileFields.national_id" v-model="editPatient.national_id" placeholder="کد ملی" />
          <input v-if="activeProfileFields.foreign_national_code" v-model="editPatient.foreign_national_code" placeholder="کد اتباع" />
          <input v-if="activeProfileFields.father_name" v-model="editPatient.father_name" placeholder="نام پدر" />
          <select v-if="activeProfileFields.marital_status" v-model="editPatient.marital_status">
            <option value="">انتخاب وضعیت تأهل</option>
            <option value="مجرد">مجرد</option>
            <option value="متاهل">متأهل</option>
          </select>
          <input v-if="activeProfileFields.marriage_date" v-model="editPatient.marriage_date" placeholder="تاریخ ازدواج" />
          <select v-if="activeProfileFields.education" v-model="editPatient.education">
            <option value="">انتخاب تحصیلات</option>
            <option v-for="option in educationOptions" :key="option" :value="option">{{ option }}</option>
          </select>
          <input v-if="activeProfileFields.weight" v-model.trim="editPatient.weight" type="text" inputmode="decimal" maxlength="6" placeholder="وزن (کیلوگرم)" />
          <input v-if="activeProfileFields.second_phone && canViewPatientPhone" v-model="editPatient.second_phone" placeholder="شماره تماس دوم" maxlength="11" />
          <input v-else-if="activeProfileFields.second_phone" :value="displayPatientPhone(editPatient.second_phone)" placeholder="شماره تماس دوم" readonly />

          <textarea v-model="editPatient.patient_history" placeholder="تیپ شخصیتی"></textarea>
          <textarea v-model="editPatient.medical_history" placeholder="سوابق پزشکی"></textarea>
          <textarea v-if="activeProfileFields.address" v-model="editPatient.address" placeholder="آدرس محل سکونت"></textarea>
        </div>

        <div class="modal-actions">
          <button class="secondary-btn" @click="showEditModal = false">انصراف</button>
          <button class="primary-btn" @click="updatePatient">ذخیره تغییرات</button>
        </div>
      </div>
    </div>

    <div v-if="showCustomerLevelModal" class="modal-overlay" @click.self="closeCustomerLevelModal">
      <div class="customer-level-modal" @click.stop>
        <div class="wallet-modal-header">
          <h3>تعیین نوع مشتری</h3>
          <button class="close-btn" @click="closeCustomerLevelModal">×</button>
        </div>

        <div class="customer-level-help">
          <strong>{{ patientFullName(activeCustomerLevelPatient) }}</strong>
          <p>
            از این قسمت می‌توانید سطح مشتری را برای تشخیص سریع در پرونده و جدول جستجو مشخص کنید.
            رنگ قرمز برای مشتری مشکل‌ساز، آبی برای مشتری آبی و سبز برای مشتری CIP نمایش داده می‌شود.
          </p>
        </div>

        <div class="customer-level-options">
          <button
            v-for="option in customerLevelOptions"
            :key="option.value"
            type="button"
            :class="['customer-level-option', option.class, { active: selectedCustomerLevel === option.value }]"
            @click="selectedCustomerLevel = option.value"
          >
            <span>{{ option.label }}</span>
            <small>{{ option.description }}</small>
          </button>
        </div>

        <div class="modal-actions">
          <button class="secondary-btn" :disabled="customerLevelSaving" @click="closeCustomerLevelModal">انصراف</button>
          <button class="primary-btn" :disabled="customerLevelSaving" @click="saveCustomerLevel">
            {{ customerLevelSaving ? 'در حال ذخیره...' : 'ذخیره نوع مشتری' }}
          </button>
        </div>
      </div>
    </div>

    <PatientFormResponses v-if="formResponsesOpen && activePatientProfile" :patient="activePatientProfile" @close="formResponsesOpen = false" />
    <Teleport to="body">
    <div v-if="showWalletModal" class="modal-overlay wallet-modal-overlay" @click.self="showWalletModal = false">
      <div class="wallet-modal" @click.stop>
        <div class="wallet-modal-header">
          <h3>کیف پول بیمار</h3>
          <button class="close-btn" @click="showWalletModal = false">×</button>
        </div>

        <div class="wallet-content">
          <p class="patient-name">بیمار: <strong>{{ activeWalletPatient.first_name }} {{ activeWalletPatient.last_name }}</strong></p>
          
          <div class="balance-box">
            <span>موجودی کیف پول:</span>
            <strong class="balance-amount">{{ formatMoneyValue(walletBalance) }}</strong>
          </div>
          <div v-if="walletRewardExpiresAt" class="wallet-expiry-banner">مهلت استفاده از پاداش معرفی: <strong>{{ formatMediaDate(walletRewardExpiresAt) }}</strong></div>
          <div class="wallet-reward-total"><span>مجموع پاداش پرداخت‌شده به معرف</span><strong>{{ formatMoneyValue(walletRewardTotal) }}</strong></div>

          <div v-if="can('patients.wallet')" class="wallet-input-group">
            <label>مبلغ تراکنش (تومان):</label>
            <input 
              v-model.number="walletAmount" 
              type="number" 
              placeholder="مبلغ مورد نظر را وارد کنید" 
              min="1"
            />
          </div>
        </div>

        <div class="modal-actions wallet-actions">
          <template v-if="can('patients.wallet')">
            <button class="withdraw-btn" @click="handleWithdraw">برداشت از کیف پول</button>
            <button class="deposit-btn" @click="handleDeposit">واریز به کیف پول</button>
          </template>
        </div>
        <section class="wallet-reward-report">
          <header><strong>گزارش تفکیکی پاداش معرف</strong><small>هر خدمت و مصرف اعتبار به‌صورت مستقل ثبت شده است.</small></header>
          <div class="wallet-reward-table-wrap">
            <table class="wallet-reward-table">
              <thead><tr><th>نام معرف</th><th>مشتری معرفی‌شده</th><th>تاریخ انجام خدمت</th><th>خدمت</th><th>مبلغ دریافتی</th><th>نرخ پاداش</th><th>پاداش معرف</th><th>تاریخ استفاده</th></tr></thead>
              <tbody>
                <tr v-for="reward in walletReferralRewards" :key="reward.id">
                  <td>{{ reward.referrer_name || '-' }}</td><td>{{ reward.referred_name || '-' }}</td>
                  <td>{{ reward.service_date ? reward.service_date.replaceAll('-', '/') : '-' }}</td><td>{{ reward.service_name || '-' }}</td>
                  <td>{{ formatMoneyValue(reward.received_amount) }}</td>
                  <td>{{ reward.reward_type === 'percent' ? `${reward.reward_value}٪` : `${formatMoneyValue(reward.reward_value)} ثابت` }}</td>
                  <td>{{ formatMoneyValue(reward.reward_amount) }}</td><td>{{ reward.used_at ? formatMediaDate(reward.used_at) : 'استفاده نشده' }}</td>
                </tr>
                <tr v-if="!walletTransactionsLoading && !walletReferralRewards.length"><td colspan="8">هنوز پاداش معرفی ثبت نشده است.</td></tr>
              </tbody>
            </table>
          </div>
        </section>
        <section class="wallet-report wallet-report-in-modal">
          <div class="wallet-report-head"><strong>ریز گردش کیف پول</strong><button type="button" :disabled="walletTransactionsLoading" @click="loadWalletTransactions">به‌روزرسانی</button></div>
          <div class="wallet-report-list">
            <p v-if="walletTransactionsLoading">در حال دریافت...</p><p v-else-if="!walletTransactions.length">هنوز تراکنشی ثبت نشده است.</p>
            <article v-for="transaction in walletTransactions" :key="transaction.id" :class="transaction.type">
              <div><b>{{ transaction.type === 'deposit' ? 'واریز' : 'برداشت' }}</b><strong>{{ formatMoneyValue(transaction.amount) }}</strong></div>
              <span>{{ transaction.description || '-' }}</span><small>{{ walletSourceLabel(transaction.source_type) }} · {{ formatMediaDate(transaction.created_at) }}</small>
              <details v-if="transaction.reward_lines?.length"><summary>جزئیات پاداش معرف</summary><div v-if="transaction.metadata?.referred_name"><b>مشتری معرفی‌شده:</b> {{ transaction.metadata.referred_name }}</div><div v-for="line in transaction.reward_lines" :key="line.id"><b>{{ line.service_name }}</b> — دریافتی {{ formatMoneyValue(line.received_amount) }} — {{ line.reward_type === 'percent' ? `${line.reward_value}٪` : `${formatMoneyValue(line.reward_value)} ثابت` }} — پاداش {{ formatMoneyValue(line.reward_amount) }}</div></details>
              <button v-if="transaction.can_reverse && can('patients.wallet')" type="button" class="wallet-reward-delete" @click="reverseWalletDeposit(transaction)">برگشت مانده واریزی</button>
            </article>
          </div>
        </section>
      </div>
    </div>
    </Teleport>

    <Teleport to="body">
      <div
        v-if="showPrescriptionModal"
        class="modal-overlay prescription-modal-overlay"
        @click.self="closePrescriptionModal"
      >
        <section class="prescription-modal" role="dialog" aria-modal="true" aria-labelledby="prescription-modal-title" @click.stop>
          <header class="prescription-modal-header">
            <div>
              <span>پرونده مراجعه‌کننده</span>
              <h3 id="prescription-modal-title">نسخهٔ الکترونیک</h3>
              <p>{{ activePrescriptionPatient?.first_name }} {{ activePrescriptionPatient?.last_name }}</p>
            </div>
            <button type="button" class="close-btn" title="بستن" aria-label="بستن" @click="closePrescriptionModal">×</button>
          </header>
          <div class="prescription-modal-body">
            <ElectronicPrescription
              :patient-id="activePrescriptionPatient?.id"
              :file-number="activePrescriptionPatient?.file_number || ''"
              :phone="activePrescriptionPatient?.phone || ''"
              :permissions="permissions"
            />
          </div>
        </section>
      </div>
    </Teleport>

    <Teleport to="body">
      <div v-if="profileCrop.open" class="profile-crop-overlay" @click.self="cancelProfileCrop">
        <section class="profile-crop-modal" dir="rtl" @click.stop>
        <header class="profile-crop-header">
          <div>
            <h3>تنظیم عکس پرونده</h3>
            <p>صورت را داخل محدوده دایره‌ای قرار دهید</p>
          </div>
          <button type="button" class="profile-crop-close" title="بستن" aria-label="بستن" @click="cancelProfileCrop">×</button>
        </header>

        <div
          class="profile-crop-stage"
          :class="{ dragging: profileCrop.dragging }"
          @pointerdown="startProfileCropDrag"
          @pointermove="moveProfileCrop"
          @pointerup="endProfileCropDrag"
          @pointercancel="endProfileCropDrag"
        >
          <img
            v-if="profileCrop.sourceUrl"
            :src="profileCrop.sourceUrl"
            alt="پیش‌نمایش عکس بیمار"
            :class="{ portrait: profileCrop.image && profileCrop.image.naturalHeight > profileCrop.image.naturalWidth }"
            :style="{ transform: `translate(calc(-50% + ${profileCrop.x}px), calc(-50% + ${profileCrop.y}px)) scale(${profileCrop.zoom})` }"
            draggable="false"
          >
          <div class="profile-face-guide" aria-hidden="true">
            <span class="face-head"></span>
            <span class="face-shoulders"></span>
          </div>
        </div>

        <p class="profile-crop-help">عکس را بکشید تا چهره وسط قرار بگیرد. بهتر است سر و شانه‌ها داخل دایره باشند.</p>
        <label class="profile-crop-zoom">
          <span>کوچک</span>
          <input v-model.number="profileCrop.zoom" type="range" min="1" max="3" step="0.01" @input="clampProfileCropPosition">
          <span>بزرگ</span>
        </label>
        <div class="profile-crop-actions">
          <button type="button" class="secondary-btn" :disabled="profilePhotoUploading" @click="cancelProfileCrop">انصراف</button>
          <button type="button" class="primary-btn" :disabled="profilePhotoUploading" @click="confirmProfileCrop">
            {{ profilePhotoUploading ? 'در حال ذخیره...' : 'تأیید و ذخیره عکس' }}
          </button>
        </div>
        </section>
      </div>
    </Teleport>
    <Teleport to="body">
      <div v-if="anglePhotoAdjust.open" class="profile-crop-overlay" @click.self="cancelAnglePhotoAdjust">
        <section class="profile-crop-modal angle-photo-adjust-modal" dir="rtl" @click.stop>
          <header class="profile-crop-header">
            <div>
              <h3>تنظیم {{ anglePhotoAdjust.angle?.label || 'عکس' }}</h3>
              <p>قبل از ذخیره، عکس را در کادر جابه‌جا و تنظیم کنید</p>
            </div>
            <button type="button" class="profile-crop-close" title="بستن" aria-label="بستن" @click="cancelAnglePhotoAdjust">×</button>
          </header>

          <div
            class="angle-photo-adjust-stage"
            :class="{ dragging: anglePhotoAdjust.dragging }"
            @pointerdown="startAnglePhotoAdjustDrag"
            @pointermove="moveAnglePhotoAdjust"
            @pointerup="endAnglePhotoAdjustDrag"
            @pointercancel="endAnglePhotoAdjustDrag"
          >
            <img
              v-if="anglePhotoAdjust.sourceUrl"
              :src="anglePhotoAdjust.sourceUrl"
              :alt="anglePhotoAdjust.angle?.label || 'پیش‌نمایش عکس'"
              :style="{ transform: `translate(calc(-50% + ${anglePhotoAdjust.x}px), calc(-50% + ${anglePhotoAdjust.y}px)) scale(${anglePhotoAdjust.zoom})` }"
              draggable="false"
            >
            <span class="angle-photo-adjust-frame" aria-hidden="true"></span>
          </div>

          <p class="profile-crop-help">عکس ابتدا به‌صورت کامل داخل کادر قرار می‌گیرد؛ در صورت نیاز آن را جابه‌جا یا بزرگ‌نمایی کنید.</p>
          <div class="angle-photo-nudge" aria-label="جابه‌جایی عکس">
            <button type="button" title="حرکت به بالا" @click="nudgeAnglePhoto(0, -12)">↑</button>
            <button type="button" title="حرکت به راست" @click="nudgeAnglePhoto(12, 0)">→</button>
            <button type="button" title="حرکت به پایین" @click="nudgeAnglePhoto(0, 12)">↓</button>
            <button type="button" title="حرکت به چپ" @click="nudgeAnglePhoto(-12, 0)">←</button>
          </div>
          <label class="profile-crop-zoom">
            <span>عقب‌تر</span>
            <input v-model.number="anglePhotoAdjust.zoom" type="range" min="1" max="3" step="0.01" @input="clampAnglePhotoAdjustPosition">
            <span>جلوتر</span>
          </label>
          <div class="profile-crop-actions">
            <button type="button" class="secondary-btn" :disabled="angleUploadLoading" @click="cancelAnglePhotoAdjust">انصراف</button>
            <button type="button" class="primary-btn" :disabled="angleUploadLoading" @click="confirmAnglePhotoAdjust">
              {{ angleUploadLoading ? 'در حال ذخیره...' : 'تأیید و ذخیره عکس' }}
            </button>
          </div>
        </section>
      </div>
    </Teleport>
    <Teleport to="body">
      <div
        v-if="mediaViewerItem"
        class="media-viewer-overlay"
        role="dialog"
        aria-modal="true"
        aria-label="نمایش کامل عکس"
        @click.self="closeMediaViewer"
      >
        <section class="media-viewer-modal" dir="rtl">
          <header>
            <strong>{{ mediaViewerItem.original_name || mediaViewerItem.file_name || 'تصویر پرونده' }}</strong>
            <button type="button" title="بستن" aria-label="بستن" @click="closeMediaViewer">×</button>
          </header>
          <div class="media-viewer-stage">
            <LoadingImage
              :src="mediaViewerItem.url"
              :alt="mediaViewerItem.original_name || mediaViewerItem.file_name || 'تصویر پرونده'"
              fit="contain"
              dark
              show-label
            />
          </div>
        </section>
      </div>
    </Teleport>
    <div v-if="showMediaModal" class="modal-overlay media-overlay" @click.self="closeMediaModal">
      <div class="media-modal" @click.stop>
        <div class="media-header">
          <div class="media-patient-head">
            <label class="profile-photo-picker" title="انتخاب عکس پروفایل">
              <input type="file" accept="image/*" :disabled="profilePhotoUploading" @change="uploadPatientProfilePhoto">
              <PatientAvatar :patient="activeMediaPatient" :size="64" />
              <small v-if="profilePhotoUploading">...</small>
            </label>
            <div>
            <h3>گالری پرونده</h3>
            <p>{{ activeMediaPatient.first_name }} {{ activeMediaPatient.last_name }} - پرونده {{ activeMediaPatient.file_number }}</p>
            </div>
          </div>
          <button class="close-btn" @click="closeMediaModal">×</button>
        </div>

        <div class="media-toolbar">
          <button
            type="button"
            class="secondary-btn media-back"
            data-keep-enabled
            :disabled="!canMediaGoBack"
            @click="goMediaBack"
          >بازگشت</button>
          <div class="media-path">
            <button type="button" @click="openMediaFolder(null)">ریشه</button>
            <span v-for="crumb in mediaBreadcrumbs" :key="crumb.id">
              /
              <button type="button" @click="openMediaFolder(crumb.id)">{{ crumb.name }}</button>
            </span>
          </div>
          <button
            type="button"
            class="media-all-btn"
            :class="{ active: mediaShowAll }"
            @click="toggleAllMedia"
          >
            {{ mediaShowAll ? 'نمایش پوشه فعلی' : 'مشاهده همه عکس‌ها' }}
          </button>
          <button
            v-if="mediaFolderLevel === 'service' && !mediaShowAll"
            type="button"
            class="media-compare-btn"
            :disabled="beforeAfterCompareLoading"
            @click="openBeforeAfterCompare"
          >
            {{ beforeAfterCompareLoading ? '...' : 'مقایسه قبل/بعد' }}
          </button>
        </div>

        <div class="media-layout" :class="{ 'comparison-layout': isComparisonPhotoFolder && !mediaShowAll }">
          <aside v-if="canEditProfilePhotos && (!isComparisonPhotoFolder || mediaShowAll)" class="media-side">
            <div v-if="mediaFolderLevel === 'root'" class="folder-create guided-folder-create">
              <button class="primary-btn" :disabled="mediaLoading" @click="createMediaDateFolder(mediaTodayJalaliDate())">
                ساخت فولدر به تاریخ امروز
              </button>
              <button class="secondary-btn" :disabled="mediaLoading" @click="showSpecificMediaDatePicker = !showSpecificMediaDatePicker">
                ساخت فولدر در تاریخ مشخص
              </button>
              <div v-if="showSpecificMediaDatePicker" class="specific-date-create">
                <date-picker
                  v-model="specificMediaDate"
                  format="jYYYY-jMM-jDD"
                  display-format="jYYYY-jMM-jDD"
                  input-class="birthdate-picker"
                  placeholder="انتخاب تاریخ"
                  auto-submit
                  color="#0f766e"
                />
                <button class="primary-btn" :disabled="mediaLoading || !specificMediaDate" @click="createMediaDateFolder(specificMediaDate)">
                  ایجاد فولدر تاریخ
                </button>
              </div>
            </div>

            <div v-else-if="mediaFolderLevel === 'date'" class="folder-create service-folder-create">
                <div class="shared-upload-setup">
                  <div class="media-inventory-head">
                    <strong>خدمات <b>*</b></strong>
                    <span v-if="selectedMediaFolderServices.length">{{ selectedMediaFolderServices.length.toLocaleString('fa-IR') }} خدمت</span>
                    <span v-else>انتخاب نشده</span>
                  </div>
                  <div v-if="selectedMediaFolderServices.length" class="media-selected-services">
                    <button
                      v-for="service in selectedMediaFolderServices"
                      :key="`selected-service-${service.id}`"
                      type="button"
                      :title="`حذف ${service.name}`"
                      @click="selectMediaFolderService(service)"
                    >
                      {{ service.name }} <span aria-hidden="true">×</span>
                    </button>
                  </div>
                  <div class="media-inventory-tree">
                    <button
                      v-for="node in mediaInventoryTreeNodes"
                      :key="`media-section-${node.section.id}`"
                      type="button"
                      class="media-tree-node"
                      :class="{
                        active: !node.hasChildren && isMediaSectionSelected(node.section),
                        leaf: !node.hasChildren
                      }"
                      :style="{ '--tree-depth': Math.max(0, node.level - 1) }"
                      @click="selectMediaTreeNode(node.section)"
                    >
                      <span class="media-tree-toggle" :class="{ open: isMediaSectionExpanded(node.section) }"></span>
                      <i></i>
                      <b>{{ node.section.name }}</b>
                      <em>{{ mediaTreeNodeCount(node.section) }}</em>
                    </button>
                  </div>
                  <div v-if="!selectedMediaFolderService" class="media-section-required">
                    <strong>یک یا چند خدمت انتخاب کنید</strong>
                  </div>

                  <div v-if="selectedMediaFolderService" class="angle-tags-head shared-tags-head">
                    <div>
                      <strong>نواحی <b>*</b></strong>
                    </div>
                    <input v-model.trim="serviceTagSearch" type="search" placeholder="جست‌وجوی ناحیه...">
                  </div>
                  <div v-if="selectedMediaFolderService" class="shared-tag-toolbar">
                    <span>
                      <b>{{ mediaUpload.services.length }}</b>
                      ناحیه انتخاب شده
                    </span>
                    <div>
                      <button type="button" :disabled="!filteredMediaServiceTags.length" @click="selectAllVisibleMediaTags">
                        انتخاب همه
                      </button>
                      <button type="button" :disabled="!mediaUpload.services.length" @click="mediaUpload.services = []">
                        پاک کردن
                      </button>
                    </div>
                  </div>
                  <div v-if="selectedMediaFolderService" class="angle-tag-options shared-tag-options">
                    <label
                      v-for="tag in filteredMediaServiceTags"
                      :key="`setup-tag-${tag.id}`"
                      :class="{ selected: mediaUpload.services.some(item => item.id === tag.id) }"
                    >
                      <input v-model="mediaUpload.services" type="checkbox" :value="tag">
                      <span>{{ tag.name }}</span>
                    </label>
                    <div v-if="!filteredMediaServiceTags.length" class="angle-tags-empty">
                      <span>ناحیه‌ای هنوز وارد نشده</span>
                      <button type="button" @click="openInventoryForTags"><b>+</b> تعریف ناحیه</button>
                    </div>
                  </div>

                  <div v-if="selectedMediaFolderService" class="shared-meta-grid">
                    <textarea v-model="mediaUpload.description" placeholder="توضیحات"></textarea>
                  </div>
                  <label v-if="selectedMediaFolderService" class="feature-check no-consent-check">
                    <input v-model="mediaUpload.no_usage_consent" type="checkbox">
                    <span>عدم رضایت استفاده از تصاویر</span>
                  </label>
                  <label v-if="selectedMediaFolderService" class="feature-check featured-check">
                    <input v-model="mediaUpload.is_featured" type="checkbox">
                    <span>★ برترین‌ها</span>
                  </label>

                  <button
                    type="button"
                    class="primary-btn shared-setup-submit"
                    :disabled="mediaLoading || !selectedMediaFolderService || !mediaUpload.services.length"
                    @click="createMediaServiceFolder()"
                  >
                    ساخت فولدر
                  </button>
                  <small v-if="selectedMediaFolderService && !mediaUpload.services.length" class="shared-tags-required">حداقل یک ناحیه انتخاب کنید.</small>
                </div>
            </div>

            <div v-else-if="!isComparisonPhotoFolder" class="folder-create guided-folder-note">
              <strong>ساخت فولدر دستی غیرفعال است</strong>
              <p>ساخت فولدر فقط از مسیر تاریخ و انتخاب نواحی انجام می‌شود.</p>
            </div>

            <div v-if="canUploadInCurrentFolder && !isComparisonPhotoFolder" class="upload-card">
              <label>آپلود</label>
              <input type="file" multiple accept="image/*,video/*" @change="handleMediaFiles">
              <textarea v-model="mediaUpload.description" placeholder="توضیحات"></textarea>
              <label class="feature-check no-consent-check">
                <input type="checkbox" v-model="mediaUpload.no_usage_consent">
                <span>عدم رضایت استفاده از تصاویر</span>
              </label>
              <label class="feature-check featured-check">
                <input type="checkbox" v-model="mediaUpload.is_featured">
                <span>★ برترین‌ها</span>
              </label>

              <div class="service-picker">
                <strong>نواحی</strong>
                <div v-for="group in mediaServiceGroups" :key="group.section" class="service-group">
                  <span>{{ group.section }}</span>
                  <label v-for="service in group.items" :key="service.id">
                    <input type="checkbox" :value="service" v-model="mediaUpload.services">
                    {{ service.name }}
                  </label>
                </div>
              </div>

              <button class="primary-btn upload-btn" :disabled="mediaLoading || !selectedMediaFiles.length" @click="uploadMediaFiles">
                {{ mediaLoading ? 'در حال آپلود...' : `آپلود ${selectedMediaFiles.length || ''}` }}
              </button>
            </div>
          </aside>

          <main class="media-content">
            <div v-if="mediaLoading" class="media-loading">
              <span class="btn-spinner dark"></span>
              <span>در حال بارگذاری گالری...</span>
            </div>

            <section v-if="isComparisonPhotoFolder && !mediaShowAll" class="angle-upload-panel">
              <div v-if="angleUploadLoading" class="angle-upload-overlay" role="status" aria-live="polite">
                <div class="angle-upload-loader-card">
                  <span class="angle-upload-spinner"></span>
                  <strong>در حال آپلود عکس...</strong>
                  <small>لطفاً تا پایان ذخیره‌سازی صبر کنید</small>
                </div>
              </div>
              <div class="angle-panel-head">
                <div>
                  <h4>{{ currentComparisonStageLabel }}</h4>
                </div>
                <div class="angle-progress">
                  <span>{{ angleCompletionPercent }}%</span>
                  <div><i :style="{ width: `${angleCompletionPercent}%` }"></i></div>
                </div>
              </div>
              <div v-if="currentComparisonStage === 'after'" class="beauty-required-photo-notice">
                <span aria-hidden="true">!</span>
                <div>
                  <strong>عکس تمام‌رخ «بعد» ضروری است</strong>
                  <small>این عکس به‌صورت پیش‌فرض در زیبایار باز می‌شود تا نقاط درمان روی آن ثبت شوند.</small>
                </div>
              </div>

              <div class="angle-service-tags" :class="{ collapsed: !showAngleCommonSettings }">
                <button type="button" class="angle-settings-summary" @click="showAngleCommonSettings = !showAngleCommonSettings">
                  <span class="angle-settings-icon">⚙</span>
                  <span class="angle-settings-summary-text">
                    <strong>تنظیمات</strong>
                    <small v-if="mediaUpload.services.length">
                      {{ mediaUpload.services.length }} ناحیه
                      <template v-if="mediaUpload.no_usage_consent"> · عدم رضایت</template>
                      <template v-if="mediaUpload.is_featured"> · برترین‌ها</template>
                    </small>
                    <small v-else class="settings-needed">ناحیه انتخاب نشده</small>
                  </span>
                  <span class="angle-settings-action">{{ showAngleCommonSettings ? 'بستن' : 'ویرایش' }}</span>
                  <b :class="{ open: showAngleCommonSettings }">⌄</b>
                </button>

                <div v-if="showAngleCommonSettings" class="angle-settings-content">
                <section class="angle-settings-block angle-tags-block">
                <div class="angle-tags-head">
                  <div>
                    <strong>نواحی <b>*</b></strong>
                  </div>
                  <input v-model.trim="serviceTagSearch" type="search" placeholder="جست‌وجوی ناحیه...">
                </div>
                <div class="angle-tag-options">
                  <label v-for="service in filteredMediaServiceTags" :key="`angle-tag-${service.id}`" :class="{ selected: mediaUpload.services.some(item => item.id === service.id) }">
                    <input v-model="mediaUpload.services" type="checkbox" :value="service">
                    <span>{{ service.name }}</span>
                  </label>
                  <div v-if="!filteredMediaServiceTags.length" class="angle-tags-empty">
                    <span>ناحیه‌ای هنوز وارد نشده</span>
                    <button type="button" @click="openInventoryForTags"><b>+</b> تعریف ناحیه</button>
                  </div>
                </div>
                </section>

                <section class="angle-common-meta angle-settings-block">
                  <div class="shared-meta-grid">
                    <textarea v-model="mediaUpload.description" placeholder="توضیحات"></textarea>
                  </div>
                  <div class="angle-common-checks">
                    <label class="feature-check no-consent-check">
                      <input v-model="mediaUpload.no_usage_consent" type="checkbox">
                      <span>عدم رضایت استفاده از تصاویر</span>
                    </label>
                    <label class="feature-check featured-check">
                      <input v-model="mediaUpload.is_featured" type="checkbox">
                      <span>★ برترین‌ها</span>
                    </label>
                  </div>
                </section>
                <button type="button" class="angle-settings-done" :disabled="!mediaUpload.services.length" @click="showAngleCommonSettings = false">
                  اعمال
                </button>
                </div>
              </div>

              <div class="angle-workspace">
                <div class="angle-list">
                  <button
                    v-for="angle in facePhotoAngles"
                    :key="angle.key"
                    type="button"
                    class="angle-row"
                    :class="{ active: activePhotoAngleKey === angle.key, done: mediaForAngle(angle.key), required: currentComparisonStage === 'after' && angle.key === 'front' }"
                    @click="activePhotoAngleKey = angle.key"
                  >
                    <span class="angle-mini" :style="{ transform: `rotate(${angle.rotate}deg)` }"></span>
                    <strong>{{ angle.label }}</strong>
                    <em>{{ mediaForAngle(angle.key) ? 'ثبت شده' : (currentComparisonStage === 'after' && angle.key === 'front' ? '! ضروری' : 'خالی') }}</em>
                  </button>
                </div>

                <div class="angle-stage-card">
                  <div class="angle-guide">
                    <div class="angle-guide-tabs">
                      <span class="angle-guide-tab-static">نمای از بالا</span>
                    </div>
                    <div class="face-orbit">
                      <div class="top-angle-guide">
                        <span class="camera-icon">▣</span>
                        <span class="camera-beam"></span>
                        <span class="head-top" :style="{ transform: `translate(-50%, -50%) rotate(${activePhotoAngle.rotate}deg)` }"></span>
                      </div>
                    </div>
                    <div class="angle-current">
                      <strong>{{ activePhotoAngle.label }}</strong>
                    </div>
                  </div>

                  <label
                    v-lock-controls="!canEditProfilePhotos"
                    class="angle-dropzone"
                    :class="{ filled: activeAngleMedia, dragging: angleDragging, 'no-consent-photo': activeAngleMedia?.usage_consent === false }"
                    @dragover.prevent="angleDragging = true"
                    @dragleave.prevent="angleDragging = false"
                    @drop.prevent="handleAngleDrop($event, activePhotoAngle)"
                  >
                    <input type="file" accept="image/*" @change="uploadAnglePhoto($event, activePhotoAngle)">
                    <template v-if="activeAngleMedia">
                      <LoadingImage :src="activeAngleMedia.url" :alt="activeAngleMedia.photo_angle_label || activePhotoAngle.label" fit="cover" dark />
                      <b class="angle-check">✓</b>
                      <span class="angle-replace">تغییر عکس</span>
                      <button type="button" class="angle-remove" @click.prevent.stop="deleteMediaItem(activeAngleMedia)">حذف</button>
                    </template>
                    <template v-else>
                      <b>↑</b>
                      <strong>آپلود</strong>
                    </template>
                  </label>

                  <div class="angle-actions">
                    <div class="angle-nav-actions">
                      <button
                        type="button"
                        class="secondary-btn angle-nav-btn"
                        title="زاویه قبلی"
                        aria-label="زاویه قبلی"
                        :disabled="!previousPhotoAngle"
                        @click="selectAdjacentPhotoAngle(-1)"
                      >
                        →
                      </button>
                      <button
                        type="button"
                        class="secondary-btn angle-nav-btn"
                        title="زاویه بعدی"
                        aria-label="زاویه بعدی"
                        :disabled="!nextPhotoAngle"
                        @click="selectAdjacentPhotoAngle(1)"
                      >
                        ←
                      </button>
                    </div>
                    <button v-if="activeAngleMedia" type="button" class="media-edit-btn" @click="openMediaEdit(activeAngleMedia)">ویرایش اطلاعات</button>
                    <button type="button" class="angle-finish-btn" @click="finishAnglePhotos">ثبت</button>
                  </div>
                </div>
              </div>
            </section>

            <div class="media-list-search">
              <span aria-hidden="true">⌕</span>
              <input
                v-model.trim="mediaSearchQuery"
                type="search"
                placeholder="جست‌وجو در گالری؛ نام فایل، توضیحات، مسیر یا خدمات..."
              >
              <button v-if="mediaSearchQuery" type="button" @click="mediaSearchQuery = ''">×</button>
            </div>

            <div v-if="!mediaShowAll" class="folder-grid">
              <button
                v-for="folder in mediaFolders"
                :key="folder.id"
                class="folder-tile"
                :class="{ 'no-consent-folder': folder.has_no_usage_consent }"
                @click="openMediaFolder(folder.id)"
                @contextmenu.prevent.stop="openFolderContextMenu($event, folder)"
              >
                <span
                  v-if="canEditProfilePhotos"
                  class="folder-delete-btn"
                  role="button"
                  tabindex="0"
                  title="حذف فولدر"
                  aria-label="حذف فولدر"
                  :class="{ 'is-loading': folder.deleteLoading }"
                  @click.stop="deleteMediaFolder(folder)"
                  @keydown.enter.stop.prevent="deleteMediaFolder(folder)"
                >
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6l1 2h4v2H4V5h4l1-2Zm-3 6h12l-1 12H7L6 9Zm4 2v8h2v-8h-2Zm4 0v8h2v-8h-2Z"/></svg>
                </span>
                <span class="folder-icon"></span>
                <strong>{{ folder.name }}</strong>
                <small v-if="folder.has_no_usage_consent" class="folder-consent-warning">عدم رضایت استفاده از تصاویر</small>
              </button>
            </div>

            <div class="media-grid">
              <div v-for="item in filteredMediaItems" :key="item.id" class="media-item" :class="{ 'no-consent-media': item.usage_consent === false }">
                <div
                  class="media-preview"
                  :class="{ 'is-image': item.media_type === 'image' }"
                  :title="item.media_type === 'image' ? 'برای نمایش کامل کلیک کنید' : undefined"
                  @click="item.media_type === 'image' && openMediaViewer(item)"
                >
                  <LoadingImage
                    v-if="item.media_type === 'image'"
                    :src="item.url"
                    :alt="item.original_name"
                    fit="cover"
                    lazy
                  />
                  <span v-if="item.usage_consent === false" class="no-consent-badge">عدم رضایت استفاده از تصاویر</span>
                  <video v-else-if="item.media_type !== 'image'" :src="item.url" controls></video>
                  <button
                    class="star-btn"
                    :class="{ active: item.is_featured, loading: item.starLoading }"
                    :disabled="item.starLoading || !canEditProfilePhotos"
                    @click.stop="toggleMediaStar(item)"
                  >
                    {{ item.starLoading ? '...' : '★' }}
                  </button>
                </div>
                <div class="media-info">
                  <strong>{{ item.original_name || item.file_name }}</strong>
                  <em v-if="mediaShowAll || item.folder_path" class="media-path-label">
                    مسیر: {{ item.folder_path || 'ریشه' }}
                  </em>
                  <span v-if="mediaComparisonLabel(item)" class="media-angle-badge">
                    {{ mediaComparisonLabel(item) }}
                  </span>
                  <p>{{ item.description || 'بدون توضیح' }}</p>
                  <small>{{ formatMediaServices(item.services) }}</small>
                  <small class="media-audit">
                    ثبت: {{ item.uploaded_by_name || 'نامشخص' }} - {{ formatMediaDate(item.created_at) }}
                  </small>
                  <div class="media-file-actions">
                    <a v-if="canDownloadMedia" :href="mediaDownloadUrl(item)" class="media-download-btn" download>↓ دانلود فایل</a>
                    <button v-if="canEditProfilePhotos" type="button" class="media-edit-btn" @click="openMediaEdit(item)">
                      ویرایش
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div v-if="!mediaLoading && (!mediaFolders.length || mediaShowAll) && !filteredMediaItems.length" class="media-empty">
              هنوز فولدر یا فایلی برای این پرونده ثبت نشده است.
            </div>
          </main>
        </div>

        <div
          v-if="folderContextMenu.visible"
          class="folder-context-backdrop"
          @click="closeFolderContextMenu"
          @contextmenu.prevent="closeFolderContextMenu"
        >
          <div
            class="folder-context-menu"
            :style="{ left: `${folderContextMenu.x}px`, top: `${folderContextMenu.y}px` }"
            @click.stop
          >
            <strong>{{ folderContextMenu.folder?.name }}</strong>
            <button v-if="canEditProfilePhotos" type="button" @click="deleteMediaFolder(folderContextMenu.folder)">
              حذف فولدر
            </button>
          </div>
        </div>
      </div>
    </div>

    <div v-if="showBeforeAfterCompare" class="modal-overlay compare-overlay" @click.self="closeBeforeAfterCompare">
      <section class="compare-modal" @click.stop>
        <header class="compare-head">
          <div>
            <h3>مقایسه قبل و بعد</h3>
            <p>{{ beforeAfterCompareScopeLabel }}</p>
          </div>
          <button class="compare-back-btn" type="button" @click="closeBeforeAfterCompare">
            بازگشت به {{ currentServiceFolderName || 'فولدر خدمت' }}
          </button>
        </header>

        <div v-if="beforeAfterCompareLoading" class="compare-state">
          <span class="btn-spinner dark"></span>
          <b>در حال آماده‌سازی مقایسه...</b>
        </div>

        <div v-else-if="activeBeforeAfterPair" class="compare-single-view">
          <article class="compare-pair-card">
            <div class="compare-pair-title">
              <strong>{{ activeBeforeAfterPair.angle || 'زاویه بدون عنوان' }}</strong>
              <span>{{ activeBeforeAfterPair.path || 'ریشه' }}</span>
            </div>
            <div class="compare-photo-grid">
              <figure :class="{ empty: !activeBeforeAfterPair.before }">
                <b>قبل</b>
                <a v-if="activeBeforeAfterPair.before" :href="mediaDownloadUrl(activeBeforeAfterPair.before)" class="compare-download-btn" title="دانلود عکس قبل" download>↓ دانلود</a>
                <LoadingImage
                  v-if="activeBeforeAfterPair.before"
                  :key="`compare-before-${activeBeforeAfterPair.before.id}`"
                  :src="cachedBeforeAfterSrc(activeBeforeAfterPair.before)"
                  :alt="activeBeforeAfterPair.before.original_name || 'عکس قبل'"
                  fit="contain"
                  dark
                  show-label
                />
                <span v-if="!activeBeforeAfterPair.before" class="compare-missing-message">عکس قبل برای نمای «{{ activeBeforeAfterPair.angle || 'بدون عنوان' }}» آپلود نشده است.</span>
                <button v-if="!activeBeforeAfterPair.before" type="button" class="compare-upload-missing" @click="goUploadMissingComparePhoto(activeBeforeAfterPair, 'before')">ورود به گالری برای آپلود</button>
              </figure>
              <figure :class="{ empty: !activeBeforeAfterPair.after }">
                <b>بعد</b>
                <a v-if="activeBeforeAfterPair.after" :href="mediaDownloadUrl(activeBeforeAfterPair.after)" class="compare-download-btn" title="دانلود عکس بعد" download>↓ دانلود</a>
                <LoadingImage
                  v-if="activeBeforeAfterPair.after"
                  :key="`compare-after-${activeBeforeAfterPair.after.id}`"
                  :src="cachedBeforeAfterSrc(activeBeforeAfterPair.after)"
                  :alt="activeBeforeAfterPair.after.original_name || 'عکس بعد'"
                  fit="contain"
                  dark
                  show-label
                />
                <span v-if="!activeBeforeAfterPair.after" class="compare-missing-message">عکس بعد برای نمای «{{ activeBeforeAfterPair.angle || 'بدون عنوان' }}» آپلود نشده است.</span>
                <button v-if="!activeBeforeAfterPair.after" type="button" class="compare-upload-missing" @click="goUploadMissingComparePhoto(activeBeforeAfterPair, 'after')">ورود به گالری برای آپلود</button>
              </figure>
            </div>
          </article>
          <div class="compare-nav">
            <button type="button" :disabled="beforeAfterCompareIndex <= 0" @click="beforeAfterCompareIndex -= 1">قبلی</button>
            <span>{{ beforeAfterCompareIndex + 1 }} / {{ beforeAfterPairs.length }}</span>
            <button type="button" :disabled="beforeAfterCompareIndex >= beforeAfterPairs.length - 1" @click="beforeAfterCompareIndex += 1">بعدی</button>
          </div>
        </div>

        <div v-else class="compare-state">
          <b>جفت عکس قبل و بعدی برای این مسیر پیدا نشد.</b>
        </div>
      </section>
    </div>

    <div v-if="showMediaEditModal" class="modal-overlay media-edit-overlay" @click.self="closeMediaEdit">
      <div class="media-edit-modal" @click.stop>
        <div class="media-header">
          <div>
            <h3>ویرایش فایل</h3>
            <p>
              ثبت شده توسط {{ editMediaForm.uploaded_by_name || 'نامشخص' }}
              - {{ formatMediaDate(editMediaForm.created_at) }}
            </p>
          </div>
          <button class="close-btn" @click="closeMediaEdit">×</button>
        </div>

        <div class="media-edit-body">
          <div class="media-edit-preview">
            <LoadingImage v-if="editMediaForm.media_type === 'image'" :src="editMediaForm.url" :alt="editMediaForm.original_name" fit="contain" dark />
            <video v-else :src="editMediaForm.url" controls></video>
          </div>

          <div class="media-edit-form">
            <label>
              جایگزینی عکس یا ویدیو
              <input type="file" accept="image/*,video/*" @change="handleEditMediaFile">
            </label>

            <div class="media-meta-grid">
              <select v-model="editMediaForm.comparison_stage">
                <option value="">مرحله مقایسه</option>
                <option value="before">قبل</option>
                <option value="after">بعد</option>
              </select>

            </div>

            <textarea v-model="editMediaForm.description" placeholder="توضیحات"></textarea>

            <label class="feature-check">
              <input type="checkbox" v-model="editMediaForm.is_featured">
              <span>ستاره‌دار / بهترین‌ها</span>
            </label>
            <label class="feature-check no-consent-check"><input type="checkbox" v-model="editMediaForm.no_usage_consent"><span>عدم رضایت استفاده از تصاویر</span></label>

            <div v-if="false" class="service-picker">
              <strong>خدمات مرتبط</strong>
              <div v-for="group in mediaServiceGroups" :key="`edit-${group.section}`" class="service-group">
                <span>{{ group.section }}</span>
                <label v-for="service in group.items" :key="`edit-${service.id}`">
                  <input type="checkbox" :value="service.key" v-model="editMediaForm.service_keys">
                  {{ service.name }}
                </label>
              </div>
            </div>

            <div class="modal-actions">
              <button class="secondary-btn" @click="closeMediaEdit">انصراف</button>
              <button class="primary-btn" :disabled="mediaEditLoading" @click="saveMediaEdit">
                {{ mediaEditLoading ? 'در حال ذخیره...' : 'ذخیره تغییرات' }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <PatientImportWizard
      v-if="showPatientImportWizard"
      @close="onPatientImportClosed"
      @done="onPatientImportDone"
    />

  </div>
</template>

<script>
import Swal from 'sweetalert2'
import DatePicker from 'vue3-persian-datetime-picker'
import JalaliDateInput from './JalaliDateInput.vue'
import Multiselect from 'vue-multiselect'
import 'vue-multiselect/dist/vue-multiselect.css'
import dayjs from 'dayjs'
import jalaliday from 'jalaliday'
import moment from 'moment-jalaali'
import iranCitiesData from '@/data/iran-cities.json'
import { lockControls } from '../utils/lockControls'
import { moduleOn, visibleCustomerLevel } from '../utils/tenantModules'
import PatientAvatar from './PatientAvatar.vue'
import PatientFormResponses from './PatientFormResponses.vue'
import LoadingImage from './LoadingImage.vue'
import ElectronicPrescription from './ElectronicPrescription.vue'
import PatientImportWizard from './PatientImportWizard.vue'

const normalizePersianText = value => String(value || '')
  .replace(/ي/g, 'ی')
  .replace(/ك/g, 'ک')

const iranCities = iranCitiesData
  .map(item => ({
    id: `${item.provinceId}-${item.cityId}`,
    name: normalizePersianText(item.cityName),
    province: normalizePersianText(item.provinceName),
    displayName: `${normalizePersianText(item.cityName)} - ${normalizePersianText(item.provinceName)}`
  }))
  .sort((a, b) => a.name.localeCompare(b.name, 'fa'))

dayjs.extend(jalaliday)

const FACE_PHOTO_ANGLES = [
  { key: 'right_profile', label: 'نیم‌رخ راست', degrees: 90, side: 'راست', rotate: -90, face: -72 },
  { key: 'right_three_quarter_60', label: 'سه‌رخ اول راست', degrees: 60, side: 'راست', rotate: -60, face: -60 },
  { key: 'right_three_quarter_30', label: 'سه‌رخ دوم راست', degrees: 30, side: 'راست', rotate: -30, face: -30 },
  { key: 'front', label: 'تمام‌رخ', degrees: 0, side: '', rotate: 0, face: 0 },
  { key: 'left_three_quarter_30', label: 'سه‌رخ اول چپ', degrees: 30, side: 'چپ', rotate: 30, face: 30 },
  { key: 'left_three_quarter_60', label: 'سه‌رخ دوم چپ', degrees: 60, side: 'چپ', rotate: 60, face: 60 },
  { key: 'left_profile', label: 'نیم‌رخ چپ', degrees: 90, side: 'چپ', rotate: 90, face: 72 },
  { key: 'other', label: 'سایر', degrees: 0, side: '', rotate: 0, face: 0 },
  { key: 'body_shape', label: 'شیپ بدن', degrees: 0, side: '', rotate: 0, face: 0 }
]

export default {
  directives: { lockControls },
  components:{
    DatePicker,
    JalaliDateInput,
    Multiselect,
    PatientAvatar,
    PatientFormResponses,
    LoadingImage,
    ElectronicPrescription,
    PatientImportWizard,
  },

  props: {
    permissions: {
      type: Array,
      default: () => []
    },
    openPatientRequest: {
      type: Object,
      default: null
    },
    enabledFeatures: {
      type: Array,
      default: null
    }
  },

  data() {
    return {
      openingRequestedProfile: Boolean(this.openPatientRequest && !this.openPatientRequest.create),
      showPatientImportWizard: false,
      // آبجکت فیلدهای انتخابی که از سمت دیتابیس ست می‌شود
      activeProfileFields: {
        national_id: false,
        foreign_national_code: false,
        marriage_date: false,
        marital_status: false,
        education: false,
        father_name: false,
        second_phone: false,
        address: false,
        city: false,
        weight: false
      },
      patientRequiredFields: {},
      educationOptions: ['سیکل', 'دیپلم', 'کاردانی', 'لیسانس', 'فوق لیسانس', 'دکتری', 'تحصیلات تکمیلی'],
      patientFileNumberLocked: true,
      fileNumberAvailability: 'idle',
      fileNumberCheckTimer: null,
      fileNumberCheckRequest: 0,

      cityOptions: iranCities,
      selectedCity: iranCities.find(city => city.name === 'تهران' && city.province === 'تهران') || null,
      selectedEditCity: null,
      channelOptions: [],
      selectedSource: null,
      selectedEditSource: null,
      channelsLoading: false,
      channelsLoadError: '',

      form: {
        first_name: '',
        last_name: '',
        phone: '',
        file_number: '',
        gender: '',
        birth_date: '',
        area: '',
        city: 'تهران',
        financial_status: '',
        customer_level: '',
        patient_history: '',
        medical_history: '',
        // فیلدهای تکمیلی اضافه شده برای v-model فرم
        national_id: '',
        foreign_national_code: '',
        father_name: '',
        marital_status: '',
        marriage_date: '',
        education: '',
        weight: '',
        second_phone: '',
        address: '',
        source: ''
      },

      fileNumberSequenceMeta: {
        sequence_next: null,
        normal_max: 0,
        suspicious_threshold: null,
      },

      search: {
        q: '',
        file_number: '',
        phone: '',
        national_id: ''
      },

      columnLabels: {
        city: 'شهر',
        id: 'شناسه',
        file_number: 'شماره پرونده',
        first_name: 'نام',
        last_name: 'نام خانوادگی',
        phone: 'شماره تماس',
        gender: 'جنسیت',
        birth_date: 'تاریخ تولد',
        area: 'محدوده سکونت',
        financial_status: 'وضعیت مالی',
        patient_history: 'تیپ شخصیتی',
        medical_history: 'سوابق پزشکی',
        national_id: 'کد ملی',
        foreign_national_code: 'کد اتباع',
        father_name: 'نام پدر',
        marital_status: 'وضعیت تأهل',
        marriage_date: 'تاریخ ازدواج',
        education: 'تحصیلات',
        weight: 'وزن (کیلوگرم)',
        second_phone: 'شماره تماس دوم',
        address: 'آدرس',
        source: 'نحوه آشنایی',
        wallet_balance: 'موجودی کیف پول',
        outstanding_debt: 'بدهکاری کل',
        created_at: 'تاریخ تشکیل پرونده',
        updated_at: 'آخرین ویرایش'
      },

      searchResults: [],
      searchLoading: false,
      searchSearched: false,
      showEditModal: false,
      editPatient: {},
      originalEditFileNumber: '',
      deletingPatientId: null,
      showCustomerLevelModal: false,
      activeCustomerLevelPatient: {},
      selectedCustomerLevel: '',
      customerLevelSaving: false,
      customerLevelOptions: [
        {
          value: 'problematic',
          label: 'مشتری دردسرساز',
          description: 'برای مراجعه‌کننده‌هایی که نیاز به دقت و پیگیری بیشتری دارند.',
          class: 'is-problematic'
        },
        {
          value: 'blue',
          label: 'مشتری آبی',
          description: 'مشتری عادی/قابل توجه با برچسب آبی در پرونده.',
          class: 'is-blue'
        },
        {
          value: 'gold',
          label: 'مشتری طلایی (CIP)',
          description: 'مشتری ویژه و با اولویت بالاتر در پیگیری‌ها.',
          class: 'is-cip'
        }
      ],
      appointmentResults: [],
      appointmentLoading: false,
      automaticSmsSavingIds: [],
      profileAutomaticSmsFilter: 'all',
      profileAutomaticSmsExpanded: false,
      satisfactionResponses: [],
      satisfactionLoading: false,
      satisfactionError: '',
      satisfactionExpanded: false,
      activeAppointmentFilter: null,
      selectedAppointmentFilters: {
        services: [],
        sections: [],
        subsections: [],
        doctors: [],
        consultants: [],
        payment: [],
        status: [],
        done: [],
      },
      profileViewOpen: false,
      activePatientProfile: null,

      showWalletModal: false,
      formResponsesOpen: false,
      profileReferralOpen: false,
      activeWalletPatient: {},
      showPrescriptionModal: false,
      activePrescriptionPatient: null,
      walletBalance: 0, 
      walletAmount: null,
      walletTransactions: [],
      walletTransactionsLoading: false,
      walletRewardExpiresAt: null,
      walletRewardTotal: 0,
      walletReferralRewards: [],
      profileReferredPeople: [],

      showMediaModal: false,
      mediaViewerItem: null,
      activeMediaPatient: {},
      currentMediaFolderId: null,
      mediaBreadcrumbs: [],
      mediaFolders: [],
      mediaItems: [],
      mediaSearchQuery: '',
      mediaShowAll: false,
      folderContextMenu: { visible: false, x: 0, y: 0, folder: null },
      mediaSections: [],
      mediaServiceGroups: [],
      mediaPhotoSettings: { max_side: 2400, quality: 88, target_kb: 1024 },
      expandedMediaSectionKeys: [],
      selectedMediaTreeKey: '',
      mediaLoading: false,
      showBeforeAfterCompare: false,
      beforeAfterCompareLoading: false,
      beforeAfterCompareItems: [],
      beforeAfterCompareIndex: 0,
      beforeAfterImageCache: {},
      beforeAfterImageCachePending: {},
      profilePhotoUploading: false,
      profileCrop: {
        open: false,
        patientId: null,
        sourceUrl: '',
        image: null,
        zoom: 1,
        x: 0,
        y: 0,
        dragging: false,
        pointerX: 0,
        pointerY: 0
      },
      showMediaEditModal: false,
      mediaEditLoading: false,
      editMediaFile: null,
      editMediaForm: {},
      newFolderName: '',
      specificMediaDate: '',
      showSpecificMediaDatePicker: false,
      selectedMediaFiles: [],
      selectedMediaFolderServices: [],
      activePhotoAngleKey: 'right_profile',
      angleDragging: false,
      angleUploadLoading: false,
      anglePhotoAdjust: {
        open: false,
        file: null,
        angle: null,
        sourceUrl: '',
        image: null,
        zoom: 1,
        x: 0,
        y: 0,
        dragging: false,
        pointerX: 0,
        pointerY: 0
      },
      showAngleCommonSettings: false,
      serviceTagSearch: '',
      mediaUpload: {
        description: '',
        no_usage_consent: false,
        is_featured: false,
        services: []
      }
    }
  },

  computed: {
    lastRegisteredFileNumberHint() {
      const max = Number(this.fileNumberSequenceMeta?.normal_max || 0)
      if (!Number.isFinite(max) || max <= 0) {
        return 'هنوز شماره پرونده‌ای ثبت نشده'
      }
      return `آخرین شماره پرونده ثبت‌شده: ${max.toLocaleString('fa-IR')}`
    },

    canViewPatientPhone() {
      return this.permissions.includes("patients.view_phone");
    },

    canUseGallery() {
      return this.featureEnabled('gallery')
    },

    canViewProfilePhotos() {
      return this.can('patients.profile.photos.view')
    },

    canEditProfilePhotos() {
      return this.can('patients.profile.photos.edit')
    },

    // هماهنگ با سرور (PhotoAccess::canDownload): دانلود با مجوز «دانلود تصاویر» ماژول عکس‌ها؛
    // کاربر بدون ماژول عکس‌ها با مجوز ویرایش عکس‌های پرونده.
    canDownloadMedia() {
      if (this.can('photos.download')) return true
      return !this.can('photos.view') && this.canEditProfilePhotos
    },

    canUseBeauty() {
      return this.featureEnabled('beauty')
    },

    showProfileCustomerLevelBadge() {
      const level = this.activePatientProfile?.customer_level
      if (!level) return false
      // برچسب «دردسرساز» فقط وقتی کنترل چک‌باکس در دسترس نیست (بدون مجوز ویرایش)
      if (level === 'problematic') return !this.can('patients.update')
      return moduleOn('customer_segmentation') && ['blue', 'silver', 'gold'].includes(level)
    },

    profileEnabledDetails() {
      const patient = this.activePatientProfile || {}
      const definitions = [
        { key: 'gender', label: 'جنسیت', icon: '◉' },
        { key: 'birth_date', label: 'تاریخ تولد', icon: '◷', format: value => this.patientDateForPicker(value).replace(/-/g, '/') },
        { key: 'area', label: 'محدوده سکونت', icon: '⌖' },
        { key: 'financial_status', label: 'وضعیت مالی', icon: '◈' },
        { key: 'national_id', label: 'کد ملی', icon: '⌁' },
        { key: 'foreign_national_code', label: 'کد اتباع', icon: '◇' },
        { key: 'father_name', label: 'نام پدر', icon: 'ش' },
        { key: 'marital_status', label: 'وضعیت تأهل', icon: '♡' },
        { key: 'marriage_date', label: 'تاریخ ازدواج', icon: '♡' },
        { key: 'education', label: 'تحصیلات', icon: '▣' },
        { key: 'weight', label: 'وزن', icon: '⚖', format: value => `${value} کیلوگرم` },
        { key: 'second_phone', label: 'شماره تماس دوم', icon: '☎', phone: true },
        { key: 'address', label: 'آدرس محل سکونت', icon: '⌂', wide: true },
        { key: 'patient_history', label: 'تیپ شخصیتی', icon: '◎', wide: true },
        { key: 'medical_history', label: 'سوابق پزشکی', icon: '+', wide: true }
      ]

      return definitions
        .filter(field => Boolean(this.activeProfileFields?.[field.key]) || this.optionalPatientValue(patient[field.key]) !== '')
        .map(field => {
          const rawValue = this.optionalPatientValue(patient[field.key])
          const value = field.phone
            ? this.displayPatientPhone(rawValue)
            : (field.format && rawValue ? field.format(rawValue) : rawValue)
          return {
            ...field,
            hasValue: Boolean(value),
            displayValue: value || 'ثبت نشده'
          }
        })
    },

    profileUnifiedFields() {
      const patient = this.activePatientProfile || {}
      const shown = new Set()
      const fields = []

      const add = (field) => {
        if (!field?.key || shown.has(field.key)) return
        shown.add(field.key)
        fields.push(field)
      }

      const fileNumber = String(patient.file_number || '').trim()
      add({
        key: 'file_number',
        label: 'شماره پرونده',
        icon: '#',
        hasValue: Boolean(fileNumber),
        displayValue: fileNumber || '-'
      })

      const phone = this.displayPatientPhone(patient.phone)
      add({
        key: 'phone',
        label: 'شماره تماس',
        icon: '☎',
        hasValue: Boolean(phone),
        displayValue: phone || '-'
      })

      const age = this.patientAge(patient.birth_date)
      add({
        key: 'age',
        label: 'سن',
        icon: '📅',
        hasValue: Boolean(age) && age !== '-',
        displayValue: age || '-'
      })

      const city = this.optionalPatientValue(patient.city)
      add({
        key: 'city',
        label: 'شهر',
        icon: '🏙',
        hasValue: Boolean(city),
        displayValue: city || '-'
      })

      const area = this.optionalPatientValue(patient.area)
      add({
        key: 'area',
        label: 'محدوده سکونت',
        icon: '⌖',
        hasValue: Boolean(area),
        displayValue: area || '-'
      })

      const source = this.optionalPatientValue(patient.source)
      add({
        key: 'source',
        label: 'نحوه آشنایی',
        icon: '📣',
        hasValue: Boolean(source),
        displayValue: source || '-'
      })

      if (this.can('patients.wallet.view')) {
        add({
          key: 'wallet_balance',
          label: 'موجودی کیف پول',
          icon: '💼',
          hasValue: true,
          displayValue: this.formatMoneyValue(patient.wallet_balance),
          tone: 'green'
        })
      }

      if (this.can('patients.profile.summary')) {
        add({
          key: 'outstanding_debt',
          label: 'بدهکاری کل',
          icon: '⚠',
          hasValue: true,
          displayValue: this.formatMoneyValue(patient.outstanding_debt),
          warning: Number(patient.outstanding_debt || 0) > 0
        })
      }

      for (const field of this.profileEnabledDetails) {
        add(field)
      }

      return fields
    },

    patientResultColumns() {
      if (!this.searchResults.length) return []

      const hidden = new Set([
        'profile_photo_path',
        'profile_photo_url',
        'profile_thumbnail_path',
        'profile_thumbnail_url',
        'avatar_url',
        'customer_level'
      ])

      return Object.keys(this.searchResults[0]).filter(
        key => !hidden.has(key) && Boolean(this.columnLabels[key])
      )
    },

    mediaFolderLevel() {
      if (!this.currentMediaFolderId || !this.mediaBreadcrumbs.length) return 'root'
      const current = this.mediaBreadcrumbs[this.mediaBreadcrumbs.length - 1] || {}
      if (current.folder_type === 'date' || this.mediaBreadcrumbs.length === 1) return 'date'
      if (current.folder_type === 'service' || this.mediaBreadcrumbs.length === 2) return 'service'
      return 'final'
    },

    canMediaGoBack() {
      return this.mediaShowAll || this.mediaBreadcrumbs.length > 0 || !!this.currentMediaFolderId
    },

    canUploadInCurrentFolder() {
      return this.mediaFolderLevel === 'final'
    },

    currentMediaFolderType() {
      const current = this.mediaBreadcrumbs[this.mediaBreadcrumbs.length - 1] || {}
      return current.folder_type || ''
    },

    currentComparisonStage() {
      if (this.currentMediaFolderType === 'before_photo') return 'before'
      if (this.currentMediaFolderType === 'after_photo') return 'after'
      return ''
    },

    currentComparisonStageLabel() {
      return this.currentComparisonStage === 'before' ? 'عکس‌های قبل' : 'عکس‌های بعد'
    },

    isComparisonPhotoFolder() {
      return ['before_photo', 'after_photo'].includes(this.currentMediaFolderType)
    },

    beforeAfterCompareScopeLabel() {
      return this.currentBeforeAfterBasePath
        ? this.currentBeforeAfterBasePath
        : 'همه عکس‌های پرونده'
    },

    currentBeforeAfterBasePath() {
      const crumbs = [...this.mediaBreadcrumbs]
      const currentType = crumbs[crumbs.length - 1]?.folder_type
      if (['before_photo', 'after_photo'].includes(currentType)) {
        crumbs.pop()
      }
      return crumbs.map(item => item.name).join(' / ')
    },

    currentServiceFolderName() {
      const serviceCrumb = [...this.mediaBreadcrumbs]
        .reverse()
        .find(item => item.folder_type === 'service')
      return serviceCrumb?.name || ''
    },

    beforeAfterPairs() {
      const currentPath = this.currentBeforeAfterBasePath
      const scopedItems = (this.beforeAfterCompareItems || [])
        .filter(item => item.media_type === 'image' && item.url && ['before', 'after'].includes(item.comparison_stage))
        .filter(item => {
          if (!currentPath) return true
          return this.beforeAfterBasePath(item.folder_path) === currentPath
        })

      const pairs = new Map()
      scopedItems.forEach(item => {
        const path = this.beforeAfterBasePath(item.folder_path) || 'ریشه'
        const angle = item.photo_angle_label || this.comparisonStageLabel(item.comparison_stage) || 'بدون زاویه'
        const angleKey = item.photo_angle_key || angle
        const key = `${path}|${angleKey}`
        if (!pairs.has(key)) {
          pairs.set(key, { key, path, angle, angleKey, before: null, after: null })
        }
        const pair = pairs.get(key)
        const stage = item.comparison_stage
        const existing = pair[stage]
        if (!existing || new Date(item.created_at || 0) > new Date(existing.created_at || 0)) {
          pair[stage] = item
        }
      })

      const angleOrder = new Map(this.facePhotoAngles.map((angle, index) => [angle.key, index]))
      return Array.from(pairs.values())
        .sort((a, b) => {
          const pathOrder = String(a.path).localeCompare(String(b.path), 'fa')
          if (pathOrder) return pathOrder
          return (angleOrder.get(a.angleKey) ?? Number.MAX_SAFE_INTEGER)
            - (angleOrder.get(b.angleKey) ?? Number.MAX_SAFE_INTEGER)
        })
    },

    activeBeforeAfterPair() {
      return this.beforeAfterPairs[this.beforeAfterCompareIndex] || null
    },

    facePhotoAngles() {
      return FACE_PHOTO_ANGLES
    },

    // خدمت اصلی (اولین انتخاب)؛ بقیهٔ کد برای «انتخاب شده یا نه» از آن استفاده می‌کند.
    selectedMediaFolderService() {
      return this.selectedMediaFolderServices[0] || null
    },

    filteredMediaServiceTags() {
      const query = this.normalizeMediaSearch(this.serviceTagSearch)
      // نواحی هم‌نام چند خدمت (مثل «ابرو» در ژل و بوتاکس) یک بار نمایش داده می‌شوند.
      const seen = new Set()
      const services = this.mediaTagsForSections(this.selectedMediaFolderServices.map(section => Number(section.id)))
        .filter(tag => {
          const name = this.normalizeMediaSearch(tag.name)
          if (seen.has(name)) return false
          seen.add(name)
          return true
        })
      if (!query) return services
      return services.filter(service => this.normalizeMediaSearch(service.name).includes(query))
    },

    mediaLeafSections() {
      return (this.mediaSections || []).filter(section => !this.mediaChildSections(this.mediaSectionKey(section)).length)
    },

    mediaNeedsLeafSection() {
      return !this.selectedMediaFolderService
    },

    mediaInventoryTreeNodes() {
      const nodes = []
      const roots = this.mediaRootSections.length
        ? this.mediaRootSections
        : this.mediaLeafSections

      const walk = (sections, level) => {
        sections.forEach(section => {
          const key = this.mediaSectionKey(section)
          const children = this.mediaChildSections(key)
          nodes.push({ section, level: Number(section.level || level), hasChildren: children.length > 0 })
          if (children.length && this.isMediaSectionExpanded(section)) {
            walk(children, Number(section.level || level) + 1)
          }
        })
      }

      walk(roots, 1)
      return nodes
    },

    mediaRootSections() {
      return (this.mediaSections || [])
        .filter(section => !section.parent_id)
        .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id || 0) - Number(b.id || 0))
    },

    activePhotoAngle() {
      return this.facePhotoAngles.find(angle => angle.key === this.activePhotoAngleKey) || this.facePhotoAngles[3]
    },

    activeAngleMedia() {
      return this.mediaForAngle(this.activePhotoAngle.key)
    },

    completedAngleCount() {
      return this.facePhotoAngles.filter(angle => this.mediaForAngle(angle.key)).length
    },

    angleCompletionPercent() {
      return Math.round((this.completedAngleCount / this.facePhotoAngles.length) * 100)
    },

    previousPhotoAngle() {
      const index = this.facePhotoAngles.findIndex(angle => angle.key === this.activePhotoAngleKey)
      return index > 0 ? this.facePhotoAngles[index - 1] : null
    },

    nextPhotoAngle() {
      const index = this.facePhotoAngles.findIndex(angle => angle.key === this.activePhotoAngleKey)
      return index >= 0 && index < this.facePhotoAngles.length - 1 ? this.facePhotoAngles[index + 1] : null
    },

    profileTotalAmount() {
      return this.appointmentResults.reduce((sum, item) => {
        return sum + this.numberValue(item.amount)
      }, 0)
    },

    profileAutomaticSmsItems() {
      return (this.appointmentResults || []).flatMap(appointment =>
        (Array.isArray(appointment?.automatic_sms?.items) ? appointment.automatic_sms.items : [])
          .map(item => ({ appointment, item }))
      )
    },

    profileAutomaticSmsStats() {
      return this.profileAutomaticSmsItems.reduce((stats, entry) => {
        if (entry.item.effective_enabled && !['sent', 'skipped_returned'].includes(entry.item.status)) stats.active++
        if (entry.item.status === 'sent') stats.sent++
        if (entry.item.status === 'failed') stats.failed++
        return stats
      }, { active: 0, sent: 0, failed: 0 })
    },

    profileAutomaticSmsGroups() {
      const groups = new Map()
      this.profileAutomaticSmsItems.forEach(entry => {
        const scenarioKey = entry.item.scenario_id || entry.item.inventory_tag || 'sms'
        const key = `${entry.appointment.id || 'appointment'}-${scenarioKey}`
        if (!groups.has(key)) {
          groups.set(key, {
            key,
            appointment: entry.appointment,
            title: entry.item.inventory_tag || 'پیامک اتوماتیک',
            service: entry.item.service_name || this.formatServices(entry.appointment.services),
            startDate: this.formatAppointmentServiceDate(entry.appointment),
            items: []
          })
        }
        groups.get(key).items.push(entry)
      })

      return [...groups.values()].map(group => {
        group.items.sort((a, b) => Number(a.item.days_after || 0) - Number(b.item.days_after || 0))
        group.sentCount = group.items.filter(entry => entry.item.status === 'sent').length
        group.activeCount = group.items.filter(entry => entry.item.effective_enabled && !['sent', 'skipped_returned'].includes(entry.item.status)).length
        group.kind = group.activeCount ? 'running' : (group.items.every(entry => ['disabled', 'cancelled'].includes(entry.item.status)) ? 'cancelled' : 'done')
        group.progress = group.items.length ? Math.round((group.sentCount / group.items.length) * 100) : 0
        return group
      })
    },

    filteredProfileAutomaticSmsGroups() {
      return this.profileAutomaticSmsGroups.filter(group => this.profileAutomaticSmsFilter === 'all' || group.kind === this.profileAutomaticSmsFilter)
    },

    appointmentFilterColumns() {
      return [
        { key: 'date', label: 'تاریخ', filterable: false },
        { key: 'services', label: 'خدمات', filterable: true },
        { key: 'quantity', label: 'تعداد', filterable: false },
        { key: 'sections', label: 'بخش', filterable: true },
        { key: 'subsections', label: 'زیربخش', filterable: true },
        { key: 'doctors', label: 'پزشک', filterable: true },
        { key: 'consultants', label: 'مشاور', filterable: true },
        { key: 'amount', label: 'مبلغ', filterable: false },
        { key: 'payment', label: 'روش پرداخت', filterable: true },
        { key: 'status', label: 'وضعیت نوبت', filterable: true },
        { key: 'arrived_at', label: 'زمان آمدن', filterable: false },
        { key: 'done', label: 'کار انجام‌شده', filterable: true },
        { key: 'completed_at', label: 'زمان انجام', filterable: false },
        { key: 'automatic_sms', label: 'پیامک خودکار', filterable: false },
        { key: 'debt', label: 'بدهکاری', filterable: false },
      ]
    },

    appointmentFilterableColumns() {
      return this.appointmentFilterColumns.filter(column => column.filterable)
    },

    satisfactionQuestionSummaries() {
      const groups = new Map()
      for (const response of this.satisfactionResponses || []) {
        for (const answer of response.answers || []) {
          const score = Number(answer.score || 0)
          if (!(score > 0)) continue
          const key = String(answer.question_key || answer.question || '')
          if (!key) continue
          if (!groups.has(key)) {
            groups.set(key, {
              key,
              question: answer.question || key,
              scores: [],
              options: Array.isArray(answer.options) ? answer.options : [],
            })
          }
          const group = groups.get(key)
          group.scores.push(score)
          if (answer.question) group.question = answer.question
          if (Array.isArray(answer.options) && answer.options.length) group.options = answer.options
        }
      }

      return [...groups.values()].map(group => {
        const average = group.scores.reduce((sum, value) => sum + value, 0) / group.scores.length
        const rounded = Math.round(average)
        const matchedOption = (group.options || []).find(option => Number(option.score) === rounded)
        return {
          key: group.key,
          question: group.question,
          average: average.toFixed(1),
          count: group.scores.length,
          width: `${Math.max(0, Math.min(100, Math.round((average / 5) * 100)))}%`,
          optionLabel: matchedOption?.label || '',
        }
      })
    },

    filteredAppointmentResults() {
      return (this.appointmentResults || []).filter(item => {
        return this.appointmentFilterableColumns.every(column => {
          const selected = this.selectedAppointmentFilters[column.key] || []
          if (!selected.length) return true
          return this.appointmentFilterTexts(item, column.key).some(value => selected.includes(value))
        })
      })
    },

    dueCheckRows() {
      return this.filteredAppointmentResults.filter(item => this.appointmentCheckAlert(item))
    },

    profileStats() {
      const rows = this.appointmentResults || []
      const totalVisits = rows.length
      const paidAmount = rows.reduce((sum, item) => sum + this.numberValue(item.amount), 0)
      const referrals = rows.filter(item =>
        String(item.referrer_phone || '').trim() ||
        this.numberValue(item.referral_score) > 0
      ).length
      const commission = rows.reduce((sum, item) => sum + this.numberValue(item.referral_score), 0)
      const canceled = rows.filter(item => this.isCanceledStatus(item.status)).length
      const discountTotal = rows.reduce((sum, item) => sum + this.numberValue(item.discount), 0)
      const originalTotal = rows.reduce((sum, item) => {
        const original = this.numberValue(item.original_amount)
        return sum + (original || this.numberValue(item.amount) + this.numberValue(item.discount))
      }, 0)
      const avgDiscount = originalTotal > 0 ? (discountTotal / originalTotal) * 100 : 0

      const leadHours = rows
        .map(item => this.appointmentLeadHours(item))
        .filter(value => Number.isFinite(value) && value >= 0)
      const avgLeadHours = leadHours.length
        ? leadHours.reduce((sum, value) => sum + value, 0) / leadHours.length
        : null

      return {
        totalVisits,
        paidAmount,
        referrals,
        commission,
        canceled,
        cancelRate: totalVisits ? (canceled / totalVisits) * 100 : 0,
        avgLeadHours,
        avgDiscount
      }
    },

    profileReferralPeople() {
      return this.profileReferredPeople || []
    },

    profileReferralTotal() {
      return this.profileReferralPeople.reduce((sum, person) => sum + Number(person.amount || 0), 0)
    },

    /** میان‌برهای بالای پرونده؛ هر ابزار فقط با مجوز و ماژول خودش دیده می‌شود. */
    profileShortcuts() {
      const patient = this.activePatientProfile
      return [
        { key: 'wallet', label: 'کیف پول', title: 'کیف پول مشتری', show: this.can('patients.wallet.view'), run: () => this.openWalletModal(patient),
          paths: ['M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Z', 'M4 7a2 2 0 0 1 2-2h10v2', 'M16 13.5h.01'] },
        { key: 'photos', label: 'عکس‌ها', title: 'عکس‌ها و گالری پرونده', show: this.canUseGallery && this.canViewProfilePhotos, run: () => this.openMediaModal(patient),
          paths: ['M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z', 'M9 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z', 'm4 17 5-4 4 3 3-2 4 3'] },
        { key: 'beauty', label: 'زیبایار', title: 'باز کردن پروندهٔ زیبایار', show: this.canUseBeauty && this.can('patients.profile.beauty') && this.can('beauty.view'), run: () => this.$emit('open-beauty-record', patient),
          paths: ['M12 3c1.2 3.7 2.3 4.8 6 6-3.7 1.2-4.8 2.3-6 6-1.2-3.7-2.3-4.8-6-6 3.7-1.2 4.8-2.3 6-6Z', 'M18.5 15.5c.5 1.6 1 2.1 2.5 2.5-1.5.5-2 1-2.5 2.5-.5-1.5-1-2-2.5-2.5 1.5-.4 2-1 2.5-2.5Z'] },
        { key: 'followups', label: 'پیگیری‌ها', title: 'پیگیری‌های این مشتری', show: this.can('patients.profile.followups.view') && this.can('followups.view'), run: () => this.$emit('open-followups', patient),
          paths: ['M4 5h16v10H8l-4 4V5Z', 'M8 9h8M8 12h5'] },
        { key: 'forms', label: 'فرم‌ها', title: 'فرم‌ها و پاسخ‌ها', show: this.can('patients.profile.forms'), run: () => { this.formResponsesOpen = true },
          paths: ['M9 4h6v3H9z', 'M9 5H6v16h12V5h-3', 'm8.5 13 1.5 1.5 3-3M9 18h6'] },
        { key: 'prescription', label: 'نسخه', title: 'نسخهٔ الکترونیک', show: this.can('patients.profile.prescriptions.view') || this.can('patients.profile.prescriptions.edit'), run: () => this.openPrescriptionModal(patient),
          paths: ['M7 3h7l4 4v14H7z', 'M14 3v4h4', 'M10 12h6M10 16h6M10 8h2'] },
        { key: 'edit', label: 'ویرایش', title: 'ویرایش اطلاعات پرونده', show: this.can('patients.update'), run: () => this.openEditModal(patient),
          paths: ['M4 20h4l11-11a2.8 2.8 0 0 0-4-4L4 16v4Z', 'm13.5 6.5 4 4'] },
      ].filter((item) => item.show)
    },

    /** همیشه حداکثر دو ردیف. */
    profileShortcutColumns() {
      const count = this.profileShortcuts.length
      return count <= 3 ? count : Math.ceil(count / 2)
    },

    profileStatCards() {
      const stats = this.profileStats

      return [
        {
          key: 'visits',
          title: 'تعداد دفعات مراجعه',
          value: `${stats.totalVisits} مرتبه`,
          accent: '#2563eb',
          percent: this.statPercent(stats.totalVisits, Math.max(stats.totalVisits, 1))
        },
        {
          key: 'paid',
          title: 'مبلغ پرداختی تا امروز',
          value: this.formatMoneyValue(stats.paidAmount),
          accent: '#10b981',
          percent: this.statPercent(stats.paidAmount, Math.max(stats.paidAmount + this.totalDebtAmount(), 1))
        },
        {
          key: 'referrals',
          title: 'تعداد معرفی‌ها',
          // همان افرادی که با «جزئیات» باز می‌شوند شمرده می‌شوند.
          value: `${(this.profileReferralPeople.length || stats.referrals).toLocaleString('fa-IR')} نفر`,
          accent: '#8b5cf6',
          percent: this.statPercent(stats.referrals, Math.max(stats.totalVisits, 1))
        },
        {
          key: 'commission',
          title: 'پورسانت گرفته',
          value: this.formatMoneyValue(stats.commission),
          accent: '#f59e0b',
          percent: this.statPercent(stats.commission, Math.max(stats.paidAmount, 1))
        },
        {
          key: 'canceled',
          title: 'دفعات کنسلی',
          value: `${stats.canceled} بار`,
          accent: '#ef4444',
          percent: this.statPercent(stats.canceled, Math.max(stats.totalVisits, 1))
        },
        {
          key: 'lead',
          title: 'نرخ دیرکرد / فاصله نوبت',
          value: this.formatLeadTime(stats.avgLeadHours),
          accent: '#06b6d4',
          percent: this.statPercent(stats.avgLeadHours || 0, 72)
        },
        {
          key: 'discount',
          title: 'میانگین تخفیف',
          value: this.formatPercent(stats.avgDiscount),
          accent: '#ec4899',
          percent: this.statPercent(stats.avgDiscount, 100)
        }
      ]
    },

    filteredMediaItems() {
      const query = this.normalizeMediaSearch(this.mediaSearchQuery)
      if (!query) return this.mediaItems

      return this.mediaItems.filter(item => {
        const services = this.formatMediaServices(item.services || [])
        const searchable = [
          item.original_name,
          item.file_name,
          item.folder_path,
          item.description,
          item.media_type,
          item.comparison_stage,
          item.photo_angle_label,
          services,
          item.uploaded_by_name,
          this.formatMediaDate(item.created_at)
        ].join(' ')

        const normalized = this.normalizeMediaSearch(searchable)
        return query.split(' ').every(term => normalized.includes(term))
      })
    }
  },

  mounted(){
    this.resetNonFilterableAppointmentFilters()
    this.fetchNextFileNumber()
    this.fetchActiveProfileFields() // لود فیلدهای فعال در بدو ورود به صفحه
    this.fetchChannels()
  },

  beforeUnmount() {
    if (this.fileNumberCheckTimer) clearTimeout(this.fileNumberCheckTimer)
    this.clearBeforeAfterImageCache()
  },

  watch: {
    'form.phone'(value) { this.normalizeObjectDigits(this.form, 'phone', value) },
    'form.file_number'(value) {
      this.normalizeObjectDigits(this.form, 'file_number', value)
      this.scheduleFileNumberCheck()
    },
    'form.second_phone'(value) { this.normalizeObjectDigits(this.form, 'second_phone', value) },
    'form.national_id'(value) { this.normalizeObjectDigits(this.form, 'national_id', value) },
    'form.foreign_national_code'(value) { this.normalizeObjectDigits(this.form, 'foreign_national_code', value) },
    'search.q'(value) { this.normalizeObjectDigits(this.search, 'q', value) },
    'search.phone'(value) { this.normalizeObjectDigits(this.search, 'phone', value) },
    'search.file_number'(value) { this.normalizeObjectDigits(this.search, 'file_number', value) },
    'search.national_id'(value) { this.normalizeObjectDigits(this.search, 'national_id', value) },
    'editPatient.phone'(value) { this.normalizeObjectDigits(this.editPatient, 'phone', value) },
    'editPatient.file_number'(value) { this.normalizeObjectDigits(this.editPatient, 'file_number', value) },
    'editPatient.second_phone'(value) { this.normalizeObjectDigits(this.editPatient, 'second_phone', value) },
    'editPatient.national_id'(value) { this.normalizeObjectDigits(this.editPatient, 'national_id', value) },
    'editPatient.foreign_national_code'(value) { this.normalizeObjectDigits(this.editPatient, 'foreign_national_code', value) },
    openPatientRequest: {
      immediate: true,
      deep: true,
      handler(request) {
        if (request?.create) {
          this.profileViewOpen = false
          this.openingRequestedProfile = false
          if ('phone' in request) this.form.phone = String(request.phone || '').trim()
          if ('first_name' in request) this.form.first_name = String(request.first_name || '').trim()
          if ('last_name' in request) this.form.last_name = String(request.last_name || '').trim()
          if (request.gender) this.form.gender = String(request.gender).trim()
          if ('source' in request) this.applySourceToForm(request.source)
          this.$nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }))
        } else if (request) this.openRequestedPatientProfile(request)
      }
    },
    beforeAfterCompareIndex() {
      this.warmBeforeAfterCompareCache()
    },
    beforeAfterPairs() {
      this.warmBeforeAfterCompareCache()
    },
    showBeforeAfterCompare(open) {
      if (open) this.warmBeforeAfterCompareCache()
      else this.clearBeforeAfterImageCache()
    },
  },

  methods: {
    can(permission) {
      return this.permissions.includes(permission)
    },

    normalizeObjectDigits(target, field, value) {
      const normalized = this.toEnglishDigits(value)
      if (normalized === String(value ?? '')) return
      target[field] = normalized
    },

    openInventoryForTags() {
      localStorage.setItem('inventory-open-service-tags', '1')
      this.showMediaModal = false
      this.$emit('open-page', 'Anbar')
    },

    displayPatientPhone(value) {
      const text = String(value || "").trim();
      if (!text) return "";
      if (this.canViewPatientPhone || text.includes("•") || text.includes("*")) return text;
      const digits = text.replace(/\D/g, "");
      if (digits.length <= 4) return "••••";
      return `${digits.slice(0, 3)}••••${digits.slice(-2)}`;
    },

    featureEnabled(feature) {
      if (!feature || !Array.isArray(this.enabledFeatures)) return true
      const aliases = {
        chat: 'patients',
        staffEval: 'resources',
        tasks: 'followups',
        campaign: 'automation',
        aiReport: 'beauty'
      }
      return this.enabledFeatures.map(item => aliases[item] || item).includes(feature)
    },

    selectCity(city) {
      this.form.city = city.name
    },

    selectEditCity(city) {
      this.editPatient.city = city.name
    },

    // متد گرفتن وضعیت چک‌باکس‌ها از API لاراول
    async fetchActiveProfileFields() {
      try {
        const res = await fetch('/api/settings')
        if (res.ok) {
          const data = await res.json()
          if (data.profile_fields) {
            this.activeProfileFields = data.profile_fields
          }
          this.patientRequiredFields = data.patient_required_fields || {}
          if (Array.isArray(data.education_options) && data.education_options.length) {
            this.educationOptions = data.education_options
          }
          this.patientFileNumberLocked = data.appointment_file_number_locked !== false
        }
      } catch (e) {
        console.error('خطا در دریافت وضعیت فیلدهای پرونده:', e)
      }
    },

    resetForm(){
      const tehran = this.cityOptions.find(city => city.name === 'تهران' && city.province === 'تهران') || null
      this.form = {
        first_name: '',
        last_name: '',
        phone: '',
        file_number: '',
        gender: '',
        birth_date: '',
        area: '',
        city: 'تهران',
        financial_status: '',
        customer_level: '',
        patient_history: '',
        medical_history: '',
        national_id: '',
        foreign_national_code: '',
        father_name: '',
        marital_status: '',
        marriage_date: '',
        education: '',
        weight: '',
        second_phone: '',
        address: '',
        source: ''
      }
      this.selectedCity = tehran
      this.selectedSource = null
    },

    channelOptionLabel(option) {
      if (!option) return ''
      const name = String(option.name || '').trim()
      return option.icon ? `${option.icon} ${name}` : name
    },

    resolveChannelOption(value) {
      const name = String(value || '').trim()
      if (!name) return null
      return (this.channelOptions || []).find(item => String(item.name || '').trim() === name)
        || { name, icon: null }
    },

    applySourceToForm(value) {
      const option = this.resolveChannelOption(value)
      this.selectedSource = option
      this.form.source = option?.name || ''
    },

    selectSource(option) {
      this.form.source = option?.name || ''
    },

    clearSource() {
      this.selectedSource = null
      this.form.source = ''
    },

    selectEditSource(option) {
      this.editPatient.source = option?.name || ''
    },

    clearEditSource() {
      this.selectedEditSource = null
      this.editPatient.source = ''
    },

    async fetchChannels() {
      this.channelsLoading = true
      this.channelsLoadError = ''
      try {
        const res = await fetch('/api/channels', { headers: { Accept: 'application/json' } })
        const data = await res.json().catch(() => [])
        if (!res.ok) throw new Error(data.message || 'دریافت منابع انجام نشد')
        this.channelOptions = Array.isArray(data) ? data.filter(item => String(item?.name || '').trim()) : []
        if (this.form.source) this.applySourceToForm(this.form.source)
        if (this.editPatient?.source) {
          this.selectedEditSource = this.resolveChannelOption(this.editPatient.source)
        }
      } catch (error) {
        this.channelOptions = []
        this.channelsLoadError = error.message || 'دریافت منابع انجام نشد'
      } finally {
        this.channelsLoading = false
      }
    },

    openWalletModal(patient) {
      this.activeWalletPatient = patient;
      this.walletBalance = patient.wallet_balance || 0; 
      this.walletAmount = null; 
      this.walletRewardExpiresAt = null;
      this.walletRewardTotal = 0;
      this.walletReferralRewards = [];
      this.showWalletModal = true;
      this.loadWalletTransactions();
    },

    openPrescriptionModal(patient) {
      if (!patient?.id) return
      this.activePrescriptionPatient = patient
      this.showPrescriptionModal = true
    },

    closePrescriptionModal() {
      this.showPrescriptionModal = false
      this.activePrescriptionPatient = null
    },

    walletSourceLabel(source) {
      return { referral_reward: 'پاداش معرفی', appointment_payment: 'پرداخت نوبت', booking_deposit: 'بیعانه خدمات', reversal: 'تراکنش برگشتی', manual: 'ثبت دستی' }[source] || 'کیف پول'
    },

    async loadWalletTransactions() {
      if (!this.activeWalletPatient?.id) return
      this.walletTransactionsLoading = true
      try {
        const res = await fetch(`/api/patients/${this.activeWalletPatient.id}/wallet/transactions`)
        const data = await res.json()
        if (!res.ok) throw new Error(data.message || 'دریافت تراکنش‌ها انجام نشد')
        this.walletTransactions = data.transactions || []
        this.walletBalance = Number(data.wallet_balance || 0)
        this.walletRewardExpiresAt = data.reward_expires_at || null
        this.walletRewardTotal = Number(data.reward_total || 0)
        this.walletReferralRewards = data.referral_rewards || []
        if (this.activePatientProfile?.id === this.activeWalletPatient?.id) {
          this.profileReferredPeople = data.referred_people || []
          this.activePatientProfile = { ...this.activePatientProfile, wallet_balance: this.walletBalance }
        }
      } catch (error) {
        console.error(error)
      } finally {
        this.walletTransactionsLoading = false
      }
    },

    async deleteReferralReward(transaction) {
      const result = await Swal.fire({ icon: 'warning', title: 'حذف پاداش معرف؟', text: 'یک سند برگشتی ثبت و مبلغ از موجودی کیف پول کسر می‌شود.', showCancelButton: true, confirmButtonText: 'حذف پاداش', cancelButtonText: 'انصراف', confirmButtonColor: '#dc2626' })
      if (!result.isConfirmed) return
      try {
        const res = await fetch(`/api/patients/${this.activeWalletPatient.id}/wallet/referral-rewards/${transaction.id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' } })
        const data = await res.json()
        if (!res.ok) throw new Error(data.message || 'حذف پاداش انجام نشد')
        await this.loadWalletTransactions()
        await Swal.fire({ icon: 'success', title: 'پاداش برگشت داده شد', timer: 1400, showConfirmButton: false })
      } catch (error) { await Swal.fire({ icon: 'error', title: 'حذف انجام نشد', text: error.message }) }
    },

    canDeleteReferralReward(transaction) {
      if (transaction.source_type !== 'referral_reward' || transaction.reversed_at) return false
      return !transaction.expires_at || new Date(transaction.expires_at).getTime() > Date.now()
    },

    async reverseWalletDeposit(transaction) {
      const remaining = Number(transaction.remaining_amount || 0)
      const result = await Swal.fire({ icon: 'warning', title: 'برگشت مانده واریزی؟', text: `${this.formatMoneyValue(remaining)} از موجودی کیف پول کسر و سند برگشتی ثبت می‌شود.`, showCancelButton: true, confirmButtonText: 'ثبت برگشت', cancelButtonText: 'انصراف', confirmButtonColor: '#dc2626' })
      if (!result.isConfirmed) return
      try {
        const res = await fetch(`/api/patients/${this.activeWalletPatient.id}/wallet/transactions/${transaction.id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' } })
        const data = await res.json()
        if (!res.ok) throw new Error(data.message || 'برگشت واریزی انجام نشد')
        await this.loadWalletTransactions()
        await Swal.fire({ icon: 'success', title: 'مانده واریزی برگشت داده شد', timer: 1400, showConfirmButton: false })
      } catch (error) { await Swal.fire({ icon: 'error', title: 'برگشت انجام نشد', text: error.message }) }
    },

    moduleOn,
    visibleCustomerLevel,

    customerLevelLabel(value) {
      const automaticLabels = { blue: 'مشتری آبی', silver: 'مشتری نقره‌ای', gold: 'مشتری طلایی (CIP)' }
      if (automaticLabels[value]) return automaticLabels[value]
      const option = this.customerLevelOptions.find(item => item.value === value)
      return option ? option.label : 'بدون سطح'
    },

    customerLevelClass(value) {
      return value ? `level-${value}` : 'level-empty'
    },

    openCustomerLevelModal(patient) {
      this.activeCustomerLevelPatient = patient || {}
      this.selectedCustomerLevel = patient?.customer_level || 'silver'
      this.showCustomerLevelModal = true
    },

    closeCustomerLevelModal() {
      if (this.customerLevelSaving) return
      this.showCustomerLevelModal = false
      this.activeCustomerLevelPatient = {}
      this.selectedCustomerLevel = ''
    },

    async toggleProblematicCustomer() {
      const patient = this.activePatientProfile
      if (!patient?.id || this.customerLevelSaving) return

      const isProblematic = patient.customer_level === 'problematic'
      const confirmation = await Swal.fire({
        icon: isProblematic ? 'question' : 'warning',
        title: isProblematic ? 'برداشتن برچسب مشتری دردسرساز؟' : 'مشتری دردسرساز است؟',
        text: isProblematic
          ? 'این برچسب از پرونده برداشته می‌شود و بعداً می‌توانید دوباره آن را فعال کنید.'
          : 'پس از تأیید، این مراجعه‌کننده در پرونده و جستجو به‌عنوان مشتری دردسرساز مشخص می‌شود.',
        showCancelButton: true,
        confirmButtonText: isProblematic ? 'بله، برداشته شود' : 'بله، ثبت شود',
        cancelButtonText: 'انصراف',
        confirmButtonColor: isProblematic ? '#2563eb' : '#dc2626',
        reverseButtons: true
      })
      if (!confirmation.isConfirmed) return

      this.customerLevelSaving = true
      try {
        const nextLevel = isProblematic ? null : 'problematic'
        const res = await fetch(`/api/patients/${patient.id}/customer-level`, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ customer_level: nextLevel })
        })
        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.message || 'تغییر وضعیت مشتری ذخیره نشد')

        const updated = data.patient || { ...patient, customer_level: nextLevel }
        this.activePatientProfile = { ...this.activePatientProfile, ...updated }
        const resultPatient = this.searchResults.find(item => item.id === updated.id)
        if (resultPatient) Object.assign(resultPatient, updated)

        Swal.fire({
          icon: 'success',
          title: isProblematic ? 'برچسب برداشته شد' : 'مشتری دردسرساز ثبت شد',
          timer: 1500,
          showConfirmButton: false
        })
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'تغییر وضعیت مشتری انجام نشد' })
      } finally {
        this.customerLevelSaving = false
      }
    },

    async saveCustomerLevel() {
      if (!this.activeCustomerLevelPatient?.id) return

      this.customerLevelSaving = true
      try {
        const res = await fetch(`/api/patients/${this.activeCustomerLevelPatient.id}/customer-level`, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ customer_level: this.selectedCustomerLevel })
        })

        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.message || 'نوع مشتری ذخیره نشد')

        const updated = data.patient || { ...this.activeCustomerLevelPatient, customer_level: this.selectedCustomerLevel }
        const resultPatient = this.searchResults.find(item => item.id === updated.id)
        if (resultPatient) Object.assign(resultPatient, updated)
        if (this.activePatientProfile?.id === updated.id) {
          this.activePatientProfile = { ...this.activePatientProfile, ...updated }
        }

        Swal.fire({ icon: 'success', title: 'ذخیره شد', text: 'نوع مشتری با موفقیت بروزرسانی شد.', timer: 1600, showConfirmButton: false })
        this.showCustomerLevelModal = false
        this.activeCustomerLevelPatient = {}
        this.selectedCustomerLevel = ''
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'ذخیره نوع مشتری انجام نشد' })
      } finally {
        this.customerLevelSaving = false
      }
    },

    openPatientProfile(patient) {
      if (!this.can('patients.open')) return
      this.activePatientProfile = patient
      this.profileViewOpen = true
      this.formResponsesOpen = false
      this.profileReferralOpen = false
      this.satisfactionExpanded = false
      this.profileAutomaticSmsExpanded = false
      this.profileAutomaticSmsFilter = 'all'
      this.resetNonFilterableAppointmentFilters()
      this.$nextTick(() => {
        window.scrollTo({ top: 0, behavior: 'smooth' })
      })
      this.fetchPatientAppointmentsFor(patient)
      this.fetchPatientSatisfaction(patient)
      this.walletReferralRewards = []
      this.walletTransactions = []
      this.profileReferredPeople = []
      this.activeWalletPatient = patient
      this.loadWalletTransactions()
    },

    async openRequestedPatientProfile(request) {
      const fileNumber = String(request?.file_number || request?.fileNumber || '').trim()
      const phone = String(request?.phone || '').trim()
      // شناسهٔ پرونده دقیق‌ترین نشانی است؛ شماره پرونده و تلفن فقط وقتی نباشد به کار می‌روند.
      const patientId = Number(request?.id) || 0

      if (!patientId && !fileNumber && !phone) { this.openingRequestedProfile = false; return }

      this.openingRequestedProfile = true

      this.search.file_number = fileNumber
      this.search.phone = phone
      this.searchSearched = false
      this.searchResults = []

      try {
        const params = new URLSearchParams()
        if (patientId) params.append('id', patientId)
        else {
          if (fileNumber) params.append('file_number', fileNumber)
          if (phone) params.append('phone', phone)
        }

        const res = await fetch(`/api/patients/search?${params.toString()}`)
        const data = await res.json()
        const rows = Array.isArray(data) ? data : []

        this.searchResults = rows.map(this.sanitizePatientSearchRow)
        this.searchSearched = true

        if (rows.length) {
          this.openPatientProfile(rows[0])
          if (request?.section === 'satisfaction') {
            this.satisfactionExpanded = true
            setTimeout(() => this.$el?.querySelector?.('.profile-satisfaction-card')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 900)
          }
          if (request?.open_media) {
            await this.$nextTick()
            await this.openMediaModal(rows[0])
            // از زیبایار: همان پوشهٔ تاریخ عکس‌ها باز می‌شود.
            if (this.showMediaModal && request?.folder_id) await this.loadPatientMedia(request.folder_id, false)
            if (this.showMediaModal && request?.media_id) {
              const mediaResponse = await fetch(`/api/patients/${rows[0].id}/media?all=1`)
              if (mediaResponse.ok) {
                const mediaData = await mediaResponse.json()
                const selectedPhoto = (mediaData.media || []).find(item => Number(item.id) === Number(request.media_id))
                if (selectedPhoto) this.openMediaViewer(selectedPhoto)
                else Swal.fire({ icon: 'warning', title: 'عکس پیدا نشد', text: 'ممکن است عکس حذف یا جابه‌جا شده باشد.' })
              }
            }
          }
        } else {
          Swal.fire({
            icon: 'warning',
            title: 'پرونده پیدا نشد',
            text: 'برای این نوبت پرونده‌ای با شماره پرونده یا موبایل ثبت نشده است.',
            timer: 2600,
            showConfirmButton: false
          })
        }
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: 'باز کردن پرونده انجام نشد', timer: 2600, showConfirmButton: false })
      } finally {
        this.openingRequestedProfile = false
      }
    },

    closePatientProfile() {
      this.profileViewOpen = false
      this.activePatientProfile = null
      this.satisfactionResponses = []
      this.satisfactionError = ''
      this.satisfactionExpanded = false
      this.$nextTick(() => {
        window.scrollTo({ top: 0, behavior: 'smooth' })
      })
    },

    patientFullName(patient) {
      return `${patient?.first_name || ''} ${patient?.last_name || ''}`.trim() || 'مراجعه کننده'
    },

    patientAge(birthDate) {
      const normalized = this.toEnglishDigits(String(birthDate ?? '').trim()).replace(/-/g, '/')
      const parts = normalized.match(/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/)
      if (!parts) return '-'

      const [, rawYear, rawMonth, rawDay] = parts
      const year = Number(rawYear)
      const month = Number(rawMonth)
      const day = Number(rawDay)
      if (month < 1 || month > 12 || day < 1 || day > 31) return '-'

      let parsed
      try {
        const padded = `${String(year).padStart(4, '0')}/${String(month).padStart(2, '0')}/${String(day).padStart(2, '0')}`
        if (year >= 1700) {
          parsed = moment(padded, 'YYYY/MM/DD', true)
          if (!parsed?.isValid?.()
            || parsed.year() !== year
            || parsed.month() + 1 !== month
            || parsed.date() !== day) return '-'
        } else {
          parsed = moment(padded, 'jYYYY/jMM/jDD', true)
          if (!parsed?.isValid?.()
            || parsed.jYear() !== year
            || parsed.jMonth() + 1 !== month
            || parsed.jDate() !== day) return '-'
        }
      } catch (error) {
        return '-'
      }

      const age = moment().diff(parsed, 'years')
      if (age < 0) return '-'
      return age === 0 ? 'کمتر از یک سال' : `${age} سال`
    },

    toEnglishDigits(value = '') {
      const fa = '۰۱۲۳۴۵۶۷۸۹'
      const ar = '٠١٢٣٤٥٦٧٨٩'
      return String(value).replace(/[۰-۹٠-٩]/g, digit => {
        const faIndex = fa.indexOf(digit)
        if (faIndex >= 0) return String(faIndex)
        const arIndex = ar.indexOf(digit)
        return arIndex >= 0 ? String(arIndex) : digit
      })
    },

    formatAppointmentDate(item) {
      if (item?.created_at) return this.formatCellValue('created_at', item.created_at)
      const month = item?.month || ''
      const day = item?.day_num || ''
      return month || day ? `${month}${day ? ` / روز ${day}` : ''}` : '-'
    },

    formatAppointmentTrackingTime(value) {
      if (!value) return '-'

      const parsed = moment(value)
      return parsed.isValid() ? parsed.format('HH:mm') : String(value).slice(11, 16) || '-'
    },

    // تاریخ نوبت از «month» (مثل 1405-08) و «day_num» ساخته می‌شود.
    appointmentDateKey(item) {
      const month = String(item?.month || '').trim()
      const day = Number(item?.day_num || 0)
      if (!/^\d{4}-\d{1,2}$/.test(month) || !day) return ''
      const [year, monthNumber] = month.split('-')
      return `${year}/${String(monthNumber).padStart(2, '0')}/${String(day).padStart(2, '0')}`
    },

    appointmentDateLabel(item) {
      const key = this.appointmentDateKey(item)
      return key ? this.toPersianDigits(key) : '-'
    },

    toPersianDigits(value) {
      return String(value ?? '').replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit])
    },

    appointmentRegistrationTooltip(item) {
      const recordedBy = String(item?.registered_by || '').trim() || 'نامشخص'
      const recordedAt = moment(item?.registered_at || item?.created_at)
      const dateTime = recordedAt.isValid()
        ? recordedAt.format('jYYYY/jMM/jDD ساعت HH:mm')
        : 'زمان ثبت نامشخص'

      return `ثبت‌شده توسط: ${recordedBy}\nتاریخ و ساعت ثبت: ${dateTime}`
    },

    appointmentDoctors(item) {
      let services = item?.services || []
      if (typeof services === 'string') {
        try { services = JSON.parse(services) } catch { services = [] }
      }

      const names = Array.isArray(services)
        ? services.map(service => service.doctor).filter(Boolean)
        : []

      return [...new Set(names)].join('، ') || '-'
    },

    appointmentConsultants(item) {
      let services = item?.services || []
      if (typeof services === 'string') {
        try { services = JSON.parse(services) } catch { services = [] }
      }

      const names = Array.isArray(services)
        ? services.map(service => service.consultant).filter(Boolean)
        : []

      return [...new Set(names)].join('، ') || '-'
    },

    numberValue(value) {
      if (value === null || value === undefined || value === '') return 0
      const clean = String(value).replace(/,/g, '').replace(/[^\d.-]/g, '')
      return Number(clean) || 0
    },

    statPercent(value, max) {
      if (!max || max <= 0) return 0
      return Math.max(0, Math.min(100, (Number(value || 0) / max) * 100))
    },

    totalDebtAmount() {
      return (this.appointmentResults || []).reduce((sum, item) => {
        return sum + this.numberValue(item.debt)
      }, 0)
    },

    isCanceledStatus(status) {
      const normalized = String(status || '').trim()
      return normalized.includes('کنسل') || normalized.includes('لغو') || normalized.includes('canceled') || normalized.includes('cancel')
    },

    formatPercent(value) {
      return `${Number(value || 0).toLocaleString('fa-IR', { maximumFractionDigits: 1 })}%`
    },

    appointmentLeadHours(item) {
      if (!item?.created_at || !item?.month || !item?.day_num) return null

      try {
        const month = String(item.month).replace(/-/g, '/')
        const [jy, jm] = month.split('/').map(part => Number(part))
        const jd = Number(item.day_num)
        if (!jy || !jm || !jd) return null

        const time = String(item.time || '00:00')
        const [hour = 0, minute = 0] = time.split(':').map(part => Number(part) || 0)
        const appointment = moment(`${jy}/${jm}/${jd} ${hour}:${minute}`, 'jYYYY/jM/jD H:m')
        const created = moment(item.created_at)

        if (!appointment.isValid() || !created.isValid()) return null
        return appointment.diff(created, 'hours', true)
      } catch (error) {
        return null
      }
    },

    formatLeadTime(hours) {
      if (hours === null || hours === undefined || !Number.isFinite(hours)) return 'نامشخص'
      if (hours < 24) return `${Math.max(0, Math.round(hours)).toLocaleString('fa-IR')} ساعت`

      const days = hours / 24
      return `${days.toLocaleString('fa-IR', { maximumFractionDigits: 1 })} روز`
    },

    formatDoneWork(item) {
      const value = item?.done
      if (!value) return '-'

      if (Array.isArray(value)) {
        return value.filter(Boolean).join('، ') || '-'
      }

      if (typeof value === 'string') {
        const trimmed = value.trim()
        if (!trimmed) return '-'

        try {
          const parsed = JSON.parse(trimmed)
          if (Array.isArray(parsed)) return parsed.filter(Boolean).join('، ') || '-'
        } catch (error) {
          // plain text value
        }

        return trimmed
          .split(/[,،|]+/)
          .map(item => item.trim())
          .filter(Boolean)
          .join('، ') || '-'
      }

      return String(value)
    },

    formatDebtValue(value) {
      const amount = Number(value || 0)
      return amount > 0 ? this.formatMoneyValue(amount) : '-'
    },

    satisfactionAverage() {
      const scores = (this.satisfactionResponses || [])
        .flatMap(response => response.answers || [])
        .map(answer => Number(answer.score || 0))
        .filter(score => score > 0)

      if (!scores.length) return '—'
      return this.toPersianDigits((scores.reduce((sum, score) => sum + score, 0) / scores.length).toFixed(1))
    },

    async fetchPatientSatisfaction(patient = {}) {
      this.satisfactionResponses = []
      this.satisfactionError = ''
      if (!patient?.id || !this.can('patients.profile.satisfaction')) return

      this.satisfactionLoading = true
      try {
        const response = await fetch(`/api/patients/${patient.id}/satisfaction`, {
          headers: { Accept: 'application/json' }
        })
        const data = await response.json().catch(() => ({}))
        if (!response.ok) throw new Error(data?.message || 'دریافت نظرات انجام نشد')
        this.satisfactionResponses = Array.isArray(data) ? data : (Array.isArray(data?.data) ? data.data : [])
      } catch (error) {
        console.error(error)
        this.satisfactionError = error.message || 'دریافت نظرات انجام نشد'
      } finally {
        this.satisfactionLoading = false
      }
    },

    async openMediaModal(patient) {
      if (!this.canUseGallery || !this.canViewProfilePhotos) return
      document.activeElement?.blur?.()
      this.removeDetachedDatePickers()
      this.activeMediaPatient = patient
      this.currentMediaFolderId = null
      this.mediaBreadcrumbs = []
      this.mediaFolders = []
      this.mediaItems = []
      this.mediaShowAll = false
      this.newFolderName = ''
      this.specificMediaDate = ''
      this.showSpecificMediaDatePicker = false
      this.selectedMediaFiles = []
      this.selectedMediaFolderServices = []
      this.showAngleCommonSettings = false
      this.resetMediaUpload()
      this.showMediaModal = true
      await this.loadPatientMedia()
    },

    closeMediaModal() {
      this.closeFolderContextMenu()
      this.closeMediaViewer()
      this.showMediaModal = false
      this.activeMediaPatient = {}
      this.closeMediaEdit()
    },

    openMediaViewer(item) {
      if (!item?.url || item.media_type !== 'image') return
      this.mediaViewerItem = item
    },

    closeMediaViewer() {
      this.mediaViewerItem = null
    },

    removeDetachedDatePickers() {
      document
        .querySelectorAll('body > .vpd-wrapper, body > .vpd-container, body > .vpd-main')
        .forEach(element => element.remove())
    },

    patientInitials(patient = {}) {
      const first = String(patient.first_name || '').trim().charAt(0)
      const last = String(patient.last_name || '').trim().charAt(0)
      return `${first}${last}` || 'پ'
    },

    async createProfileThumbnail(file) {
      const imageUrl = URL.createObjectURL(file)

      try {
        const image = await new Promise((resolve, reject) => {
          const element = new Image()
          element.onload = () => resolve(element)
          element.onerror = () => reject(new Error('خواندن تصویر انتخاب‌شده ممکن نیست'))
          element.src = imageUrl
        })
        const size = Math.min(image.naturalWidth, image.naturalHeight)
        const canvas = document.createElement('canvas')
        canvas.width = 50
        canvas.height = 50
        canvas.getContext('2d').drawImage(
          image,
          (image.naturalWidth - size) / 2,
          (image.naturalHeight - size) / 2,
          size,
          size,
          0,
          0,
          50,
          50
        )
        let blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.48))
        if (blob?.type !== 'image/webp') blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.48))
        if (!blob) throw new Error('ساخت تصویر کوچک ممکن نیست')
        const extension = blob.type === 'image/webp' ? 'webp' : blob.type === 'image/jpeg' ? 'jpg' : 'png'
        return new File([blob], `thumbnail.${extension}`, { type: blob.type })
      } finally {
        URL.revokeObjectURL(imageUrl)
      }
    },
    async uploadPatientProfilePhoto(event) {
      const file = (event.target.files || [])[0]
      event.target.value = ''
      if (!file || !this.activeMediaPatient.id) return

      if (!file.type.startsWith('image/')) {
        Swal.fire({ icon: 'warning', title: 'فایل نامعتبر', text: 'لطفاً یک فایل تصویری انتخاب کنید.' })
        return
      }

      const sourceUrl = URL.createObjectURL(file)
      try {
        const image = await new Promise((resolve, reject) => {
          const element = new Image()
          element.onload = () => resolve(element)
          element.onerror = () => reject(new Error('خواندن تصویر انتخاب‌شده ممکن نیست'))
          element.src = sourceUrl
        })
        this.profileCrop = {
          open: true,
          patientId: this.activeMediaPatient.id,
          sourceUrl,
          image,
          zoom: 1,
          x: 0,
          y: 0,
          dragging: false,
          pointerX: 0,
          pointerY: 0
        }
      } catch (error) {
        URL.revokeObjectURL(sourceUrl)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message })
      }
    },

    cancelProfileCrop() {
      if (this.profilePhotoUploading) return
      if (this.profileCrop.sourceUrl) URL.revokeObjectURL(this.profileCrop.sourceUrl)
      this.profileCrop = {
        open: false,
        patientId: null,
        sourceUrl: '',
        image: null,
        zoom: 1,
        x: 0,
        y: 0,
        dragging: false,
        pointerX: 0,
        pointerY: 0
      }
    },

    startProfileCropDrag(event) {
      if (!this.profileCrop.image) return
      event.currentTarget.setPointerCapture?.(event.pointerId)
      this.profileCrop.dragging = true
      this.profileCrop.pointerX = event.clientX
      this.profileCrop.pointerY = event.clientY
    },

    moveProfileCrop(event) {
      if (!this.profileCrop.dragging) return
      this.profileCrop.x += event.clientX - this.profileCrop.pointerX
      this.profileCrop.y += event.clientY - this.profileCrop.pointerY
      this.profileCrop.pointerX = event.clientX
      this.profileCrop.pointerY = event.clientY
      this.clampProfileCropPosition()
    },

    endProfileCropDrag() {
      this.profileCrop.dragging = false
    },

    clampProfileCropPosition() {
      const image = this.profileCrop.image
      if (!image) return
      const frame = document.querySelector('.profile-crop-stage')?.clientWidth || 320
      const baseScale = Math.max(frame / image.naturalWidth, frame / image.naturalHeight)
      const scale = baseScale * Number(this.profileCrop.zoom || 1)
      const maxX = Math.max(0, (image.naturalWidth * scale - frame) / 2)
      const maxY = Math.max(0, (image.naturalHeight * scale - frame) / 2)
      this.profileCrop.x = Math.max(-maxX, Math.min(maxX, this.profileCrop.x))
      this.profileCrop.y = Math.max(-maxY, Math.min(maxY, this.profileCrop.y))
    },

    async createCroppedProfileFile(size, quality, filename) {
      const image = this.profileCrop.image
      if (!image) throw new Error('تصویری برای برش انتخاب نشده است')

      const frame = document.querySelector('.profile-crop-stage')?.clientWidth || 320
      const baseScale = Math.max(frame / image.naturalWidth, frame / image.naturalHeight)
      const previewScale = baseScale * Number(this.profileCrop.zoom || 1)
      const outputScale = size / frame

      const canvas = document.createElement('canvas')
      canvas.width = size
      canvas.height = size
      const context = canvas.getContext('2d')
      context.imageSmoothingEnabled = true
      context.imageSmoothingQuality = 'high'
      context.setTransform(
        previewScale * outputScale,
        0,
        0,
        previewScale * outputScale,
        size / 2 + this.profileCrop.x * outputScale,
        size / 2 + this.profileCrop.y * outputScale
      )
      context.drawImage(image, -image.naturalWidth / 2, -image.naturalHeight / 2)
      let blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', quality))
      // Safari may silently return PNG when WebP encoding is unavailable.
      if (blob?.type !== 'image/webp') blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality))
      if (!blob) throw new Error('ساخت تصویر برش‌خورده ممکن نیست')
      const extension = blob.type === 'image/webp' ? 'webp' : blob.type === 'image/jpeg' ? 'jpg' : 'png'
      return new File([blob], filename.replace(/\.[^.]+$/, `.${extension}`), { type: blob.type })
    },

    async confirmProfileCrop() {
      const patientId = this.profileCrop.patientId || this.activeMediaPatient.id
      if (!patientId || this.profilePhotoUploading) return
      this.profilePhotoUploading = true

      try {
        const formData = new FormData()
        formData.append('photo', await this.createCroppedProfileFile(800, 0.86, 'profile.webp'))
        formData.append('thumbnail', await this.createCroppedProfileFile(50, 0.48, 'thumbnail.webp'))

        const res = await fetch(`/api/patients/${patientId}/profile-photo`, {
          method: 'POST',
          body: formData
        })
        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.message || 'عکس پروفایل ذخیره نشد')

        const updatedPatient = data.patient || {}
        const photoUpdates = {
          ...updatedPatient,
          profile_photo_url: data.profile_photo_url || updatedPatient.profile_photo_url,
          profile_thumbnail_url: data.profile_thumbnail_url || updatedPatient.profile_thumbnail_url
        }
        if (this.activeMediaPatient.id === patientId) {
          this.activeMediaPatient = { ...this.activeMediaPatient, ...photoUpdates }
        }
        const result = this.searchResults.find(item => item.id === patientId)
        if (result) Object.assign(result, photoUpdates)
        if (this.activePatientProfile?.id === patientId) {
          this.activePatientProfile = {
            ...this.activePatientProfile,
            ...photoUpdates
          }
        }

        const sourceUrl = this.profileCrop.sourceUrl
        this.profileCrop.open = false
        this.profileCrop.patientId = null
        this.profileCrop.sourceUrl = ''
        if (sourceUrl) URL.revokeObjectURL(sourceUrl)
        Swal.fire({ icon: 'success', title: 'عکس ذخیره شد', timer: 1500, showConfirmButton: false })
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'عکس پروفایل ذخیره نشد' })
      } finally {
        this.profilePhotoUploading = false
      }
    },
    resetMediaUpload() {
      this.mediaUpload = {
        description: '',
        no_usage_consent: false,
        is_featured: false,
        services: []
      }
    },

    mediaForAngle(angleKey) {
      if (!angleKey) return null
      return (this.mediaItems || [])
        .filter(item => item.media_type === 'image' && item.photo_angle_key === angleKey)
        .sort((a, b) => new Date(b.updated_at || b.created_at || 0) - new Date(a.updated_at || a.created_at || 0))[0] || null
    },

    selectAdjacentPhotoAngle(step) {
      const index = this.facePhotoAngles.findIndex(angle => angle.key === this.activePhotoAngleKey)
      const next = this.facePhotoAngles[index + step]
      if (next) this.activePhotoAngleKey = next.key
    },

    comparisonStageLabel(value) {
      return value === 'before' ? 'قبل' : value === 'after' ? 'بعد' : ''
    },

    beforeAfterBasePath(path = '') {
      return String(path || '')
        .split(' / ')
        .filter(Boolean)
        .filter(part => !['عکس قبل', 'عکس بعد'].includes(part))
        .join(' / ')
    },

    mediaComparisonLabel(item = {}) {
      const parts = [
        this.comparisonStageLabel(item.comparison_stage),
        item.photo_angle_label
      ].filter(Boolean)

      return parts.join(' - ')
    },

    syncEditAngleLabel() {
      const angle = this.facePhotoAngles.find(item => item.key === this.editMediaForm.photo_angle_key)
      this.editMediaForm.photo_angle_label = angle?.label || ''
      this.editMediaForm.photo_angle_degrees = angle?.degrees ?? null
    },

    async loadPatientMedia(folderId = this.currentMediaFolderId, showAll = this.mediaShowAll) {
      if (!this.activeMediaPatient.id) return
      this.mediaLoading = true

      try {
        const params = new URLSearchParams()
        if (folderId) params.append('folder_id', folderId)
        if (showAll) params.append('all', '1')

        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media?${params.toString()}`)
        const data = await res.json()

        this.currentMediaFolderId = data.current_folder_id || null
        this.mediaShowAll = !!data.all
        this.mediaBreadcrumbs = data.breadcrumbs || []
        this.mediaFolders = data.folders || []
        this.mediaItems = data.media || []
        this.mediaSections = data.sections || []
        this.mediaServiceGroups = data.service_groups || []
        this.mediaPhotoSettings = data.photo_processing_settings || { max_side: 2400, quality: 88, target_kb: 1024 }
        const sharedUploadMetadata = data.shared_upload_metadata
        if (!this.mediaUpload.services.length && sharedUploadMetadata?.services?.length) {
          this.mediaUpload = {
            description: sharedUploadMetadata.description || '',
            no_usage_consent: sharedUploadMetadata.usage_consent === false,
            is_featured: Boolean(sharedUploadMetadata.is_featured),
            services: sharedUploadMetadata.services
          }
        }
        const folderCrumb = [...this.mediaBreadcrumbs]
          .reverse()
          .find(crumb => crumb.inventory_section_id || crumb.inventory_section_ids?.length)
        const folderSectionIds = folderCrumb
          ? (folderCrumb.inventory_section_ids?.length ? folderCrumb.inventory_section_ids : [folderCrumb.inventory_section_id])
          : []
        if (folderSectionIds.length) {
          this.selectedMediaFolderServices = folderSectionIds
            .map(id => this.mediaSections.find(section => Number(section.id) === Number(id)))
            .filter(Boolean)
          this.selectedMediaTreeKey = this.selectedMediaFolderService ? this.mediaSectionKey(this.selectedMediaFolderService) : ''
        } else if (this.mediaBreadcrumbs.length <= 1) {
          this.selectedMediaFolderServices = []
          this.selectedMediaTreeKey = ''
        }
        this.expandedMediaSectionKeys = this.mediaSections
          .filter(section => Number(section.level || 2) < 2)
          .map(section => this.mediaSectionKey(section))
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: 'گالری پرونده بارگذاری نشد' })
      } finally {
        this.mediaLoading = false
      }
    },

    async openMediaFolder(folderId) {
      this.closeFolderContextMenu()
      this.selectedMediaFolderServices = []
      this.selectedMediaTreeKey = ''
      this.showAngleCommonSettings = false
      this.mediaShowAll = false
      await this.loadPatientMedia(folderId, false)
      this.activePhotoAngleKey = this.currentComparisonStage === 'after' ? 'front' : 'right_profile'
    },

    async openBeforeAfterCompare() {
      if (!this.activeMediaPatient?.id || this.beforeAfterCompareLoading) return

      this.clearBeforeAfterImageCache()
      this.showBeforeAfterCompare = true
      this.beforeAfterCompareLoading = true
      try {
        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media?all=1`)
        const data = await res.json()
        if (!res.ok) throw new Error(data.message || 'دریافت عکس‌ها انجام نشد')
        this.beforeAfterCompareItems = data.media || []
        this.beforeAfterCompareIndex = 0
        await this.$nextTick()
        this.warmBeforeAfterCompareCache()
      } catch (error) {
        console.error(error)
        this.beforeAfterCompareItems = []
        Swal.fire({ icon: 'error', title: 'خطا', text: 'مقایسه عکس‌ها آماده نشد' })
      } finally {
        this.beforeAfterCompareLoading = false
      }
    },

    closeBeforeAfterCompare() {
      this.showBeforeAfterCompare = false
      this.clearBeforeAfterImageCache()
    },

    beforeAfterCacheKey(item) {
      if (!item) return ''
      return String(item.id || item.url || '')
    },

    cachedBeforeAfterSrc(item) {
      if (!item?.url) return ''
      const key = this.beforeAfterCacheKey(item)
      return this.beforeAfterImageCache[key] || item.url
    },

    warmBeforeAfterCompareCache() {
      if (!this.showBeforeAfterCompare || this.beforeAfterCompareLoading) return
      const pairs = this.beforeAfterPairs || []
      if (!pairs.length) return
      const indexes = [this.beforeAfterCompareIndex, this.beforeAfterCompareIndex - 1, this.beforeAfterCompareIndex + 1]
      indexes.forEach((index) => {
        const pair = pairs[index]
        if (!pair) return
        this.ensureBeforeAfterImageCached(pair.before)
        this.ensureBeforeAfterImageCached(pair.after)
      })
    },

    ensureBeforeAfterImageCached(item) {
      if (!item?.url) return Promise.resolve('')
      const key = this.beforeAfterCacheKey(item)
      if (!key) return Promise.resolve(item.url)
      if (this.beforeAfterImageCache[key]) return Promise.resolve(this.beforeAfterImageCache[key])
      if (this.beforeAfterImageCachePending[key]) return this.beforeAfterImageCachePending[key]

      const pending = fetch(item.url, { credentials: 'same-origin', cache: 'force-cache' })
        .then(async (response) => {
          if (!response.ok) throw new Error(`compare image fetch failed: ${response.status}`)
          const blob = await response.blob()
          if (!blob || !String(blob.type || '').startsWith('image/')) {
            throw new Error('compare image blob invalid')
          }
          const objectUrl = URL.createObjectURL(blob)
          // Keep a reactive copy so returning to this angle binds the blob URL
          // immediately instead of waiting on another network round-trip.
          this.beforeAfterImageCache = {
            ...this.beforeAfterImageCache,
            [key]: objectUrl,
          }
          return objectUrl
        })
        .catch((error) => {
          console.warn(error)
          return item.url
        })
        .finally(() => {
          const nextPending = { ...this.beforeAfterImageCachePending }
          delete nextPending[key]
          this.beforeAfterImageCachePending = nextPending
        })

      this.beforeAfterImageCachePending = {
        ...this.beforeAfterImageCachePending,
        [key]: pending,
      }
      return pending
    },

    clearBeforeAfterImageCache() {
      Object.values(this.beforeAfterImageCache || {}).forEach((url) => {
        if (typeof url === 'string' && url.startsWith('blob:')) {
          try { URL.revokeObjectURL(url) } catch (_) { /* ignore */ }
        }
      })
      this.beforeAfterImageCache = {}
      this.beforeAfterImageCachePending = {}
    },

    async goUploadMissingComparePhoto(pair, stage) {
      if (pair?.angleKey) {
        this.activePhotoAngleKey = pair.angleKey
      }
      this.closeBeforeAfterCompare()
      await this.openMediaModal(this.activeMediaPatient)

      // pair.path is the date/service path. Walk that path in the gallery so
      // the upload control opens in the exact before/after folder, not in a
      // second modal with an unusable upload button.
      const pathParts = String(pair?.path || '')
        .split(' / ')
        .map(part => part.trim())
        .filter(part => part && part !== 'ریشه')
      for (const part of pathParts) {
        const folder = (this.mediaFolders || []).find(item => String(item.name || '').trim() === part)
        if (!folder?.id) break
        await this.openMediaFolder(folder.id)
      }
      const targetType = stage === 'before' ? 'before_photo' : 'after_photo'
      const targetFolder = (this.mediaFolders || []).find(folder => folder.folder_type === targetType)
      if (targetFolder?.id) await this.openMediaFolder(targetFolder.id)
    },

    currentComparisonBaseFolderId() {
      const crumbs = [...this.mediaBreadcrumbs]
      const currentType = crumbs[crumbs.length - 1]?.folder_type
      if (['before_photo', 'after_photo'].includes(currentType)) {
        crumbs.pop()
      }
      return crumbs[crumbs.length - 1]?.id || null
    },

    openFolderContextMenu(event, folder) {
      const menuWidth = 190
      const menuHeight = 96
      this.folderContextMenu = {
        visible: true,
        x: Math.max(8, Math.min(event.clientX, window.innerWidth - menuWidth - 8)),
        y: Math.max(8, Math.min(event.clientY, window.innerHeight - menuHeight - 8)),
        folder
      }
    },

    closeFolderContextMenu() {
      this.folderContextMenu = { visible: false, x: 0, y: 0, folder: null }
    },

    async deleteMediaFolder(folder) {
      if (!folder?.id || !this.activeMediaPatient.id || folder.deleteLoading) return
      this.closeFolderContextMenu()

      folder.deleteLoading = true
      let summary = null
      try {
        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/folders/${folder.id}/summary`, {
          headers: { 'Accept': 'application/json' }
        })
        if (res.ok) summary = await res.json()
      } catch (error) {
        console.error(error)
      } finally {
        folder.deleteLoading = false
      }

      const files = Number(summary?.files || 0)
      const folders = Number(summary?.folders || 0)
      const fa = value => Number(value).toLocaleString('fa-IR')
      const contents = !summary
        ? 'با حذف فولدر، تمام عکس‌ها و همه زیرپوشه‌های داخل آن نیز برای همیشه حذف می‌شوند.'
        : (files || folders)
          ? `الان در این فولدر <b>${fa(files)}</b> عکس و <b>${fa(folders)}</b> فولدر دیگر هست که همه برای همیشه حذف می‌شوند.`
          : 'این فولدر خالی است.'

      const result = await Swal.fire({
        icon: 'warning',
        title: 'حذف فولدر',
        html: `${contents}<br><br>آیا از حذف فولدر «<b><bdi dir="${/[\u0600-\u06FF]/.test(folder.name || '') ? 'rtl' : 'ltr'}">${this.escapeHtml(folder.name)}</bdi></b>» اطمینان دارید؟`,
        showCancelButton: true,
        confirmButtonText: 'بله، حذف شود',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#dc2626',
        reverseButtons: true
      })

      if (!result.isConfirmed) return

      folder.deleteLoading = true
      try {
        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/folders/${folder.id}`, {
          method: 'DELETE',
          headers: { 'Accept': 'application/json' }
        })
        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.message || 'فولدر حذف نشد')

        await this.loadPatientMedia(this.currentMediaFolderId, false)
        Swal.fire({
          icon: 'success',
          title: 'حذف شد',
          text: data.message || 'فولدر و تمام محتویات آن حذف شدند.',
          timer: 1800,
          showConfirmButton: false
        })
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'فولدر حذف نشد' })
      } finally {
        folder.deleteLoading = false
      }
    },

    escapeHtml(value = '') {
      return String(value).replace(/[&<>'"]/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'
      })[character])
    },

    toggleAllMedia() {
      const nextState = !this.mediaShowAll
      this.loadPatientMedia(this.currentMediaFolderId, nextState)
    },

    goMediaBack() {
      if (!this.canMediaGoBack) return
      // «مشاهده همه» یک صفحه جداست؛ اول از آن خارج شو، بعد به فولدر قبلی برو.
      if (this.mediaShowAll) {
        this.loadPatientMedia(this.currentMediaFolderId, false)
        return
      }
      const previous = this.mediaBreadcrumbs.length > 1
        ? this.mediaBreadcrumbs[this.mediaBreadcrumbs.length - 2].id
        : null
      this.loadPatientMedia(previous, false)
    },

    mediaTodayJalaliDate() {
      return dayjs().calendar('jalali').format('YYYY-MM-DD')
    },

    async readMediaFolderError(res, fallback = 'فولدر ساخته نشد') {
      try {
        const data = await res.json()
        return data.message || fallback
      } catch (error) {
        return fallback
      }
    },

    async createMediaDateFolder(dateValue) {
      if (!dateValue || !this.activeMediaPatient.id) return
      this.mediaLoading = true

      try {
        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/folders`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({
            type: 'date',
            date: dateValue
          })
        })

        if (!res.ok) {
          throw new Error(await this.readMediaFolderError(res, 'فولدر تاریخ ساخته نشد'))
        }

        const data = await res.json()
        const folder = data.folder || data
        this.specificMediaDate = ''
        this.showSpecificMediaDatePicker = false
        await this.loadPatientMedia(folder.id, false)

        if (data.already_exists) {
          Swal.fire({
            icon: 'info',
            title: 'فولدر موجود بود',
            text: data.message || 'این فولدر از قبل موجود بود و برای شما باز شد.',
            timer: 2200,
            showConfirmButton: false
          })
        }
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'فولدر تاریخ ساخته نشد' })
      } finally {
        this.mediaLoading = false
      }
    },

    async createMediaServiceFolder() {
      if (!this.currentMediaFolderId || !this.activeMediaPatient.id) return
      if (!this.selectedMediaFolderService?.id) {
        Swal.fire({ icon: 'warning', title: 'بخش نهایی انتخاب نشده', text: 'ابتدا آخرین شاخه‌ای را که زیرمجموعه ندارد انتخاب کنید.' })
        return
      }
      if (!this.mediaUpload.services.length) {
        Swal.fire({ icon: 'warning', title: 'ناحیه انتخاب نشده', text: 'قبل از ادامه، حداقل یک ناحیه برای عکس‌ها انتخاب کنید.' })
        return
      }
      this.mediaLoading = true

      try {
        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/folders`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({
            type: 'service',
            parent_id: this.currentMediaFolderId,
            section_id: this.selectedMediaFolderService.id,
            section_ids: this.selectedMediaFolderServices.map(section => section.id),
            services: this.mediaUpload.services,
            description: this.mediaUpload.description || '',
            usage_consent: !this.mediaUpload.no_usage_consent,
            is_featured: this.mediaUpload.is_featured
          })
        })

        if (!res.ok) {
          throw new Error(await this.readMediaFolderError(res, 'فولدر خدمت ساخته نشد'))
        }

        const data = await res.json()
        const folder = data.folder || data
        await this.loadPatientMedia(folder.id, false)
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'فولدر خدمت ساخته نشد' })
      } finally {
        this.mediaLoading = false
      }
    },

    isMediaSectionSelected(section) {
      return this.selectedMediaFolderServices.some(item => Number(item.id) === Number(section?.id))
    },

    mediaTagsForSections(sectionIds = []) {
      const ids = sectionIds.map(Number)
      return this.mediaServiceGroups
        .filter(group => ids.includes(Number(group.section_id)))
        .flatMap(group => group.items || [])
    },

    // کلیک روی یک خدمت آن را به انتخاب‌ها اضافه یا از آن‌ها حذف می‌کند (چند خدمت با هم).
    selectMediaFolderService(service) {
      if (!service?.id) return
      const selected = this.isMediaSectionSelected(service)
      this.selectedMediaFolderServices = selected
        ? this.selectedMediaFolderServices.filter(item => Number(item.id) !== Number(service.id))
        : [...this.selectedMediaFolderServices, service]
      this.selectedMediaTreeKey = this.mediaSectionKey(service)
      this.serviceTagSearch = ''
      // نواحیِ خدمتی که برداشته شد از انتخاب‌ها حذف می‌شوند.
      const allowed = new Set(this.mediaTagsForSections(this.selectedMediaFolderServices.map(item => Number(item.id))).map(tag => tag.id))
      this.mediaUpload.services = (this.mediaUpload.services || []).filter(tag => allowed.has(tag.id))
    },

    cancelMediaFolderService() {
      this.selectedMediaFolderServices = []
      this.selectedMediaTreeKey = ''
      this.serviceTagSearch = ''
      this.resetMediaUpload()
    },

    mediaSectionKey(section) {
      return String(section?.id || '')
    },

    mediaChildSections(parentKey) {
      return (this.mediaSections || [])
        .filter(section => String(section.parent_id || '') === String(parentKey || ''))
        .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id || 0) - Number(b.id || 0))
    },

    isMediaSectionExpanded(section) {
      return this.expandedMediaSectionKeys.includes(this.mediaSectionKey(section))
    },

    toggleMediaSection(section) {
      const key = this.mediaSectionKey(section)
      if (!this.mediaChildSections(key).length) return
      const index = this.expandedMediaSectionKeys.indexOf(key)
      if (index >= 0) this.expandedMediaSectionKeys.splice(index, 1)
      else this.expandedMediaSectionKeys.push(key)
    },

    mediaTreeNodeCount(section) {
      const key = this.mediaSectionKey(section)
      return !this.mediaChildSections(key).length
        ? this.mediaServiceGroups.filter(group => Number(group.section_id) === Number(section.id)).flatMap(group => group.items || []).length
        : this.mediaChildSections(key).length
    },

    selectMediaTreeNode(section) {
      const key = this.mediaSectionKey(section)
      this.selectedMediaTreeKey = key
      const children = this.mediaChildSections(key)
      if (children.length) {
        this.toggleMediaSection(section)
        return
      }
      this.selectMediaFolderService(section)
    },

    selectAllVisibleMediaTags() {
      const selected = new Map((this.mediaUpload.services || []).map(tag => [tag.id, tag]))
      this.filteredMediaServiceTags.forEach(tag => selected.set(tag.id, tag))
      this.mediaUpload.services = Array.from(selected.values())
    },

    async createMediaFolder() {
      if (!this.newFolderName.trim() || !this.activeMediaPatient.id) return
      this.mediaLoading = true

      try {
        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/folders`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({
            name: this.newFolderName.trim(),
            parent_id: this.currentMediaFolderId
          })
        })

        if (!res.ok) throw new Error()
        this.newFolderName = ''
        await this.loadPatientMedia(this.currentMediaFolderId, false)
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: 'فولدر ساخته نشد' })
      } finally {
        this.mediaLoading = false
      }
    },

    handleMediaFiles(event) {
      this.selectedMediaFiles = Array.from(event.target.files || [])
    },

    appendMediaUploadMetadata(formData) {
      formData.append('description', this.mediaUpload.description || '')
      formData.append('usage_consent', this.mediaUpload.no_usage_consent ? '0' : '1')
      formData.append('is_featured', this.mediaUpload.is_featured ? '1' : '0')
      formData.append('services', JSON.stringify(this.mediaUpload.services || []))
    },

    async uploadMediaFiles() {
      if (!this.selectedMediaFiles.length || !this.activeMediaPatient.id) return
      this.mediaLoading = true

      try {
        const formData = new FormData()
        this.selectedMediaFiles.forEach(file => formData.append('files[]', file))
        if (this.currentMediaFolderId) formData.append('folder_id', this.currentMediaFolderId)
        this.appendMediaUploadMetadata(formData)

        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/files`, {
          method: 'POST',
          body: formData
        })

        if (!res.ok) {
          const data = await res.json().catch(() => ({}))
          throw new Error(this.mediaUploadErrorMessage(data, 'آپلود انجام نشد'))
        }
        this.selectedMediaFiles = []
        await this.loadPatientMedia(this.currentMediaFolderId, false)
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'آپلود انجام نشد' })
      } finally {
        this.mediaLoading = false
      }
    },

    async uploadAnglePhoto(event, angle) {
      const file = (event.target.files || [])[0]
      event.target.value = ''
      await this.openAnglePhotoAdjust(file, angle)
    },

    async handleAngleDrop(event, angle) {
      this.angleDragging = false
      const file = (event.dataTransfer?.files || [])[0]
      await this.openAnglePhotoAdjust(file, angle)
    },

    async openAnglePhotoAdjust(file, angle) {
      if (!file || !angle?.key) return
      const isHeic = /\.(heic|heif)$/i.test(file.name || '')
      if (!String(file.type || '').startsWith('image/') && !isHeic) {
        Swal.fire({ icon: 'warning', title: 'فایل نامعتبر', text: 'برای این زاویه فقط فایل تصویری انتخاب کنید.' })
        return
      }

      const sourceUrl = URL.createObjectURL(file)
      try {
        const image = await new Promise((resolve, reject) => {
          const element = new Image()
          element.onload = () => resolve(element)
          element.onerror = () => reject(new Error('خواندن تصویر انتخاب‌شده ممکن نیست'))
          element.src = sourceUrl
        })
        this.anglePhotoAdjust = {
          open: true,
          file,
          angle,
          sourceUrl,
          image,
          zoom: 1,
          x: 0,
          y: 0,
          dragging: false,
          pointerX: 0,
          pointerY: 0
        }
      } catch (error) {
        URL.revokeObjectURL(sourceUrl)
        if (isHeic) {
          const result = await Swal.fire({
            icon: 'info',
            title: 'پیش‌نمایش این عکس در مرورگر ممکن نیست',
            text: 'فایل HEIC بدون تنظیم دستی کادر به سرور فرستاده می‌شود و آنجا به WebP تبدیل می‌گردد. اگر آپلود خطا داد، معمولاً سقف حجم PHP است.',
            showCancelButton: true,
            confirmButtonText: 'آپلود عکس',
            cancelButtonText: 'انصراف'
          })
          if (result.isConfirmed) await this.saveAnglePhoto(file, angle)
          return
        }
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'پیش‌نمایش عکس ممکن نیست.' })
      }
    },

    cancelAnglePhotoAdjust() {
      if (this.angleUploadLoading) return
      if (this.anglePhotoAdjust.sourceUrl) URL.revokeObjectURL(this.anglePhotoAdjust.sourceUrl)
      this.anglePhotoAdjust = {
        open: false, file: null, angle: null, sourceUrl: '', image: null,
        zoom: 1, x: 0, y: 0, dragging: false, pointerX: 0, pointerY: 0
      }
    },

    startAnglePhotoAdjustDrag(event) {
      if (!this.anglePhotoAdjust.image) return
      event.currentTarget.setPointerCapture?.(event.pointerId)
      this.anglePhotoAdjust.dragging = true
      this.anglePhotoAdjust.pointerX = event.clientX
      this.anglePhotoAdjust.pointerY = event.clientY
    },

    moveAnglePhotoAdjust(event) {
      if (!this.anglePhotoAdjust.dragging) return
      this.anglePhotoAdjust.x += event.clientX - this.anglePhotoAdjust.pointerX
      this.anglePhotoAdjust.y += event.clientY - this.anglePhotoAdjust.pointerY
      this.anglePhotoAdjust.pointerX = event.clientX
      this.anglePhotoAdjust.pointerY = event.clientY
      this.clampAnglePhotoAdjustPosition()
    },

    endAnglePhotoAdjustDrag() {
      this.anglePhotoAdjust.dragging = false
    },

    nudgeAnglePhoto(x, y) {
      this.anglePhotoAdjust.x += x
      this.anglePhotoAdjust.y += y
      this.clampAnglePhotoAdjustPosition()
    },

    anglePhotoAdjustMetrics() {
      const image = this.anglePhotoAdjust.image
      const stage = document.querySelector('.angle-photo-adjust-stage')
      if (!image || !stage) return null
      const width = stage.clientWidth || 360
      const height = stage.clientHeight || 450
      // Start with the whole photo visible. Using cover here cropped large photos
      // to a tiny facial area (for example only the nose) before the user zoomed.
      const baseScale = Math.min(width / image.naturalWidth, height / image.naturalHeight)
      const scale = baseScale * Number(this.anglePhotoAdjust.zoom || 1)
      return { image, width, height, scale }
    },

    clampAnglePhotoAdjustPosition() {
      const metrics = this.anglePhotoAdjustMetrics()
      if (!metrics) return
      const maxX = Math.max(0, (metrics.image.naturalWidth * metrics.scale - metrics.width) / 2)
      const maxY = Math.max(0, (metrics.image.naturalHeight * metrics.scale - metrics.height) / 2)
      this.anglePhotoAdjust.x = Math.max(-maxX, Math.min(maxX, this.anglePhotoAdjust.x))
      this.anglePhotoAdjust.y = Math.max(-maxY, Math.min(maxY, this.anglePhotoAdjust.y))
    },

    async createAdjustedAnglePhotoFile() {
      const metrics = this.anglePhotoAdjustMetrics()
      if (!metrics) throw new Error('تصویری برای تنظیم انتخاب نشده است.')

      const imageWidth = metrics.image.naturalWidth
      const imageHeight = metrics.image.naturalHeight
      const left = Math.max(0, Math.min(imageWidth, imageWidth / 2 + (-metrics.width / 2 - this.anglePhotoAdjust.x) / metrics.scale))
      const right = Math.max(0, Math.min(imageWidth, imageWidth / 2 + (metrics.width / 2 - this.anglePhotoAdjust.x) / metrics.scale))
      const top = Math.max(0, Math.min(imageHeight, imageHeight / 2 + (-metrics.height / 2 - this.anglePhotoAdjust.y) / metrics.scale))
      const bottom = Math.max(0, Math.min(imageHeight, imageHeight / 2 + (metrics.height / 2 - this.anglePhotoAdjust.y) / metrics.scale))
      const cropWidth = right - left
      const cropHeight = bottom - top
      if (cropWidth <= 0 || cropHeight <= 0) throw new Error('کادر عکس معتبر نیست.')
      const maxSide = Number(this.mediaPhotoSettings.max_side) || 2400
      const scale = Math.min(1, maxSide / Math.max(cropWidth, cropHeight))
      const canvas = document.createElement('canvas')
      canvas.width = Math.max(1, Math.round(cropWidth * scale))
      canvas.height = Math.max(1, Math.round(cropHeight * scale))
      const context = canvas.getContext('2d')
      context.imageSmoothingEnabled = true
      context.imageSmoothingQuality = 'high'
      context.drawImage(metrics.image, left, top, cropWidth, cropHeight, 0, 0, canvas.width, canvas.height)
      const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', (Number(this.mediaPhotoSettings.quality) || 88) / 100))
      if (!blob) throw new Error('ساخت عکس تنظیم‌شده ممکن نیست.')
      return new File([blob], 'patient-angle.webp', { type: 'image/webp' })
    },

    async confirmAnglePhotoAdjust() {
      const angle = this.anglePhotoAdjust.angle
      if (!angle?.key || this.angleUploadLoading) return
      try {
        const file = await this.createAdjustedAnglePhotoFile()
        const saved = await this.saveAnglePhoto(file, angle)
        if (saved) this.cancelAnglePhotoAdjust()
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'تنظیم عکس انجام نشد.' })
      }
    },

    async saveAnglePhoto(file, angle) {
      if (!file || !this.activeMediaPatient.id || !this.currentMediaFolderId || !angle?.key) return false

      if (!this.mediaUpload.services.length) {
        this.showAngleCommonSettings = true
        Swal.fire({ icon: 'warning', title: 'ناحیه انتخاب نشده', text: 'قبل از آپلود، حداقل یک ناحیه برای این عکس انتخاب کنید.' })
        return false
      }

      if (!String(file.type || '').startsWith('image/') && !/\.(heic|heif)$/i.test(file.name || '')) {
        Swal.fire({ icon: 'warning', title: 'فایل نامعتبر', text: 'برای این زاویه فقط فایل تصویری انتخاب کنید.' })
        return false
      }

      const existing = this.mediaForAngle(angle.key)
      this.mediaLoading = true
      this.angleUploadLoading = true

      try {
        const formData = new FormData()
        formData.append(existing ? 'file' : 'files[]', file)
        if (existing) formData.append('_method', 'PATCH')
        if (!existing) formData.append('folder_id', this.currentMediaFolderId)
        this.appendMediaUploadMetadata(formData)
        formData.append('comparison_stage', this.currentComparisonStage)
        formData.append('photo_angle_key', angle.key)
        formData.append('photo_angle_label', angle.label)
        formData.append('photo_angle_degrees', String(angle.degrees))

        const url = existing
          ? `/api/patients/${this.activeMediaPatient.id}/media/files/${existing.id}`
          : `/api/patients/${this.activeMediaPatient.id}/media/files`

        const res = await fetch(url, {
          method: 'POST',
          body: formData
        })

        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(this.mediaUploadErrorMessage(data, 'آپلود عکس زاویه انجام نشد'))
        await this.loadPatientMedia(this.currentMediaFolderId, false)
        return true
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'آپلود عکس زاویه انجام نشد' })
        return false
      } finally {
        this.mediaLoading = false
        this.angleUploadLoading = false
      }
    },

    mediaUploadErrorMessage(data, fallback = 'آپلود انجام نشد') {
      const bag = data?.errors && typeof data.errors === 'object' ? data.errors : null
      const firstBag = bag
        ? Object.values(bag).flat().find(item => String(item || '').trim())
        : ''
      let message = String(firstBag || data?.message || fallback).trim() || fallback
      if (/failed to upload/i.test(message) || /files\.0/i.test(message)) {
        message = 'آپلود فایل انجام نشد. اگر عکس HEIC است، معمولاً سقف حجم PHP مانع شده؛ پس از رفع محدودیت، سرور آن را به WebP تبدیل می‌کند.'
      } else if (/must be a file of type/i.test(message)) {
        message = 'فرمت فایل مجاز نیست. برای عکس از JPG، PNG، WEBP، GIF یا HEIC استفاده کنید.'
      }
      return message
    },

    finishAnglePhotos() {
      if (this.currentComparisonStage === 'after' && !this.mediaForAngle('front')) {
        this.activePhotoAngleKey = 'front'
        Swal.fire({
          icon: 'warning',
          title: 'عکس تمام‌رخ بعد ضروری است',
          text: 'برای استفاده در زیبایار، ابتدا عکس تمام‌رخ «بعد» را آپلود کنید.',
          confirmButtonText: 'آپلود عکس'
        })
        return
      }
      Swal.fire({
        icon: 'success',
        title: 'تصاویر ثبت شدند',
        text: this.completedAngleCount
          ? `${this.completedAngleCount} زاویه برای این بخش در پرونده ذخیره شده است.`
          : 'هر زمان نیاز بود می‌توانید یک یا چند زاویه عکس اضافه کنید.',
        confirmButtonText: 'متوجه شدم'
      })
    },

    openMediaEdit(item) {
      this.editMediaFile = null
      this.editMediaForm = {
        ...item,
        description: item.description || '',
        is_featured: !!item.is_featured,
        no_usage_consent: item.usage_consent === false,
        comparison_stage: item.comparison_stage || '',
        photo_angle_key: item.photo_angle_key || '',
        photo_angle_label: item.photo_angle_label || '',
        photo_angle_degrees: item.photo_angle_degrees ?? null,
        service_keys: this.mediaServiceKeysFromStored(item.services || [])
      }
      this.showMediaEditModal = true
    },

    closeMediaEdit() {
      this.showMediaEditModal = false
      this.mediaEditLoading = false
      this.editMediaFile = null
      this.editMediaForm = {}
    },

    mediaDownloadUrl(item) {
      const patientId = item?.patient_id || this.activeMediaPatient?.id
      return `/api/patients/${patientId}/media/files/${item?.id}/download`
    },

    handleEditMediaFile(event) {
      this.editMediaFile = (event.target.files || [])[0] || null
    },

    selectedEditServices() {
      const selectedKeys = new Set(this.editMediaForm.service_keys || [])
      return this.mediaServiceGroups
        .flatMap(group => group.items || [])
        .filter(service => selectedKeys.has(service.key))
    },

    async saveMediaEdit() {
      if (!this.editMediaForm.id || !this.activeMediaPatient.id) return
      this.mediaEditLoading = true

      try {
        const formData = new FormData()
        formData.append('_method', 'PATCH')
        if (this.editMediaFile) formData.append('file', this.editMediaFile)
        formData.append('description', this.editMediaForm.description || '')
        formData.append('is_featured', this.editMediaForm.is_featured ? '1' : '0')
        formData.append('usage_consent', this.editMediaForm.no_usage_consent ? '0' : '1')
        formData.append('services', JSON.stringify(this.selectedEditServices()))
        formData.append('comparison_stage', this.editMediaForm.comparison_stage || '')
        formData.append('photo_angle_key', this.editMediaForm.photo_angle_key || '')
        formData.append('photo_angle_label', this.editMediaForm.photo_angle_label || '')
        formData.append('photo_angle_degrees', this.editMediaForm.photo_angle_degrees === null || this.editMediaForm.photo_angle_degrees === undefined ? '' : String(this.editMediaForm.photo_angle_degrees))

        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/files/${this.editMediaForm.id}`, {
          method: 'POST',
          body: formData
        })
        if (!res.ok) {
          const data = await res.json().catch(() => ({}))
          throw new Error(data.message || 'ویرایش فایل ذخیره نشد')
        }

        const updated = await res.json()
        const target = this.mediaItems.find(item => item.id === updated.id)
        if (target) Object.assign(target, updated)

        // وضعیت قرمز فولدر از مجموع رضایت فایل‌های داخل آن محاسبه می‌شود.
        // با تازه‌سازی گالری، برداشتن تیک بلافاصله هم از عکس و هم از فولدر حذف می‌شود.
        await this.loadPatientMedia(this.currentMediaFolderId, this.mediaShowAll)

        this.closeMediaEdit()
        Swal.fire({ icon: 'success', title: 'ذخیره شد', text: 'اطلاعات فایل بروزرسانی شد', timer: 1800, showConfirmButton: false })
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'ویرایش فایل ذخیره نشد' })
      } finally {
        this.mediaEditLoading = false
      }
    },

    async toggleMediaStar(item) {
      if (item.starLoading) return
      item.starLoading = true

      try {
        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/files/${item.id}`, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ is_featured: !item.is_featured })
        })
        if (!res.ok) throw new Error()
        const updated = await res.json()
        Object.assign(item, updated)
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: 'وضعیت ستاره ذخیره نشد' })
      } finally {
        item.starLoading = false
      }
    },

    async deleteMediaItem(item) {
      if (!item?.id || !this.activeMediaPatient.id || item.deleteLoading) return

      const result = await Swal.fire({
        icon: 'warning',
        title: 'حذف فایل گالری',
        text: 'این عکس یا ویدیو حذف می‌شود و امکان برگشت ندارد. مطمئنید؟',
        showCancelButton: true,
        confirmButtonText: 'بله، حذف شود',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#dc2626',
        reverseButtons: true
      })

      if (!result.isConfirmed) return

      item.deleteLoading = true
      try {
        const res = await fetch(`/api/patients/${this.activeMediaPatient.id}/media/files/${item.id}`, {
          method: 'DELETE',
          headers: { 'Accept': 'application/json' }
        })

        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.message || 'فایل حذف نشد')

        this.mediaItems = this.mediaItems.filter(media => media.id !== item.id)
        if (this.editMediaForm.id === item.id) this.closeMediaEdit()
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'فایل حذف نشد' })
      } finally {
        item.deleteLoading = false
      }
    },

    formatMediaServices(services = []) {
      const names = services
        .map(service => service.section || service.name)
        .filter(Boolean)

      return [...new Set(names)].join('، ')
    },

    normalizeMediaSearch(value) {
      return String(value || '')
        .toLowerCase()
        .replace(/[ي]/g, 'ی')
        .replace(/[ك]/g, 'ک')
        .replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit))
        .replace(/[٠-٩]/g, digit => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit))
        .replace(/\s+/g, ' ')
        .trim()
    },

    mediaServiceKeysFromStored(services = []) {
      const selectedNames = new Set(
        services
          .map(service => service.section || service.name)
          .filter(Boolean)
      )

      return this.mediaServiceGroups
        .flatMap(group => group.items || [])
        .filter(service => selectedNames.has(service.name))
        .map(service => service.key)
    },

    formatMediaDate(value) {
      if (!value) return 'نامشخص'
      return dayjs(value).calendar('jalali').locale('fa').format('YYYY/MM/DD HH:mm')
    },

    async handleDeposit() {
      if (!this.walletAmount || this.walletAmount <= 0) {
        Swal.fire({ icon: 'warning', title: 'خطای مبلغ', text: 'لطفاً یک مبلغ معتبر برای واریز وارد کنید.', confirmButtonText: 'تایید' });
        return;
      }
      try {
        const res = await fetch(`/api/patients/${this.activeWalletPatient.id}/wallet/deposit`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ amount: this.walletAmount, description: 'واریز از طریق پنل مدیریت پرونده' })
        });
        const data = await res.json();
        if (res.ok) {
          this.walletBalance = data.wallet_balance;
          this.activeWalletPatient.wallet_balance = data.wallet_balance;
          Swal.fire({ icon: 'success', title: 'موفقیت‌آمیز', text: data.message || 'مبلغ با موفقیت به کیف پول واریز شد.', timer: 2500, showConfirmButton: false });
          this.walletAmount = null;
          this.loadWalletTransactions();
        } else {
          Swal.fire({ icon: 'error', title: 'خطا', text: data.message || 'مشکلی در سیستم رخ داده است.', confirmButtonText: 'تایید' });
        }
      } catch (error) {
        console.error(error);
        Swal.fire({ icon: 'error', title: 'خطای ارتباطی', text: 'اتصال با سرور لاراول برقرار نشد.', confirmButtonText: 'تایید' });
      }
    },

    async handleWithdraw() {
      if (!this.walletAmount || this.walletAmount <= 0) {
        Swal.fire({ icon: 'warning', title: 'خطای مبلغ', text: 'لطفاً یک مبلغ معتبر برای برداشت وارد کنید.', confirmButtonText: 'تایید' });
        return;
      }
      if (this.walletAmount > this.walletBalance) {
        Swal.fire({ icon: 'error', title: 'موجودی ناکافی', text: 'مبلغ درخواستی بیشتر از موجودی فعلی کیف پول است.', confirmButtonText: 'تایید' });
        return;
      }
      try {
        const res = await fetch(`/api/patients/${this.activeWalletPatient.id}/wallet/withdraw`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ amount: this.walletAmount, description: 'برداشت از طریق پنل مدیریت پرونده' })
        });
        const data = await res.json();
        if (res.ok) {
          this.walletBalance = data.wallet_balance;
          this.activeWalletPatient.wallet_balance = data.wallet_balance;
          Swal.fire({ icon: 'success', title: 'موفقیت‌آمیز', text: data.message || 'مبلغ با موفقیت از کیف پول کسر شد.', timer: 2500, showConfirmButton: false });
          this.walletAmount = null;
          this.loadWalletTransactions();
        } else {
          Swal.fire({ icon: 'error', title: 'خطای تراکنش', text: data.message || 'انجام تراکنش مقدور نیست.', confirmButtonText: 'تایید' });
        }
      } catch (error) {
        console.error(error);
        Swal.fire({ icon: 'error', title: 'خطای ارتباطی', text: 'ارتباط با سرور برقرار نشد.', confirmButtonText: 'تایید' });
      }
    },

    async fetchPatientAppointments() {
      const fallbackPatient = this.searchResults[0] || {}
      await this.fetchPatientAppointmentsFor({
        file_number: this.search.file_number || fallbackPatient.file_number || '',
        phone: this.search.phone || fallbackPatient.phone || ''
      })
    },

    async fetchPatientAppointmentsFor(patient = {}) {
      this.appointmentResults = []
      const fileNumber = patient.file_number || ''
      const phone = patient.phone || ''

      if (!fileNumber && !phone) return
      // سوابق خدمات و گزارش کلی (تعداد مراجعه/مبالغ) هر کدام مجوز خود را دارند.
      if (!this.can('patients.profile.services') && !this.can('patients.profile.summary')) return

      try {
        this.appointmentLoading = true
        const params = new URLSearchParams()
        if (fileNumber) params.append('file_number', fileNumber)
        if (phone) params.append('phone', phone)

        const res = await fetch(`/api/appointments/patient-history?${params.toString()}`)
        const data = await res.json()
        // جدیدترین نوبت (بر اساس تاریخ و ساعت خود نوبت) بالای جدول.
        const sortKey = item => `${this.appointmentDateKey(item) || '0000/00/00'} ${String(item?.time || '').padStart(5, '0')}`
        this.appointmentResults = (Array.isArray(data) ? data : [])
          .slice()
          .sort((a, b) => sortKey(b).localeCompare(sortKey(a)))
      } catch (e) {
        console.error('Appointments history error:', e)
      } finally {
        this.appointmentLoading = false
      }
    },

    automaticSmsStatusLabel(status) {
      return ({
        waiting_completion: 'منتظر انجام کار', scheduled: 'زمان‌بندی‌شده', sending: 'در حال ارسال',
        sent: 'ارسال شد', disabled: 'غیرفعال', cancelled: 'لغوشده', failed: 'خطای ارسال',
        skipped_returned: 'به‌علت مراجعه مجدد ارسال نشد'
      })[status] || status || 'نامشخص'
    },

    automaticSmsScheduleLabel(item) {
      if (item?.sent_at) return `ارسال: ${this.formatMediaDate(item.sent_at)}`
      if (item?.scheduled_at) return `${Number(item.days_after || 0).toLocaleString('fa-IR')} روز بعد، ساعت ${String(item.send_at || '').slice(0, 5)}`
      return `پس از انجام کار، ${Number(item?.days_after || 0).toLocaleString('fa-IR')} روز بعد`
    },

    automaticSmsVisualStatus(item) {
      if (item?.status === 'sent') return 'sent'
      if (['disabled', 'cancelled'].includes(item?.status) || !item?.is_enabled) return 'cancelled'
      if (['scheduled', 'sending', 'waiting_completion'].includes(item?.status)) return 'queued'
      return 'skipped'
    },

    formatAppointmentServiceDate(appointment) {
      const month = String(appointment?.month || '').replaceAll('-', '/')
      const day = Number(appointment?.day_num || 0)
      return month && day ? `${month}/${String(day).padStart(2, '0')}` : this.formatAppointmentDate(appointment)
    },

    automaticSmsStepDate(item, appointment) {
      if (item?.sent_at) return this.formatMediaDate(item.sent_at).split(' ')[0]
      if (item?.scheduled_at) return this.formatMediaDate(item.scheduled_at).split(' ')[0]
      return this.formatAppointmentServiceDate(appointment)
    },

    automaticSmsStepTime(item) {
      if (item?.sent_at) return this.formatMediaDate(item.sent_at).split(' ')[1] || '-'
      return String(item?.send_at || '').slice(0, 5) || '-'
    },

    profileAutomaticSmsGroupStatus(group) {
      return ({ running: 'در جریان', done: 'تمام‌شده', cancelled: 'لغو شده' })[group?.kind] || 'نامشخص'
    },

    profileAutomaticSmsNextLabel(group) {
      const next = group?.items?.find(entry => entry.item.effective_enabled && !['sent', 'skipped_returned'].includes(entry.item.status))
      return next ? `پیامک بعدی: ${this.automaticSmsScheduleLabel(next.item)}` : 'پیامک فعالی باقی نمانده'
    },

    async disableProfileAutomaticSmsGroup(group) {
      for (const entry of group?.items || []) {
        if (entry.item.effective_enabled && entry.item.status !== 'sent') {
          await this.toggleProfileAutomaticSms(entry.appointment, entry.item, false)
        }
      }
    },

    async disableAllProfileAutomaticSms() {
      for (const entry of this.profileAutomaticSmsItems) {
        if (entry.item.effective_enabled && entry.item.status !== 'sent') {
          await this.toggleProfileAutomaticSms(entry.appointment, entry.item, false)
        }
      }
    },

    async toggleProfileAutomaticSms(appointment, item, enabled) {
      const appointmentId = Number(appointment?.id || 0)
      const itemId = Number(item?.id || 0)
      if (!appointmentId || !itemId || this.automaticSmsSavingIds.includes(itemId)) return

      const currentAppointment = this.appointmentResults.find(row => Number(row.id) === appointmentId) || appointment
      const currentItems = Array.isArray(currentAppointment?.automatic_sms?.items) ? currentAppointment.automatic_sms.items : []
      const currentItem = currentItems.find(row => Number(row.id) === itemId) || item
      const previousAutomaticSms = currentAppointment.automatic_sms

      this.automaticSmsSavingIds.push(itemId)
      currentAppointment.automatic_sms = {
        ...(currentAppointment.automatic_sms || {}),
        items: currentItems.map(row => Number(row.id) === itemId ? {
          ...row,
          is_enabled: enabled,
          effective_enabled: enabled,
          status: enabled ? (row.scheduled_at ? 'scheduled' : 'waiting_completion') : 'disabled'
        } : row)
      }
      try {
        const response = await fetch(`/api/appointments/${appointmentId}/automatic-sms/${itemId}`, {
          method: 'PATCH',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
          body: JSON.stringify({ is_enabled: enabled })
        })
        const data = await response.json()
        if (!response.ok) throw new Error(data.message || 'تغییر وضعیت پیامک انجام نشد.')
        currentAppointment.automatic_sms = data.automatic_sms
      } catch (error) {
        currentAppointment.automatic_sms = previousAutomaticSms
        await Swal.fire({ icon: 'error', title: 'خطا', text: error.message || 'تغییر وضعیت پیامک انجام نشد.' })
      } finally {
        this.automaticSmsSavingIds = this.automaticSmsSavingIds.filter(id => id !== itemId)
      }
    },

    scrollToProfileAutomaticSms() {
      this.profileAutomaticSmsExpanded = true
      this.$nextTick(() => this.$refs.profileAutomaticSmsCard?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
    },

    // تعداد / سی‌سی هر خدمت همان عددی است که هنگام نوبت‌دهی ثبت می‌شود؛ خالی یعنی ۱.
    appointmentServiceQuantities(item) {
      let services = item?.services
      if (typeof services === 'string') {
        try { services = JSON.parse(services) } catch { return [] }
      }
      if (!Array.isArray(services)) return []
      return services
        .filter(service => service?.name)
        .map(service => {
          const raw = String(service.cc ?? '').trim()
          const number = Number(raw.replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)))
          const label = raw
            ? (Number.isFinite(number) && raw !== '' ? number.toLocaleString('fa-IR') : raw)
            : '۱'
          return { name: service.name, label }
        })
    },

    formatServices(services) {
      if (!services) return '-'
      if (typeof services === 'string') {
        try { services = JSON.parse(services) } catch { return services }
      }
      if (!Array.isArray(services)) return '-'
      return services
        .filter(s => s.name)
        .map(s => {
          const cc = s.cc ? ` - ${s.cc}cc` : ''
          return `${s.name}${cc}`
        })
        .join('، ')
    },

    appointmentSectionPaths(item) {
      return Array.isArray(item?.history_section_paths) ? item.history_section_paths : []
    },

    appointmentFilterTexts(item, key) {
      if (key === 'quantity') {
        const values = [...new Set(this.appointmentServiceQuantities(item).map(entry => entry.label))]
        return values.length ? values : ['-']
      }
      if (key === 'sections' || key === 'subsections') {
        const field = key === 'sections' ? 'section' : 'subsection'
        const values = [...new Set(this.appointmentSectionPaths(item).map(path => path[field] || '-'))]
        return values.length ? values : ['-']
      }
      return [this.appointmentFilterText(item, key)]
    },

    appointmentFilterText(item, key) {
      const map = {
        date: this.appointmentDateLabel(item),
        services: this.formatServices(item.services),
        quantity: this.appointmentFilterTexts(item, 'quantity').join('، '),
        sections: this.appointmentFilterTexts(item, 'sections').join('، '),
        subsections: this.appointmentFilterTexts(item, 'subsections').join('، '),
        doctors: this.appointmentDoctors(item),
        consultants: this.appointmentConsultants(item),
        amount: this.formatMoneyValue(item.amount),
        payment: item.payment_method || '-',
        status: item.status || '-',
        arrived_at: this.formatAppointmentTrackingTime(item.arrived_at),
        done: this.formatDoneWork(item),
        completed_at: this.formatAppointmentTrackingTime(item.completed_at),
        automatic_sms: item.automatic_sms?.total_count
          ? `${Number(item.automatic_sms.active_count || 0).toLocaleString('fa-IR')} فعال / ${Number(item.automatic_sms.sent_count || 0).toLocaleString('fa-IR')} ارسال`
          : '-',
        debt: this.formatDebtValue(item.debt),
      }
      return map[key] || '-'
    },

    appointmentFilterValues(key) {
      return [...new Set((this.appointmentResults || []).flatMap(item => this.appointmentFilterTexts(item, key)).filter(Boolean))]
        .sort((a, b) => String(a).localeCompare(String(b), 'fa'))
    },

    toggleAppointmentFilter(key) {
      const column = this.appointmentFilterColumns.find(item => item.key === key)
      if (!column?.filterable) return
      this.activeAppointmentFilter = this.activeAppointmentFilter === key ? null : key
    },

    toggleAppointmentFilterValue(key, value) {
      const column = this.appointmentFilterColumns.find(item => item.key === key)
      if (!column?.filterable) return
      const list = this.selectedAppointmentFilters[key] || []
      const index = list.indexOf(value)
      if (index >= 0) list.splice(index, 1)
      else list.push(value)
      this.selectedAppointmentFilters[key] = list
    },

    clearAppointmentFilter(key) {
      this.selectedAppointmentFilters[key] = []
    },

    isAppointmentFiltered(key) {
      return Boolean(this.selectedAppointmentFilters[key]?.length)
    },

    resetNonFilterableAppointmentFilters() {
      const allowed = new Set(this.appointmentFilterableColumns.map(column => column.key))
      const next = {}
      for (const key of allowed) {
        next[key] = Array.isArray(this.selectedAppointmentFilters[key])
          ? [...this.selectedAppointmentFilters[key]]
          : []
      }
      this.selectedAppointmentFilters = next
      if (this.activeAppointmentFilter && !allowed.has(this.activeAppointmentFilter)) {
        this.activeAppointmentFilter = null
      }
    },

    paymentDetails(item) {
      const details = item?.payment_details || item?.paymentDetails || {}
      const check = details.check || {}
      return {
        cash: this.numberValue(details.cash),
        card: this.numberValue(details.card),
        check: {
          amount: this.numberValue(check.amount),
          number: String(check.number || ''),
          dueDate: String(check.dueDate || check.due_date || ''),
        },
      }
    },

    paymentSummary(item) {
      const details = this.paymentDetails(item)
      const parts = []
      if (item.payment_method) parts.push(item.payment_method)
      if (item.payment_account) parts.push(item.payment_account)
      if (details.cash > 0) parts.push(`نقدی ${this.formatMoneyValue(details.cash)}`)
      if (details.card > 0) parts.push(`کارت ${this.formatMoneyValue(details.card)}`)
      return parts.length ? parts.join('، ') : '-'
    },

    hasAppointmentCheck(item) {
      const check = this.paymentDetails(item).check
      return Boolean(check.amount || check.number || check.dueDate)
    },

    appointmentCheckText(item) {
      const check = this.paymentDetails(item).check
      if (!check.amount && !check.number && !check.dueDate) return ''
      const parts = []
      if (check.amount) parts.push(this.formatMoneyValue(check.amount))
      if (check.number) parts.push(`شماره ${check.number}`)
      if (check.dueDate) parts.push(`سررسید ${this.formatGregorianDateFa(check.dueDate)}`)
      const alert = this.appointmentCheckAlert(item)
      return alert ? `${alert} - ${parts.join('، ')}` : parts.join('، ')
    },

    appointmentCheckAlert(item) {
      const dueDate = this.paymentDetails(item).check.dueDate
      if (!dueDate) return ''
      const today = new Date()
      const todayIso = this.localIsoDate(today)
      const tomorrow = this.localIsoDate(new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1))
      if (dueDate < todayIso) return 'سررسید گذشته'
      if (dueDate === todayIso) return 'سررسید امروز'
      if (dueDate === tomorrow) return 'سررسید فردا'
      return ''
    },

    localIsoDate(date) {
      return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
    },

    formatGregorianDateFa(value) {
      if (!value) return '-'
      const date = new Date(`${value}T12:00:00`)
      if (Number.isNaN(date.getTime())) return value
      return new Intl.DateTimeFormat('fa-IR', { year: 'numeric', month: '2-digit', day: '2-digit' }).format(date)
    },

    formatMoneyValue(value) {
      if (value === 0) return '۰ تومان'
      if (!value) return '-'
      return Number(value || 0).toLocaleString('fa-IR') + ' تومان'
    },

    async updatePatient() {
      const missingFields = Object.entries(this.patientRequiredFields || {})
        .filter(([field, required]) => required
          && (!(field in this.activeProfileFields) || this.activeProfileFields[field])
          && !String(this.editPatient[field] ?? '').trim())
        .map(([field]) => this.columnLabels[field] || field)

      if (missingFields.length) {
        Swal.fire({ icon: 'warning', title: 'اطلاعات ناقص', text: `فیلدهای ستاره‌دار را تکمیل کنید: ${missingFields.join('، ')}`, confirmButtonText: 'تایید' })
        return
      }

      if (this.canViewPatientPhone && String(this.editPatient.phone || '').trim() && String(this.editPatient.phone).trim().length !== 11) {
        Swal.fire({ icon: 'warning', title: 'خطای شماره تماس', text: 'شماره تماس باید دقیقاً ۱۱ رقم باشد.', confirmButtonText: 'تایید' })
        return
      }

      const editedFileNumber = String(this.editPatient.file_number || '').trim()
      if (editedFileNumber !== this.originalEditFileNumber) {
        const confirmed = await this.confirmIfOversizedFileNumber(editedFileNumber)
        if (!confirmed) return
      }

      try {
        const res = await fetch(
          `/api/patients/${this.editPatient.id}`,
          {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(this.editPatient)
          }
        )
        const data = await res.json().catch(() => ({}))
        if (!res.ok) throw new Error(data.errors?.file_number?.[0] || data.message || 'ویرایش انجام نشد')

        Swal.fire({ icon: 'success', title: 'موفق', text: 'اطلاعات پرونده ویرایش شد' })
        this.showEditModal = false
        if (this.search.file_number === this.originalEditFileNumber) {
          this.search.file_number = String(this.editPatient.file_number || '').trim()
        }
        await this.performSearch()
      } catch (e) {
        Swal.fire({ icon: 'error', title: 'خطا', text: e.message || 'ویرایش انجام نشد' })
      }
    },

    async deletePatient(patient) {
      if (!patient?.id || !this.permissions.includes('patients.delete') || this.deletingPatientId) return
      const name = this.patientFullName(patient) || 'این مراجعه‌کننده'
      const number = patient.file_number ? ` با شمارهٔ ${patient.file_number}` : ''
      const confirmation = await Swal.fire({
        icon: 'warning',
        title: 'حذف پرونده؟',
        text: `آیا از حذف پروندهٔ ${name}${number} اطمینان دارید؟`,
        showCancelButton: true,
        confirmButtonText: 'بله، حذف پرونده',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#dc2626',
        reverseButtons: true
      })
      if (!confirmation.isConfirmed) return

      this.deletingPatientId = patient.id
      try {
        const response = await fetch(`/api/patients/${patient.id}`, {
          method: 'DELETE',
          headers: { Accept: 'application/json' }
        })
        const data = await response.json().catch(() => ({}))
        if (!response.ok) throw new Error(data.message || 'حذف پرونده انجام نشد.')
        this.searchResults = this.searchResults.filter(row => row.id !== patient.id)
        await Swal.fire({ icon: 'success', title: 'پرونده حذف شد', text: data.message, confirmButtonText: 'تأیید' })
      } catch (error) {
        await Swal.fire({ icon: 'error', title: 'حذف انجام نشد', text: error.message || 'دوباره تلاش کنید.' })
      } finally {
        this.deletingPatientId = null
      }
    },

    openEditModal(patient) {
      this.originalEditFileNumber = String(patient.file_number || '').trim()
      this.editPatient = {
        ...patient,
        city: patient.city || 'تهران',
        birth_date: this.patientDateForPicker(patient.birth_date),
        national_id: this.optionalPatientValue(patient.national_id),
        foreign_national_code: this.optionalPatientValue(patient.foreign_national_code),
        second_phone: this.optionalPatientValue(patient.second_phone),
        father_name: this.optionalPatientValue(patient.father_name),
        marriage_date: this.optionalPatientValue(patient.marriage_date),
        education: this.educationOptions.includes(this.optionalPatientValue(patient.education))
          ? this.optionalPatientValue(patient.education)
          : '',
        weight: this.optionalPatientValue(patient.weight),
        address: this.optionalPatientValue(patient.address),
        source: this.optionalPatientValue(patient.source),
        patient_history: this.optionalPatientValue(patient.patient_history),
        medical_history: this.optionalPatientValue(patient.medical_history)
      }
      this.selectedEditCity = this.cityOptions.find(item => item.name === this.editPatient.city) || null
      this.selectedEditSource = this.resolveChannelOption(this.editPatient.source)
      this.showEditModal = true
      if (!this.channelOptions.length && !this.channelsLoading) this.fetchChannels()
    },

    patientDateForPicker(value) {
      if (!value) return ''
      const normalized = this.toEnglishDigits(String(value).trim()).replace(/\//g, '-')
      const gregorian = moment(normalized, 'YYYY-MM-DD', true)
      if (/^(19|20)\d{2}-/.test(normalized) && gregorian.isValid()) {
        return gregorian.format('jYYYY-jMM-jDD')
      }
      return normalized
    },

    optionalPatientValue(value) {
      if (value === null || value === undefined) return ''
      const normalized = String(value).trim()
      return ['null', 'undefined'].includes(normalized.toLowerCase()) ? '' : normalized
    },

    sanitizePatientSearchRow(row = {}) {
      const sanitized = { ...row }
      ;[
        'profile_thumbnail_path',
        'profile_photo_path'
      ].forEach(key => delete sanitized[key])
      return sanitized
    },
    formatCellValue(key, value) {
      if (key === 'wallet_balance' || key === 'outstanding_debt') {
        return `${this.formatMoneyValue(value || 0)} تومان`
      }
      if (key === 'phone' || key === 'second_phone') {
        return this.displayPatientPhone(value) || '-'
      }
      if (!value) return '-'
      if (key === 'created_at' || key === 'updated_at') {
        return moment(value).format('jYYYY/jMM/jDD')
      }
      return value
    },

    parseFileNumberDigits(value) {
      const digits = String(value || '')
        .replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
        .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
        .replace(/\D+/g, '')
      if (!digits) return 0
      if (digits.length > 12) return Number.MAX_SAFE_INTEGER
      return Number(digits)
    },

    async ensureFileNumberSequenceMeta() {
      if (this.fileNumberSequenceMeta?.suspicious_threshold != null) return this.fileNumberSequenceMeta
      try {
        const res = await fetch('/api/patients/next-file-number')
        const data = await res.json()
        this.applyFileNumberSequenceMeta(data)
      } catch (e) {
        console.error(e)
      }
      return this.fileNumberSequenceMeta
    },

    applyFileNumberSequenceMeta(data = {}) {
      const sequenceNext = data.sequence_next ?? data.file_number ?? null
      const normalMax = Number(data.normal_max || 0)
      const threshold = data.suspicious_threshold != null
        ? Number(data.suspicious_threshold)
        : Math.max(normalMax + 10000, Math.max(normalMax, 1) * 10)
      this.fileNumberSequenceMeta = {
        sequence_next: sequenceNext,
        normal_max: normalMax,
        suspicious_threshold: threshold,
      }
      return this.fileNumberSequenceMeta
    },

    async confirmIfOversizedFileNumber(fileNumber) {
      const value = String(fileNumber || '').trim()
      const number = this.parseFileNumberDigits(value)
      if (!number) return true
      const meta = await this.ensureFileNumberSequenceMeta()
      const threshold = Number(meta?.suspicious_threshold || 0)
      if (!threshold || number <= threshold) return true

      const sequenceLabel = meta?.sequence_next || '—'
      const result = await Swal.fire({
        icon: 'warning',
        title: 'شماره پرونده خیلی بزرگ است',
        html: `شمارهٔ <b dir="ltr">${value}</b> خیلی بزرگ‌تر از دنبالهٔ فعلی (حدود ${sequenceLabel}) است.`
          + '<br/>شماره‌های خیلی بزرگ در شماره‌گذاری خودکار لحاظ نمی‌شوند، اما ممکن است اشتباه تایپی باشد.'
          + '<br/>آیا همین شماره ثبت شود؟',
        showCancelButton: true,
        focusCancel: true,
        confirmButtonText: 'بله، همین شماره',
        cancelButtonText: 'اصلاح شماره',
      })
      return Boolean(result.isConfirmed)
    },

    onPatientImportClosed(payload = {}) {
      this.showPatientImportWizard = false
      if (payload?.refresh) {
        this.fetchNextFileNumber()
      }
    },
    onPatientImportDone() {
      this.fetchNextFileNumber()
    },

    async submitForm() {
      const requiredFields = { ...this.patientRequiredFields, file_number: true }
      const missingFields = Object.entries(requiredFields)
        .filter(([field, required]) => required
          && (!(field in this.activeProfileFields) || this.activeProfileFields[field])
          && !String(this.form[field] ?? '').trim())
        .map(([field]) => this.columnLabels[field] || field)
      if (missingFields.length) {
        Swal.fire({ icon: 'warning', title: 'اطلاعات ناقص', text: `فیلدهای اجباری را تکمیل کنید: ${missingFields.join('، ')}`, confirmButtonText: 'متوجه شدم' })
        return
      }

      if (this.form.phone.trim() && this.form.phone.trim().length !== 11) {
        Swal.fire({ icon: 'warning', title: 'فرمت اشتباه شماره تماس', text: 'شماره تماس وارد شده باید حتماً ۱۱ رقم باشد.', confirmButtonText: 'اصلاح شماره' })
        return
      }

      try {
        const duplicate = await this.checkDuplicatePatient()
        if(duplicate.file_number_exists){
          this.fileNumberAvailability = 'taken'
          Swal.fire({ icon: 'error', title: 'شماره پرونده تکراری', text: 'این شماره پرونده قبلاً ثبت شده است؛ شماره دیگری وارد کنید.', confirmButtonText: 'اصلاح شماره' })
          return
        }
        if(duplicate.phone_exists){
          Swal.fire({ icon: 'error', title: 'شماره موبایل تکراری', text: 'این شماره موبایل قبلاً ثبت شده است', timer: 3000, showConfirmButton: false })
          return
        }

        const confirmed = await this.confirmIfOversizedFileNumber(this.form.file_number)
        if (!confirmed) return

        const res = await fetch('/api/patients', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(this.form)
        })
        const data = await res.json()

        if (res.ok) {
          const createdPatient = data.patient || { ...this.form }
          if (this.openPatientRequest?.create && this.openPatientRequest.appointmentId) {
            this.$emit('patient-file-created', {
              appointmentId: this.openPatientRequest.appointmentId,
              patient: createdPatient,
            })
          }
          const createdSearch = {
            q: '',
            file_number: String(createdPatient.file_number || this.form.file_number || '').trim(),
            phone: String(createdPatient.phone || this.form.phone || '').trim(),
            national_id: String(createdPatient.national_id || this.form.national_id || '').trim()
          }

          Swal.fire({ icon: 'success', title: 'موفق', text: 'پرونده با موفقیت ثبت شد', timer: 3000, showConfirmButton: false })
          this.resetForm()
          await this.fetchNextFileNumber()
          this.search = createdSearch
          if (createdSearch.file_number || createdSearch.phone || createdSearch.national_id) {
            await this.performSearch()
          } else {
            this.searchResults = [this.sanitizePatientSearchRow(createdPatient)]
            this.searchSearched = true
          }
          this.$nextTick(() => {
            const results = document.querySelector('.result-card')
            if (results) results.scrollIntoView({ behavior: 'smooth', block: 'start' })
          })
        } else {
          Swal.fire({ icon: 'error', title: 'خطا', text: data.message || 'خطا در ثبت پرونده', timer: 3000, showConfirmButton: false })
        }
      } catch (error) {
        Swal.fire({ icon: 'error', title: 'خطای سرور', text: 'ارتباط با سرور برقرار نشد', timer: 3000, showConfirmButton: false })
      }
    },

    async fetchNextFileNumber(){
      try{
        const res = await fetch('/api/patients/next-file-number')
        const data = await res.json()
        this.applyFileNumberSequenceMeta(data)
        this.form.file_number = data.file_number || ''
      }catch(e){ console.error(e) }
    },

    async checkDuplicatePatient(){
      const params = new URLSearchParams()
      if(this.form.phone) params.append('phone', this.form.phone)
      if(this.form.file_number) params.append('file_number', this.form.file_number)

      const res = await fetch(`/api/patients/check-duplicate?${params.toString()}`)
      return await res.json()
    },

    scheduleFileNumberCheck() {
      if (this.fileNumberCheckTimer) clearTimeout(this.fileNumberCheckTimer)
      if (!String(this.form.file_number || '').trim()) {
        this.fileNumberAvailability = 'idle'
        return
      }
      this.fileNumberAvailability = 'checking'
      this.fileNumberCheckTimer = setTimeout(() => this.checkFileNumberAvailability(), 350)
    },

    async checkFileNumberAvailability() {
      if (this.fileNumberCheckTimer) clearTimeout(this.fileNumberCheckTimer)
      const fileNumber = String(this.form.file_number || '').trim()
      if (!fileNumber) {
        this.fileNumberAvailability = 'idle'
        return true
      }
      const requestId = ++this.fileNumberCheckRequest
      this.fileNumberAvailability = 'checking'
      try {
        const params = new URLSearchParams({ file_number: fileNumber })
        const res = await fetch(`/api/patients/check-duplicate?${params.toString()}`)
        if (!res.ok) throw new Error('duplicate-check-failed')
        const data = await res.json()
        if (requestId !== this.fileNumberCheckRequest || fileNumber !== String(this.form.file_number || '').trim()) return false
        this.fileNumberAvailability = data.file_number_exists ? 'taken' : 'available'
        return !data.file_number_exists
      } catch (error) {
        if (requestId === this.fileNumberCheckRequest) this.fileNumberAvailability = 'idle'
        return false
      }
    },

    async performSearch() {
      if (this.searchLoading) return

      this.searchSearched = false
      this.searchResults = []
      this.activePatientProfile = null
      this.profileViewOpen = false

      if (!this.search.q && !this.search.file_number && !this.search.phone && !this.search.national_id) {
        Swal.fire({ icon: 'warning', title: 'اطلاعات ناقص', text: 'نام، شماره پرونده، شماره تماس یا کد ملی را وارد کنید', timer: 3000, showConfirmButton: false })
        return
      }

      const startedAt = Date.now()
      this.searchLoading = true

      try {
        const params = new URLSearchParams()
        if (this.search.q) params.append('q', this.search.q)
        if (this.search.file_number) params.append('file_number', this.search.file_number)
        if (this.search.phone) params.append('phone', this.search.phone)
        if (this.search.national_id) params.append('national_id', this.search.national_id)

        const res = await fetch(`/api/patients/search?${params.toString()}`)
        const data = await res.json()

        this.searchResults = Array.isArray(data) ? data.map(this.sanitizePatientSearchRow) : []
        this.searchSearched = true
        await this.fetchPatientAppointments()
      } catch (error) {
        console.error(error)
        Swal.fire({ icon: 'error', title: 'خطای سرور', text: 'جستجو انجام نشد', timer: 3000, showConfirmButton: false })
      } finally {
        const elapsed = Date.now() - startedAt
        if (elapsed < 450) {
          await new Promise(resolve => setTimeout(resolve, 450 - elapsed))
        }
        this.searchLoading = false
      }
    },
  }
}
</script>

<style scoped>
.patient-page {
  direction: rtl;
  min-height: 100vh;
  padding: 18px;
  background: #f6f8fa;
  font-family: "Vazir", sans-serif;
}

.card {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 18px;
  padding: 18px;
  margin-bottom: 18px;
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
}

.section-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 16px;
  border-bottom: 1px solid #edf2f7;
  padding-bottom: 12px;
}

.section-header h3 {
  margin: 0;
  font-size: 16px;
  color: #0f172a;
  font-weight: 800;
}

.section-header span {
  font-size: 12px;
  color: #64748b;
}

.patient-import-entry {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 36px;
  padding: 0 12px;
  border-radius: 11px;
  border: 1px solid #99f6e4;
  background: linear-gradient(135deg, #ecfdf5, #ecfeff);
  color: #0f766e;
  font-family: inherit;
  font-size: 12px;
  font-weight: 800;
  cursor: pointer;
  transition: transform .15s ease, box-shadow .15s ease;
}
.patient-import-entry svg {
  width: 16px;
  height: 16px;
}
.patient-import-entry:hover {
  transform: translateY(-1px);
  box-shadow: 0 8px 16px rgba(15, 118, 110, .12);
}

.create-grid,
.search-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(140px, 1fr));
  gap: 12px;
  align-items: center;
}

.search-grid {
  grid-template-columns: repeat(4, minmax(170px, 1fr));
}

input,
select {
  width: 100%;
  height: 42px;
  border: 1px solid #dbe3ea;
  border-radius: 12px;
  padding: 0 12px;
  background: #fff;
  color: #111827;
  outline: none;
  font-family: inherit;
  font-size: 13px;
  transition: 0.2s;
}

input:focus,
select:focus {
  border-color: #0f766e;
  box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.12);
}

.city-select,
.source-select {
  width: 100% !important;
  flex: initial;
  min-width: 0 !important;
  font-family: inherit;
  min-height: 42px;
  overflow: visible;
}

.field-error {
  color: #b91c1c;
  font-size: 11px;
  margin-top: -4px;
}

::v-deep(.city-select .multiselect__tags),
::v-deep(.source-select .multiselect__tags) {
  min-height: 42px;
  height: 42px;
  border: 1px solid #dbe3ea;
  border-radius: 12px;
  padding: 9px 12px 0 38px;
  font-family: inherit;
  font-size: 12px;
  overflow: hidden;
  box-sizing: border-box;
}

::v-deep(.city-select .multiselect__single),
::v-deep(.city-select .multiselect__input),
::v-deep(.city-select .multiselect__placeholder) {
  font-family: inherit;
  font-size: 12px;
  text-align: right;
  direction: rtl;
  margin: 0;
  padding: 0;
  line-height: 22px;
  white-space: nowrap;
}

::v-deep(.city-select .multiselect__single) {
  overflow: hidden;
  text-overflow: ellipsis;
  padding-left: 22px;
  padding-right: 0;
  color: #111827;
  background: transparent;
}

::v-deep(.city-select .multiselect__input) {
  width: 1px !important;
  height: 22px !important;
  min-height: 22px !important;
  border: 0 !important;
  border-radius: 0 !important;
  box-shadow: none !important;
  background: transparent !important;
  padding: 0 !important;
  margin: 0 !important;
  color: #111827;
  outline: 0 !important;
}

::v-deep(.city-select .multiselect__select) {
  position: absolute;
  display: flex;
  align-items: center;
  justify-content: center;
  height: 42px;
  width: 34px;
  left: 0;
  right: auto;
  top: 0;
  padding: 0;
  transform: none !important;
  transition: none !important;
}

::v-deep(.city-select .multiselect__select::before) {
  position: static;
  top: auto;
  left: auto;
  right: auto;
  transform: none !important;
  margin: 2px 0 0;
  border-color: #64748b transparent transparent;
}

::v-deep(.city-select.multiselect--active .multiselect__select) {
  transform: none !important;
}

::v-deep(.city-select.multiselect--active .multiselect__select::before) {
  transform: none !important;
  border-color: #0f766e transparent transparent;
}

::v-deep(.city-select.multiselect--active .multiselect__tags) {
  border-color: #0f766e;
  box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.12);
}

::v-deep(.city-select.multiselect--active .multiselect__input) {
  width: 100% !important;
}

::v-deep(.city-select .multiselect__content-wrapper) {
  direction: rtl;
  text-align: right;
  border: 1px solid #dbe3ea;
  border-radius: 12px;
  box-shadow: 0 18px 42px rgba(15, 23, 42, .16);
  margin-top: 6px;
  min-width: 220px;
  max-height: 260px !important;
  overflow-y: auto;
}

::v-deep(.city-select .multiselect__option) {
  font-family: inherit;
  font-size: 12px;
  text-align: right;
  min-height: 36px;
  line-height: 20px;
}

::v-deep(.city-select .multiselect__option--highlight) {
  background: #0f766e;
}

.primary-btn,
.secondary-btn {
  height: 42px;
  width: 150px;
  border: none;
  border-radius: 12px;
  cursor: pointer;
  font-family: inherit;
  font-weight: 700;
  transition: 0.2s;
}

.primary-btn {
  background: #0f766e;
  color: #fff;
}

.secondary-btn {
  background: #334155;
  color: #fff;
}

.secondary-btn:disabled {
  opacity: .72;
  cursor: wait;
  transform: none;
}

.search-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.btn-spinner {
  width: 15px;
  height: 15px;
  border: 2px solid rgba(255,255,255,.45);
  border-top-color: #fff;
  border-radius: 50%;
  animation: spin .75s linear infinite;
  flex: 0 0 auto;
}

.btn-spinner.dark {
  border-color: rgba(15, 118, 110, .22);
  border-top-color: #0f766e;
}

.search-loading-line {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 12px;
  color: #0f766e;
  font-size: 12px;
  font-weight: 800;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.primary-btn:hover,
.secondary-btn:not(:disabled):hover {
  opacity: 0.92;
  transform: translateY(-1px);
}

@media (max-width: 1000px) {
  .create-grid {
    grid-template-columns: repeat(2, 1fr);
  }

  .search-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 600px) {
  .create-grid,
  .search-grid {
    grid-template-columns: 1fr;
  }

  .section-header {
    align-items: flex-start;
    flex-direction: column;
  }
}

.create-card {
  overflow: visible;
}

.create-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(180px, 1fr));
  gap: 12px;
  align-items: center;
  width: 100%;
}

.create-grid input,
.create-grid select,
.create-grid textarea,
.birthdate-picker {
  width: 100% !important;
  min-width: 0 !important;
  height: 42px !important;
  border: 1px solid #dbe3ea;
  border-radius: 12px;
  padding: 0 10px;
  background: #fff;
  color: #111827;
  outline: none;
  font-family: inherit;
  font-size: 12px;
  box-sizing: border-box;
}

.create-grid textarea {
  grid-column: span 2;
  min-height: 86px;
  height: 86px !important;
  padding-top: 10px;
  resize: vertical;
  overflow: auto;
  line-height: 1.6;
}

.create-grid .primary-btn {
  width: 100%;
  min-width: 0;
  justify-self: stretch;
}

.file-number-field { position: relative; min-width: 0; padding-bottom: 17px; margin-bottom: -17px; }
.file-number-field small { position: absolute; right: 8px; bottom: 0; font-size: 9px; font-weight: 800; white-space: nowrap; }
.file-number-field.is-checking small { color: #64748b; }
.file-number-field.is-available input { border-color: #22c55e; background: #f0fdf4; }
.file-number-field.is-available small { color: #15803d; }
.file-number-field.is-taken input { border-color: #ef4444; background: #fff1f2; }
.file-number-field.is-taken small { color: #b91c1c; }
.file-number-field .file-number-availability-note { right:10px; bottom:auto; top:-7px; z-index:2; padding:0 6px; border-radius:999px; background:#fff; line-height:15px; }
.file-number-field.is-locked input { padding-left: 34px; border-color: #cbd5e1; background: #f1f5f9; color: #64748b; cursor: not-allowed; box-shadow: inset 0 0 0 1px rgba(148,163,184,.12); }
.file-number-field .file-number-lock-icon { position: absolute; left: 10px; top: 21px; width: 16px; height: 16px; transform: translateY(-50%); display:grid; place-items:center; color:#64748b; pointer-events:none; }
.file-number-field .file-number-lock-icon svg { display:block; width:16px; height:16px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }

/* wrapper خود date-picker */
.create-grid .vpd-input-group {
  min-width: 0 !important;
  width: 100% !important;
}

.create-grid .vpd-input-group input {
  width: 100% !important;
  height: 42px !important;
  border-radius: 12px !important;
  border-radius: 12px 0 0 12px;
}

@media (max-width: 1200px) {
  .create-card {
    overflow: visible;
  }

  .create-grid {
    grid-template-columns: repeat(3, minmax(170px, 1fr));
  }

  .create-grid input,
  .create-grid select,
  .create-grid textarea,
  .birthdate-picker,
  .create-grid .vpd-input-group {
    width: 100% !important;
    border-radius: 12px !important;
  }

  .create-grid .city-select {
    width: 100% !important;
    border-radius: 12px !important;
  }
}

@media (max-width: 820px) {
  .create-grid {
    grid-template-columns: repeat(2, minmax(160px, 1fr));
  }
}

@media (max-width: 560px) {
  .create-grid {
    grid-template-columns: 1fr;
  }

  .create-grid textarea {
    grid-column: span 1;
  }
}

::v-deep(.vpd-input-group label){
  border-radius: 0px 12px 12px 0 !important;
}

::v-deep(.birthdate-picker){
      border-radius: 12px 0 0 12px !important;
          height: 42px !important;
}

.result-card {
  margin-top: 24px;
  padding: 20px;
  border-radius: 18px;
  background: #ffffff;
  box-shadow: 0 12px 30px rgba(15, 118, 110, 0.08);
  border: 1px solid #e5e7eb;
}

.patient-result-cards {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 14px;
}

.patient-result-card {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 8px;
  min-width: 0;
  padding: 18px 14px 16px;
  border: 1px solid #d7e0ec;
  border-radius: 16px;
  background: #fff;
  color: #0f172a;
  text-align: center;
  box-shadow: 0 8px 20px rgba(15, 23, 42, .04);
  transition: border-color .16s ease, box-shadow .16s ease, transform .16s ease;
}

.patient-result-card.is-openable {
  cursor: pointer;
}

.patient-result-card.is-openable:hover,
.patient-result-card.is-openable:focus-visible {
  border-color: #93c5fd;
  box-shadow: 0 14px 28px rgba(37, 99, 235, .12);
  transform: translateY(-2px);
  outline: none;
}

.patient-result-card-name {
  max-width: 100%;
  overflow-wrap: anywhere;
  font-size: 14px;
  font-weight: 900;
  line-height: 1.45;
}

.patient-result-card-meta {
  max-width: 100%;
  color: #64748b;
  font-size: 12px;
  font-weight: 750;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.patient-result-card-delete {
  position: absolute;
  top: 10px;
  left: 10px;
  width: 30px;
  height: 30px;
  flex: 0 0 30px;
}

@media (max-width: 1100px) {
  .patient-result-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

@media (max-width: 820px) {
  .patient-result-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 520px) {
  .patient-result-cards { grid-template-columns: 1fr; }
}

.result-table-wrap {
  width: 100%;
  overflow-x: auto;
  border-radius: 16px;
  border: 1px solid #e5e7eb;
  background: #fff;
}

.result-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  min-width: 900px;
  font-size: 14px;
  direction: rtl;
}

.result-table thead th {
  position: sticky;
  top: 0;
  background: #878787dd;
  color: #fff;
  padding: 14px 12px;
  text-align: center;
  font-weight: 700;
  white-space: nowrap;
  border-left: 1px solid rgba(255,255,255,0.25);
}

.result-table thead th:first-child {
  border-top-right-radius: 14px;
}

.result-table thead th:last-child {
  border-top-left-radius: 14px;
  border-left: none;
}

.result-table tbody td {
  padding: 13px 12px;
  text-align: center;
  color: #334155;
  border-bottom: 1px solid #eef2f7;
  border-left: 1px solid #f1f5f9;
  white-space: nowrap;
  max-width: 220px;
  overflow: hidden;
  text-overflow: ellipsis;
}

.patient-name-cell {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  width: 100%;
}

.patient-name-cell:has(.patient-avatar.level-problematic) .patient-name-link,
.profile-hero:has(.patient-avatar.level-problematic) h1,
.patient-name:has(.level-problematic),
.problematic-customer-name {
  color: #dc2626 !important;
  font-weight: 1000 !important;
}

.patient-name-link {
  padding: 0;
  border: 0;
  background: transparent;
  color: #0f766e;
  font: inherit;
  font-weight: 800;
  cursor: pointer;
  text-decoration: underline;
  text-underline-offset: 4px;
}

.patient-name-link:hover,
.patient-name-link:focus-visible {
  color: #0891b2;
}

.patient-name-link:focus-visible {
  outline: 2px solid #22d3ee;
  outline-offset: 3px;
  border-radius: 4px;
}

.problematic-customer-check {
  width: 100%;
  height: 42px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 0 13px;
  border: 1px solid #fecaca;
  border-radius: 12px;
  background: #fff7f7;
  color: #b91c1c;
  font-size: 13px;
  font-weight: 900;
  line-height: 1;
  cursor: pointer;
  box-sizing: border-box;
  transition: border-color .18s ease, background .18s ease, box-shadow .18s ease;
}

.problematic-customer-check input,
.create-grid .problematic-customer-check input,
.edit-grid .problematic-customer-check input {
  appearance: none;
  -webkit-appearance: none;
  width: 18px !important;
  height: 18px !important;
  min-width: 18px;
  min-height: 18px;
  max-width: 18px;
  max-height: 18px;
  flex: 0 0 18px;
  margin: 0;
  padding: 0;
  border: 2px solid #f87171;
  border-radius: 6px;
  background: #fff;
  accent-color: #dc2626;
  cursor: pointer;
  box-shadow: none;
  position: relative;
  display: inline-grid;
  place-items: center;
}

.problematic-customer-check input:checked,
.create-grid .problematic-customer-check input:checked,
.edit-grid .problematic-customer-check input:checked {
  background: #dc2626;
  border-color: #dc2626;
}

.problematic-customer-check input:checked::after {
  content: "";
  width: 5px;
  height: 9px;
  border: solid #fff;
  border-width: 0 2px 2px 0;
  transform: rotate(45deg) translateY(-1px);
}

.problematic-customer-check span {
  flex: 1;
  overflow: hidden;
  text-align: right;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.problematic-customer-check:has(input:checked) {
  border-color: #f87171;
  background: #fee2e2;
  box-shadow: 0 0 0 3px rgba(220, 38, 38, .08);
}

.patient-result-avatar {
  width: 38px;
  height: 38px;
  flex: 0 0 38px;
  display: inline-grid;
  place-items: center;
  padding: 0;
  border: 2px solid #dbeafe;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, #eff6ff, #f5f3ff);
  color: #2563eb;
  font-size: 12px;
  font-weight: 900;
  cursor: pointer;
  transition: transform .15s ease, border-color .15s ease, box-shadow .15s ease;
}

.patient-result-avatar:hover {
  transform: translateY(-1px);
  border-color: #60a5fa;
  box-shadow: 0 8px 18px rgba(37, 99, 235, .18);
}
.patient-result-avatar.level-blue, .profile-photo-large.level-blue { border-color:#3b82f6; box-shadow:0 0 0 3px rgba(59,130,246,.16); }
.patient-result-avatar.level-silver, .profile-photo-large.level-silver { border-color:#94a3b8; box-shadow:0 0 0 3px rgba(148,163,184,.2); }
.patient-result-avatar.level-gold, .profile-photo-large.level-gold { border-color:#d4a72c; box-shadow:0 0 0 3px rgba(212,167,44,.2); }

.patient-result-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.patient-default-photo-icon {
  font-size: 18px;
  line-height: 1;
}

.customer-level-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 92px;
  padding: 7px 12px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 900;
  border: 1px solid transparent;
  white-space: nowrap;
}

.customer-level-badge.level-silver {
  color: #475569;
  background: #f1f5f9;
  border-color: #94a3b8;
}

.customer-level-badge.level-blue {
  color: #1d4ed8;
  background: #dbeafe;
  border-color: #bfdbfe;
}

.customer-level-badge.level-gold {
  color: #92400e;
  background: #fef3c7;
  border-color: #d4a72c;
}

.customer-level-badge.level-problematic {
  color: #b91c1c;
  background: #fee2e2;
  border-color: #fca5a5;
}

.customer-level-badge.level-empty {
  color: #64748b;
  background: #f1f5f9;
  border-color: #e2e8f0;
}

.profile-customer-level {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  flex-wrap: wrap;
  margin: 10px 0 6px;
}

.customer-level-change-btn {
  border: 1px solid #cbd5e1;
  border-radius: 999px;
  background: #fff;
  color: #0f172a;
  padding: 7px 12px;
  font-family: inherit;
  font-size: 12px;
  font-weight: 850;
  cursor: pointer;
  transition: .15s ease;
}

.customer-level-change-btn:hover {
  border-color: #60a5fa;
  color: #1d4ed8;
  box-shadow: 0 8px 18px rgba(37, 99, 235, .14);
}

.problematic-profile-toggle {
  width: auto;
  min-height: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 8px auto 4px;
  padding: 7px 12px;
  border: 1px solid #fecaca;
  border-radius: 12px;
  background: #fff7f7;
  color: #b91c1c;
  font-family: inherit;
  font-size: 11px;
  font-weight: 850;
  cursor: pointer;
  transition: .18s ease;
  user-select: none;
}

.problematic-profile-toggle input {
  width: 15px;
  height: 15px;
  margin: 0;
  accent-color: #dc2626;
  cursor: pointer;
}

.problematic-profile-toggle > span {
  line-height: 1.2;
}

.problematic-profile-toggle:hover {
  border-color: #f87171;
  background: #fee2e2;
  transform: translateY(-1px);
}

.problematic-profile-toggle.active {
  border-color: #fca5a5;
  background: #fee2e2;
  color: #991b1b;
  box-shadow: inset 0 0 0 1px rgba(220, 38, 38, .12);
}

.problematic-profile-toggle:has(input:disabled) {
  opacity: .6;
  cursor: wait;
  transform: none;
}

.open-profile-btn {
  border: 0;
  border-radius: 999px;
  padding: 9px 14px;
  background: linear-gradient(135deg, #0f766e, #0891b2);
  color: #fff;
  font-family: inherit;
  font-size: 12px;
  font-weight: 800;
  cursor: pointer;
  white-space: nowrap;
  box-shadow: 0 8px 18px rgba(8, 145, 178, .22);
  transition: transform .15s ease, box-shadow .15s ease;
}

.open-profile-btn:hover {
  transform: translateY(-1px);
  box-shadow: 0 12px 24px rgba(8, 145, 178, .28);
}

.result-table tbody td.patient-result-action-cell{min-width:190px;max-width:none;overflow:visible}
.patient-result-actions{display:flex;align-items:center;justify-content:center;gap:7px}
.delete-patient-btn{display:inline-flex;align-items:center;justify-content:center;flex:0 0 36px;width:36px;height:36px;border:1px solid #fecaca;border-radius:50%;padding:0;background:#fff1f2;color:#b91c1c;cursor:pointer}
.delete-patient-btn:hover{background:#ffe4e6;border-color:#fca5a5}
.delete-patient-btn:disabled{opacity:.55;cursor:wait}
.delete-patient-spinner{width:17px;height:17px;border:2px solid #fca5a5;border-top-color:#b91c1c;border-radius:50%;animation:delete-patient-spin .7s linear infinite}
@keyframes delete-patient-spin{to{transform:rotate(360deg)}}

.patient-profile-view {
  margin-bottom: 18px;
}

.direct-profile-loading {
  min-height: calc(100vh - 170px);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 14px;
  color: #1e3a5f;
  background: linear-gradient(145deg, #f8fbff, #eef6ff);
  border: 1px solid #dbeafe;
  border-radius: 24px;
}

.direct-profile-spinner {
  width: 42px;
  height: 42px;
  border: 4px solid #dbeafe;
  border-top-color: #2563eb;
  border-radius: 50%;
  animation: direct-profile-spin .7s linear infinite;
}

@keyframes direct-profile-spin { to { transform: rotate(360deg); } }

.profile-topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 14px;
}

.profile-topbar h2 {
  margin: 0;
  color: #0f172a;
  font-size: 20px;
  font-weight: 900;
}

.profile-back-btn {
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: #fff;
  color: #0f172a;
  padding: 10px 16px;
  font-family: inherit;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 8px 20px rgba(15, 23, 42, .06);
}

.profile-shell {
  display: grid;
  gap: 16px;
}

.profile-main-card,
.profile-history-card,
.profile-rating-card {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 22px;
  box-shadow: 0 14px 36px rgba(15, 23, 42, .06);
  overflow: hidden;
}

.profile-main-card {
  padding: 26px;
  background:
    radial-gradient(circle at top right, rgba(37, 99, 235, .08), transparent 30%),
    #fff;
}

.profile-main-layout {
  display: grid;
  grid-template-columns: minmax(230px, 290px) minmax(0, 1fr);
  align-items: center;
  gap: 28px;
  direction: rtl;
}

.profile-hero {
  position: relative;
  text-align: center;
  padding: 22px 18px;
  border: 1px solid #dbeafe;
  border-radius: 20px;
  background: rgba(248, 251, 255, .9);
}

.profile-shortcuts {
  display: grid;
  grid-template-columns: repeat(var(--shortcut-columns, 4), minmax(0, 72px));
  justify-content: center;
  gap: 6px;
  margin: 14px 0 12px;
}
.profile-shortcuts button {
  display: grid;
  justify-items: center;
  align-content: center;
  gap: 5px;
  min-width: 0;
  min-height: 58px;
  padding: 7px 2px;
  border: 1px solid #dbeafe;
  border-radius: 12px;
  background: #fff;
  color: #2563eb;
  font: inherit;
  cursor: pointer;
  transition: background-color .15s ease, border-color .15s ease;
}
.profile-shortcuts svg {
  width: 20px;
  height: 20px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.profile-shortcuts span {
  color: #334155;
  font-size: 11.5px;
  font-weight: 700;
  white-space: nowrap;
}
.profile-shortcuts button:hover { border-color: #93c5fd; background: #eff6ff; }
.profile-shortcuts button:focus-visible,
.stat-details:focus-visible { outline: 3px solid rgba(37, 99, 235, .25); outline-offset: 2px; }
.stat-details {
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: 100%;
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  cursor: pointer;
}
.stat-body .stat-details em {
  min-height: 0;
  padding: 3px 9px;
  border-radius: 99px;
  background: color-mix(in srgb, var(--stat-accent) 14%, transparent);
  color: var(--stat-accent);
  font-size: 12px;
  font-weight: 700;
}
.prescription-modal-overlay {
  z-index: 1000000;
}
.prescription-modal {
  width: min(980px, 96vw);
  max-height: 92vh;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border-radius: 22px;
  background: #fff;
  box-shadow: 0 28px 80px rgba(15, 23, 42, .35);
  direction: rtl;
}
.prescription-modal-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 18px 22px;
  background: linear-gradient(135deg, #ecfeff, #eff6ff);
  border-bottom: 1px solid #e2e8f0;
}
.prescription-modal-header span {
  color: #0f766e;
  font-size: 11px;
  font-weight: 900;
}
.prescription-modal-header h3 {
  margin: 4px 0;
  color: #0f172a;
  font-size: 22px;
}
.prescription-modal-header p {
  margin: 0;
  color: #64748b;
  font-size: 13px;
}
.prescription-modal-body {
  min-height: 320px;
  max-height: calc(92vh - 96px);
  overflow: auto;
  padding: 16px 22px 22px;
}

.profile-photo-large {
  width: 148px;
  height: 148px;
  border-radius: 50%;
  border: 5px solid #eff6ff;
  background: linear-gradient(135deg, #e0f2fe, #f5f3ff);
  display: inline-grid;
  place-items: center;
  overflow: hidden;
  padding: 0;
  cursor: pointer;
  box-shadow: 0 18px 34px rgba(15, 23, 42, .14);
}

.profile-photo-large img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.profile-photo-large span {
  font-size: 44px;
}

.profile-hero h1 {
  margin: 14px 0 4px;
  color: #0f172a;
  font-size: 24px;
  font-weight: 950;
}

.profile-hero p {
  margin: 0;
  color: #64748b;
  font-size: 13px;
}

.profile-info-grid {
  width: 100%;
  max-width: none;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin: 0;
}

.profile-unified-grid .profile-info-row.wide {
  grid-column: 1 / -1;
}

.profile-info-row strong.empty {
  color: #94a3b8;
  font-weight: 700;
}

.profile-info-row {
  display: grid;
  grid-template-columns: 38px minmax(88px, .85fr) minmax(96px, 1.15fr);
  align-items: center;
  gap: 9px;
  min-height: 72px;
  padding: 10px 12px;
  border: 1px solid #e2e8f0;
  border-radius: 15px;
  background: #fff;
  color: #334155;
  transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
}

.profile-info-row:hover {
  z-index: 1;
  border-color: #bfdbfe;
  box-shadow: 0 10px 24px rgba(15, 23, 42, .07);
  transform: translateY(-1px);
}

.profile-info-row:last-child:nth-child(odd) {
  grid-column: 1 / -1;
}

.profile-referral-card {
  display: grid;
  gap: 12px;
  margin-top: 16px;
  padding: 18px;
  border: 1px solid #e2e8f0;
  border-radius: 18px;
  background: #fff;
}

.profile-referral-list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.profile-referral-list li,
.profile-referral-total {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  min-height: 48px;
  padding: 10px 14px;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: #f8fafc;
}

.profile-referral-list b,
.profile-referral-total span {
  color: #334155;
  font-size: 14px;
}

.profile-referral-list strong,
.profile-referral-total strong {
  color: #166534;
  font-size: 15px;
}

.profile-referral-total {
  background: #f0fdf4;
  border-color: #bbf7d0;
}

.profile-info-icon {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cpath d='M12 8v4M12 16h.01'/%3E%3C/svg%3E");
  width: 32px;
  height: 32px;
  display: inline-grid;
  place-items: center;
  border-radius: 10px;
  background: #eff6ff;
  color: #1d4ed8;
  font-size: 0;
}

.profile-info-icon::before {
  content: "";
  width: 18px;
  height: 18px;
  display: block;
  background: #173f70;
  -webkit-mask: var(--profile-icon) center / contain no-repeat;
  mask: var(--profile-icon) center / contain no-repeat;
}

/* آیکون‌ها بر اساس کلید فیلد — نه ترتیب nth-child (باعث مربع سیاه می‌شد) */
.profile-info-icon[data-icon="phone"],
.profile-info-icon[data-icon="second_phone"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.4 2.1L8 9.7a16 16 0 0 0 6.3 6.3l1.3-1.3a2 2 0 0 1 2.1-.4c.8.3 1.7.5 2.6.6A2 2 0 0 1 22 16.9z'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="age"],
.profile-info-icon[data-icon="birth_date"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='3' y='4' width='18' height='17' rx='2'/%3E%3Cpath d='M8 2v4M16 2v4M3 10h18'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="city"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6M9 11h.01M15 11h.01M9 15h.01M15 15h.01'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="area"],
.profile-info-icon[data-icon="address"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M21 10c0 7-9 12-9 12S3 17 3 10a9 9 0 1 1 18 0z'/%3E%3Ccircle cx='12' cy='10' r='3'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="source"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3 11l18-7-7 18-2-8-9-3z'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="wallet_balance"],
.profile-info-icon[data-icon="financial_status"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2z'/%3E%3Cpath d='M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2M18 13h.01'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="outstanding_debt"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z'/%3E%3Cpath d='M12 9v4M12 17h.01'/%3E%3C/svg%3E");
  background: #fef2f2;
}
.profile-info-icon[data-icon="outstanding_debt"]::before {
  background: #b91c1c;
}
.profile-info-icon[data-icon="gender"],
.profile-info-icon[data-icon="father_name"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/%3E%3Ccircle cx='9' cy='7' r='4'/%3E%3Cpath d='M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="file_number"],
.profile-info-icon[data-icon="national_id"],
.profile-info-icon[data-icon="foreign_national_code"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='2' y='5' width='20' height='14' rx='2'/%3E%3Cpath d='M2 10h20M6 15h4'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="marital_status"],
.profile-info-icon[data-icon="marriage_date"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="education"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M22 10 12 5 2 10l10 5 10-5z'/%3E%3Cpath d='M6 12v5c0 1.1 2.7 3 6 3s6-1.9 6-3v-5'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="weight"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M9 6h6M8 6a4 4 0 0 0-4 4v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a4 4 0 0 0-4-4'/%3E%3Ccircle cx='12' cy='13' r='2.5'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="patient_history"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='8' r='4'/%3E%3Cpath d='M4 20a8 8 0 0 1 16 0'/%3E%3C/svg%3E");
}
.profile-info-icon[data-icon="medical_history"] {
  --profile-icon: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 2v20M2 12h20'/%3E%3C/svg%3E");
}

.profile-info-row b {
  font-size: 13px;
  color: #64748b;
  line-height: 1.6;
}

.profile-info-row strong {
  color: #0f172a;
  font-size: 14px;
  font-weight: 900;
  line-height: 1.7;
  overflow-wrap: anywhere;
}

.profile-info-row .green-value {
  color: #10b981;
}

.profile-report-card {
  position: relative;
  padding: 18px;
  border-radius: 24px;
  border: 1px solid rgba(59, 130, 246, .14);
  background:
    radial-gradient(circle at top right, rgba(59, 130, 246, .14), transparent 34%),
    linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
  box-shadow: 0 18px 42px rgba(15, 23, 42, .07);
  overflow: hidden;
}

.profile-extra-card {
  padding: 20px;
  border: 1px solid #dbeafe;
  border-radius: 22px;
  background: linear-gradient(135deg, #fff 0%, #f8fbff 100%);
  box-shadow: 0 14px 36px rgba(15, 23, 42, .05);
}

.profile-extra-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  margin-top: 14px;
}

.profile-extra-grid article {
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 68px;
  padding: 11px 12px;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: #fff;
}

.profile-extra-grid article:last-child:nth-child(3n + 1) {
  grid-column: span 3;
}

.profile-extra-grid article.wide {
  grid-column: span 3;
  align-items: flex-start;
}

.profile-extra-icon {
  width: 34px;
  height: 34px;
  flex: 0 0 34px;
  display: grid;
  place-items: center;
  border-radius: 10px;
  background: #eff6ff;
  color: #1d4ed8;
  font-size: 15px;
  font-weight: 1000;
}

.profile-extra-grid article > div { min-width: 0; display: grid; gap: 4px; }
.profile-extra-grid small { color: #64748b; font-size: 10px; font-weight: 850; }
.profile-extra-grid strong { overflow-wrap: anywhere; color: #0f172a; font-size: 13px; font-weight: 900; }
.profile-extra-grid strong.empty { color: #94a3b8; font-weight: 700; }

@media (max-width: 900px) {
  .profile-extra-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .profile-extra-grid article:last-child:nth-child(3n + 1) { grid-column: auto; }
  .profile-extra-grid article.wide { grid-column: span 2; }
}

@media (max-width: 620px) {
  .profile-extra-grid article.wide { grid-column: auto; }
  .profile-extra-card { padding: 14px; }
  .profile-extra-grid { grid-template-columns: 1fr; }
}

.profile-report-card::before {
  content: "";
  position: absolute;
  inset: 0;
  pointer-events: none;
  background-image:
    linear-gradient(rgba(148, 163, 184, .10) 1px, transparent 1px),
    linear-gradient(90deg, rgba(148, 163, 184, .10) 1px, transparent 1px);
  background-size: 28px 28px;
  opacity: .45;
}

.profile-report-card > * {
  position: relative;
  z-index: 1;
}

.profile-stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 14px;
}

.profile-stat-box {
  display: grid;
  grid-template-columns: 58px 1fr;
  align-items: center;
  gap: 13px;
  min-height: 126px;
  padding: 16px;
  border: 1px solid rgba(226, 232, 240, .9);
  border-radius: 20px;
  background: rgba(255, 255, 255, .88);
  box-shadow: 0 10px 24px rgba(15, 23, 42, .055);
  backdrop-filter: blur(8px);
  transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease;
}

.profile-stat-box:hover {
  transform: translateY(-2px);
  border-color: color-mix(in srgb, var(--stat-accent) 32%, #e2e8f0);
  box-shadow: 0 18px 32px rgba(15, 23, 42, .09);
}

.stat-chart {
  position: relative;
  width: 58px;
  height: 58px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  background:
    conic-gradient(var(--stat-accent) calc(var(--stat-percent) * 1%), #e5e7eb 0);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .75);
}

.stat-chart::before {
  content: "";
  position: absolute;
}

.stat-chart span {
  width: 42px;
  height: 42px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  background: #fff;
  color: #0f172a;
  font-size: 11px;
  font-weight: 900;
}

.stat-body {
  min-width: 0;
}

.stat-body small,
.stat-body em {
  display: block;
  color: #64748b;
  font-style: normal;
}

.stat-body small {
  font-size: 12px;
  font-weight: 800;
}

.stat-body strong {
  display: block;
  margin: 5px 0 4px;
  color: #0f172a;
  font-size: 18px;
  font-weight: 950;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.stat-body em {
  min-height: 18px;
  font-size: 11px;
}

.stat-line {
  height: 6px;
  margin-top: 10px;
  border-radius: 999px;
  background: #eef2f7;
  overflow: hidden;
}

.stat-line i {
  display: block;
  width: calc(var(--stat-percent) * 1%);
  height: 100%;
  border-radius: inherit;
  background: linear-gradient(90deg, var(--stat-accent), color-mix(in srgb, var(--stat-accent) 62%, white));
}

.profile-history-card {
  padding: 18px;
}

.profile-card-title {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 14px;
}

.profile-card-title h3 {
  margin: 0;
  color: #0f172a;
  font-size: 17px;
  font-weight: 900;
}

.profile-card-title span {
  color: #64748b;
  font-size: 12px;
}

.profile-table-wrap {
  overflow-x: auto;
}

.profile-check-alert {
  display: flex;
  align-items: center;
  gap: 9px;
  margin-bottom: 10px;
  padding: 10px 12px;
  border: 1px solid #fecaca;
  border-radius: 12px;
  background: #fff1f2;
  color: #991b1b;
  font-size: 12px;
  font-weight: 900;
}

.profile-check-alert strong {
  padding: 4px 8px;
  border-radius: 999px;
  background: #dc2626;
  color: #fff;
  font-size: 10px;
}

.profile-services-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  min-width: 1460px;
  border: 1px solid #e5e7eb;
  border-radius: 16px;
  overflow: hidden;
}

.profile-services-table th {
  position: relative;
  background: #143b67;
  color: #fff;
  padding: 10px 9px;
  font-size: 13px;
  font-weight: 900;
}

.profile-filter-head {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
}

.profile-filter-head button {
  width: 22px;
  height: 22px;
  display: grid;
  place-items: center;
  border: 1px solid rgba(255,255,255,.35);
  border-radius: 6px;
  background: rgba(255,255,255,.12);
  color: #fff;
  cursor: pointer;
  font-size: 11px;
}

.profile-services-table th.filtered-cell {
  background: #1d4ed8;
}

.profile-filter-menu {
  position: absolute;
  z-index: 20;
  top: calc(100% + 6px);
  right: 8px;
  width: 210px;
  max-height: 260px;
  overflow: auto;
  padding: 8px;
  border: 1px solid #bfdbfe;
  border-radius: 12px;
  background: #fff;
  color: #0f172a;
  box-shadow: 0 18px 42px rgba(15, 23, 42, .2);
}

.profile-filter-menu label {
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 8px 6px;
  border-radius: 8px;
  color: #475569;
  font-size: 11px;
  font-weight: 800;
  cursor: pointer;
}

.profile-filter-menu label:hover {
  background: #eff6ff;
}

.profile-filter-menu input {
  width: 14px;
  height: 14px;
  accent-color: #2563eb;
}

.profile-filter-menu button {
  width: 100%;
  margin-top: 6px;
  padding: 7px;
  border: 0;
  border-radius: 8px;
  background: #fee2e2;
  color: #b91c1c;
  font-family: inherit;
  font-size: 10px;
  font-weight: 900;
  cursor: pointer;
}

.profile-services-table td {
  padding: 14px 12px;
  text-align: center;
  border-bottom: 1px solid #eef2f7;
  border-left: 1px solid #f1f5f9;
  color: #334155;
  font-size: 13px;
}

.profile-section-list {
  display: grid;
  gap: 5px;
  min-width: 95px;
  text-align: right;
}

.profile-section-list span {
  display: block;
  white-space: nowrap;
}

.profile-date-cell {
  white-space: nowrap;
}

.profile-date-cell b {
  display: block;
  color: #0f172a;
  font-size: 12px;
  font-weight: 900;
}

.profile-date-cell small {
  display: block;
  margin-top: 2px;
  color: #64748b;
  font-size: 11px;
}

.profile-quantity-cell .profile-section-list {
  min-width: 42px;
  text-align: center;
}

.profile-quantity-cell .profile-section-list span {
  font-weight: 900;
}

.profile-check-warning-row td {
  background: #fff1f2;
  color: #7f1d1d;
}

.profile-payment-summary {
  display: inline;
}

.profile-check-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 28px;
  height: 22px;
  margin-right: 6px;
  padding: 0 7px;
  border: 1px solid #cbd5e1;
  border-radius: 999px;
  background: #f8fafc;
  color: #475569;
  font-size: 9px;
  font-weight: 1000;
  line-height: 1;
  vertical-align: middle;
}

.profile-check-icon.urgent {
  border-color: #dc2626;
  background: #dc2626;
  color: #fff;
  box-shadow: 0 0 0 4px rgba(220, 38, 38, .12), 0 8px 18px rgba(220, 38, 38, .22);
}

.profile-empty-row {
  padding: 22px !important;
  color: #64748b !important;
  background: #f8fafc;
}

.profile-services-table tr:last-child td {
  border-bottom: 0;
}

.profile-loading-line,
.profile-empty-history {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 88px;
  color: #64748b;
}

.profile-rating-card {
  padding: 0;
  overflow: hidden;
}

.profile-satisfaction-overview {
  width: 100%;
  display: grid;
  grid-template-columns: 1fr 280px;
  align-items: center;
  gap: 18px;
  padding: 18px;
  border: 0;
  background: #fff;
  font-family: inherit;
  text-align: right;
  cursor: pointer;
  transition: background-color .2s ease;
}

.profile-satisfaction-overview:hover { background: #fbfdff; }
.profile-satisfaction-overview.is-open { border-bottom: 1px solid #eef2f7; }

.rating-bars { display: grid; gap: 12px; }

.rating-bars-empty {
  margin: 0;
  color: #94a3b8;
  font-size: 12px;
}

.rating-bar-row {
  display: grid;
  grid-template-columns: minmax(120px, 1.1fr) 1fr minmax(72px, auto);
  align-items: center;
  gap: 10px;
  color: #64748b;
  font-size: 12px;
}

.rating-question-row > span {
  display: grid;
  gap: 2px;
  color: #334155;
  font-weight: 700;
  line-height: 1.35;
}

.rating-question-row > span small {
  color: #94a3b8;
  font-weight: 600;
}

.rating-question-row > b {
  display: grid;
  justify-items: end;
  gap: 2px;
  color: #0f172a;
  font-weight: 800;
  white-space: nowrap;
}

.rating-question-row > b em {
  font-style: normal;
}

.rating-question-row > b small {
  color: #94a3b8;
  font-weight: 600;
}

.rating-bar-row > div {
  height: 8px;
  overflow: hidden;
  background: #eef2f7;
  border-radius: 999px;
}

.rating-bar-row i {
  display: block;
  height: 100%;
  background: linear-gradient(90deg, #22c55e, #14b8a6);
  border-radius: inherit;
  transition: width .45s ease;
}

.rating-summary {
  text-align: center;
  border-right: 1px solid #eef2f7;
  padding-right: 18px;
}

.rating-summary h3 { margin: 0 0 8px; color: #0f172a; font-size: 16px; font-weight: 900; }
.rating-summary > strong {
  display: block;
  color: #143b67;
  font-size: 46px;
  line-height: 1;
  font-weight: 950;
}

.rating-stars { margin: 8px 0; color: #facc15; font-size: 26px; letter-spacing: 2px; }
.rating-summary p { margin: 0; color: #94a3b8; font-size: 12px; }

.profile-satisfaction-toggle {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin-top: 10px;
  color: #0f766e;
  font-size: 11px;
  font-weight: 900;
}

.profile-satisfaction-toggle i {
  font-style: normal;
  font-size: 18px;
  transition: transform .2s ease;
}

.profile-satisfaction-overview.is-open .profile-satisfaction-toggle i { transform: rotate(180deg); }
.profile-satisfaction-details { padding: 16px 18px 18px; background: #fff; }
.profile-satisfaction-list { display: grid; gap: 12px; }

.profile-satisfaction-item {
  padding: 14px;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
}

.profile-satisfaction-item > header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding-bottom: 11px;
  margin-bottom: 11px;
  border-bottom: 1px solid #e2e8f0;
}

.profile-satisfaction-item > header div {
  display: grid;
  gap: 4px;
}

.profile-satisfaction-item > header b { color: #1e293b; font-size: 13px; }
.profile-satisfaction-item > header span { color: #94a3b8; font-size: 11px; }

.profile-satisfaction-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 5px 14px;
}

.profile-satisfaction-meta em {
  color: #64748b;
  font-style: normal;
}

.profile-satisfaction-score {
  padding: 6px 10px;
  color: #047857 !important;
  background: #d1fae5;
  border-radius: 999px;
  font-weight: 900;
}

.profile-satisfaction-answers {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 9px;
}

.profile-satisfaction-answer {
  position: relative;
  display: grid;
  gap: 5px;
  padding: 11px 12px;
  background: #fff;
  border: 1px solid #eef2f7;
  border-radius: 12px;
}

.profile-satisfaction-answer.is-text { grid-column: 1 / -1; }
.profile-satisfaction-answer span { color: #64748b; font-size: 11px; }
.profile-satisfaction-answer strong { color: #0f172a; font-size: 13px; line-height: 1.8; }
.profile-satisfaction-answer small { color: #0f766e; font-size: 10px; font-weight: 800; }

.profile-satisfaction-error {
  padding: 14px;
  color: #b91c1c;
  background: #fef2f2;
  border-radius: 12px;
  text-align: center;
}

@media (max-width: 900px) {
  .profile-main-layout {
    grid-template-columns: 1fr;
    gap: 16px;
  }

  .profile-hero {
    padding: 18px;
  }

  .profile-info-grid {
    max-width: none;
    margin-right: 0;
    margin-left: 0;
  }

  .profile-satisfaction-overview { grid-template-columns: 1fr; }
  .rating-summary { border-right: 0; border-top: 1px solid #eef2f7; padding: 16px 0 0; }
  .profile-satisfaction-answers { grid-template-columns: 1fr; }
  .profile-satisfaction-answer.is-text { grid-column: auto; }
}

@media (max-width: 620px) {
  .profile-main-card {
    padding: 14px;
  }

  .profile-info-grid {
    grid-template-columns: 1fr;
  }

  .profile-info-row:last-child:nth-child(odd) {
    grid-column: auto;
  }

  .profile-satisfaction-overview { padding: 14px; }
  .profile-satisfaction-details { padding: 12px 14px 14px; }
}

.result-table tbody tr:nth-child(even) {
  background: #f8fafc;
}

.result-table tbody tr:hover {
  background: #ecfeff;
}

.result-table tbody tr:last-child td {
  border-bottom: none;
}

.empty-result {
  padding: 26px;
  text-align: center;
  color: #64748b;
  background: #f8fafc;
  border-radius: 14px;
  border: 1px dashed #cbd5e1;
  font-size: 15px;
}


.result-header{
  display:flex;
  justify-content:space-between;
  align-items:center;
}

.edit-btn{
  background:#0f766e;
  color:#fff;
  border:none;
  border-radius:10px;
  padding:10px 18px;
  cursor:pointer;
  font-weight:600;
}

.edit-btn:hover{
  background:#115e59;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.55);
  z-index: 9999;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px;
}

.customer-level-modal {
  width: min(560px, 94vw);
  background: #fff;
  border-radius: 22px;
  padding: 18px;
  box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
  direction: rtl;
}

.customer-level-help {
  padding: 14px;
  border-radius: 18px;
  background: linear-gradient(135deg, #f8fafc, #eff6ff);
  border: 1px solid #e2e8f0;
  color: #334155;
  line-height: 1.9;
  margin-bottom: 14px;
}

.customer-level-help strong {
  display: block;
  color: #0f172a;
  font-weight: 950;
  margin-bottom: 4px;
}

.customer-level-help p {
  margin: 0;
  font-size: 13px;
}

.customer-level-options {
  display: grid;
  gap: 10px;
  margin-bottom: 16px;
}

.customer-level-option {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
  border: 2px solid #e2e8f0;
  border-radius: 18px;
  background: #fff;
  padding: 14px;
  font-family: inherit;
  text-align: right;
  cursor: pointer;
  transition: .15s ease;
}

.customer-level-option span {
  font-weight: 950;
  color: #0f172a;
}

.customer-level-option small {
  color: #64748b;
  font-size: 12px;
}

.customer-level-option::before {
  content: "";
  width: 18px;
  height: 18px;
  border-radius: 50%;
  flex: 0 0 18px;
  background: var(--level-color);
  box-shadow: 0 0 0 5px color-mix(in srgb, var(--level-color) 16%, transparent);
}

.customer-level-option.is-problematic {
  --level-color: #ef4444;
}

.customer-level-option.is-blue {
  --level-color: #3b82f6;
}

.customer-level-option.is-cip {
  --level-color: #10b981;
}

.customer-level-option.active {
  border-color: var(--level-color);
  background: color-mix(in srgb, var(--level-color) 8%, white);
  box-shadow: 0 12px 28px color-mix(in srgb, var(--level-color) 18%, transparent);
}

.edit-modal {
  width: min(760px, 95vw);
  max-height: 90vh;
  overflow-y: auto;
  background: #ffffff;
  border-radius: 22px;
  padding: 24px;
  box-shadow: 0 25px 70px rgba(15, 23, 42, 0.25);
  direction: rtl;
}

.edit-modal h3 {
  margin: 0 0 20px;
  color: #0f172a;
  font-size: 20px;
  font-weight: 800;
}

.edit-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.edit-grid input,
.edit-grid select,
.edit-grid textarea {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  border: 1px solid #dbe3ea;
  border-radius: 12px;
  padding: 12px 14px;
  font-size: 14px;
  background: #f8fafc;
  outline: none;
}

.edit-grid select {
  height: 45px;
  padding-block: 0;
  line-height: normal;
}

.edit-file-number-field{display:grid;gap:5px;min-width:0}
.edit-file-number-field small{color:#64748b;font-size:10px;line-height:1.6}
.edit-file-number-field input:not([readonly]){border-color:#93c5fd;background:#eff6ff}
.edit-file-number-field input[readonly]{color:#64748b;cursor:not-allowed}

.edit-grid .vpd-input-group {
  width: 100% !important;
  min-width: 0 !important;
}

::v-deep(.edit-grid .vpd-input-group input) {
  width: 100% !important;
  height: 45px !important;
  box-sizing: border-box;
  background: #f8fafc;
}

.edit-grid .city-select {
  width: 100% !important;
  flex: initial;
  min-height: 42px;
}

::v-deep(.edit-grid .city-select .multiselect__tags) {
  background: #f8fafc;
}

.edit-grid textarea {
  min-height: 100px;
  resize: vertical;
  grid-column: span 2;
}

.edit-grid input:focus,
.edit-grid select:focus,
.edit-grid textarea:focus {
  border-color: #0f766e;
  background: #ffffff;
  box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.12);
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 22px;
}

@media (max-width: 700px) {
  .edit-grid {
    grid-template-columns: 1fr;
  }

  .edit-grid textarea {
    grid-column: span 1;
  }
}

input::placeholder,
select option:first-child {
  color: #6b7280;
}
input::-webkit-input-placeholder { color: currentColor; opacity: 0.6; }

/* استایل‌های اختصاصی پاپ‌آپ کیف پول */
.wallet-btn {
  background-color: #0284c7;
  color: #ffffff;
  border: none;
  padding: 6px 12px;
  border-radius: 6px;
  cursor: pointer;
  font-weight: bold;
  transition: background 0.2s;
}
.wallet-btn:hover {
  background-color: #0369a1;
}

.profile-info-row.profile-debt-warning {
  border: 1px solid #fca5a5;
  background: #fff1f2;
  box-shadow: 0 7px 18px rgba(220, 38, 38, .12);
}
.profile-info-row.profile-debt-warning b,
.profile-info-row.profile-debt-warning strong {
  color: #b91c1c;
}

.media-btn {
  background: #7c3aed;
  color: #fff;
  border: none;
  border-radius: 10px;
  padding: 10px 16px;
  cursor: pointer;
  font-weight: 800;
  font-family: inherit;
}

.media-btn:hover {
  background: #6d28d9;
}

.media-overlay {
  align-items: stretch;
  /* Must sit above the application navigation (2147483642). */
  z-index: 2147483645;
}

.media-modal {
  width: min(1180px, 96vw);
  max-height: 92vh;
  overflow: hidden;
  background: #fff;
  border-radius: 18px;
  box-shadow: 0 28px 80px rgba(15, 23, 42, .28);
  display: flex;
  flex-direction: column;
  direction: rtl;
}

/* فیلدهای تقویم صفحه‌ی پشت مودال در بعضی صفحات z-index سراسری بزرگی دارند. */
.edit-modal-overlay {
  z-index: 2147483100;
}

.media-header,
.media-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 16px 18px;
  border-bottom: 1px solid #e5e7eb;
}

.media-header h3,
.media-header p {
  margin: 0;
}

.media-header p {
  margin-top: 5px;
  color: #64748b;
  font-size: 12px;
}

.media-patient-head {
  display: flex;
  align-items: center;
  gap: 14px;
}

.profile-crop-overlay {
  position: fixed;
  /* Teleported to body and kept above gallery/compare overlays. */
  z-index: 2147483647;
  inset: 0;
  display: grid;
  place-items: center;
  padding: 20px;
  background: rgba(15, 23, 42, .78);
  backdrop-filter: blur(8px);
}

.profile-crop-modal {
  width: min(470px, 100%);
  padding: 20px;
  border-radius: 22px;
  background: #fff;
  box-shadow: 0 30px 80px rgba(0, 0, 0, .32);
}

.profile-crop-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; margin-bottom: 16px; }
.profile-crop-header h3 { margin: 0 0 5px; color: #0f172a; font-size: 18px; }
.profile-crop-header p { margin: 0; color: #64748b; font-size: 11px; }
.profile-crop-close { width: 40px; height: 40px; border: 0; border-radius: 11px; background: #f1f5f9; color: #475569; font-size: 25px; cursor: pointer; }

.profile-crop-stage {
  position: relative;
  width: min(320px, 78vw);
  aspect-ratio: 1;
  margin: 0 auto;
  overflow: hidden;
  border: 2px solid #fff;
  border-radius: 50%;
  box-shadow: 0 0 0 1px rgba(15, 23, 42, .12);
  background: #111827;
  touch-action: none;
  cursor: grab;
  user-select: none;
}
.profile-crop-stage.dragging { cursor: grabbing; }
.profile-crop-stage > img { position: absolute; top: 50%; left: 50%; height: 100%; width: auto; max-width: none; pointer-events: none; transform-origin: center; }
.profile-crop-stage > img.portrait { width: 100%; height: auto; }
.profile-face-guide { position: absolute; inset: 0; opacity: .34; pointer-events: none; }
.face-head { position: absolute; top: 20%; left: 38%; width: 24%; height: 31%; border: 1px dashed #fff; border-radius: 48%; }
.face-shoulders { position: absolute; left: 24%; bottom: 14%; width: 52%; height: 29%; border: 1px dashed #fff; border-bottom: 0; border-radius: 50% 50% 0 0; }
.profile-crop-help { margin: 13px 0 10px; color: #64748b; font-size: 11px; line-height: 1.8; text-align: center; }
.profile-crop-zoom { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 10px; color: #64748b; font-size: 10px; }
.profile-crop-zoom input { width: 100%; accent-color: #2563eb; }
.profile-crop-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
.profile-crop-actions button { min-height: 40px; border: 0; border-radius: 11px; padding: 0 16px; font-family: inherit; font-size: 11px; font-weight: 800; cursor: pointer; }
.profile-crop-actions .primary-btn { background: #2563eb; color: #fff; }
.profile-crop-actions .secondary-btn { background: #eaf2ff; color: #1d4ed8; }
.profile-crop-actions button:disabled { opacity: .55; cursor: wait; }
.angle-photo-adjust-modal { width: min(520px, 100%); }
.angle-photo-adjust-stage {
  position: relative;
  width: min(360px, 82vw);
  aspect-ratio: 4 / 5;
  margin: 0 auto;
  overflow: hidden;
  border: 2px solid #2563eb;
  border-radius: 18px;
  background: #0f172a;
  box-shadow: 0 14px 38px rgba(15, 23, 42, .2);
  touch-action: none;
  cursor: grab;
  user-select: none;
}
.angle-photo-adjust-stage.dragging { cursor: grabbing; }
.angle-photo-adjust-stage > img {
  position: absolute;
  top: 50%;
  left: 50%;
  width: 100%;
  height: 100%;
  max-width: none;
  object-fit: contain;
  object-position: center;
  transform-origin: center;
  pointer-events: none;
}
.angle-photo-adjust-frame {
  position: absolute;
  inset: 12px;
  border: 1px dashed rgba(255, 255, 255, .8);
  border-radius: 12px;
  pointer-events: none;
  box-shadow: 0 0 0 999px rgba(15, 23, 42, .12);
}
.angle-photo-nudge {
  display: flex;
  justify-content: center;
  gap: 8px;
  margin: 0 0 13px;
  direction: ltr;
}
.angle-photo-nudge button {
  width: 43px;
  height: 40px;
  border: 1px solid #bfdbfe;
  border-radius: 11px;
  background: #eff6ff;
  color: #1d4ed8;
  font: 900 20px/1 Arial, sans-serif;
  cursor: pointer;
}
.angle-photo-nudge button:active { transform: translateY(1px); background: #dbeafe; }
.profile-photo-picker {
  position: relative;
  width: 72px;
  height: 72px;
  flex: 0 0 72px;
  display: grid;
  place-items: center;
  border: 3px solid #e0f2fe;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, #eff6ff, #f5f3ff);
  color: #2563eb;
  font-size: 22px;
  font-weight: 900;
  cursor: pointer;
  box-shadow: 0 12px 24px rgba(37, 99, 235, .14);
}

.profile-photo-picker input {
  display: none;
}

.profile-photo-picker img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.profile-avatar-placeholder {
  width: 100%;
  height: 100%;
  display: grid;
  place-items: center;
  gap: 2px;
}

.avatar-icon {
  font-size: 30px;
  line-height: 1;
}

.profile-avatar-placeholder em {
  border-radius: 999px;
  padding: 2px 8px;
  background: #2563eb;
  color: #fff;
  font-size: 10px;
  font-style: normal;
  font-weight: 900;
}

.profile-photo-picker small {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  background: rgba(15, 23, 42, .45);
  color: #fff;
}

.media-toolbar {
  padding: 10px 18px;
  background: #f8fafc;
}

.media-back {
  width: auto;
  padding: 0 16px;
}

.media-all-btn {
  width: auto;
  height: 38px;
  border: 1px solid #c7d2fe;
  border-radius: 12px;
  background: #eef2ff;
  color: #4338ca;
  padding: 0 14px;
  cursor: pointer;
  font-family: inherit;
  font-size: 12px;
  font-weight: 900;
  white-space: nowrap;
  transition: .2s;
}

.media-all-btn.active {
  background: #4338ca;
  border-color: #4338ca;
  color: #fff;
}

.media-all-btn:hover {
  transform: translateY(-1px);
  box-shadow: 0 8px 18px rgba(67, 56, 202, .18);
}

.media-compare-btn {
  width: auto;
  height: 38px;
  border: 1px solid #bfdbfe;
  border-radius: 12px;
  background: linear-gradient(135deg, #2563eb, #38bdf8);
  color: #fff;
  padding: 0 14px;
  cursor: pointer;
  font-family: inherit;
  font-size: 12px;
  font-weight: 900;
  white-space: nowrap;
  box-shadow: 0 9px 20px rgba(37, 99, 235, .2);
  transition: .2s ease;
}

.media-compare-btn:hover {
  transform: translateY(-1px);
  box-shadow: 0 12px 24px rgba(37, 99, 235, .26);
}

.media-compare-btn:disabled {
  opacity: .65;
  cursor: wait;
  transform: none;
}

.media-path {
  flex: 1;
  color: #64748b;
  font-size: 12px;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.media-path button {
  border: 0;
  background: transparent;
  color: #0f766e;
  cursor: pointer;
  font-family: inherit;
  font-weight: 800;
}

.media-layout {
  display: grid;
  grid-template-columns: 390px minmax(0, 1fr);
  min-height: 0;
  flex: 1;
}

.media-layout.comparison-layout {
  grid-template-columns: minmax(0, 1fr);
}

.comparison-layout .media-content {
  padding: 22px;
}

.comparison-layout .angle-upload-panel {
  padding: 22px;
}

.comparison-layout .angle-guide,
.comparison-layout .angle-dropzone,
.comparison-layout .angle-dropzone.filled img,
.comparison-layout .angle-dropzone.filled :deep(.loading-image) {
  min-height: 380px;
}

.media-side {
  border-left: 1px solid #e5e7eb;
  background: #fbfdff;
  padding: 16px;
  overflow-y: auto;
  overflow-x: hidden;
}

.folder-create,
.upload-card {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 14px;
  border: 1px solid #e5edf7;
  border-radius: 14px;
  background: #fff;
  margin-bottom: 14px;
}

.upload-card label,
.service-picker strong {
  color: #334155;
  font-size: 12px;
  font-weight: 900;
}

.media-meta-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}

.upload-card textarea {
  width: 100%;
  min-height: 82px;
  border: 1px solid #dbe3ea;
  border-radius: 12px;
  padding: 10px;
  resize: vertical;
  font-family: inherit;
}

.feature-check {
  display: flex;
  align-items: center;
  gap: 8px;
}

.feature-check input,
.service-group input {
  width: auto;
  height: auto;
  accent-color: #7c3aed;
}

.service-picker {
  display: flex;
  flex-direction: column;
  gap: 8px;
  max-height: 210px;
  overflow-y: auto;
  border: 1px solid #edf2f7;
  border-radius: 12px;
  padding: 10px;
}

.service-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.service-group > span {
  color: #0f766e;
  font-size: 12px;
  font-weight: 900;
}

.service-group label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  color: #475569;
}

.guided-folder-create strong,
.service-folder-create strong,
.guided-folder-note strong {
  color: #0f172a;
  font-size: 13px;
  font-weight: 900;
}

.guided-folder-create {
  position: relative;
  gap: 11px;
  padding: 16px;
  overflow: hidden;
  border-color: #dbeafe;
  border-radius: 18px;
  background:
    radial-gradient(circle at 100% 0, rgba(20, 184, 166, .12), transparent 42%),
    linear-gradient(145deg, #ffffff, #f8fbff);
  box-shadow: 0 10px 28px rgba(15, 23, 42, .06);
}

.guided-folder-create::after {
  content: '';
  position: absolute;
  top: -34px;
  left: -34px;
  width: 90px;
  height: 90px;
  border-radius: 50%;
  background: rgba(59, 130, 246, .07);
  pointer-events: none;
}

.guided-folder-create > strong {
  display: flex;
  align-items: center;
  gap: 9px;
  margin-bottom: 2px;
  font-size: 14px;
}

.guided-folder-create > strong::before {
  content: '▣';
  width: 34px;
  height: 34px;
  flex: 0 0 34px;
  display: grid;
  place-items: center;
  border-radius: 11px;
  background: linear-gradient(135deg, #0f766e, #14b8a6);
  color: #fff;
  font-size: 17px;
  box-shadow: 0 7px 16px rgba(15, 118, 110, .22);
}

.guided-folder-create > button {
  position: relative;
  width: 100%;
  min-height: 48px;
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 11px;
  padding: 0 14px;
  border-radius: 14px;
  text-align: right;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
}

.guided-folder-create > button::before {
  width: 28px;
  height: 28px;
  flex: 0 0 28px;
  display: grid;
  place-items: center;
  border-radius: 9px;
  font-size: 15px;
}

.guided-folder-create > button:first-of-type {
  border: 1px solid #0f766e;
  background: linear-gradient(135deg, #0f766e, #0d9488);
  color: #fff;
  box-shadow: 0 8px 18px rgba(15, 118, 110, .18);
}

.guided-folder-create > button:first-of-type::before {
  content: '✓';
  background: rgba(255, 255, 255, .18);
  color: #fff;
}

.guided-folder-create > button:nth-of-type(2) {
  border: 1px solid #bfdbfe;
  background: linear-gradient(135deg, #eff6ff, #f8fbff);
  color: #1e3a8a;
  box-shadow: 0 7px 18px rgba(37, 99, 235, .09);
}

.guided-folder-create > button:nth-of-type(2)::before {
  content: '▦';
  background: linear-gradient(135deg, #2563eb, #3b82f6);
  color: #fff;
  font-size: 17px;
  box-shadow: 0 5px 12px rgba(37, 99, 235, .22);
}

.guided-folder-create > button:nth-of-type(2):hover:not(:disabled) {
  border-color: #93c5fd;
  background: linear-gradient(135deg, #dbeafe, #eff6ff);
  color: #1d4ed8;
}

.guided-folder-create > button:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 11px 22px rgba(15, 23, 42, .13);
}

.guided-folder-create > button:focus-visible {
  outline: 3px solid rgba(59, 130, 246, .2);
  outline-offset: 2px;
}

.guided-folder-create > button:disabled {
  cursor: wait;
  opacity: .55;
}

.guided-folder-create p,
.service-folder-create p,
.guided-folder-note p {
  margin: 0;
  color: #64748b;
  font-size: 12px;
  line-height: 1.8;
}

.specific-date-create {
  display: grid;
  gap: 8px;
  margin-top: 2px;
  padding: 11px;
  border: 1px solid #dbeafe;
  border-radius: 13px;
  background: rgba(239, 246, 255, .7);
}

.service-folder-picker {
  display: grid;
  gap: 9px;
  padding: 10px;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  background: #f8fafc;
}

.media-inventory-head{display:flex;align-items:center;justify-content:space-between;gap:10px}.media-inventory-head strong{color:#0f172a;font-size:12px;font-weight:1000}.media-inventory-head span{padding:3px 8px;border-radius:999px;background:#e2e8f0;color:#64748b;font-size:10px;font-weight:900}.media-inventory-tree{display:flex;flex-direction:column;gap:5px;max-height:260px;overflow:auto;padding:3px}.media-tree-node{min-height:40px;display:flex;align-items:center;gap:7px;padding:0 9px;padding-right:calc(9px + (var(--tree-depth) * 14px));border:1px solid transparent;border-radius:10px;background:#fff;color:#334155;font-family:inherit;text-align:right;cursor:pointer;transition:.16s}.media-tree-node:hover{background:#f1f5f9}.media-tree-node.active{background:#eaf3ff;color:#1d4ed8;border-color:#bfdbfe}.media-tree-node.leaf.active i{background:#2563eb;box-shadow:0 0 0 3px #bfdbfe}.media-selected-services{display:flex;flex-wrap:wrap;gap:6px}.media-selected-services button{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border:1px solid #bfdbfe;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.media-selected-services button span{color:#64748b;font-size:13px;line-height:1}.media-selected-services button:hover{border-color:#fca5a5;background:#fef2f2;color:#b91c1c}.media-tree-toggle{width:15px;height:15px;flex:0 0 15px;position:relative}.media-tree-toggle::before{content:"";position:absolute;inset:5px;border-top:4px solid #94a3b8;border-right:3px solid transparent;border-left:3px solid transparent;transition:.16s}.media-tree-toggle.open::before{transform:rotate(90deg)}.media-tree-node.leaf .media-tree-toggle::before{opacity:0}.media-tree-node b{min-width:0;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px;font-weight:1000}.media-tree-node i{width:7px;height:7px;flex:0 0 7px;border-radius:50%;background:#cbd5e1}.media-tree-node em{min-width:28px;height:28px;display:grid;place-items:center;margin-right:auto;border-radius:999px;background:#eef2f7;color:#64748b;font-size:11px;font-style:normal;font-weight:900}.media-section-required{display:grid;gap:5px;padding:12px;border:1px dashed #cbd5e1;border-radius:10px;background:#fff;color:#64748b;text-align:center}.media-section-required strong{color:#0f172a;font-size:12px}.media-section-required span{font-size:10px;line-height:1.8}

.setup-step-title {
  display: flex;
  align-items: center;
  gap: 7px;
  color: #334155;
  font-size: 12px;
  font-weight: 900;
}

.setup-step-title b {
  width: 24px;
  height: 24px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #2563eb;
  color: #fff;
}

.section-choice-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.service-folder-btn {
  width: 100%;
  border: 1px solid #dbeafe;
  border-radius: 10px;
  padding: 9px 10px;
  background: #eff6ff;
  color: #1d4ed8;
  font-family: inherit;
  font-size: 12px;
  font-weight: 800;
  text-align: right;
  cursor: pointer;
}

.service-folder-btn:hover {
  background: #dbeafe;
}

.service-folder-btn.active {
  border-color: #2563eb;
  background: #dbeafe;
  box-shadow: 0 0 0 2px rgba(37, 99, 235, .12);
}

.shared-upload-setup {
  display: grid;
  gap: 12px;
  margin-top: 6px;
  padding: 16px;
  border: 1px solid #c7d2fe;
  border-radius: 16px;
  background: linear-gradient(180deg, #fff 0%, #f8fbff 100%);
  min-width: 0;
  box-shadow: 0 10px 26px rgba(37, 99, 235, .08);
}

.shared-upload-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px;
  padding-bottom: 12px;
  border-bottom: 1px solid #e2e8f0;
}

.shared-upload-head > div,
.angle-common-meta {
  display: grid;
  gap: 5px;
}

.shared-upload-head strong,
.angle-common-meta > strong {
  color: #0f172a;
  font-size: 13px;
  font-weight: 900;
}

.shared-upload-head small,
.angle-common-meta > small {
  color: #64748b;
  font-size: 11px;
  line-height: 1.7;
}

.shared-setup-close {
  width: 28px;
  height: 28px;
  flex: 0 0 28px;
  border: 0;
  border-radius: 50%;
  background: #fee2e2;
  color: #dc2626;
  cursor: pointer;
  font-size: 18px;
  transition: transform .15s ease, background .15s ease;
}

.shared-setup-close:hover {
  background: #fecaca;
  transform: rotate(90deg);
}

.shared-tags-head {
  align-items: stretch;
  flex-direction: column;
}

.shared-tags-head input {
  width: 100%;
  box-sizing: border-box;
}

.shared-tag-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  min-height: 34px;
}

.shared-tag-toolbar > span {
  color: #64748b;
  font-size: 11px;
  font-weight: 800;
}

.shared-tag-toolbar > span b {
  display: inline-grid;
  min-width: 22px;
  height: 22px;
  place-items: center;
  margin-left: 4px;
  border-radius: 999px;
  background: #2563eb;
  color: #fff;
}

.shared-tag-toolbar > div {
  display: flex;
  gap: 6px;
}

.shared-tag-toolbar button {
  padding: 6px 9px;
  border: 1px solid #dbeafe;
  border-radius: 8px;
  background: #eff6ff;
  color: #1d4ed8;
  cursor: pointer;
  font-family: inherit;
  font-size: 10px;
  font-weight: 900;
}

.shared-tag-toolbar button:last-child {
  border-color: #fee2e2;
  background: #fff1f2;
  color: #dc2626;
}

.shared-tag-toolbar button:disabled {
  opacity: .45;
  cursor: default;
}

.angle-tag-options.shared-tag-options {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  max-height: 230px;
  padding: 4px 3px 4px 6px;
  overflow-y: auto;
  scrollbar-width: thin;
  scrollbar-color: #93c5fd #eff6ff;
}

.angle-tag-options.shared-tag-options::-webkit-scrollbar {
  width: 7px;
}

.angle-tag-options.shared-tag-options::-webkit-scrollbar-track {
  border-radius: 999px;
  background: #eff6ff;
}

.angle-tag-options.shared-tag-options::-webkit-scrollbar-thumb {
  border-radius: 999px;
  background: #93c5fd;
}

.angle-tag-options.shared-tag-options label {
  min-width: 0;
  min-height: 42px;
  justify-content: flex-start;
  padding: 8px 10px;
  border-radius: 10px;
  overflow: hidden;
}

.angle-tag-options.shared-tag-options label span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.angle-tag-options.shared-tag-options label input {
  width: 16px;
  height: 16px;
  flex: 0 0 16px;
}

.shared-meta-grid {
  display: grid;
  grid-template-columns: minmax(120px, .45fr) minmax(200px, 1fr);
  gap: 10px;
}

.shared-meta-grid select,
.shared-meta-grid textarea {
  width: 100%;
  min-height: 42px;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  padding: 9px 11px;
  background: #fff;
  font-family: inherit;
  box-sizing: border-box;
}

.shared-meta-grid textarea {
  min-height: 70px;
  resize: vertical;
}

.shared-upload-setup .shared-meta-grid {
  grid-template-columns: 1fr;
}

.shared-upload-setup > .no-consent-check {
  align-items: flex-start;
  padding: 10px 11px;
  border: 1px solid #fecaca !important;
  border-radius: 10px;
  background: #fff7f7 !important;
  color: #b91c1c !important;
  font-size: 11px;
  font-weight: 800;
  line-height: 1.7;
}

.shared-upload-setup > .no-consent-check input {
  margin-top: 3px;
}

.shared-setup-submit {
  width: 100%;
}

.shared-tags-required {
  color: #dc2626;
  font-size: 11px;
  font-weight: 800;
  text-align: center;
}

.empty-sections-guide {
  display: grid;
  gap: 10px;
  color: #64748b;
  font-size: 12px;
  line-height: 1.8;
}

.upload-btn {
  width: 100%;
}

.angle-upload-panel {
  margin-bottom: 16px;
  padding: 16px;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 14px 34px rgba(15, 23, 42, .06);
}

.angle-upload-overlay {
  position: fixed;
  inset: 0;
  z-index: 100000;
  display: grid;
  place-items: center;
  padding: 20px;
  background: rgba(15, 23, 42, .58);
  backdrop-filter: blur(4px);
}

.angle-upload-loader-card {
  min-width: 260px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  padding: 28px 32px;
  border-radius: 20px;
  background: #fff;
  color: #0f172a;
  box-shadow: 0 24px 60px rgba(15, 23, 42, .3);
}

.angle-upload-loader-card strong {
  font-size: 16px;
  font-weight: 900;
}

.angle-upload-loader-card small {
  color: #64748b;
  font-size: 12px;
  font-weight: 700;
}

.angle-upload-spinner {
  width: 48px;
  height: 48px;
  border: 5px solid #dbeafe;
  border-top-color: #2563eb;
  border-radius: 50%;
  animation: spin .75s linear infinite;
}

.angle-panel-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding-bottom: 14px;
  border-bottom: 1px solid #eef2f7;
}

.angle-panel-head h4 {
  margin: 0 0 6px;
  color: #0f172a;
  font-size: 18px;
  font-weight: 900;
}

.angle-panel-head p {
  margin: 0;
  color: #64748b;
  font-size: 12px;
  font-weight: 700;
}

.angle-progress {
  min-width: 150px;
  display: grid;
  gap: 7px;
  color: #2563eb;
  font-size: 12px;
  font-weight: 900;
  text-align: left;
}

.angle-progress div {
  height: 8px;
  border-radius: 999px;
  background: #e2e8f0;
  overflow: hidden;
}

.angle-progress i {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: #22c55e;
}

.angle-service-tags {
  display: grid;
  gap: 12px;
  margin-top: 14px;
  padding: 14px;
  border: 1px solid #dbeafe;
  border-radius: 14px;
  background: #f8fbff;
}

.angle-service-tags.collapsed {
  padding: 0;
  border-color: #dbeafe;
  background: #fff;
  overflow: hidden;
}

.angle-settings-summary {
  width: 100%;
  min-height: 68px;
  display: grid;
  grid-template-columns: 42px minmax(0, 1fr) auto 24px;
  align-items: center;
  gap: 11px;
  padding: 11px 13px;
  border: 0;
  border-radius: 12px;
  background: linear-gradient(135deg, #eff6ff, #f8fafc);
  color: #334155;
  cursor: pointer;
  font-family: inherit;
  text-align: right;
}

.angle-settings-icon {
  width: 42px;
  height: 42px;
  display: grid;
  place-items: center;
  border-radius: 12px;
  background: #2563eb;
  color: #fff;
  font-size: 19px;
  box-shadow: 0 7px 16px rgba(37, 99, 235, .24);
}

.angle-settings-summary-text {
  min-width: 0;
  display: grid;
  gap: 4px;
}

.angle-settings-summary-text strong {
  color: #0f172a;
  font-size: 13px;
  font-weight: 900;
}

.angle-settings-summary-text small {
  overflow: hidden;
  color: #64748b;
  font-size: 11px;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.angle-settings-summary-text .settings-needed {
  color: #dc2626;
}

.angle-settings-action {
  padding: 7px 10px;
  border: 1px solid #bfdbfe;
  border-radius: 9px;
  background: #fff;
  color: #1d4ed8;
  font-size: 10px;
  font-weight: 900;
}

.angle-settings-summary > b {
  color: #64748b;
  font-size: 18px;
  transition: transform .2s ease;
}

.angle-settings-summary > b.open {
  transform: rotate(180deg);
}

.angle-settings-content {
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(320px, .85fr);
  align-items: stretch;
  gap: 14px;
  padding-top: 6px;
  animation: angleSettingsIn .18s ease-out;
}

.angle-settings-block {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 15px;
  border: 1px solid #e2e8f0;
  border-radius: 13px;
  background: #fff;
}

.angle-settings-content .angle-tags-head {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(190px, 260px);
  align-items: center;
}

.angle-settings-content .angle-tags-head input {
  width: 100%;
  box-sizing: border-box;
}

.angle-settings-content .angle-tag-options {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-content: start;
  gap: 8px;
  max-height: 180px;
  overflow-y: auto;
  padding: 3px;
}

.angle-settings-content .angle-tag-options label {
  min-width: 0;
  min-height: 42px;
  justify-content: flex-start;
  padding: 8px 11px;
  border-radius: 10px;
}

.angle-settings-content .angle-tag-options label span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.angle-settings-content .angle-tag-options input {
  width: 16px;
  height: 16px;
  flex: 0 0 16px;
}

.angle-settings-content .angle-common-meta {
  padding-top: 15px;
  border-top: 1px solid #e2e8f0;
}

.angle-settings-content .shared-meta-grid {
  grid-template-columns: 1fr;
}

.angle-settings-content .angle-common-checks {
  margin-top: auto;
}

.angle-settings-content .no-consent-check {
  width: 100%;
  padding: 10px 11px;
  border: 1px solid #fecaca;
  border-radius: 10px;
  background: #fff7f7;
  color: #b91c1c;
  line-height: 1.6;
}

.angle-settings-done {
  grid-column: 1 / -1;
  justify-self: end;
  padding: 9px 16px;
  border: 0;
  border-radius: 9px;
  background: #2563eb;
  color: #fff;
  cursor: pointer;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
}

@media (max-width: 900px) {
  .angle-settings-content {
    grid-template-columns: 1fr;
  }

  .angle-settings-content .angle-tags-head {
    grid-template-columns: 1fr;
  }

  .angle-settings-done {
    width: 100%;
  }
}

.angle-settings-done:disabled {
  opacity: .5;
  cursor: not-allowed;
}

@keyframes angleSettingsIn {
  from { opacity: 0; transform: translateY(-5px); }
  to { opacity: 1; transform: translateY(0); }
}

.angle-tags-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.angle-tags-head > div {
  display: grid;
  gap: 4px;
}

.angle-tags-head strong { color: #0f172a; font-size: 13px; font-weight: 900; }
.angle-tags-head strong b { color: #dc2626; }
.angle-tags-head small { color: #64748b; font-size: 11px; font-weight: 700; }

.angle-tags-head input {
  width: 240px;
  height: 38px;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  padding: 0 11px;
  background: #fff;
  font-family: inherit;
  outline: none;
}

.angle-tag-options {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  max-height: 118px;
  overflow-y: auto;
}

.angle-tag-options label {
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 7px 11px;
  border: 1px solid #dbe3ea;
  border-radius: 999px;
  background: #fff;
  color: #475569;
  font-size: 11px;
  font-weight: 800;
  cursor: pointer;
}

.angle-tag-options label.selected {
  border-color: #2563eb;
  background: #eff6ff;
  color: #1d4ed8;
}

.angle-tag-options input { accent-color: #2563eb; }
.angle-tags-empty {
  width: 100%;
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 12px;
  color: #94a3b8;
  text-align: center;
}

.angle-tags-empty span {
  font-size: 11px;
  font-weight: 900;
}

.angle-tags-empty button {
  min-height: 28px;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 0;
  border: 0;
  background: transparent;
  color: #2563eb;
  cursor: pointer;
  font-family: inherit;
  font-size: 12px;
  font-weight: 900;
}

.angle-tags-empty button b {
  width: 18px;
  height: 18px;
  display: inline-grid;
  place-items: center;
  border-radius: 50%;
  background: #eff6ff;
  color: #2563eb;
  font-size: 15px;
  line-height: 1;
}

.angle-tags-empty button:hover {
  color: #1d4ed8;
  text-decoration: underline;
}

.angle-common-meta {
  padding-top: 12px;
  border-top: 1px dashed #bfdbfe;
}

.angle-common-checks {
  display: flex;
  flex-wrap: wrap;
  gap: 10px 18px;
}

.angle-common-checks .feature-check {
  color: #334155;
  font-size: 12px;
  font-weight: 800;
}

.angle-workspace {
  display: grid;
  grid-template-columns: 260px minmax(0, 1fr);
  gap: 16px;
  padding-top: 16px;
}

.angle-list {
  display: grid;
  gap: 8px;
}

.angle-row {
  width: 100%;
  min-height: 64px;
  display: grid;
  grid-template-columns: 34px minmax(0, 1fr) auto;
  align-items: center;
  gap: 8px;
  padding: 9px;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  background: #fff;
  color: #334155;
  font-family: inherit;
  text-align: right;
  cursor: pointer;
}

.angle-row.active {
  border-color: #2563eb;
  background: #eff6ff;
}

.angle-row.done {
  border-color: #bbf7d0;
  background: #f0fdf4;
}

.angle-row strong,
.angle-row small {
  grid-column: 2;
  min-width: 0;
}

.angle-row strong {
  color: #0f172a;
  font-size: 12px;
  font-weight: 900;
}

.angle-row small {
  color: #64748b;
  font-size: 11px;
}

.angle-row em {
  grid-column: 3;
  grid-row: 1 / span 2;
  padding: 4px 8px;
  border-radius: 999px;
  background: #f1f5f9;
  color: #64748b;
  font-size: 10px;
  font-style: normal;
  font-weight: 900;
}

.angle-row.done em {
  background: #dcfce7;
  color: #15803d;
}

.angle-row.required:not(.done) {
  border-color: #fb7185;
  background: #fff1f2;
  box-shadow: inset 0 0 0 1px rgba(225, 29, 72, .08);
}

.angle-row.required:not(.done) em {
  background: #e11d48;
  color: #fff;
}

.beauty-required-photo-notice {
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 11px 13px;
  border: 1px solid #fecdd3;
  border-radius: 13px;
  background: linear-gradient(135deg, #fff1f2, #fff7ed);
  color: #9f1239;
}

.beauty-required-photo-notice > span {
  width: 30px;
  height: 30px;
  flex: 0 0 30px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #e11d48;
  color: #fff;
  font: 900 18px/1 Arial, sans-serif;
}

.beauty-required-photo-notice > div { display: grid; gap: 3px; }
.beauty-required-photo-notice strong { font-size: 12px; font-weight: 900; }
.beauty-required-photo-notice small { color: #be123c; font-size: 10px; font-weight: 700; line-height: 1.7; }

.angle-mini {
  grid-row: 1 / span 2;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: linear-gradient(135deg, #c7d2fe, #eff6ff);
  border: 2px solid #2563eb;
  position: relative;
}

.angle-mini::after {
  content: "";
  position: absolute;
  right: 5px;
  top: 7px;
  width: 8px;
  height: 12px;
  border-radius: 50%;
  background: #94a3b8;
}

.angle-stage-card {
  display: grid;
  grid-template-columns: minmax(240px, .9fr) minmax(260px, 1fr);
  gap: 14px;
  align-items: stretch;
}

.angle-guide {
  min-height: 310px;
  border: 1px solid #e5e7eb;
  border-radius: 16px;
  background: linear-gradient(180deg, #f8fafc, #fff);
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 16px;
  padding: 16px;
}

.angle-guide-tab-static {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 34px;
  padding: 0 14px;
  border-radius: 999px;
  background: #0f766e;
  color: #fff;
  font-size: 12px;
  font-weight: 800;
}

.angle-guide-tabs {
  display: flex;
  align-self: center;
  gap: 5px;
  padding: 4px;
  border: 1px solid #e2e8f0;
  border-radius: 11px;
  background: #fff;
}

.angle-guide-tabs button {
  border: 0;
  border-radius: 8px;
  padding: 7px 12px;
  background: transparent;
  color: #64748b;
  font-family: inherit;
  font-size: 11px;
  font-weight: 800;
  cursor: pointer;
}

.angle-guide-tabs button.active {
  background: #eff6ff;
  color: #2563eb;
}

.face-orbit {
  height: 210px;
  display: flex;
  align-items: center;
  justify-content: center;
  perspective: 680px;
  border-radius: 50%;
  background: radial-gradient(circle, #eaf1ff, #fff 68%);
}

.face-model {
  width: 112px;
  height: 148px;
  position: relative;
  transform-style: preserve-3d;
  transition: transform .35s ease;
}

.face-model span {
  position: absolute;
  display: block;
}

.face-model .head {
  inset: 10px 0 0;
  border-radius: 48% 48% 44% 44%;
  background: linear-gradient(#fde3cf, #f9d3ba);
  box-shadow: 0 10px 26px rgba(15, 23, 42, .14), inset -8px 0 14px rgba(15, 23, 42, .05);
}

.face-model .hair {
  right: -3px;
  left: -3px;
  top: 0;
  height: 58px;
  border-radius: 60px 60px 28px 28px;
  background: linear-gradient(#5b3b28, #43291b);
  z-index: 2;
}

.face-model .ear {
  top: 64px;
  width: 14px;
  height: 24px;
  border-radius: 50%;
  background: #f2c2a3;
  z-index: 0;
}

.face-model .ear.left {
  left: -8px;
}

.face-model .ear.right {
  right: -8px;
}

.face-model .eye {
  top: 70px;
  width: 14px;
  height: 9px;
  border-radius: 50%;
  background: #fff;
  z-index: 3;
}

.face-model .eye.left {
  left: 28px;
}

.face-model .eye.right {
  right: 28px;
}

.face-model .nose {
  left: 50%;
  top: 82px;
  width: 10px;
  height: 22px;
  transform: translateX(-50%) translateZ(18px);
  border-radius: 7px;
  background: #efc09e;
  z-index: 4;
}

.face-model .mouth {
  left: 50%;
  top: 116px;
  width: 28px;
  height: 8px;
  transform: translateX(-50%);
  border-radius: 0 0 14px 14px;
  background: #d98a72;
  z-index: 4;
}

.top-angle-guide {
  position: relative;
  width: 100%;
  height: 100%;
}

.head-top {
  position: absolute;
  left: 50%;
  top: 42%;
  width: 105px;
  height: 105px;
  border-radius: 50%;
  background: radial-gradient(circle at 50% 72%, #cbd5e1 0 24%, #64748b 25% 100%);
  box-shadow: 0 8px 20px rgba(15, 23, 42, .16);
  transition: transform .35s ease;
}

.head-top::after {
  content: "";
  position: absolute;
  left: 50%;
  bottom: -15px;
  transform: translateX(-50%);
  border-right: 11px solid transparent;
  border-left: 11px solid transparent;
  border-top: 18px solid #94a3b8;
}

.camera-icon {
  position: absolute;
  left: 50%;
  bottom: 4px;
  z-index: 2;
  transform: translateX(-50%);
  color: #2563eb;
  font-size: 31px;
}

.camera-beam {
  position: absolute;
  left: 50%;
  bottom: 24px;
  width: 0;
  height: 0;
  transform: translateX(-50%);
  border-right: 58px solid transparent;
  border-left: 58px solid transparent;
  border-bottom: 132px solid rgba(37, 99, 235, .08);
}

.angle-current {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 7px;
  text-align: center;
}

.angle-current strong {
  color: #0f172a;
  font-size: 15px;
  font-weight: 900;
}

.angle-current span {
  color: #64748b;
  font-size: 12px;
  font-weight: 800;
}

.angle-dropzone {
  min-height: 310px;
  border: 2px dashed #cbd5e1;
  border-radius: 16px;
  background: #fbfdff;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 10px;
  padding: 18px;
  text-align: center;
  cursor: pointer;
  color: #64748b;
  overflow: hidden;
  position: relative;
}

.angle-dropzone input {
  display: none;
}

.angle-dropzone > b:first-of-type {
  width: 58px;
  height: 58px;
  display: grid;
  place-items: center;
  border-radius: 16px;
  background: #eff6ff;
  color: #2563eb;
  font-size: 28px;
}

.angle-dropzone strong {
  color: #0f172a;
  font-size: 15px;
  font-weight: 900;
}

.angle-dropzone small {
  color: #94a3b8;
  font-size: 12px;
  font-weight: 700;
}

.angle-dropzone.filled {
  border: 0;
  padding: 0;
  background: #0f172a;
}

.angle-dropzone.dragging {
  border-color: #2563eb;
  background: #eff6ff;
}

.angle-dropzone.filled img,
.angle-dropzone.filled :deep(.loading-image) {
  width: 100%;
  height: 100%;
  min-height: 310px;
  object-fit: contain;
  object-position: center;
  display: block;
}
.angle-dropzone.filled :deep(.loading-image) {
  object-fit: unset;
}

.angle-check {
  position: absolute;
  top: 12px;
  left: 12px;
  width: 34px;
  height: 34px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #22c55e;
  color: #fff;
  font-size: 18px;
  box-shadow: 0 8px 18px rgba(22, 163, 74, .3);
}

.angle-replace {
  position: absolute;
  right: 12px;
  bottom: 12px;
  left: 82px;
  min-height: 44px;
  display: grid;
  place-items: center;
  padding: 10px 12px;
  border-radius: 12px;
  background: rgba(255, 255, 255, .94);
  color: #0f172a;
  font-size: 12px;
  font-weight: 900;
}

.angle-remove {
  position: absolute;
  left: 12px;
  bottom: 18px;
  z-index: 3;
  min-width: 58px;
  height: 32px;
  border: 0;
  border-radius: 10px;
  padding: 0 12px;
  background: rgba(220, 38, 38, .94);
  color: #fff;
  font-family: inherit;
  font-size: 10px;
  font-weight: 900;
  cursor: pointer;
}

.angle-finish-btn {
  margin-right: auto;
  border: 0;
  border-radius: 11px;
  padding: 10px 18px;
  background: linear-gradient(135deg, #22c55e, #16a34a);
  color: #fff;
  font-family: inherit;
  font-size: 12px;
  font-weight: 900;
  box-shadow: 0 6px 16px rgba(22, 163, 74, .24);
  cursor: pointer;
}

.angle-actions {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  gap: 8px;
  padding-top: 2px;
}

.angle-nav-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.angle-nav-btn {
  width: 46px;
  min-width: 46px;
  height: 42px;
  padding: 0;
  font-family: Arial, sans-serif;
  font-size: 25px;
  font-weight: 900;
  line-height: 1;
}

.media-angle-badge {
  width: fit-content;
  max-width: 100%;
  padding: 4px 8px;
  border-radius: 999px;
  background: #ecfdf5;
  color: #047857;
  font-size: 11px;
  font-weight: 900;
}

.media-content {
  position: relative;
  padding: 16px;
  overflow-y: auto;
  background: #f6f8fb;
}

.media-loading {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 12px;
  color: #0f766e;
  font-size: 12px;
  font-weight: 800;
}

.media-list-search {
  position: sticky;
  top: 0;
  z-index: 4;
  display: flex;
  align-items: center;
  gap: 8px;
  margin: -2px 0 14px;
  padding: 10px;
  border: 1px solid #dbeafe;
  border-radius: 14px;
  background: rgba(255, 255, 255, .96);
  box-shadow: 0 10px 24px rgba(15, 23, 42, .06);
}

.media-list-search span {
  color: #2563eb;
  font-size: 21px;
  font-weight: 900;
}

.media-list-search input {
  flex: 1;
  min-height: 38px;
  border: 0;
  outline: 0;
  background: transparent;
  font-family: inherit;
}

.media-list-search button {
  width: 30px;
  height: 30px;
  border: 0;
  border-radius: 50%;
  background: #fee2e2;
  color: #dc2626;
  cursor: pointer;
  font-size: 18px;
  font-weight: 900;
}

.folder-grid,
.media-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}

.folder-tile {
  position: relative;
  min-height: 86px;
  border: 1px solid #dbeafe;
  border-radius: 14px;
  background: #eff6ff;
  color: #1e3a8a;
  cursor: pointer;
  font-family: inherit;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.folder-delete-btn {
  position: absolute;
  top: 6px;
  left: 6px;
  width: 24px;
  height: 24px;
  border-radius: 8px;
  display: grid;
  place-items: center;
  color: #94a3b8;
  background: transparent;
  transition: color .15s, background .15s;
}

.folder-delete-btn svg {
  width: 15px;
  height: 15px;
  fill: currentColor;
}

.folder-delete-btn:hover,
.folder-delete-btn:focus-visible {
  color: #dc2626;
  background: #fee2e2;
  outline: none;
}

.folder-delete-btn.is-loading {
  opacity: .5;
  pointer-events: none;
}

.folder-icon {
  width: 34px;
  height: 24px;
  border-radius: 5px;
  background: #60a5fa;
  position: relative;
}

.folder-icon::before {
  content: "";
  position: absolute;
  right: 5px;
  top: -6px;
  width: 16px;
  height: 8px;
  border-radius: 4px 4px 0 0;
  background: #93c5fd;
}

.folder-tile.no-consent-folder {
  border: 2px solid #ef4444;
  background: #fff1f2;
  color: #b91c1c;
  box-shadow: 0 8px 20px rgba(220, 38, 38, .12);
}

.folder-tile.no-consent-folder .folder-icon,
.folder-tile.no-consent-folder .folder-icon::before {
  background: #ef4444;
}

.folder-consent-warning {
  padding: 3px 7px;
  border-radius: 999px;
  background: #dc2626;
  color: #fff;
  font-size: 9px;
  font-weight: 900;
}

.folder-context-backdrop {
  position: fixed;
  inset: 0;
  z-index: 10020;
}

.folder-context-menu {
  position: fixed;
  width: 190px;
  padding: 8px;
  border: 1px solid #fecaca;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 18px 45px rgba(15, 23, 42, .22);
}

.folder-context-menu strong {
  display: block;
  padding: 5px 8px 9px;
  overflow: hidden;
  color: #475569;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.folder-context-menu button {
  width: 100%;
  padding: 10px 12px;
  border: 0;
  border-radius: 8px;
  background: #fff1f2;
  color: #dc2626;
  cursor: pointer;
  font-family: inherit;
  font-weight: 900;
  text-align: right;
}

.folder-context-menu button:hover {
  background: #fee2e2;
}

.compare-overlay {
  z-index: 2147483646;
  padding: 22px;
  background: rgba(15, 23, 42, .64);
  backdrop-filter: blur(8px);
}

.compare-modal {
  width: min(1120px, 96vw);
  max-height: 90vh;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid rgba(255, 255, 255, .72);
  border-radius: 22px;
  background: #f8fafc;
  direction: rtl;
  box-shadow: 0 30px 90px rgba(15, 23, 42, .34);
}

.compare-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 16px 18px;
  border-bottom: 1px solid #e2e8f0;
  background: #fff;
}

.compare-head h3 {
  margin: 0 0 4px;
  color: #0f172a;
  font-size: 18px;
  font-weight: 1000;
}

.compare-head p {
  margin: 0;
  color: #64748b;
  font-size: 11px;
  font-weight: 800;
}

.compare-back-btn {
  min-height: 38px;
  padding: 0 14px;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  background: #fff;
  color: #334155;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  cursor: pointer;
}

.compare-back-btn:hover {
  border-color: #0f766e;
  background: #f0fdfa;
  color: #0f766e;
}

.compare-single-view {
  min-height: 0;
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 16px;
  overflow: hidden;
}

.compare-pair-card {
  min-height: 0;
  flex: 1;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid #dbeafe;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 12px 28px rgba(15, 23, 42, .07);
}

.compare-pair-title {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 11px 13px;
  border-bottom: 1px solid #eef2f7;
}

.compare-pair-title strong {
  color: #0f172a;
  font-size: 13px;
  font-weight: 1000;
}

.compare-pair-title span {
  overflow: hidden;
  color: #64748b;
  font-size: 10px;
  font-weight: 800;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.compare-photo-grid {
  min-height: 0;
  flex: 1;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1px;
  background: #e2e8f0;
}

.compare-photo-grid figure {
  position: relative;
  min-height: 420px;
  margin: 0;
  overflow: hidden;
  background: #0f172a;
}

.compare-photo-grid figure b {
  position: absolute;
  z-index: 2;
  top: 12px;
  right: 12px;
  padding: 6px 12px;
  border-radius: 999px;
  background: rgba(255, 255, 255, .92);
  color: #0f172a;
  font-size: 11px;
  font-weight: 1000;
  box-shadow: 0 6px 16px rgba(15, 23, 42, .18);
}

.compare-download-btn {
  position: absolute;
  z-index: 2;
  top: 12px;
  left: 12px;
  height: 30px;
  display: inline-flex;
  align-items: center;
  padding: 0 11px;
  border: 1px solid rgba(191, 219, 254, .9);
  border-radius: 9px;
  background: rgba(239, 246, 255, .94);
  color: #1d4ed8;
  font-size: 10px;
  font-weight: 1000;
  text-decoration: none;
  box-shadow: 0 6px 16px rgba(15, 23, 42, .18);
}

.compare-download-btn:hover { background: #dbeafe; }

.compare-photo-grid img,
.compare-photo-grid :deep(.loading-image) {
  width: 100%;
  height: 100%;
  max-height: min(62vh, 620px);
  min-height: 420px;
  display: block;
  object-fit: contain;
}
.compare-photo-grid :deep(.loading-image) {
  object-fit: unset;
}

.compare-photo-grid figure.empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 13px;
  background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
}

.compare-missing-message {
  max-width: 260px;
  color: #475569;
  font-size: 13px;
  font-weight: 900;
  line-height: 1.9;
  text-align: center;
}

.compare-upload-missing {
  height: 42px;
  padding: 0 22px;
  border: 0;
  border-radius: 12px;
  background: #2563eb;
  color: #fff;
  font-family: inherit;
  font-size: 12px;
  font-weight: 1000;
  cursor: pointer;
  box-shadow: 0 10px 22px rgba(37, 99, 235, .24);
}

.compare-nav {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  flex: 0 0 auto;
}

.compare-nav button {
  height: 38px;
  min-width: 86px;
  border: 1px solid #dbeafe;
  border-radius: 12px;
  background: #fff;
  color: #1d4ed8;
  font-family: inherit;
  font-size: 12px;
  font-weight: 900;
  cursor: pointer;
}

.compare-nav button:disabled {
  opacity: .45;
  cursor: not-allowed;
}

.compare-nav span {
  min-width: 58px;
  color: #64748b;
  font-size: 11px;
  font-weight: 900;
  text-align: center;
}

.compare-state {
  min-height: 260px;
  display: grid;
  place-items: center;
  gap: 10px;
  padding: 24px;
  color: #64748b;
  text-align: center;
}

.media-item {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 14px;
  overflow: hidden;
  box-shadow: 0 10px 24px rgba(15, 23, 42, .05);
  transition: .2s;
}

.media-item:hover {
  border-color: #c7d2fe;
  box-shadow: 0 12px 26px rgba(67, 56, 202, .1);
}

.media-item.no-consent-media {
  border: 3px solid #ef4444;
  box-shadow: 0 10px 28px rgba(220, 38, 38, .2);
}

.angle-dropzone.no-consent-photo {
  border: 3px solid #ef4444;
  box-shadow: 0 0 0 5px rgba(239, 68, 68, .12);
}

.no-consent-check{border-color:#fecaca!important;background:#fff1f2!important;color:#b91c1c!important}.no-consent-badge{position:absolute;right:8px;bottom:8px;z-index:5;padding:5px 8px;border:1px solid #fecaca;border-radius:8px;background:rgba(153,27,27,.92);color:#fff;font-size:9px;font-weight:900;box-shadow:0 3px 12px rgba(127,29,29,.3)}

.media-preview {
  position: relative;
  aspect-ratio: 4 / 3;
  overflow: hidden;
  background: #0f172a;
}

.media-preview img,
.media-preview video,
.media-preview :deep(.loading-image) {
  width: 100%;
  height: 100%;
  object-fit: contain;
  object-position: center;
  display: block;
}
.media-preview :deep(.loading-image) {
  object-fit: unset;
}

.media-preview.is-image img,
.media-preview.is-image :deep(.loading-image) {
  cursor: zoom-in;
}

.star-btn {
  position: absolute;
  top: 8px;
  left: 8px;
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 50%;
  background: rgba(15, 23, 42, .55);
  color: #fff;
  cursor: pointer;
  font-size: 18px;
  line-height: 34px;
}

.star-btn.active {
  background: #f59e0b;
  color: #fff;
}

.star-btn:disabled {
  cursor: wait;
  opacity: .82;
}

.star-btn.loading {
  font-size: 12px;
  letter-spacing: 0;
}

.media-delete-btn {
  position: absolute;
  right: 8px;
  top: 8px;
  min-width: 46px;
  height: 30px;
  border: 0;
  border-radius: 999px;
  background: rgba(220, 38, 38, .92);
  color: #fff;
  cursor: pointer;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  box-shadow: 0 8px 18px rgba(220, 38, 38, .24);
}

.media-delete-btn:hover {
  background: #b91c1c;
}

.media-delete-btn:disabled {
  cursor: wait;
  opacity: .8;
}

.media-info {
  padding: 11px;
  display: flex;
  flex-direction: column;
  gap: 5px;
}

.media-info strong {
  color: #111827;
  font-size: 12px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.media-info span,
.media-info small {
  color: #64748b;
  font-size: 11px;
}

.media-path-label {
  width: fit-content;
  max-width: 100%;
  padding: 4px 8px;
  border-radius: 999px;
  background: #f1f5f9;
  color: #475569;
  font-size: 11px;
  font-style: normal;
  line-height: 1.6;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.media-info p {
  color: #334155;
  font-size: 12px;
  line-height: 1.7;
  margin: 0;
}

.media-audit {
  padding-top: 6px;
  border-top: 1px solid #f1f5f9;
}

.media-edit-btn {
  height: 34px;
  border: 1px solid #dbeafe;
  border-radius: 10px;
  background: #eff6ff;
  color: #1d4ed8;
  cursor: pointer;
  font-family: inherit;
  font-size: 12px;
  font-weight: 900;
  transition: .2s;
}

.media-edit-btn:hover {
  background: #dbeafe;
}

.media-file-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 7px; margin-top: 3px; }
.media-file-actions .media-edit-btn { width: 100%; }
.media-download-btn {
  height: 34px;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 1px solid #bbf7d0;
  border-radius: 10px;
  background: #f0fdf4;
  color: #15803d;
  font-size: 11px;
  font-weight: 900;
  text-decoration: none;
}
.media-download-btn:hover { background: #dcfce7; }

.media-edit-overlay {
  z-index: 2147483646;
}

.media-edit-modal {
  width: min(820px, 94vw);
  max-height: 90vh;
  overflow: hidden;
  background: #fff;
  border-radius: 18px;
  box-shadow: 0 28px 80px rgba(15, 23, 42, .3);
  direction: rtl;
  display: flex;
  flex-direction: column;
}

.media-edit-body {
  display: grid;
  grid-template-columns: minmax(260px, 340px) minmax(0, 1fr);
  gap: 16px;
  padding: 16px;
  overflow-y: auto;
  background: #f8fafc;
}

.media-edit-preview {
  border: 1px solid #e5e7eb;
  border-radius: 14px;
  overflow: hidden;
  background: #0f172a;
  aspect-ratio: 4 / 3;
  align-self: start;
}

.media-edit-preview img,
.media-edit-preview video,
.media-edit-preview :deep(.loading-image) {
  width: 100%;
  height: 100%;
  object-fit: contain;
  object-position: center;
  display: block;
}
.media-edit-preview :deep(.loading-image) {
  object-fit: unset;
}

.media-viewer-overlay {
  position: fixed;
  z-index: 2147483647;
  inset: 0;
  display: grid;
  place-items: center;
  padding: 18px;
  background: rgba(2, 6, 23, .94);
  backdrop-filter: blur(8px);
}

.media-viewer-modal {
  width: min(1280px, 100%);
  height: min(92vh, 940px);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid rgba(255, 255, 255, .16);
  border-radius: 18px;
  background: #020617;
  box-shadow: 0 30px 90px rgba(0, 0, 0, .55);
}

.media-viewer-modal > header {
  min-height: 54px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 8px 14px;
  border-bottom: 1px solid rgba(255, 255, 255, .12);
  color: #f8fafc;
}

.media-viewer-modal > header strong {
  min-width: 0;
  overflow: hidden;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.media-viewer-modal > header button {
  width: 38px;
  height: 38px;
  flex: 0 0 auto;
  border: 1px solid rgba(255, 255, 255, .14);
  border-radius: 10px;
  background: rgba(255, 255, 255, .1);
  color: #fff;
  cursor: pointer;
  font-family: inherit;
  font-size: 25px;
}

.media-viewer-stage {
  min-height: 0;
  flex: 1;
  display: grid;
  place-items: center;
  padding: 12px;
  overflow: auto;
}

.media-viewer-stage img,
.media-viewer-stage :deep(.loading-image) {
  width: 100%;
  height: 100%;
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
  object-position: center;
}
.media-viewer-stage :deep(.loading-image) {
  object-fit: unset;
  min-height: min(70vh, 720px);
}

.media-edit-form {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.media-edit-form label {
  color: #334155;
  font-size: 12px;
  font-weight: 900;
}

.media-edit-form textarea {
  width: 100%;
  min-height: 100px;
  border: 1px solid #dbe3ea;
  border-radius: 12px;
  padding: 10px;
  resize: vertical;
  font-family: inherit;
}

.media-edit-form .modal-actions {
  margin-top: 8px;
}

.media-empty {
  padding: 36px;
  text-align: center;
  border: 1px dashed #cbd5e1;
  border-radius: 14px;
  color: #64748b;
  background: #fff;
}

@media (max-width: 900px) {
  .media-layout {
    grid-template-columns: 1fr;
  }

  .media-side {
    border-left: 0;
    border-bottom: 1px solid #e5e7eb;
    max-height: 360px;
  }

  .angle-workspace,
  .angle-stage-card {
    grid-template-columns: 1fr;
  }

  .angle-panel-head,
  .angle-actions {
    align-items: stretch;
    flex-direction: column;
  }

  .angle-progress {
    min-width: 0;
    width: 100%;
  }

  .media-toolbar {
    flex-wrap: wrap;
  }

  .media-path {
    order: 3;
    flex-basis: 100%;
  }

  .compare-overlay {
    padding: 10px;
  }

  .compare-photo-grid {
    grid-template-columns: 1fr;
  }

  .compare-photo-grid figure,
  .compare-photo-grid img {
    min-height: 240px;
  }
}

.wallet-modal {
  background: linear-gradient(180deg, #fff 0%, #fbfdff 100%);
  padding: 24px;
  border: 1px solid rgba(255,255,255,.8);
  border-radius: 24px;
  width: min(1180px, calc(100vw - 32px));
  box-shadow: 0 32px 90px rgba(15, 23, 42, .34);
}
.wallet-modal-overlay {
  z-index: 2147483646;
  padding: 16px;
  backdrop-filter: blur(5px);
}
.wallet-modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  border-bottom: 1px solid #e5e7eb;
  padding-bottom: 12px;
  margin-bottom: 16px;
}
.wallet-modal-header h3 {
  margin: 0;
  color: #1f2937;
  font-size: 22px;
}
.close-btn {
  background: none;
  border: none;
  font-size: 24px;
  color: #9ca3af;
  cursor: pointer;
}
.close-btn:hover {
  color: #ef4444;
}
.balance-box {
  background-color: #f0fdf4;
  border: 1px solid #bbf7d0;
  padding: 12px;
  border-radius: 8px;
  margin: 16px 0;
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.balance-amount {
  color: #16a34a;
  font-size: 1.1rem;
}
.wallet-input-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin-bottom: 20px;
}
.wallet-input-group input {
  padding: 10px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  font-size: 1rem;
}
.wallet-actions {
  display: flex;
  gap: 12px;
  justify-content: flex-end;
}

.wallet-modal .wallet-content{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.wallet-modal .patient-name{grid-column:1/-1;margin:0;padding:2px 2px 8px;color:#475569}.wallet-modal .balance-box,.wallet-modal .wallet-expiry-banner,.wallet-modal .wallet-reward-total{box-sizing:border-box;min-height:76px;margin:0;padding:14px 16px;border-radius:15px}.wallet-modal .balance-box{background:linear-gradient(135deg,#ecfdf5,#f0fdf4);box-shadow:0 7px 18px rgba(22,163,74,.07)}.wallet-modal .wallet-expiry-banner{display:flex;flex-direction:column;justify-content:center;gap:6px;background:linear-gradient(135deg,#fffbeb,#fff7ed);font-size:11px;line-height:1.7}.wallet-reward-total{display:flex;flex-direction:column;justify-content:center;gap:6px;border:1px solid #bfdbfe;background:linear-gradient(135deg,#eff6ff,#eef2ff);color:#1e40af}.wallet-reward-total strong{font-size:18px}.wallet-modal .wallet-input-group{grid-column:1/-1;margin:4px 0 0;padding:14px;border:1px solid #e2e8f0;border-radius:15px;background:#fff}.wallet-modal .wallet-input-group input{height:44px;border-radius:10px;background:#f8fafc;font-family:inherit}.wallet-reward-report{margin:20px 0;padding:17px;border:1px solid #dbeafe;border-radius:18px;background:#fff;box-shadow:0 8px 24px rgba(37,99,235,.05)}.wallet-reward-report>header{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:13px}.wallet-reward-report>header strong{color:#172554;font-size:15px}.wallet-reward-report>header small{color:#64748b;font-size:10px}.wallet-reward-table-wrap{overflow:auto;border:1px solid #e2e8f0;border-radius:14px}.wallet-reward-table{width:100%;min-width:1080px;border-collapse:separate;border-spacing:0;font-size:11px}.wallet-reward-table th,.wallet-reward-table td{padding:12px 10px;border-bottom:1px solid #eef2f7;text-align:right;white-space:nowrap}.wallet-reward-table th{position:sticky;top:0;z-index:1;background:#f1f5f9;color:#475569;font-size:10px}.wallet-reward-table tbody tr:nth-child(even){background:#fbfdff}.wallet-reward-table tbody tr:hover{background:#eff6ff}.wallet-reward-table td:nth-child(7){color:#15803d;font-weight:900}.wallet-reward-table td:last-child{color:#2563eb;font-weight:800}.wallet-reward-table tbody tr:last-child td{border-bottom:0}

.wallet-report{margin-top:18px;border-top:1px solid #e2e8f0;padding-top:14px}.wallet-report-head{display:flex;align-items:center;justify-content:space-between;gap:10px}.wallet-report-head button{padding:6px 10px;border:1px solid #bfdbfe;border-radius:8px;background:#eff6ff;color:#1d4ed8;font-family:inherit;font-weight:800;cursor:pointer}.wallet-report-list{max-height:310px;display:grid;gap:8px;margin-top:10px;overflow:auto}.wallet-report-list>p{padding:16px;color:#64748b;text-align:center}.wallet-report-list article{display:grid;gap:5px;padding:10px;border:1px solid #e2e8f0;border-right:4px solid #ef4444;border-radius:10px;background:#fff}.wallet-report-list article.deposit{border-right-color:#22c55e}.wallet-report-list article>div{display:flex;align-items:center;justify-content:space-between}.wallet-report-list article.deposit>div strong{color:#15803d}.wallet-report-list article.withdraw>div strong{color:#b91c1c}.wallet-report-list article span{color:#334155;font-size:12px}.wallet-report-list article small{color:#94a3b8;font-size:11px}.wallet-report-list details{padding-top:5px;border-top:1px dashed #cbd5e1;color:#475569;font-size:11px}.wallet-report-list summary{cursor:pointer;font-weight:900}.wallet-report-list details div{padding:4px 0}
.deposit-btn {
  background-color: #16a34a;
  color: white;
  border: none;
  padding: 10px 16px;
  border-radius: 6px;
  cursor: pointer;
  font-weight: bold;
}
.deposit-btn:hover { background-color: #15803d; }
.withdraw-btn {
  background-color: #dc2626;
  color: white;
  border: none;
  padding: 10px 16px;
  border-radius: 6px;
  cursor: pointer;
  font-weight: bold;
}
.withdraw-btn:hover { background-color: #b91c1c; }
.wallet-modal{max-height:min(92vh,940px);overflow:auto}.wallet-expiry-banner{border:1px solid #fde68a;color:#92400e}.wallet-report-in-modal{margin:0;padding:17px;border:1px solid #e2e8f0;border-radius:18px;background:#fff}.wallet-reward-delete{justify-self:start;border:1px solid #fecaca;border-radius:8px;padding:7px 10px;background:#fff1f2;color:#be123c;font-family:inherit;font-size:9px;font-weight:900;cursor:pointer}.wallet-reward-delete:hover{background:#ffe4e6}
@media(max-width:760px){.wallet-modal{padding:16px;border-radius:18px}.wallet-modal .wallet-content{grid-template-columns:1fr}.wallet-modal .patient-name,.wallet-modal .wallet-input-group{grid-column:auto}.wallet-modal .balance-box,.wallet-modal .wallet-expiry-banner,.wallet-modal .wallet-reward-total{min-height:66px}.wallet-actions{display:grid;grid-template-columns:1fr 1fr}.wallet-actions button{width:100%;padding:11px 8px}.wallet-reward-report,.wallet-report-in-modal{padding:12px}.wallet-reward-report>header{align-items:flex-start;flex-direction:column}}
.profile-automatic-sms-card{padding:22px 24px;border:1px solid #e2e8f0;border-radius:26px;background:#fff;box-shadow:0 1px 2px rgba(15,23,42,.06);scroll-margin-top:120px}.profile-auto-sms-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;flex-wrap:wrap;padding-bottom:18px;border-bottom:1px solid #f1f5f9}.profile-auto-sms-heading h3{margin:0;color:#0f172a;font-size:19px;font-weight:900}.profile-auto-sms-heading p{margin:6px 0 0;color:#64748b;font-size:11px}.profile-auto-sms-tools{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.profile-auto-sms-legend{display:flex;align-items:center;gap:14px;padding:10px 14px;border-radius:14px;background:#f8fafc}.profile-auto-sms-legend span{display:flex;align-items:center;gap:6px;color:#475569;font-size:9px;font-weight:800}.profile-auto-sms-legend i{width:8px;height:8px;border-radius:50%;background:#cbd5e1}.profile-auto-sms-legend .sent i{background:#22c55e}.profile-auto-sms-legend .queued i{background:#2563eb}.profile-auto-sms-legend .cancelled i{background:#ef4444}.profile-auto-sms-tools select{height:39px;padding:0 12px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;color:#0f172a;font-family:inherit;font-size:10px;font-weight:800;outline:none}.profile-auto-sms-cancel-all{height:39px;padding:0 13px;border:1px solid #fecaca;border-radius:12px;background:#fff;color:#dc2626;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}.profile-auto-sms-cancel-all:hover{background:#fef2f2}.profile-automatic-sms-scenarios{display:grid;gap:16px;padding-top:18px}.profile-auto-sms-scenario{padding:16px 17px 18px;border:1px solid #e2e8f0;border-radius:18px;background:#fff}.profile-auto-sms-scenario.scenario-running{border-color:#bfdbfe;background:linear-gradient(135deg,#fff,#f8fbff)}.profile-auto-sms-scenario.scenario-cancelled{background:#fafafa}.profile-auto-sms-scenario>header{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}.profile-auto-sms-scenario-title{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.profile-auto-sms-scenario-title>strong{color:#0f172a;font-size:14px}.profile-auto-sms-scenario-title>span{color:#64748b;font-size:10px}.profile-auto-sms-scenario-title>i{width:1px;height:15px;background:#e2e8f0}.profile-auto-sms-scenario-title>small{color:#94a3b8;font-size:9px}.profile-auto-sms-scenario-title>em{padding:4px 8px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-size:8px;font-style:normal;font-weight:900}.profile-auto-sms-scenario-title>em.done{background:#f0fdf4;color:#15803d}.profile-auto-sms-scenario-title>em.cancelled{background:#fef2f2;color:#dc2626}.profile-auto-sms-scenario-title>b{color:#64748b;font-size:9px}.profile-auto-sms-scenario-action{display:flex;align-items:center;gap:10px}.profile-auto-sms-scenario-action>span{color:#64748b;font-size:9px}.profile-auto-sms-scenario-action>button{padding:7px 10px;border:1px solid #fecaca;border-radius:9px;background:#fff;color:#dc2626;font-family:inherit;font-size:8px;font-weight:900;cursor:pointer}.profile-auto-sms-progress{height:6px;margin:14px 0 16px;overflow:hidden;border-radius:4px;background:#eef2f7}.profile-auto-sms-progress i{display:block;height:100%;border-radius:inherit;background:#22c55e;transition:width .2s ease}.profile-auto-sms-steps{display:flex;align-items:stretch;gap:10px;overflow-x:auto;padding:2px 2px 8px}.profile-auto-sms-step{min-width:216px;max-width:216px;display:flex;flex-direction:column}.profile-auto-sms-step-tabs{position:relative;z-index:1;display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:-1px}.profile-auto-sms-step-tabs span,.profile-auto-sms-step-tabs time{padding:5px 9px;border:1px solid #bfdbfe;border-bottom:0;border-radius:9px 9px 0 0;background:#eff6ff;color:#1d4ed8;font-size:8px;font-weight:900}.profile-auto-sms-step-body{position:relative;min-height:112px;padding:12px;border:1px solid #bfdbfe;border-radius:0 12px 12px 12px;background:#eff6ff;overflow:hidden}.profile-auto-sms-step-number{position:absolute;left:8px;top:0;color:rgba(37,99,235,.14);font-size:55px;font-weight:1000;line-height:1}.profile-auto-sms-step-status{position:relative;display:flex;align-items:center;justify-content:space-between}.profile-auto-sms-step-status>span{display:flex;align-items:center;gap:6px;color:#1d4ed8;font-size:9px;font-weight:900}.profile-auto-sms-step-status>span i{width:8px;height:8px;border-radius:50%;background:#2563eb}.profile-auto-sms-step-status button{width:20px;height:20px;display:grid;place-items:center;padding:0;border:0;border-radius:6px;background:transparent;color:#94a3b8;font-family:inherit;font-size:13px;cursor:pointer}.profile-auto-sms-step-status button:hover{background:#fee2e2;color:#dc2626}.profile-auto-sms-step-body>strong{position:relative;display:block;margin-top:12px;overflow:hidden;color:#334155;font-size:9px;text-overflow:ellipsis;white-space:nowrap;text-align:left}.profile-auto-sms-step-delay{position:relative;display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:10px;padding-top:9px;border-top:1px dashed #cbd5e1}.profile-auto-sms-step-delay b{color:#0f172a;font-size:9px}.profile-auto-sms-step-delay span{color:#64748b;font-size:8px}.profile-auto-sms-arrow{display:grid;place-items:center;padding-top:27px;color:#cbd5e1;font-size:20px}.profile-auto-sms-step.step-sent .profile-auto-sms-step-tabs span,.profile-auto-sms-step.step-sent .profile-auto-sms-step-tabs time{border-color:#bbf7d0;background:#f0fdf4;color:#15803d}.profile-auto-sms-step.step-sent .profile-auto-sms-step-body{border-color:#bbf7d0;background:#f0fdf4}.profile-auto-sms-step.step-sent .profile-auto-sms-step-number{color:rgba(22,163,74,.13)}.profile-auto-sms-step.step-sent .profile-auto-sms-step-status>span{color:#15803d}.profile-auto-sms-step.step-sent .profile-auto-sms-step-status>span i{background:#22c55e}.profile-auto-sms-step.step-cancelled .profile-auto-sms-step-tabs span,.profile-auto-sms-step.step-cancelled .profile-auto-sms-step-tabs time{border-color:#fecaca;background:#fef2f2;color:#dc2626}.profile-auto-sms-step.step-cancelled .profile-auto-sms-step-body{border-color:#fecaca;background:#fef2f2}.profile-auto-sms-step.step-cancelled .profile-auto-sms-step-number{color:rgba(220,38,38,.12)}.profile-auto-sms-step.step-cancelled .profile-auto-sms-step-status>span{color:#dc2626}.profile-auto-sms-step.step-cancelled .profile-auto-sms-step-status>span i{background:#ef4444}.profile-auto-sms-step.step-skipped .profile-auto-sms-step-tabs span,.profile-auto-sms-step.step-skipped .profile-auto-sms-step-tabs time{border-color:#e2e8f0;background:#f8fafc;color:#94a3b8}.profile-auto-sms-step.step-skipped .profile-auto-sms-step-body{border-color:#e2e8f0;background:#f8fafc}.profile-auto-sms-step.step-skipped .profile-auto-sms-step-status>span{color:#94a3b8}.profile-auto-sms-step.step-skipped .profile-auto-sms-step-status>span i{background:#cbd5e1}.profile-auto-sms-badge{padding:5px 8px;border:1px solid #86efac;border-radius:8px;background:#dcfce7;color:#15803d;font-family:inherit;font-size:9px;font-weight:900;cursor:pointer}@media(max-width:760px){.profile-automatic-sms-card{padding:16px}.profile-auto-sms-head,.profile-auto-sms-scenario>header{align-items:stretch;flex-direction:column}.profile-auto-sms-tools{align-items:stretch;display:grid}.profile-auto-sms-legend{justify-content:space-between;overflow-x:auto}.profile-auto-sms-tools select,.profile-auto-sms-cancel-all{width:100%}.profile-auto-sms-scenario-action{justify-content:space-between}}
/* Keep the two date tabs attached to a straight card edge, matching the reference mockup. */
.profile-auto-sms-step-tabs span,.profile-auto-sms-step-tabs time{padding:5px 10px 6px;border-radius:14px 14px 0 0}
.profile-auto-sms-step-body{border-radius:0 0 16px 16px}
/* The main title stays unchanged; supporting copy is slightly larger for readability. */
.profile-auto-sms-heading p{font-size:13px}
.profile-auto-sms-legend span{font-size:11px}
.profile-auto-sms-tools select,.profile-auto-sms-cancel-all{font-size:12px}
.profile-auto-sms-scenario-title>strong{font-size:15px}
.profile-auto-sms-scenario-title>span{font-size:12px}
.profile-auto-sms-scenario-title>small{font-size:11px}
.profile-auto-sms-scenario-title>em{font-size:10px}
.profile-auto-sms-scenario-title>b{font-size:11px}
.profile-auto-sms-scenario-action>span{font-size:11px}
.profile-auto-sms-scenario-action>button{font-size:10px}
.profile-auto-sms-step-tabs span,.profile-auto-sms-step-tabs time{font-size:10px}
.profile-auto-sms-step-status>span{font-size:11px}
.profile-auto-sms-step-body>strong{font-size:11px}
.profile-auto-sms-step-delay b{font-size:11px}
.profile-auto-sms-step-delay span{font-size:10px}
.profile-auto-sms-step-status button.restore{width:20px;min-width:20px;height:20px;padding:0;border:0;border-radius:6px;background:transparent;color:#94a3b8;font-size:13px;font-weight:900;line-height:1;box-shadow:none;transform:rotate(45deg)}
.profile-auto-sms-step-status button.restore:hover{background:#e2e8f0;color:#64748b}
.profile-auto-sms-step-status button.restore:disabled{cursor:wait;opacity:.65}
.profile-auto-sms-head{display:flex;align-items:center;justify-content:space-between;flex-direction:row;gap:12px;flex-wrap:wrap}
.profile-auto-sms-head:not(.expanded){padding-bottom:0;border-bottom:0}
.profile-auto-sms-heading{display:block;flex:1;min-width:0;direction:rtl;text-align:right}
.profile-auto-sms-heading h3{margin:0;color:#0f172a;font-size:17px;font-weight:900;line-height:1.5}
.profile-auto-sms-heading p{margin:5px 0 0;color:#64748b;font-size:11px;font-weight:500;line-height:1.7}
.profile-automatic-sms-card.is-collapsed{cursor:pointer}
.profile-auto-sms-tools{width:100%;margin-top:4px}
.profile-auto-sms-toggle{display:flex;align-items:center;justify-content:center;flex:0 0 38px;width:38px;height:38px;margin:0;padding:0;border:1px solid #dbeafe;border-radius:50%;background:#eff6ff;color:#2563eb;cursor:pointer}
.profile-auto-sms-toggle:hover{background:#dbeafe}
.profile-auto-sms-toggle:focus-visible{outline:2px solid #2563eb;outline-offset:3px}
.profile-auto-sms-chevron{display:block;width:22px;height:22px;flex:none;transition:transform .2s ease}
.profile-auto-sms-chevron.expanded{transform:rotate(180deg)}
</style>

<style>
/* Dark mode پرونده‌ها / مشاهده پرونده — unscoped high-specificity charcoal theme */
html body.dark .patient-page,
html #app.dark .patient-page {
  background: #121316 !important;
  color: #e8eaed !important;
}

html body.dark .patient-page .card,
html body.dark .patient-page .create-card,
html body.dark .patient-page .search-card,
html body.dark .patient-page .result-card,
html body.dark .patient-page .services-history-card,
html #app.dark .patient-page .card,
html #app.dark .patient-page .create-card,
html #app.dark .patient-page .search-card,
html #app.dark .patient-page .result-card,
html #app.dark .patient-page .services-history-card {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 12px 28px rgba(0, 0, 0, .35) !important;
}

html body.dark .patient-page .section-header,
html #app.dark .patient-page .section-header {
  border-bottom-color: #2c3038 !important;
  background: transparent !important;
}

html body.dark .patient-page .section-header h3,
html body.dark .patient-page h1,
html body.dark .patient-page h2,
html body.dark .patient-page h3,
html #app.dark .patient-page .section-header h3,
html #app.dark .patient-page h1,
html #app.dark .patient-page h2,
html #app.dark .patient-page h3 {
  color: #f1f3f4 !important;
}

html body.dark .patient-page .section-header span,
html body.dark .patient-page .result-count,
html body.dark .patient-page .search-loading-line,
html body.dark .patient-page small,
html body.dark .patient-page .profile-hero p,
html body.dark .patient-page .profile-card-title span,
html body.dark .patient-page .profile-empty-history,
html body.dark .patient-page .profile-loading-line,
html body.dark .patient-page .media-header p,
html body.dark .patient-page .media-path,
html body.dark .patient-page .media-empty,
html body.dark .patient-page .media-loading,
html #app.dark .patient-page .section-header span,
html #app.dark .patient-page .result-count,
html #app.dark .patient-page .search-loading-line,
html #app.dark .patient-page small,
html #app.dark .patient-page .profile-hero p,
html #app.dark .patient-page .profile-card-title span,
html #app.dark .patient-page .profile-empty-history,
html #app.dark .patient-page .profile-loading-line,
html #app.dark .patient-page .media-header p,
html #app.dark .patient-page .media-path,
html #app.dark .patient-page .media-empty,
html #app.dark .patient-page .media-loading {
  color: #9aa0a6 !important;
}

/* Inputs */
html body.dark .patient-page input,
html body.dark .patient-page select,
html body.dark .patient-page textarea,
html body.dark .patient-page .vpd-input-group input,
html body.dark .edit-modal input,
html body.dark .edit-modal select,
html body.dark .edit-modal textarea,
html body.dark .wallet-modal input,
html body.dark .media-edit-modal input,
html body.dark .media-edit-modal select,
html body.dark .media-edit-modal textarea,
html body.dark .customer-level-modal input,
html body.dark .profile-crop-modal input,
html #app.dark .patient-page input,
html #app.dark .patient-page select,
html #app.dark .patient-page textarea,
html #app.dark .patient-page .vpd-input-group input,
html #app.dark .edit-modal input,
html #app.dark .edit-modal select,
html #app.dark .edit-modal textarea,
html #app.dark .wallet-modal input,
html #app.dark .media-edit-modal input,
html #app.dark .media-edit-modal select,
html #app.dark .media-edit-modal textarea,
html #app.dark .customer-level-modal input,
html #app.dark .profile-crop-modal input {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  box-shadow: none !important;
  -webkit-text-fill-color: #f1f3f4 !important;
}

html body.dark .patient-page input::placeholder,
html body.dark .edit-modal input::placeholder,
html body.dark .wallet-modal input::placeholder,
html body.dark .media-edit-modal textarea::placeholder,
html #app.dark .patient-page input::placeholder,
html #app.dark .edit-modal input::placeholder,
html #app.dark .wallet-modal input::placeholder,
html #app.dark .media-edit-modal textarea::placeholder {
  color: #9aa0a6 !important;
  -webkit-text-fill-color: #9aa0a6 !important;
  opacity: 1 !important;
}

html body.dark .patient-page .city-select .multiselect__tags,
html body.dark .edit-modal .city-select .multiselect__tags,
html body.dark .patient-page .city-select .multiselect__content-wrapper,
html body.dark .edit-modal .city-select .multiselect__content-wrapper,
html #app.dark .patient-page .city-select .multiselect__tags,
html #app.dark .edit-modal .city-select .multiselect__tags,
html #app.dark .patient-page .city-select .multiselect__content-wrapper,
html #app.dark .edit-modal .city-select .multiselect__content-wrapper {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}

html body.dark .patient-page .city-select .multiselect__single,
html body.dark .patient-page .city-select .multiselect__input,
html body.dark .patient-page .city-select .multiselect__placeholder,
html body.dark .edit-modal .city-select .multiselect__single,
html body.dark .edit-modal .city-select .multiselect__input,
html body.dark .edit-modal .city-select .multiselect__placeholder,
html #app.dark .patient-page .city-select .multiselect__single,
html #app.dark .patient-page .city-select .multiselect__input,
html #app.dark .patient-page .city-select .multiselect__placeholder,
html #app.dark .edit-modal .city-select .multiselect__single,
html #app.dark .edit-modal .city-select .multiselect__input,
html #app.dark .edit-modal .city-select .multiselect__placeholder {
  color: #f1f3f4 !important;
  background: transparent !important;
}

html body.dark .patient-page .city-select .multiselect__option,
html body.dark .edit-modal .city-select .multiselect__option,
html #app.dark .patient-page .city-select .multiselect__option,
html #app.dark .edit-modal .city-select .multiselect__option {
  background: #1a1c22 !important;
  color: #e8eaed !important;
}

html body.dark .patient-page .city-select .multiselect__option--highlight,
html body.dark .edit-modal .city-select .multiselect__option--highlight,
html #app.dark .patient-page .city-select .multiselect__option--highlight,
html #app.dark .edit-modal .city-select .multiselect__option--highlight {
  background: #2a2f3a !important;
  color: #f1f3f4 !important;
}

html body.dark .patient-page .file-number-field.is-available input,
html #app.dark .patient-page .file-number-field.is-available input {
  border-color: #22c55e !important;
  background: #14352a !important;
  color: #86efac !important;
  -webkit-text-fill-color: #86efac !important;
}
html body.dark .patient-page .file-number-field.is-available small,
html #app.dark .patient-page .file-number-field.is-available small { color: #86efac !important; }
html body.dark .patient-page .file-number-field.is-taken input,
html #app.dark .patient-page .file-number-field.is-taken input {
  border-color: #ef4444 !important;
  background: #3a1f24 !important;
  color: #fca5a5 !important;
  -webkit-text-fill-color: #fca5a5 !important;
}
html body.dark .patient-page .file-number-field.is-taken small,
html #app.dark .patient-page .file-number-field.is-taken small { color: #fca5a5 !important; }
html body.dark .patient-page .file-number-field .file-number-availability-note,
html #app.dark .patient-page .file-number-field .file-number-availability-note { background: #1a1c22 !important; }
html body.dark .patient-page .file-number-field.is-locked input,
html #app.dark .patient-page .file-number-field.is-locked input {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #9aa0a6 !important;
  -webkit-text-fill-color: #9aa0a6 !important;
}
html body.dark .patient-page .file-number-field .file-number-lock-icon,
html #app.dark .patient-page .file-number-field .file-number-lock-icon { color: #9aa0a6 !important; }

/* Buttons */
html body.dark .patient-page .primary-btn,
html body.dark .edit-modal .primary-btn,
html body.dark .wallet-modal .primary-btn,
html body.dark .profile-crop-actions .primary-btn,
html body.dark .media-edit-modal .primary-btn,
html body.dark .customer-level-modal .primary-btn,
html #app.dark .patient-page .primary-btn,
html #app.dark .edit-modal .primary-btn,
html #app.dark .wallet-modal .primary-btn,
html #app.dark .profile-crop-actions .primary-btn,
html #app.dark .media-edit-modal .primary-btn,
html #app.dark .customer-level-modal .primary-btn {
  background: #4f8cff !important;
  color: #fff !important;
  border-color: transparent !important;
}
html body.dark .patient-page .secondary-btn,
html body.dark .edit-modal .secondary-btn,
html body.dark .wallet-modal .secondary-btn,
html body.dark .profile-crop-actions .secondary-btn,
html body.dark .media-edit-modal .secondary-btn,
html body.dark .customer-level-modal .secondary-btn,
html body.dark .patient-page .media-back,
html #app.dark .patient-page .secondary-btn,
html #app.dark .edit-modal .secondary-btn,
html #app.dark .wallet-modal .secondary-btn,
html #app.dark .profile-crop-actions .secondary-btn,
html #app.dark .media-edit-modal .secondary-btn,
html #app.dark .customer-level-modal .secondary-btn,
html #app.dark .patient-page .media-back {
  background: #2a2f3a !important;
  color: #c5cad3 !important;
  border-color: #3a3f4a !important;
}
html body.dark .patient-page .secondary-btn:not(:disabled):hover,
html body.dark .edit-modal .secondary-btn:not(:disabled):hover,
html body.dark .profile-crop-actions .secondary-btn:hover,
html #app.dark .patient-page .secondary-btn:not(:disabled):hover,
html #app.dark .edit-modal .secondary-btn:not(:disabled):hover,
html #app.dark .profile-crop-actions .secondary-btn:hover {
  background: #3a3f4a !important;
  color: #f1f3f4 !important;
}
html body.dark .patient-page .primary-btn:hover,
html #app.dark .patient-page .primary-btn:hover { filter: brightness(1.08); }
html body.dark .patient-page .edit-btn,
html #app.dark .patient-page .edit-btn {
  background: #14352a !important;
  color: #86efac !important;
}
html body.dark .patient-page .edit-btn:hover,
html #app.dark .patient-page .edit-btn:hover {
  background: #1a4735 !important;
  color: #bbf7d0 !important;
}
html body.dark .patient-page .media-btn,
html #app.dark .patient-page .media-btn {
  background: #3b2a5c !important;
  color: #d8b4fe !important;
}
html body.dark .patient-page .media-btn:hover,
html #app.dark .patient-page .media-btn:hover {
  background: #4c1d95 !important;
  color: #ede9fe !important;
}
html body.dark .patient-page .open-profile-btn,
html #app.dark .patient-page .open-profile-btn {
  background: linear-gradient(135deg, #0f766e, #1d4ed8) !important;
  color: #fff !important;
}
html body.dark .patient-page .delete-patient-btn,
html #app.dark .patient-page .delete-patient-btn {
  background: #3a1f24 !important;
  border-color: #7f1d1d !important;
  color: #fca5a5 !important;
}
html body.dark .patient-page .delete-patient-btn:hover,
html #app.dark .patient-page .delete-patient-btn:hover {
  background: #4c1f2c !important;
  border-color: #ef4444 !important;
  color: #fecaca !important;
}
html body.dark .patient-page .btn-spinner.dark,
html #app.dark .patient-page .btn-spinner.dark {
  border-color: rgba(79, 140, 255, .25) !important;
  border-top-color: #4f8cff !important;
}

/* Tables */
html body.dark .patient-page .result-table-wrap,
html body.dark .patient-page .profile-table-wrap,
html #app.dark .patient-page .result-table-wrap,
html #app.dark .patient-page .profile-table-wrap {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
}
html body.dark .patient-page .result-table thead th,
html body.dark .patient-page .profile-services-table th,
html body.dark .wallet-reward-table th,
html #app.dark .patient-page .result-table thead th,
html #app.dark .patient-page .profile-services-table th,
html #app.dark .wallet-reward-table th {
  background: #22252d !important;
  color: #c5cad3 !important;
  border-color: #2c3038 !important;
}
html body.dark .patient-page .result-table tbody td,
html body.dark .patient-page .profile-services-table td,
html body.dark .wallet-reward-table td,
html #app.dark .patient-page .result-table tbody td,
html #app.dark .patient-page .profile-services-table td,
html #app.dark .wallet-reward-table td {
  background: #1a1c22 !important;
  color: #e8eaed !important;
  border-color: #2c3038 !important;
}
html body.dark .patient-page .result-table tbody tr:nth-child(even) td,
html body.dark .wallet-reward-table tbody tr:nth-child(even) td,
html #app.dark .patient-page .result-table tbody tr:nth-child(even) td,
html #app.dark .wallet-reward-table tbody tr:nth-child(even) td {
  background: #16181e !important;
}
html body.dark .patient-page .result-table tbody tr:hover td,
html body.dark .patient-page .profile-services-table tbody tr:hover td,
html body.dark .wallet-reward-table tbody tr:hover td,
html #app.dark .patient-page .result-table tbody tr:hover td,
html #app.dark .patient-page .profile-services-table tbody tr:hover td,
html #app.dark .wallet-reward-table tbody tr:hover td {
  background: #22252d !important;
  color: #f1f3f4 !important;
}
html body.dark .patient-page .patient-name-link,
html #app.dark .patient-page .patient-name-link { color: #4f8cff !important; }
html body.dark .patient-page .patient-name-link:hover,
html body.dark .patient-page .patient-name-link:focus-visible,
html #app.dark .patient-page .patient-name-link:hover,
html #app.dark .patient-page .patient-name-link:focus-visible { color: #93c5fd !important; }

/* Badges */
html body.dark .patient-page .customer-level-badge.level-silver,
html #app.dark .patient-page .customer-level-badge.level-silver {
  background: #2a2f3a !important; color: #c5cad3 !important; border-color: #5b6472 !important;
}
html body.dark .patient-page .customer-level-badge.level-blue,
html #app.dark .patient-page .customer-level-badge.level-blue {
  background: #1e3a5f !important; color: #93c5fd !important; border-color: #3b82f6 !important;
}
html body.dark .patient-page .customer-level-badge.level-gold,
html #app.dark .patient-page .customer-level-badge.level-gold {
  background: #3a2e14 !important; color: #fde68a !important; border-color: #d4a72c !important;
}
html body.dark .patient-page .customer-level-badge.level-problematic,
html #app.dark .patient-page .customer-level-badge.level-problematic {
  background: #3a1f24 !important; color: #fca5a5 !important; border-color: #ef4444 !important;
}
html body.dark .patient-page .customer-level-badge.level-empty,
html #app.dark .patient-page .customer-level-badge.level-empty {
  background: #22252d !important; color: #9aa0a6 !important; border-color: #3a3f4a !important;
}
html body.dark .patient-page .customer-level-change-btn,
html #app.dark .patient-page .customer-level-change-btn {
  background: #22252d !important; border-color: #3a3f4a !important; color: #e8eaed !important;
}
html body.dark .patient-page .customer-level-change-btn:hover,
html #app.dark .patient-page .customer-level-change-btn:hover {
  background: #2a2f3a !important; border-color: #4f8cff !important; color: #93c5fd !important;
}

/* Profile shell */
html body.dark .patient-page .direct-profile-loading,
html #app.dark .patient-page .direct-profile-loading {
  background: linear-gradient(145deg, #1a1c22, #121417) !important;
  border-color: #2c3038 !important;
  color: #c5cad3 !important;
}
html body.dark .patient-page .direct-profile-spinner,
html #app.dark .patient-page .direct-profile-spinner {
  border-color: #2c3038 !important;
  border-top-color: #4f8cff !important;
}
html body.dark .patient-page .profile-back-btn,
html #app.dark .patient-page .profile-back-btn {
  background: #2a2f3a !important; border-color: #3a3f4a !important; color: #c5cad3 !important;
}
html body.dark .patient-page .profile-back-btn:hover,
html #app.dark .patient-page .profile-back-btn:hover {
  background: #3a3f4a !important; color: #f1f3f4 !important;
}
html body.dark .patient-page .profile-main-card,
html body.dark .patient-page .profile-extra-card,
html body.dark .patient-page .profile-report-card,
html body.dark .patient-page .profile-referral-card,
html body.dark .patient-page .profile-history-card,
html body.dark .patient-page .profile-rating-card,
html body.dark .patient-page .profile-satisfaction-card,
html body.dark .patient-page .profile-automatic-sms-card,
html #app.dark .patient-page .profile-main-card,
html #app.dark .patient-page .profile-extra-card,
html #app.dark .patient-page .profile-report-card,
html #app.dark .patient-page .profile-referral-card,
html #app.dark .patient-page .profile-history-card,
html #app.dark .patient-page .profile-rating-card,
html #app.dark .patient-page .profile-satisfaction-card,
html #app.dark .patient-page .profile-automatic-sms-card {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 14px 36px rgba(0, 0, 0, .35) !important;
}
html body.dark .patient-page .profile-referral-list li,
html body.dark .patient-page .profile-referral-total,
html #app.dark .patient-page .profile-referral-list li,
html #app.dark .patient-page .profile-referral-total {
  background: #121417 !important;
  border-color: #2c3038 !important;
}
html body.dark .patient-page .profile-referral-list b,
html body.dark .patient-page .profile-referral-total span,
html #app.dark .patient-page .profile-referral-list b,
html #app.dark .patient-page .profile-referral-total span { color: #e8eaed !important; }
html body.dark .patient-page .profile-referral-list strong,
html body.dark .patient-page .profile-referral-total strong,
html #app.dark .patient-page .profile-referral-list strong,
html #app.dark .patient-page .profile-referral-total strong { color: #86efac !important; }
html body.dark .patient-page .profile-main-card,
html #app.dark .patient-page .profile-main-card {
  background:
    radial-gradient(circle at top right, rgba(79, 140, 255, .12), transparent 30%),
    #1a1c22 !important;
}
html body.dark .patient-page .profile-hero,
html #app.dark .patient-page .profile-hero {
  background: #22252d !important;
  border-color: #3a3f4a !important;
}
html body.dark .patient-page .profile-shortcuts button,
html #app.dark .patient-page .profile-shortcuts button {
  background: #1a1c22 !important;
  border-color: #3a3f4a !important;
  color: #93c5fd !important;
}
html body.dark .patient-page .profile-shortcuts button:hover,
html #app.dark .patient-page .profile-shortcuts button:hover { background: #2a2f3a !important; }
html body.dark .patient-page .profile-shortcuts span,
html #app.dark .patient-page .profile-shortcuts span { color: #e8eaed !important; }
html body.dark .patient-page .stat-body .stat-details em,
html #app.dark .patient-page .stat-body .stat-details em { color: #c4b5fd !important; }
html body.dark .patient-page .profile-photo-large,
html #app.dark .patient-page .profile-photo-large {
  border-color: #2c3038 !important;
  background: linear-gradient(135deg, #22252d, #1a1c22) !important;
}
html body.dark .patient-page .profile-info-row,
html #app.dark .patient-page .profile-info-row {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #c5cad3 !important;
}
html body.dark .patient-page .profile-info-row:hover,
html #app.dark .patient-page .profile-info-row:hover {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  box-shadow: 0 10px 24px rgba(0, 0, 0, .28) !important;
}
html body.dark .patient-page .profile-info-row b,
html body.dark .patient-page .profile-info-row strong,
html #app.dark .patient-page .profile-info-row b,
html #app.dark .patient-page .profile-info-row strong { color: #f1f3f4 !important; }
html body.dark .patient-page .profile-info-row .green-value,
html #app.dark .patient-page .profile-info-row .green-value { color: #86efac !important; }
html body.dark .patient-page .profile-info-icon,
html #app.dark .patient-page .profile-info-icon {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .patient-page .profile-info-icon::before,
html #app.dark .patient-page .profile-info-icon::before { background: #93c5fd !important; }
html body.dark .patient-page .profile-info-icon[data-icon="outstanding_debt"],
html #app.dark .patient-page .profile-info-icon[data-icon="outstanding_debt"] {
  background: #3a1f24 !important;
}
html body.dark .patient-page .profile-info-icon[data-icon="outstanding_debt"]::before,
html #app.dark .patient-page .profile-info-icon[data-icon="outstanding_debt"]::before {
  background: #fca5a5 !important;
}
html body.dark .patient-page .profile-info-row.profile-debt-warning,
html #app.dark .patient-page .profile-info-row.profile-debt-warning {
  background: #3a1f24 !important;
  border-color: #7f1d1d !important;
}
html body.dark .patient-page .profile-info-row.profile-debt-warning b,
html body.dark .patient-page .profile-info-row.profile-debt-warning strong,
html #app.dark .patient-page .profile-info-row.profile-debt-warning b,
html #app.dark .patient-page .profile-info-row.profile-debt-warning strong { color: #fca5a5 !important; }
html body.dark .patient-page .problematic-profile-toggle,
html #app.dark .patient-page .problematic-profile-toggle {
  background: #22252d !important; border-color: #3a3f4a !important; color: #c5cad3 !important;
}
html body.dark .patient-page .problematic-profile-toggle:hover,
html #app.dark .patient-page .problematic-profile-toggle:hover {
  background: #2a2f3a !important; color: #f1f3f4 !important;
}
html body.dark .patient-page .problematic-profile-toggle.active,
html #app.dark .patient-page .problematic-profile-toggle.active {
  background: #3a1f24 !important; border-color: #ef4444 !important; color: #fca5a5 !important;
}
html body.dark .patient-page .patient-result-card,
html #app.dark .patient-page .patient-result-card {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #f1f3f4 !important;
  box-shadow: none !important;
}
html body.dark .patient-page .patient-result-card-meta,
html #app.dark .patient-page .patient-result-card-meta { color: #9aa0a6 !important; }
html body.dark .patient-page .patient-result-card.is-openable:hover,
html body.dark .patient-page .patient-result-card.is-openable:focus-visible,
html #app.dark .patient-page .patient-result-card.is-openable:hover,
html #app.dark .patient-page .patient-result-card.is-openable:focus-visible {
  border-color: #3b82f6 !important;
  box-shadow: 0 12px 28px rgba(0, 0, 0, .35) !important;
}
html body.dark .patient-page .profile-info-row strong.empty,
html #app.dark .patient-page .profile-info-row strong.empty { color: #9aa0a6 !important; }

html body.dark .patient-page .profile-extra-grid article,
html #app.dark .patient-page .profile-extra-grid article {
  background: #22252d !important; border-color: #2c3038 !important; color: #e8eaed !important;
}
html body.dark .patient-page .profile-extra-grid small,
html #app.dark .patient-page .profile-extra-grid small { color: #9aa0a6 !important; }
html body.dark .patient-page .profile-extra-grid strong,
html #app.dark .patient-page .profile-extra-grid strong { color: #f1f3f4 !important; }
html body.dark .patient-page .profile-extra-grid strong.empty,
html #app.dark .patient-page .profile-extra-grid strong.empty { color: #9aa0a6 !important; }
html body.dark .patient-page .profile-extra-icon,
html #app.dark .patient-page .profile-extra-icon {
  background: #2a2f3a !important; color: #c5cad3 !important;
}
html body.dark .patient-page .profile-stat-box,
html #app.dark .patient-page .profile-stat-box {
  background: #22252d !important;
  border-color: #2c3038 !important;
  box-shadow: 0 10px 24px rgba(0, 0, 0, .28) !important;
}
html body.dark .patient-page .profile-stat-box:hover,
html #app.dark .patient-page .profile-stat-box:hover {
  background: #2a2f3a !important; border-color: #3a3f4a !important;
}
html body.dark .patient-page .stat-chart,
html #app.dark .patient-page .stat-chart {
  background: conic-gradient(var(--stat-accent) calc(var(--stat-percent) * 1%), #2c3038 0) !important;
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .06) !important;
}
html body.dark .patient-page .stat-chart span,
html #app.dark .patient-page .stat-chart span {
  background: #1a1c22 !important; color: #f1f3f4 !important;
}
html body.dark .patient-page .stat-body small,
html body.dark .patient-page .stat-body em,
html #app.dark .patient-page .stat-body small,
html #app.dark .patient-page .stat-body em { color: #9aa0a6 !important; }
html body.dark .patient-page .stat-body strong,
html #app.dark .patient-page .stat-body strong { color: #f1f3f4 !important; }
html body.dark .patient-page .stat-line,
html #app.dark .patient-page .stat-line { background: #2c3038 !important; }

html body.dark .patient-page .profile-check-alert,
html #app.dark .patient-page .profile-check-alert {
  background: #3a2e14 !important; border-color: #d4a72c !important; color: #fde68a !important;
}
html body.dark .patient-page .profile-filter-head button,
html #app.dark .patient-page .profile-filter-head button {
  background: #22252d !important; border-color: #3a3f4a !important; color: #c5cad3 !important;
}
html body.dark .patient-page .profile-filter-head button:hover,
html #app.dark .patient-page .profile-filter-head button:hover {
  background: #2a2f3a !important; color: #f1f3f4 !important;
}
html body.dark .patient-page .profile-services-table th.filtered-cell,
html #app.dark .patient-page .profile-services-table th.filtered-cell {
  background: #1e3a5f !important; color: #93c5fd !important;
}
html body.dark .patient-page .profile-filter-menu,
html #app.dark .patient-page .profile-filter-menu {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  box-shadow: 0 18px 42px rgba(0, 0, 0, .45) !important;
  color: #e8eaed !important;
}
html body.dark .patient-page .profile-filter-menu label,
html #app.dark .patient-page .profile-filter-menu label { color: #e8eaed !important; }
html body.dark .patient-page .profile-filter-menu label:hover,
html #app.dark .patient-page .profile-filter-menu label:hover { background: #22252d !important; }
html body.dark .patient-page .profile-filter-menu button,
html #app.dark .patient-page .profile-filter-menu button {
  background: #2a2f3a !important; border-color: #3a3f4a !important; color: #c5cad3 !important;
}
html body.dark .patient-page .profile-date-cell b,
html #app.dark .patient-page .profile-date-cell b { color: #f1f3f4 !important; }
html body.dark .patient-page .profile-date-cell small,
html body.dark .patient-page .profile-section-list span,
html body.dark .patient-page .profile-payment-summary,
html body.dark .patient-page .profile-empty-row,
html #app.dark .patient-page .profile-date-cell small,
html #app.dark .patient-page .profile-section-list span,
html #app.dark .patient-page .profile-payment-summary,
html #app.dark .patient-page .profile-empty-row { color: #9aa0a6 !important; }
html body.dark .patient-page .profile-check-warning-row td,
html #app.dark .patient-page .profile-check-warning-row td {
  background: #3a2e14 !important; color: #fde68a !important;
}
html body.dark .patient-page .profile-check-icon,
html #app.dark .patient-page .profile-check-icon {
  background: #3a2e14 !important; color: #fde68a !important; border-color: #d4a72c !important;
}
html body.dark .patient-page .profile-check-icon.urgent,
html #app.dark .patient-page .profile-check-icon.urgent {
  background: #3a1f24 !important; color: #fca5a5 !important; border-color: #ef4444 !important;
}
html body.dark .patient-page .profile-auto-sms-badge,
html #app.dark .patient-page .profile-auto-sms-badge {
  background: #14352a !important; border-color: #166534 !important; color: #86efac !important;
}

/* Satisfaction */
html body.dark .patient-page .profile-satisfaction-overview,
html #app.dark .patient-page .profile-satisfaction-overview {
  background: #22252d !important; border-color: #2c3038 !important;
}
html body.dark .patient-page .profile-satisfaction-overview:hover,
html #app.dark .patient-page .profile-satisfaction-overview:hover { background: #2a2f3a !important; }
html body.dark .patient-page .profile-satisfaction-details,
html #app.dark .patient-page .profile-satisfaction-details { background: #1a1c22 !important; }
html body.dark .patient-page .rating-bar-row > div,
html #app.dark .patient-page .rating-bar-row > div { background: #2c3038 !important; }
html body.dark .patient-page .rating-summary,
html body.dark .patient-page .rating-stars,
html #app.dark .patient-page .rating-summary,
html #app.dark .patient-page .rating-stars { color: #fde68a !important; }
html body.dark .patient-page .profile-satisfaction-toggle,
html #app.dark .patient-page .profile-satisfaction-toggle {
  background: #2a2f3a !important; color: #c5cad3 !important;
}
html body.dark .patient-page .profile-satisfaction-item,
html #app.dark .patient-page .profile-satisfaction-item {
  background: #22252d !important; border-color: #2c3038 !important;
}
html body.dark .patient-page .profile-satisfaction-item > header b,
html body.dark .patient-page .profile-satisfaction-answer strong,
html #app.dark .patient-page .profile-satisfaction-item > header b,
html #app.dark .patient-page .profile-satisfaction-answer strong { color: #f1f3f4 !important; }
html body.dark .patient-page .profile-satisfaction-item > header span,
html body.dark .patient-page .profile-satisfaction-meta,
html body.dark .patient-page .profile-satisfaction-answer span,
html #app.dark .patient-page .profile-satisfaction-item > header span,
html #app.dark .patient-page .profile-satisfaction-meta,
html #app.dark .patient-page .profile-satisfaction-answer span { color: #9aa0a6 !important; }
html body.dark .patient-page .profile-satisfaction-score,
html #app.dark .patient-page .profile-satisfaction-score {
  background: #1e3a5f !important; color: #93c5fd !important;
}
html body.dark .patient-page .profile-satisfaction-answer,
html #app.dark .patient-page .profile-satisfaction-answer {
  background: #1a1c22 !important; border-color: #2c3038 !important;
}
html body.dark .patient-page .profile-satisfaction-answer small,
html #app.dark .patient-page .profile-satisfaction-answer small { color: #86efac !important; }
html body.dark .patient-page .profile-satisfaction-error,
html #app.dark .patient-page .profile-satisfaction-error {
  background: #3a1f24 !important; color: #fca5a5 !important;
}

/* Automatic SMS */
html body.dark .patient-page .profile-auto-sms-head,
html #app.dark .patient-page .profile-auto-sms-head { border-bottom-color: #2c3038 !important; }
html body.dark .patient-page .profile-auto-sms-heading h3,
html body.dark .patient-page .profile-auto-sms-scenario-title > strong,
html body.dark .patient-page .profile-auto-sms-step-delay b,
html #app.dark .patient-page .profile-auto-sms-heading h3,
html #app.dark .patient-page .profile-auto-sms-scenario-title > strong,
html #app.dark .patient-page .profile-auto-sms-step-delay b { color: #f1f3f4 !important; }
html body.dark .patient-page .profile-auto-sms-heading p,
html body.dark .patient-page .profile-auto-sms-legend span,
html body.dark .patient-page .profile-auto-sms-scenario-title > span,
html body.dark .patient-page .profile-auto-sms-scenario-title > small,
html body.dark .patient-page .profile-auto-sms-scenario-title > b,
html body.dark .patient-page .profile-auto-sms-scenario-action > span,
html body.dark .patient-page .profile-auto-sms-step-delay span,
html #app.dark .patient-page .profile-auto-sms-heading p,
html #app.dark .patient-page .profile-auto-sms-legend span,
html #app.dark .patient-page .profile-auto-sms-scenario-title > span,
html #app.dark .patient-page .profile-auto-sms-scenario-title > small,
html #app.dark .patient-page .profile-auto-sms-scenario-title > b,
html #app.dark .patient-page .profile-auto-sms-scenario-action > span,
html #app.dark .patient-page .profile-auto-sms-step-delay span { color: #9aa0a6 !important; }
html body.dark .patient-page .profile-auto-sms-legend,
html #app.dark .patient-page .profile-auto-sms-legend { background: #22252d !important; }
html body.dark .patient-page .profile-auto-sms-tools select,
html #app.dark .patient-page .profile-auto-sms-tools select {
  background: #121417 !important; border-color: #3a3f4a !important; color: #f1f3f4 !important;
}
html body.dark .patient-page .profile-auto-sms-cancel-all,
html body.dark .patient-page .profile-auto-sms-scenario-action > button,
html #app.dark .patient-page .profile-auto-sms-cancel-all,
html #app.dark .patient-page .profile-auto-sms-scenario-action > button {
  background: #3a1f24 !important; border-color: #7f1d1d !important; color: #fca5a5 !important;
}
html body.dark .patient-page .profile-auto-sms-cancel-all:hover,
html body.dark .patient-page .profile-auto-sms-scenario-action > button:hover,
html #app.dark .patient-page .profile-auto-sms-cancel-all:hover,
html #app.dark .patient-page .profile-auto-sms-scenario-action > button:hover {
  background: #4c1f2c !important; color: #fecaca !important;
}
html body.dark .patient-page .profile-auto-sms-scenario,
html #app.dark .patient-page .profile-auto-sms-scenario {
  background: #22252d !important; border-color: #2c3038 !important;
}
html body.dark .patient-page .profile-auto-sms-scenario.scenario-running,
html #app.dark .patient-page .profile-auto-sms-scenario.scenario-running {
  background: linear-gradient(135deg, #1a1c22, #1e3a5f) !important; border-color: #3b82f6 !important;
}
html body.dark .patient-page .profile-auto-sms-scenario.scenario-cancelled,
html #app.dark .patient-page .profile-auto-sms-scenario.scenario-cancelled { background: #16181e !important; }
html body.dark .patient-page .profile-auto-sms-scenario-title > i,
html #app.dark .patient-page .profile-auto-sms-scenario-title > i { background: #3a3f4a !important; }
html body.dark .patient-page .profile-auto-sms-scenario-title > em,
html #app.dark .patient-page .profile-auto-sms-scenario-title > em {
  background: #1e3a5f !important; color: #93c5fd !important;
}
html body.dark .patient-page .profile-auto-sms-scenario-title > em.done,
html #app.dark .patient-page .profile-auto-sms-scenario-title > em.done {
  background: #14352a !important; color: #86efac !important;
}
html body.dark .patient-page .profile-auto-sms-scenario-title > em.cancelled,
html #app.dark .patient-page .profile-auto-sms-scenario-title > em.cancelled {
  background: #3a1f24 !important; color: #fca5a5 !important;
}
html body.dark .patient-page .profile-auto-sms-progress,
html #app.dark .patient-page .profile-auto-sms-progress { background: #2c3038 !important; }
html body.dark .patient-page .profile-auto-sms-step-tabs span,
html body.dark .patient-page .profile-auto-sms-step-tabs time,
html body.dark .patient-page .profile-auto-sms-step-body,
html #app.dark .patient-page .profile-auto-sms-step-tabs span,
html #app.dark .patient-page .profile-auto-sms-step-tabs time,
html #app.dark .patient-page .profile-auto-sms-step-body {
  background: #1e3a5f !important; border-color: #3b82f6 !important; color: #93c5fd !important;
}
html body.dark .patient-page .profile-auto-sms-step-body > strong,
html #app.dark .patient-page .profile-auto-sms-step-body > strong { color: #e8eaed !important; }
html body.dark .patient-page .profile-auto-sms-step-status > span,
html #app.dark .patient-page .profile-auto-sms-step-status > span { color: #93c5fd !important; }
html body.dark .patient-page .profile-auto-sms-step-status button:hover,
html #app.dark .patient-page .profile-auto-sms-step-status button:hover {
  background: #3a1f24 !important; color: #fca5a5 !important;
}
html body.dark .patient-page .profile-auto-sms-step-status button.restore:hover,
html #app.dark .patient-page .profile-auto-sms-step-status button.restore:hover {
  background: #2a2f3a !important; color: #c5cad3 !important;
}
html body.dark .patient-page .profile-auto-sms-step.step-sent .profile-auto-sms-step-tabs span,
html body.dark .patient-page .profile-auto-sms-step.step-sent .profile-auto-sms-step-tabs time,
html body.dark .patient-page .profile-auto-sms-step.step-sent .profile-auto-sms-step-body,
html #app.dark .patient-page .profile-auto-sms-step.step-sent .profile-auto-sms-step-tabs span,
html #app.dark .patient-page .profile-auto-sms-step.step-sent .profile-auto-sms-step-tabs time,
html #app.dark .patient-page .profile-auto-sms-step.step-sent .profile-auto-sms-step-body {
  background: #14352a !important; border-color: #166534 !important; color: #86efac !important;
}
html body.dark .patient-page .profile-auto-sms-step.step-sent .profile-auto-sms-step-status > span,
html #app.dark .patient-page .profile-auto-sms-step.step-sent .profile-auto-sms-step-status > span { color: #86efac !important; }
html body.dark .patient-page .profile-auto-sms-step.step-cancelled .profile-auto-sms-step-tabs span,
html body.dark .patient-page .profile-auto-sms-step.step-cancelled .profile-auto-sms-step-tabs time,
html body.dark .patient-page .profile-auto-sms-step.step-cancelled .profile-auto-sms-step-body,
html #app.dark .patient-page .profile-auto-sms-step.step-cancelled .profile-auto-sms-step-tabs span,
html #app.dark .patient-page .profile-auto-sms-step.step-cancelled .profile-auto-sms-step-tabs time,
html #app.dark .patient-page .profile-auto-sms-step.step-cancelled .profile-auto-sms-step-body {
  background: #3a1f24 !important; border-color: #7f1d1d !important; color: #fca5a5 !important;
}
html body.dark .patient-page .profile-auto-sms-step.step-cancelled .profile-auto-sms-step-status > span,
html #app.dark .patient-page .profile-auto-sms-step.step-cancelled .profile-auto-sms-step-status > span { color: #fca5a5 !important; }
html body.dark .patient-page .profile-auto-sms-step.step-skipped .profile-auto-sms-step-tabs span,
html body.dark .patient-page .profile-auto-sms-step.step-skipped .profile-auto-sms-step-tabs time,
html body.dark .patient-page .profile-auto-sms-step.step-skipped .profile-auto-sms-step-body,
html #app.dark .patient-page .profile-auto-sms-step.step-skipped .profile-auto-sms-step-tabs span,
html #app.dark .patient-page .profile-auto-sms-step.step-skipped .profile-auto-sms-step-tabs time,
html #app.dark .patient-page .profile-auto-sms-step.step-skipped .profile-auto-sms-step-body {
  background: #22252d !important; border-color: #3a3f4a !important; color: #9aa0a6 !important;
}
html body.dark .patient-page .profile-auto-sms-step.step-skipped .profile-auto-sms-step-status > span,
html #app.dark .patient-page .profile-auto-sms-step.step-skipped .profile-auto-sms-step-status > span { color: #9aa0a6 !important; }
html body.dark .patient-page .profile-auto-sms-arrow,
html #app.dark .patient-page .profile-auto-sms-arrow { color: #5b6472 !important; }
html body.dark .patient-page .profile-auto-sms-toggle,
html #app.dark .patient-page .profile-auto-sms-toggle {
  background: #1e3a5f !important; border-color: #3b82f6 !important; color: #93c5fd !important;
}
html body.dark .patient-page .profile-auto-sms-toggle:hover,
html #app.dark .patient-page .profile-auto-sms-toggle:hover { background: #254a78 !important; }

/* Modals — page + teleported */
html body.dark .edit-modal,
html body.dark .customer-level-modal,
html body.dark .wallet-modal,
html body.dark .media-modal,
html body.dark .compare-modal,
html body.dark .media-edit-modal,
html body.dark .profile-crop-modal,
html body.dark .media-viewer-modal,
html #app.dark .edit-modal,
html #app.dark .customer-level-modal,
html #app.dark .wallet-modal,
html #app.dark .media-modal,
html #app.dark .compare-modal,
html #app.dark .media-edit-modal,
html #app.dark .profile-crop-modal,
html #app.dark .media-viewer-modal {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 28px 80px rgba(0, 0, 0, .55) !important;
}
html body.dark .edit-modal h3,
html body.dark .wallet-modal-header h3,
html body.dark .customer-level-modal h3,
html body.dark .media-header h3,
html body.dark .compare-head h3,
html body.dark .profile-crop-header h3,
html body.dark .media-edit-modal h3,
html #app.dark .edit-modal h3,
html #app.dark .wallet-modal-header h3,
html #app.dark .customer-level-modal h3,
html #app.dark .media-header h3,
html #app.dark .compare-head h3,
html #app.dark .profile-crop-header h3,
html #app.dark .media-edit-modal h3 { color: #f1f3f4 !important; }

html body.dark .customer-level-help,
html #app.dark .customer-level-help {
  background: linear-gradient(135deg, #22252d, #1e3a5f) !important;
  border-color: #2c3038 !important;
  color: #c5cad3 !important;
}
html body.dark .customer-level-help strong,
html #app.dark .customer-level-help strong { color: #f1f3f4 !important; }
html body.dark .customer-level-option,
html #app.dark .customer-level-option {
  background: #22252d !important; border-color: #3a3f4a !important;
}
html body.dark .customer-level-option span,
html #app.dark .customer-level-option span { color: #f1f3f4 !important; }
html body.dark .customer-level-option small,
html #app.dark .customer-level-option small { color: #9aa0a6 !important; }
html body.dark .customer-level-option.active,
html #app.dark .customer-level-option.active {
  background: color-mix(in srgb, var(--level-color) 18%, #1a1c22) !important;
}
html body.dark .customer-level-option:hover,
html #app.dark .customer-level-option:hover { background: #2a2f3a !important; }

html body.dark .edit-grid input,
html body.dark .edit-grid select,
html body.dark .edit-grid textarea,
html body.dark .edit-grid .vpd-input-group input,
html body.dark .edit-grid .city-select .multiselect__tags,
html #app.dark .edit-grid input,
html #app.dark .edit-grid select,
html #app.dark .edit-grid textarea,
html #app.dark .edit-grid .vpd-input-group input,
html #app.dark .edit-grid .city-select .multiselect__tags {
  background: #121417 !important; border-color: #3a3f4a !important; color: #f1f3f4 !important;
}
html body.dark .edit-file-number-field small,
html #app.dark .edit-file-number-field small { color: #9aa0a6 !important; }
html body.dark .edit-file-number-field input:not([readonly]),
html #app.dark .edit-file-number-field input:not([readonly]) {
  border-color: #3b82f6 !important; background: #1e3a5f !important; color: #93c5fd !important;
  -webkit-text-fill-color: #93c5fd !important;
}
html body.dark .edit-grid input:focus,
html body.dark .edit-grid select:focus,
html body.dark .edit-grid textarea:focus,
html #app.dark .edit-grid input:focus,
html #app.dark .edit-grid select:focus,
html #app.dark .edit-grid textarea:focus {
  background: #16181e !important; border-color: #4f8cff !important;
}

html body.dark .wallet-modal .patient-name,
html #app.dark .wallet-modal .patient-name { color: #c5cad3 !important; }
html body.dark .wallet-modal .balance-box,
html #app.dark .wallet-modal .balance-box {
  background: linear-gradient(135deg, #14352a, #1a4735) !important;
  color: #86efac !important;
  box-shadow: 0 7px 18px rgba(0, 0, 0, .28) !important;
}
html body.dark .wallet-modal .wallet-expiry-banner,
html #app.dark .wallet-modal .wallet-expiry-banner {
  background: linear-gradient(135deg, #3a2e14, #493914) !important;
  border-color: #d4a72c !important;
  color: #fde68a !important;
}
html body.dark .wallet-reward-total,
html #app.dark .wallet-reward-total {
  background: linear-gradient(135deg, #1e3a5f, #1a1c22) !important;
  border-color: #3b82f6 !important;
  color: #93c5fd !important;
}
html body.dark .wallet-modal .wallet-input-group,
html #app.dark .wallet-modal .wallet-input-group {
  background: #22252d !important; border-color: #2c3038 !important; color: #e8eaed !important;
}
html body.dark .wallet-modal .wallet-input-group input,
html #app.dark .wallet-modal .wallet-input-group input {
  background: #121417 !important; border-color: #3a3f4a !important; color: #f1f3f4 !important;
}
html body.dark .wallet-reward-report,
html body.dark .wallet-report-in-modal,
html #app.dark .wallet-reward-report,
html #app.dark .wallet-report-in-modal {
  background: #1a1c22 !important; border-color: #2c3038 !important; box-shadow: none !important;
}
html body.dark .wallet-reward-report > header strong,
html body.dark .wallet-report-head strong,
html #app.dark .wallet-reward-report > header strong,
html #app.dark .wallet-report-head strong { color: #f1f3f4 !important; }
html body.dark .wallet-reward-report > header small,
html #app.dark .wallet-reward-report > header small { color: #9aa0a6 !important; }
html body.dark .wallet-reward-table-wrap,
html #app.dark .wallet-reward-table-wrap { border-color: #2c3038 !important; }
html body.dark .wallet-report-head button,
html #app.dark .wallet-report-head button {
  background: #1e3a5f !important; border-color: #3b82f6 !important; color: #93c5fd !important;
}
html body.dark .wallet-report-list > p,
html #app.dark .wallet-report-list > p { color: #9aa0a6 !important; }
html body.dark .wallet-report-list article,
html #app.dark .wallet-report-list article {
  background: #22252d !important; border-color: #2c3038 !important; border-right-color: #ef4444 !important;
}
html body.dark .wallet-report-list article.deposit,
html #app.dark .wallet-report-list article.deposit { border-right-color: #22c55e !important; }
html body.dark .wallet-report-list article.deposit > div strong,
html #app.dark .wallet-report-list article.deposit > div strong { color: #86efac !important; }
html body.dark .wallet-report-list article.withdraw > div strong,
html #app.dark .wallet-report-list article.withdraw > div strong { color: #fca5a5 !important; }
html body.dark .wallet-report-list article span,
html body.dark .wallet-report-list details,
html #app.dark .wallet-report-list article span,
html #app.dark .wallet-report-list details { color: #c5cad3 !important; }
html body.dark .wallet-report-list article small,
html #app.dark .wallet-report-list article small { color: #9aa0a6 !important; }
html body.dark .wallet-report-list details,
html #app.dark .wallet-report-list details { border-top-color: #3a3f4a !important; }
html body.dark .wallet-reward-delete,
html #app.dark .wallet-reward-delete {
  background: #3a1f24 !important; border-color: #7f1d1d !important; color: #fca5a5 !important;
}
html body.dark .wallet-reward-delete:hover,
html #app.dark .wallet-reward-delete:hover {
  background: #4c1f2c !important; color: #fecaca !important;
}
html body.dark .close-btn,
html body.dark .profile-crop-close,
html #app.dark .close-btn,
html #app.dark .profile-crop-close {
  background: #2a2f3a !important; color: #c5cad3 !important;
}
html body.dark .close-btn:hover,
html body.dark .profile-crop-close:hover,
html #app.dark .close-btn:hover,
html #app.dark .profile-crop-close:hover {
  background: #3a3f4a !important; color: #f1f3f4 !important;
}
html body.dark .deposit-btn,
html #app.dark .deposit-btn { background: #166534 !important; color: #bbf7d0 !important; }
html body.dark .deposit-btn:hover,
html #app.dark .deposit-btn:hover { background: #14532d !important; }
html body.dark .withdraw-btn,
html #app.dark .withdraw-btn { background: #7f1d1d !important; color: #fecaca !important; }
html body.dark .withdraw-btn:hover,
html #app.dark .withdraw-btn:hover { background: #991b1b !important; }

html body.dark .profile-crop-header p,
html body.dark .profile-crop-help,
html body.dark .profile-crop-zoom,
html #app.dark .profile-crop-header p,
html #app.dark .profile-crop-help,
html #app.dark .profile-crop-zoom { color: #9aa0a6 !important; }
html body.dark .angle-photo-nudge button,
html #app.dark .angle-photo-nudge button {
  background: #1e3a5f !important; border-color: #3b82f6 !important; color: #93c5fd !important;
}
html body.dark .angle-photo-nudge button:active,
html body.dark .angle-photo-nudge button:hover,
html #app.dark .angle-photo-nudge button:active,
html #app.dark .angle-photo-nudge button:hover {
  background: #254a78 !important; color: #dbeafe !important;
}
html body.dark .profile-photo-picker,
html #app.dark .profile-photo-picker {
  border-color: #2c3038 !important;
  background: linear-gradient(135deg, #22252d, #1a1c22) !important;
  color: #93c5fd !important;
}

/* Media modal */
html body.dark .media-header,
html body.dark .media-toolbar,
html body.dark .compare-head,
html #app.dark .media-header,
html #app.dark .media-toolbar,
html #app.dark .compare-head {
  background: #22252d !important; border-bottom-color: #2c3038 !important; color: #e8eaed !important;
}
html body.dark .media-all-btn,
html #app.dark .media-all-btn {
  background: #2a2f3a !important; border-color: #3a3f4a !important; color: #c5cad3 !important;
}
html body.dark .media-all-btn:hover,
html #app.dark .media-all-btn:hover {
  background: #3a3f4a !important; color: #f1f3f4 !important; box-shadow: none !important;
}
html body.dark .media-all-btn.active,
html #app.dark .media-all-btn.active {
  background: #4f8cff !important; border-color: #4f8cff !important; color: #fff !important;
}
html body.dark .media-path button,
html #app.dark .media-path button { color: #4f8cff !important; }
html body.dark .media-side,
html #app.dark .media-side {
  background: #16181e !important; border-left-color: #2c3038 !important;
}
html body.dark .folder-create,
html body.dark .upload-card,
html body.dark .media-content,
html body.dark .angle-upload-panel,
html body.dark .angle-stage-card,
html #app.dark .folder-create,
html #app.dark .upload-card,
html #app.dark .media-content,
html #app.dark .angle-upload-panel,
html #app.dark .angle-stage-card {
  background: #1a1c22 !important; border-color: #2c3038 !important; color: #e8eaed !important;
}
html body.dark .upload-card label,
html body.dark .service-picker strong,
html body.dark .guided-folder-create strong,
html body.dark .service-folder-create strong,
html body.dark .guided-folder-note strong,
html #app.dark .upload-card label,
html #app.dark .service-picker strong,
html #app.dark .guided-folder-create strong,
html #app.dark .service-folder-create strong,
html #app.dark .guided-folder-note strong { color: #c5cad3 !important; }
html body.dark .service-picker,
html #app.dark .service-picker {
  border-color: #2c3038 !important; background: #121417 !important;
}
html body.dark .service-group > span,
html #app.dark .service-group > span { color: #86efac !important; }
html body.dark .service-group label,
html #app.dark .service-group label { color: #c5cad3 !important; }
html body.dark .media-inventory-tree,
html body.dark .media-tree-node,
html #app.dark .media-inventory-tree,
html #app.dark .media-tree-node {
  background: #22252d !important; border-color: #2c3038 !important; color: #e8eaed !important;
}
html body.dark .media-tree-node:hover,
html #app.dark .media-tree-node:hover {
  background: #2a2f3a !important; color: #f1f3f4 !important;
}
html body.dark .media-selected-services,
html body.dark .media-section-required,
html #app.dark .media-selected-services,
html #app.dark .media-section-required {
  background: #22252d !important; border-color: #2c3038 !important; color: #c5cad3 !important;
}
html body.dark .folder-tile,
html #app.dark .folder-tile {
  background: #1e3a5f !important; border-color: #3b82f6 !important; color: #93c5fd !important;
}
html body.dark .folder-tile:hover,
html #app.dark .folder-tile:hover {
  background: #254a78 !important; color: #dbeafe !important;
}
html body.dark .folder-tile.no-consent-folder,
html #app.dark .folder-tile.no-consent-folder {
  background: #3a1f24 !important; border-color: #ef4444 !important; color: #fca5a5 !important;
}
html body.dark .folder-delete-btn:hover,
html body.dark .folder-delete-btn:focus-visible,
html #app.dark .folder-delete-btn:hover,
html #app.dark .folder-delete-btn:focus-visible {
  background: #3a1f24 !important; color: #fca5a5 !important;
}
html body.dark .folder-context-menu,
html #app.dark .folder-context-menu {
  background: #1a1c22 !important; border-color: #2c3038 !important;
  box-shadow: 0 18px 42px rgba(0, 0, 0, .45) !important;
}
html body.dark .folder-context-menu button,
html #app.dark .folder-context-menu button {
  background: #3a1f24 !important; color: #fca5a5 !important;
}
html body.dark .folder-context-menu button:hover,
html #app.dark .folder-context-menu button:hover {
  background: #4c1f2c !important; color: #fecaca !important;
}
html body.dark .media-item,
html #app.dark .media-item {
  background: #22252d !important; border-color: #2c3038 !important; color: #e8eaed !important;
}
html body.dark .media-item:hover,
html #app.dark .media-item:hover {
  background: #2a2f3a !important; border-color: #3a3f4a !important; color: #f1f3f4 !important;
}
html body.dark .media-item.no-consent-media,
html #app.dark .media-item.no-consent-media {
  background: #3a1f24 !important; border-color: #7f1d1d !important;
}
html body.dark .media-info,
html body.dark .media-path-label,
html body.dark .media-audit,
html #app.dark .media-info,
html #app.dark .media-path-label,
html #app.dark .media-audit { color: #c5cad3 !important; }
html body.dark .media-angle-badge,
html #app.dark .media-angle-badge {
  background: #1e3a5f !important; color: #93c5fd !important;
}
html body.dark .media-download-btn,
html #app.dark .media-download-btn {
  background: #14352a !important; color: #86efac !important;
}
html body.dark .media-download-btn:hover,
html #app.dark .media-download-btn:hover {
  background: #1a4735 !important; color: #bbf7d0 !important;
}
html body.dark .media-edit-btn,
html #app.dark .media-edit-btn {
  background: #2a2f3a !important; border-color: #3a3f4a !important; color: #c5cad3 !important;
}
html body.dark .media-edit-btn:hover,
html #app.dark .media-edit-btn:hover {
  background: #3a3f4a !important; color: #f1f3f4 !important;
}
html body.dark .media-list-search,
html #app.dark .media-list-search {
  background: #22252d !important; border-color: #2c3038 !important;
}
html body.dark .media-edit-body,
html #app.dark .media-edit-body { background: #16181e !important; }
html body.dark .media-edit-form label,
html #app.dark .media-edit-form label { color: #c5cad3 !important; }
html body.dark .angle-upload-overlay,
html body.dark .angle-upload-loader-card,
html #app.dark .angle-upload-overlay,
html #app.dark .angle-upload-loader-card {
  background: rgba(18, 19, 22, .82) !important; color: #e8eaed !important;
  border-color: #2c3038 !important;
}

/* Compare */
html body.dark .compare-head p,
html body.dark .compare-pair-title span,
html body.dark .compare-state,
html #app.dark .compare-head p,
html #app.dark .compare-pair-title span,
html #app.dark .compare-state { color: #9aa0a6 !important; }
html body.dark .compare-back-btn,
html #app.dark .compare-back-btn {
  background: #2a2f3a !important; border-color: #3a3f4a !important; color: #c5cad3 !important;
}
html body.dark .compare-back-btn:hover,
html #app.dark .compare-back-btn:hover {
  background: #14352a !important; border-color: #166534 !important; color: #86efac !important;
}
html body.dark .compare-pair-card,
html #app.dark .compare-pair-card {
  background: #1a1c22 !important; border-color: #2c3038 !important;
  box-shadow: 0 12px 28px rgba(0, 0, 0, .35) !important;
}
html body.dark .compare-pair-title,
html #app.dark .compare-pair-title { border-bottom-color: #2c3038 !important; }
html body.dark .compare-pair-title strong,
html #app.dark .compare-pair-title strong { color: #f1f3f4 !important; }
html body.dark .compare-photo-grid,
html #app.dark .compare-photo-grid { background: #2c3038 !important; }

html body.dark .modal-overlay,
html body.dark .wallet-modal-overlay,
html body.dark .profile-crop-overlay,
html #app.dark .modal-overlay,
html #app.dark .wallet-modal-overlay,
html #app.dark .profile-crop-overlay {
  background: rgba(0, 0, 0, .62) !important;
}
</style>
