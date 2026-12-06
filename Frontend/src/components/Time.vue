<template>
  <div
    class="time-page"
    :class="{ 'table-view-active': appointmentView === 'table' }"
    @click="closeAllPopupsAndFilters"
  >
    <div
      v-if="isFetching || categoryFilterLoading"
      class="schedule-loading"
      role="status"
      aria-live="polite"
      @click.stop
    >
      <div class="schedule-loading-card">
        <span class="schedule-loading-spinner" aria-hidden="true"></span>
        <span>{{ categoryFilterLoading ? 'در حال اعمال فیلتر بخش‌ها...' : 'در حال بارگذاری نوبت‌ها...' }}</span>
      </div>
    </div>

    <section v-if="!isFetching && !bookingScheduleReady" class="booking-setup-overlay" @click.stop>
      <div class="booking-setup-card">
        <span class="booking-setup-icon">🗓️</span>
        <span class="booking-setup-eyebrow">راه‌اندازی نوبت‌دهی</span>
        <h1>ابتدا روزها و ساعت‌های حضور را تعریف کنید</h1>
        <p>برای فعال‌شدن نوبت‌دهی، روزهای کاری و بازهٔ زمانی حضور مجموعه را در تنظیمات مشخص کنید. پس از ذخیره، نوبت‌دهی خودکار فعال می‌شود.</p>
        <button type="button" @click="$emit('open-schedule-settings')">تعریف برنامه نوبت‌دهی <span>←</span></button>
      </div>
    </section>

    <div v-if="appointmentView === 'table'" class="top-actions">
      <button
        v-if="appointmentView === 'table'"
        class="collapse-all-btn search-collapse-btn"
        type="button"
        :title="allCollapsed ? 'باز کردن همه روزها' : 'بستن همه روزها'"
        :aria-label="allCollapsed ? 'باز کردن همه روزها' : 'بستن همه روزها'"
        @click.stop="toggleAllDays"
      >
        <span :class="['arrow-all', { collapsed: allCollapsed }]">{{ allCollapsed ? '◀' : '▼' }}</span>
      </button>
      <div class="appointment-search-wrap">
        <div class="appointment-search-cluster">
          <div class="appointment-search-input-wrap" :class="{ 'is-year-mode': searchEntireYear }">
            <label
              class="appointment-search-scope-toggle"
              :class="{ active: searchEntireYear }"
              :title="searchEntireYear ? 'جست‌وجو در سال (فعال)' : 'جست‌وجو در ماه — برای کل سال تیک بزنید'"
            >
              <input
                type="checkbox"
                v-model="searchEntireYear"
                aria-label="جست‌وجو در سال"
                @change="onSearchEntireYearChanged"
              />
            </label>
            <input
              ref="globalSearchInput"
              type="text"
              v-model="searchQuery"
              @input="scheduleTableSearch"
              class="global-search-box"
              :class="{ 'is-assistant-typing': assistantTyping }"
              :placeholder="appointmentSearchPlaceholder"
              :aria-label="appointmentSearchPlaceholder"
            />
            <button v-if="searchQuery" type="button" class="appointment-search-clear" title="پاک‌کردن جستجو" aria-label="پاک‌کردن جستجو" @click.stop="clearAppointmentSearch">×</button>
          </div>
          <label v-if="searchEntireYear" class="appointment-year-search-picker" title="سال جست‌وجو">
            <select v-model="searchYear" @change="onSearchYearChanged">
              <option v-for="year in availableSearchYears" :key="year" :value="year">{{ formatScheduleYear(year) }}</option>
            </select>
          </label>
        </div>
        <div v-if="appliedSearchQuery.trim()" class="appointment-search-navigation">
          <button type="button" title="نتیجه قبلی" aria-label="نتیجه قبلی" :disabled="searchResults.length < 2" @click.stop="navigateSearch(-1)">↑</button>
          <span>{{ searchResults.length ? searchResultIndex + 1 : 0 }} از {{ searchResults.length }}</span>
          <button type="button" title="نتیجه بعدی" aria-label="نتیجه بعدی" :disabled="searchResults.length < 2" @click.stop="navigateSearch(1)">↓</button>
          <small v-if="activeSearchResultDateLabel" class="search-result-date">{{ activeSearchResultDateLabel }}</small>
        </div>
        <span v-if="yearSearchLoading" class="appointment-year-search-loading">در حال جست‌وجوی سال...</span>
      </div>

      <template v-if="appointmentView === 'table'">

      <button 
        v-if="can.has('appointments.sms')"
        class="sms-send-btn icon-sms-btn"
        type="button"
        title="ارسال پیامک"
        aria-label="ارسال پیامک"
        @click.stop="openSmsPanel"
      >
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6.5h18v11H3z"/><path d="m4 7 8 6 8-6"/></svg>
      </button>
      <div class="appointment-view-switch" role="tablist" aria-label="حالت نمایش نوبت‌ها">
        <button v-if="canUseTableView" type="button" role="tab" title="نمایش جدولی" aria-label="نمایش جدولی" :aria-selected="appointmentView === 'table'" :class="{ active: appointmentView === 'table' }" @click="switchAppointmentView('table')"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4z"/><path d="M4 10h16M9 5v14M15 5v14"/></svg></button>
        <button v-if="canUseTimelineView" type="button" role="tab" title="نمایش تایم‌لاین" aria-label="نمایش تایم‌لاین" :aria-selected="appointmentView === 'timeline'" :class="{ active: appointmentView === 'timeline' }" @click="switchAppointmentView('timeline')"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/></svg></button>
      </div>
      <button type="button" class="booking-filters-toggle" :class="{ active: bookingFiltersOpen, 'has-filter': bookingTimelineFilterActive || timelineSlotFilter !== 'all' }" title="فیلترها" aria-label="فیلترها" :aria-expanded="bookingFiltersOpen" @click.stop="bookingFiltersOpen = !bookingFiltersOpen">
        <svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg>
      </button>
      <div v-if="bookingFiltersOpen" class="booking-timeline-filters table-booking-filters" aria-label="فیلتر جدولی وقت‌دهی خدمات">
        <label><select v-model="draftBookingRootSectionFilter" aria-label="بخش" @change="onDraftBookingRootSectionChanged"><option value="">بخش</option><option v-for="section in enabledBookingRootSectionOptions" :key="section.id" :value="String(section.id)">{{ section.label }}</option></select></label>
        <label v-if="bookingSubsectionFilterOptions.length"><select v-model="draftBookingServiceFilter" aria-label="زیربخش" @change="onDraftBookingServiceFilterChanged"><option value="">زیربخش</option><option v-for="section in bookingSubsectionFilterOptions" :key="section.id" :value="String(section.id)">{{ section.label }}</option></select></label>
        <label v-if="bookingSecondSubsectionFilterOptions.length"><select v-model="draftBookingSecondSubsectionFilter" aria-label="زیربخش دوم" @change="onDraftBookingSecondSubsectionFilterChanged"><option value="">زیربخش دوم</option><option v-for="section in bookingSecondSubsectionFilterOptions" :key="section.id" :value="String(section.id)">{{ section.label }}</option></select></label>
        <label v-if="bookingThirdSubsectionFilterOptions.length"><select v-model="draftBookingThirdSubsectionFilter" aria-label="زیربخش سوم" @change="onDraftBookingThirdSubsectionFilterChanged"><option value="">زیربخش سوم</option><option v-for="section in bookingThirdSubsectionFilterOptions" :key="section.id" :value="String(section.id)">{{ section.label }}</option></select></label>
        <label><select v-model="draftBookingResourceFilter" aria-label="پزشک / اپراتور"><option value="">پزشک / اپراتور</option><option v-for="resource in bookingResourceFilterOptions" :key="resource.value" :value="resource.value">{{ resource.label }}</option></select></label>
        <button type="button" class="booking-filter-apply" title="اعمال فیلتر" aria-label="اعمال فیلتر" @click="applyBookingTimelineFilters"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
        <button v-if="bookingTimelineFilterActive" type="button" class="booking-filter-clear" @click="clearBookingTimelineFilters">پاک کردن</button>
        <div class="booking-slot-filter">
          <button type="button" :class="{active: timelineSlotFilter === 'all'}" @click="timelineSlotFilter = 'all'">همه ساعت‌ها</button>
          <button type="button" :class="{active: timelineSlotFilter === 'empty'}" @click="timelineSlotFilter = 'empty'">خالی</button>
          <button type="button" :class="{active: timelineSlotFilter === 'filled'}" @click="timelineSlotFilter = 'filled'">پر</button>
        </div>
      </div>
      <div v-if="showBestStaffCard" class="best-staff-month-card">
        <img v-if="bestStaffOfMonth.image" :src="bestStaffOfMonth.image" alt="">
        <span v-else class="best-staff-avatar">{{ bestStaffOfMonth.name.charAt(0) }}</span>
        <span class="best-staff-copy"><small>بهترین پرسنل ماه</small><strong>{{ bestStaffOfMonth.name }}</strong></span>
        <b>{{ bestStaffOfMonth.count.toLocaleString('fa-IR') }} نوبت</b>
      </div>
      <div v-if="canViewMonthlyFinancialSummary" class="monthly-financial-summary" :class="{ 'is-open': monthlyFinancialSummaryOpen }" @click.stop>
        <button type="button" class="monthly-financial-toggle" :title="monthlyFinancialSummaryOpen ? 'بستن خلاصه مالی' : 'نمایش خلاصه مالی ماه'" :aria-label="monthlyFinancialSummaryOpen ? 'بستن خلاصه مالی' : 'نمایش خلاصه مالی ماه'" :aria-expanded="monthlyFinancialSummaryOpen" aria-controls="table-monthly-financial-content" @click="monthlyFinancialSummaryOpen = !monthlyFinancialSummaryOpen">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-12a2 2 0 0 1 2-2h12"/><path d="M2 8h16M15 13h5"/><circle cx="15" cy="13" r=".7"/></svg>
        </button>
        <div id="table-monthly-financial-content" class="monthly-financial-content" :aria-hidden="!monthlyFinancialSummaryOpen">
          <span class="monthly-financial-period">{{ currentScheduleMonthLabel }}</span>
          <span v-if="canViewMonthlyIncome" class="monthly-financial-item cashbox">
            <small>درآمد ماه</small>
            <strong>{{ formatDisplayMoney(monthlyCashboxTotal) }}</strong>
            <em>تومان</em>
          </span>
          <span v-if="canViewMonthlyProfit" class="monthly-financial-item profit">
            <small>سود کلینیک ماه</small>
            <strong>{{ formatDisplayMoney(monthlyClinicProfit) }}</strong>
            <em>تومان</em>
          </span>
        </div>
      </div>
      </template>
    </div>

    <div
      v-if="appointmentView === 'table'"
      ref="tableContainer"
      class="table-container"
      @scroll.passive="onTableContainerScroll"
    >
      <table class="main-schedule-table">

        <thead>
          <tr>

            <th v-if="colVisible('name')"
              class="sticky-header resizable-th soft-column-divider"
              :class="{ 'filtered-header': selectedCustomerLevels.length > 0 }"
              :style="{ width: columnWidths.lastname + 'px' }"
            >
              <div class="header-with-filter">
                <span>نام و نام خانوادگی</span>
                <button type="button" class="filter-btn" title="فیلتر سطح مشتری" @click.stop="toggleCustomerLevelFilter"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
              </div>
              <div v-if="showCustomerLevelFilter" class="filter-dropdown" @click.stop>
                <label v-for="level in customerLevelFilterOptions" :key="level.value">
                  <input v-model="selectedCustomerLevels" type="checkbox" :value="level.value">{{ level.label }}
                </label>
              </div>
              <div
                class="resize-handle"
                @mousedown="startResize($event, 'lastname')"
                @dblclick.stop="autoFitColumn($event, 'lastname')"
              ></div>
            </th>

            <th v-if="colVisible('gender')"
              class="sticky-header resizable-th"
              :style="{ width: columnWidths.gender + 'px' }"
              :class="{ 'filtered-header': selectedGenders.length > 0 }"
            >
              <div class="header-with-filter"><span>جنسیت</span><button class="filter-btn" @click.stop="toggleGenderFilter"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button></div>
              <div v-if="showGenderFilter" class="filter-dropdown" @click.stop><label v-for="gender in ['زن','مرد']" :key="gender"><input v-model="selectedGenders" type="checkbox" :value="gender">{{ gender }}</label></div>
              <div
                class="resize-handle"
                @mousedown="startResize($event, 'gender')"
                @dblclick.stop="autoFitColumn($event, 'gender')"
              ></div>
            </th>

            <th v-if="colVisible('phone')"
              class="sticky-header phone-col resizable-th soft-column-divider"
              :style="{ width: columnWidths.phone + 'px' }"
            >
              شماره تماس
              <div
                class="resize-handle"
                @mousedown="startResize($event, 'phone')"
                @dblclick.stop="autoFitColumn($event, 'phone')"
              ></div>
            </th>

            <th v-if="colVisible('file_number')"
              class="sticky-header file-col resizable-th"
              :style="{ width: columnWidths.fileNumber + 'px' }"
            >
              شماره پرونده
              <div
                class="resize-handle"
                @mousedown="startResize($event, 'fileNumber')"
                @dblclick.stop="autoFitColumn($event, 'fileNumber')"
              ></div>
            </th>

            <th v-if="colVisible('time')"
              class="sticky-header time-col resizable-th"
              :style="{ width: columnWidths.time + 'px' }"
              :class="{ 'filtered-header': emptyTimeFilterActive }"
            >
              <div class="header-with-filter time-empty-filter-head"><span>ساعت</span><button class="filter-btn" @click.stop="openEmptyTimeFilterModal"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button></div>
              <div
                class="resize-handle"
                @mousedown="startResize($event, 'time')"
                @dblclick.stop="autoFitColumn($event, 'time')"
              ></div>
            </th>

            <th v-if="colVisible('status')"
              class="sticky-header resizable-th"
              :style="{ width: columnWidths.status + 'px' }"
              :class="{ 'filtered-header': selectedStatuses.length > 0 }"
            >
              <div class="header-with-filter">
                <span>وضعیت</span>

                <button
                  class="filter-btn"
                  @click.stop="toggleStatusFilter"
                >
                  <svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg>
                </button>
              </div>

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'status')"
                @dblclick.stop="autoFitColumn($event, 'status')"
              ></div>

              <div
                v-if="showStatusFilter"
                class="filter-dropdown"
                @click.stop
              >
                <label>
                  <input
                    type="checkbox"
                    value="در انتظار وقت"
                    v-model="selectedStatuses"
                  />
                  در انتظار وقت
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="وقت داده شد"
                    v-model="selectedStatuses"
                  />
                  وقت داده شد
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="آمد"
                    v-model="selectedStatuses"
                  />
                  آمد
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="کنسل شد"
                    v-model="selectedStatuses"
                  />
                  کنسل شد
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="پاسخ نداد"
                    v-model="selectedStatuses"
                  />
                  پاسخ نداد
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="پیگیری"
                    v-model="selectedStatuses"
                  />
                  پیگیری
                </label>
                <label>
                  <input
                    type="checkbox"
                    value="انتقال داده شده"
                    v-model="selectedStatuses"
                  />
                  انتقال داده شده
                </label>
              </div>
            </th>

            <th v-if="colVisible('source')"
              class="sticky-header resizable-th"
              :style="{ width: columnWidths.source + 'px' }"
              :class="{ 'filtered-header': selectedSources.length > 0 }"
            >
              <div class="header-with-filter">
                <span>نحوه آشنایی</span>

                <button
                  class="filter-btn"
                  @click.stop="toggleSourceFilter"
                >
                  <svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg>
                </button>
              </div>

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'source')"
                @dblclick.stop="autoFitColumn($event, 'source')"
              ></div>

              <div
                v-if="showSourceFilter"
                class="filter-dropdown"
                @click.stop
              >
                <label
                  v-for="src in sourceOptions"
                  :key="src.id"
                >
                  <input
                    type="checkbox"
                    :value="src.name"
                    v-model="selectedSources"
                  />

                  <span class="source-option-content"><span v-if="src.icon" class="source-icon">{{ src.icon }}</span><span>{{ src.name }}</span></span>
                </label>
              </div>
            </th>

            <th v-if="colVisible('description')"
              class="sticky-header desc-col resizable-th"
              :style="{ width: columnWidths.description + 'px' }"
            >
              توضیحات

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'description')"
                @dblclick.stop="autoFitColumn($event, 'description')"
              ></div>
            </th>

            <th v-if="colVisible('done')"
              class="sticky-header resizable-th"
              :style="{ width: columnWidths.done + 'px' }"
              :class="{ 'filtered-header': selectedDone.length > 0 }"
            >
              <div class="header-with-filter">
                <span>انجام کار</span>

                <button
                  class="filter-btn"
                  @click.stop="toggleDoneFilter"
                >
                  <svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg>
                </button>
              </div>

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'done')"
                @dblclick.stop="autoFitColumn($event, 'done')"
              ></div>

              <div
                v-if="showDoneFilter"
                class="filter-dropdown"
                @click.stop
              >
                <label>
                  <input
                    type="checkbox"
                    value="انجام شد"
                    v-model="selectedDone"
                  />
                  انجام شد
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="انجام نشد"
                    v-model="selectedDone"
                  />
                  انجام نشد
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="ترمیم"
                    v-model="selectedDone"
                  />
                  ترمیم
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="انتقال"
                    v-model="selectedDone"
                  />
                  انتقال
                </label>

                <label>
                  <input
                    type="checkbox"
                    value="مشاوره"
                    v-model="selectedDone"
                  />
                  مشاوره
                </label>
              </div>
            </th>

            <th v-if="colVisible('services')"
              class="sticky-header service-col resizable-th"
              :style="{ width: columnWidths.service + 'px' }"
              :class="{ 'filtered-header': serviceFilterCount > 0 }"
            >
              <div class="header-with-filter">
                <span>خدمات</span>
                <button type="button" class="filter-btn" :class="{ active: serviceFilterCount > 0 }" title="فیلتر خدمات" @click.stop="openServiceFilterModal">
                  <b v-if="serviceFilterCount">{{ serviceFilterCount }}</b><span v-else class="filter-icon-wrap"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></span>
                </button>
              </div>

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'service')"
                @dblclick.stop="autoFitColumn($event, 'service')"
              ></div>
            </th>

            <th
              v-if="(appointmentColumns.payment_link) && colVisible('payment_link')"
              class="sticky-header payment-link-col resizable-th"
              :style="{ width: columnWidths.paymentLink + 'px' }"
            >
              لینک پرداخت

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'paymentLink')"
                @dblclick.stop="autoFitColumn($event, 'paymentLink')"
              ></div>
            </th>



            <th v-if="colVisible('appointment_sms')"
              class="sticky-header sms-col resizable-th"
              :style="{ width: columnWidths.appointmentSms + 'px' }"
              :class="{ 'filtered-header': selectedAppointmentSms.length > 0 }"
            >
              <div class="header-with-filter"><span>پیامک وقت دهی</span><button class="filter-btn" @click.stop="toggleAppointmentSmsFilter"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button></div>
              <div v-if="showAppointmentSmsFilter" class="filter-dropdown" @click.stop><label v-for="item in smsFilterOptions" :key="item.value"><input v-model="selectedAppointmentSms" type="checkbox" :value="item.value">{{ item.label }}</label></div>

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'appointmentSms')"
                @dblclick.stop="autoFitColumn($event, 'appointmentSms')"
              ></div>
            </th>

            <th v-if="colVisible('info_sms')"
              class="sticky-header sms-col resizable-th"
              :style="{ width: columnWidths.infoSms + 'px' }"
              :class="{ 'filtered-header': selectedInfoSms.length > 0 }"
            >
              <div class="header-with-filter"><span>پیامک اطلاعات</span><button class="filter-btn" @click.stop="toggleInfoSmsFilter"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button></div>
              <div v-if="showInfoSmsFilter" class="filter-dropdown" @click.stop><label v-for="item in smsFilterOptions" :key="item.value"><input v-model="selectedInfoSms" type="checkbox" :value="item.value">{{ item.label }}</label></div>

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'infoSms')"
                @dblclick.stop="autoFitColumn($event, 'infoSms')"
              ></div>
            </th>

            <th v-if="colVisible('amount')"
              class="sticky-header amount-col resizable-th"
              :style="{ width: columnWidths.amount + 'px' }"
              :class="{ 'filtered-header': amountFilterActive }"
            >
              <div class="header-with-filter"><span>مبلغ</span><button type="button" class="filter-btn" :class="{ active: amountFilterActive }" title="فیلتر مبلغ پرداخت‌شده" @click.stop="openAmountFilterModal"><b v-if="amountFilterActive">✓</b><template v-else><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></template></button></div>

              <div
                class="resize-handle"
                @mousedown="startResize($event, 'amount')"
                @dblclick.stop="autoFitColumn($event, 'amount')"
              ></div>
            </th>

            <th
              v-if="appointmentColumns.photo_status && colVisible('photo_status')"
              class="sticky-header photo-status-col"
              :class="{ 'filtered-header': selectedBeforePhotoStates.length > 0 }"
            >
              <div class="header-with-filter"><span>عکس<br>قبل</span><button type="button" class="filter-btn" title="فیلتر وضعیت عکس قبل" @click.stop="togglePhotoFilter('before')"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button></div>
              <div v-if="showBeforePhotoFilter" class="filter-dropdown photo-filter-dropdown" @click.stop>
                <label v-for="option in photoStateOptions" :key="option.value"><input v-model="selectedBeforePhotoStates" type="checkbox" :value="option.value"><i :class="`photo-filter-dot ${option.value}`"></i>{{ option.label }}</label>
              </div>
            </th>

            <th
              v-if="appointmentColumns.photo_status && colVisible('photo_status')"
              class="sticky-header photo-status-col"
              :class="{ 'filtered-header': selectedAfterPhotoStates.length > 0 }"
            >
              <div class="header-with-filter"><span>عکس<br>بعد</span><button type="button" class="filter-btn" title="فیلتر وضعیت عکس بعد" @click.stop="togglePhotoFilter('after')"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button></div>
              <div v-if="showAfterPhotoFilter" class="filter-dropdown photo-filter-dropdown" @click.stop>
                <label v-for="option in photoStateOptions" :key="option.value"><input v-model="selectedAfterPhotoStates" type="checkbox" :value="option.value"><i :class="`photo-filter-dot ${option.value}`"></i>{{ option.label }}</label>
              </div>
            </th>

            <th class="sticky-header row-action-col">
              عملیات
            </th>

          </tr>
        </thead>

        <tbody
          v-for="day in visibleScheduleDays"
          :key="day.id"
          :data-day-number="day.dayNum"
          :data-day-rows-key="dayRowsKey(day)"
        >

          <tr
            v-lock-controls="isDayReadonly(day)"
            class="day-separator-row"
            :class="{
              'holiday-day': day.isHoliday,
              'today-day': isToday(day),
              'day-has-search-results': appointmentSearchResultCountForDay(day) > 0
            }"
          >
            <td
              :colspan="appointmentTableColspan"
              role="button"
              tabindex="0"
              :aria-expanded="!day.collapsed"
              :aria-label="`${day.dateLabel}؛ ${day.collapsed ? 'باز کردن روز' : 'بستن روز'}`"
              @click="toggleDay(day)"
              @keydown.enter.self.prevent="toggleDay(day)"
              @keydown.space.self.prevent="toggleDay(day)"
            >

              <div class="day-row-content">

                <div class="day-btns-left">

                  <button
                    v-if="canCreateBookingOnDay(day) && can.has('appointments.create')"
                    type="button"
                    class="mini-btn"
                    title="افزودن نوبت"
                    aria-label="افزودن نوبت"
                    @click.stop="addRow(day)"
                  >+</button>

                  <button
                    v-if="can.has('appointments.day_report')"
                    class="mini-btn day-chart-trigger"
                    title="گزارش روز"
                    aria-label="گزارش روز"
                    data-keep-enabled @click.stop="openDailyReport(day)"
                  >
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <path d="M5 19V5" />
                      <path d="M5 19h14" />
                      <path d="M9 16v-5" />
                      <path d="M13 16V8" />
                      <path d="M17 16v-7" />
                    </svg>
                  </button>

                  <div v-if="canViewDailyFinancialSummary" class="day-summary-left">
                    <span v-if="canViewAppointmentIncome">
                      درآمد:
                      {{ formatDisplayMoney(getDayTotalAmount(day)) }}
                    </span>

                    <span v-if="canViewClinicProfit">
                      سود:
                      {{ formatDisplayMoney(getDayClinicProfit(day)) }}
                    </span>
                  </div>

                </div>

                <span class="day-label">
                  {{ day.dateLabel }}
                  <small v-if="isToday(day)" class="today-badge">امروز</small>
                  <small v-if="isBookingDayCapacityFull(day)" class="day-capacity-full">تکمیل ظرفیت</small>
                  <small v-if="appointmentSearchResultCountForDay(day)" class="day-search-result-badge">
                    {{ appointmentSearchResultCountForDay(day).toLocaleString('fa-IR') }} نتیجه
                  </small>
                </span>

                <div
                  v-if="day.holidayTitle"
                  class="holiday-event"
                >
                  {{ day.holidayTitle }}
                </div>

              </div>

            </td>
          </tr>

          <template v-if="!day.collapsed">

          <!-- وقتی ردیف‌های باز ماه زیاد است فقط روزهای نزدیک صفحه رندر می‌شوند
               و بقیه یک ردیف هم‌ارتفاع جای‌نگهدار دارند؛ وگرنه هر تغییر کوچک
               کل ردیف‌های ماه را دوباره می‌سازد و صفحه گیر می‌کند. -->
          <tr
            v-if="!isDayRowsRendered(day)"
            class="day-rows-placeholder"
            aria-hidden="true"
          >
            <td
              :colspan="appointmentTableColspan"
              :style="{ height: dayRowsPlaceholderHeight(day) + 'px' }"
            ></td>
          </tr>

          <tr
            v-for="(row, visibleIndex) in (isDayRowsRendered(day) ? getFilteredRows(day) : [])"
            :key="row._rowId"
            v-lock-controls="isDayReadonly(day)"
            :id="'row-' + row._rowId"
            :class="[
              'data-row',
              isDayReadonly(day) ? 'past-readonly-row' : '',
              visibleIndex % 2 === 1 ? 'stripe' : '',
              isAppointmentSearchResult(row) ? 'search-result-row' : '',
              highlightedRowId === row._rowId ? 'search-highlight-row' : '',
              isRowSaveFailed(row) ? 'save-failed-row' : '',
              isDebtor(row) ? 'debtor-row' : '',
              isCreditor(row) ? 'creditor-row' : '',
              isProblematicCustomer(row) ? 'problematic-customer-row' : ''
            ]"
          >

              <td v-lock-controls="!colEditable('name', row, day)" v-if="colVisible('name')" class="soft-column-divider" :style="{ width: columnWidths.lastname + 'px' }" style="text-align: center !important;">
                <div class="appointment-patient-name">
                  <PatientAvatar
                    v-if="row.hasPatientFile"
                    :src="row.profileThumbnailUrl"
                    :level="row.customerLevel"
                    :size="24"
                    clickable
                    title="باز کردن پرونده در صفحه جدید"
                    @mouseenter="showAvatarPreview($event, row.profilePhotoUrl || row.profileThumbnailUrl, row.customerLevel)"
                    @mouseleave="hideAvatarPreview"
                    data-keep-enabled @click.stop="openPatientProfileFromRow(row)"
                  />
                  <span v-else-if="row.lastname" class="no-patient-file" title="برای این شخص پرونده تشکیل نشده است" aria-label="پرونده تشکیل نشده">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3.75h9.2L19 8.55v11.7H5z"/><path d="M14 3.75v5h5"/><path d="M8.5 14.5h7M8.5 17.5h4.5"/></svg>
                  </span>
                  <span v-if="isDebtor(row)" class="debtor-warning-icon" :title="`هشدار بدهکاری: ${formatDisplayMoney(debtorWarningAmount(row))} تومان`">!</span>
                  <span v-if="isCreditor(row)" class="creditor-warning-icon" :title="`طلبکار: ${formatDisplayMoney(Math.abs(appointmentBalanceAmount(row)))} تومان`">ط</span>
                  <template v-if="!row.appointmentId || editingPatientNameRowId === row._rowId">
                    <input
                      v-model="row.lastname"
                      :class="{ 'problematic-customer-name': isProblematicCustomer(row) }"
                      :title="row.hasPatientFile ? 'نام مراجعه‌کننده' : ''"
                      @click.stop
                      @focus="onPatientNameFocus(row)"
                      @input="onPatientNameInput(row)"
                      @keyup.enter.prevent="$event.target.blur()"
                      @blur="finishPatientNameEdit(row)"
                    />
                    <div
                      v-if="tablePatientSearchRowId === row._rowId"
                      class="timeline-patient-results table-patient-results"
                      @mousedown.prevent
                    >
                      <div v-if="tablePatientSearchLoading" class="timeline-patient-search-state">در حال جست‌وجو...</div>
                      <button
                        v-for="patient in tablePatientSearchResults"
                        v-else
                        :key="patient.id || patient.file_number || patient.national_id"
                        type="button"
                        class="timeline-patient-result"
                        @click="selectTablePatient(row, patient)"
                      >
                        <PatientAvatar :patient="patient" :level="normalizeCustomerLevel(patient.customer_level)" :size="38" />
                        <span class="timeline-patient-result-info">
                          <strong>{{ `${patient.first_name || ''} ${patient.last_name || ''}`.trim() || 'بدون نام' }}</strong>
                          <small>{{ patientSearchIdentityText(patient) }}</small>
                        </span>
                        <em :class="`level-${normalizeCustomerLevel(patient.customer_level)}`">{{ customerLevelLabel(patient.customer_level) }}</em>
                      </button>
                      <div v-if="!tablePatientSearchLoading && !tablePatientSearchResults.length" class="timeline-patient-search-state">پرونده‌ای با این مشخصات پیدا نشد.</div>
                    </div>
                  </template>
                  <span
                    v-else
                    class="appointment-patient-name-value"
                    :class="{ 'problematic-customer-name': isProblematicCustomer(row) }"
                    title="برای ویرایش کلیک کنید"
                    tabindex="0"
                    @click.stop="startPatientNameEdit(row)"
                    @keyup.enter.stop.prevent="startPatientNameEdit(row)"
                  >{{ row.lastname }}</span>
                  <button
                    v-if="isRowSaveFailed(row)"
                    type="button"
                    class="row-save-retry-btn"
                    title="ذخیره این نوبت انجام نشد؛ برای تلاش مجدد کلیک کنید"
                    @click.stop="retryFailedRowSave(row)"
                  >تلاش مجدد</button>
                </div>
              </td>

              <td v-lock-controls="!colEditable('gender', row, day)" v-if="colVisible('gender')" :style="{ width: columnWidths.gender + 'px' }">
                <select v-model="row.gender" @change="saveData(0)">
                  <option value=""></option>
                  <option>زن</option>
                  <option>مرد</option>
                </select>
              </td>

              <td v-lock-controls="!colEditable('phone', row, day)" v-if="colVisible('phone')" class="phone-col soft-column-divider" :style="{ width: columnWidths.phone + 'px' }">
                <div class="appointment-patient-phone" :class="{ 'patient-search-open': tablePhoneSearchRowId === row._rowId }">
                  <input
                    v-if="canViewPatientPhone"
                    v-model="row.phone"
                    class="phone-number-input"
                    autocomplete="off"
                    placeholder=""
                    @input="onTablePhoneInput(row)"
                    @focus="onTablePhoneInput(row)"
                    @blur="onTablePhoneBlur(row)"
                  />
                  <input
                    v-else
                    :value="displayPatientPhone(row.phone)"
                    readonly
                    class="masked-phone-input phone-number-input"
                    title="نمایش شماره تماس برای این نقش غیرفعال است"
                  />
                  <div
                    v-if="tablePhoneSearchRowId === row._rowId"
                    class="timeline-patient-results table-patient-results"
                    @mousedown.prevent
                  >
                    <div v-if="tablePhoneSearchLoading" class="timeline-patient-search-state">در حال جست‌وجو...</div>
                    <button
                      v-for="patient in tablePhoneSearchResults"
                      v-else
                      :key="patient.id || patient.phone || patient.file_number"
                      type="button"
                      class="timeline-patient-result"
                      @click="selectTablePhonePatient(row, patient)"
                    >
                      <PatientAvatar :patient="patient" :level="normalizeCustomerLevel(patient.customer_level)" :size="38" />
                      <span class="timeline-patient-result-info">
                        <strong>{{ `${patient.first_name || ''} ${patient.last_name || ''}`.trim() || 'بدون نام' }}</strong>
                        <small>{{ patientPhoneSearchIdentityText(patient) }}</small>
                      </span>
                      <em :class="`level-${normalizeCustomerLevel(patient.customer_level)}`">{{ customerLevelLabel(patient.customer_level) }}</em>
                    </button>
                    <div v-if="!tablePhoneSearchLoading && !tablePhoneSearchResults.length" class="timeline-patient-search-state">پرونده‌ای با این شماره پیدا نشد.</div>
                  </div>
                </div>
              </td>

              <td v-lock-controls="!colEditable('file_number', row, day)" v-if="colVisible('file_number')"
                class="file-col"
                :style="{ width: columnWidths.fileNumber + 'px' }"
              >
                <div class="file-number-cell">
                  <input
                    :value="row.fileNumber"
                    title="شماره پرونده را وارد کنید یا خالی بگذارید تا سیستم تولید کند"
                    @input="handleTableFileNumberInput(row, $event)"
                    @blur="lookupTablePatientByFileNumber(row)"
                    @keyup.enter.prevent="lookupTablePatientByFileNumber(row, true)"
                  />
                  <button
                    v-if="rowNeedsPatientFile(row) && can.has('patients.create')"
                    type="button"
                    class="create-patient-file-btn"
                    title="تشکیل پرونده"
                    aria-label="تشکیل پرونده"
                    data-keep-enabled
                    @click.stop="openCreatePatientFile(row)"
                  >+</button>
                </div>
              </td>

              <td v-lock-controls="!colEditable('time', row, day)" v-if="colVisible('time')"
                class="time-col"
                :style="{
                  width: columnWidths.time + 'px',
                  '--row-service-time-gradient': rowServiceTimeGradient(row)
                }"
              >

                <date-picker
                  v-model="row.time"
                  type="time"
                  :color="rowServiceTimeColors(row)[0]"
                  format="HH:mm"
                  display-format="HH:mm"
                  :auto-submit="true"
                  :editable="false"
                  :clearable="false"
                  :jump-minute="appointmentMinuteStep"
                  :round-minute="appointmentMinuteStep > 1"
                  input-class="time-picker-input"
                  popover-class="time-picker-popover"
                  @update:model-value="sortDayRowsByTime(day); persistDirectAppointment(row)"
                />

              </td>

              <td v-lock-controls="!colEditable('status', row, day)" v-if="colVisible('status')"
                :class="statusColor(row.status)"
                :style="{ width: columnWidths.status + 'px' }"
              >
                <select
                  :value="row.status"
                  :class="statusColor(row.status)"
                  @change="onAppointmentStatusSelected(row, $event)"
                >
                  <option value=""></option>
                  <option value="وقت داده شد">وقت داده شد</option>
                  <option value="آمد">آمد</option>
                  <option value="کنسل شد">کنسل شد</option>
                  <option value="پاسخ نداد">پاسخ نداد</option>
                  <option value="پیگیری">پیگیری</option>
                  <option value="انتقال داده شده">انتقال وقت</option>
                  <option value="در انتظار وقت">در انتظار وقت</option>
                </select>
              </td>

              <td v-lock-controls="!colEditable('source', row, day)" v-if="colVisible('source')"
                class="wide-col"
                :style="{ width: columnWidths.source + 'px' }"
              >

                <select v-model="row.source" @change="onSourceChanged(row)">

                  <option value=""></option>

                  <option
                    v-for="src in sourceOptions"
                    :key="src.id"
                    :value="src.name"
                  >
                    {{ src.icon ? `${src.icon} ${src.name}` : src.name }}
                  </option>

                </select>

              </td>

              <td v-lock-controls="!colEditable('description', row, day)" v-if="colVisible('description')"
                class="desc-col"
                :style="{ width: columnWidths.description + 'px' }"
              >
                <div class="description-with-doctor-note">
                  <input
                    style="text-align: center !important;"
                    v-model="row.description"
                    :title="row.description || 'بدون توضیحات'"
                    :readonly="isDayReadonly(day) || !colEditable('description', row, day)"
                    @blur="saveData(0)"
                    data-keep-enabled @click.stop="showDescription(row)"
                    @dblclick.stop="showDescription(row)"
                  />
                  <button
                    v-if="canViewDoctorNotes"
                    type="button"
                    class="doctor-note-trigger"
                    :class="{ 'has-note': hasDoctorNote(row), 'unread-note': canSeeDoctorNoteAlert && row.doctorNoteUnread, 'seen-note': hasDoctorNote(row) && (!canSeeDoctorNoteAlert || !row.doctorNoteUnread) }"
                    :title="canSeeDoctorNoteAlert && row.doctorNoteUnread ? 'پیام جدید پزشک؛ برای مشاهده باز کنید' : (hasDoctorNote(row) ? 'مشاهده گفت‌وگوی نوبت' : 'شروع گفت‌وگوی نوبت')"
                    :aria-label="canSeeDoctorNoteAlert && row.doctorNoteUnread ? 'پیام جدید پزشک؛ گفت‌وگو را باز کنید' : 'گفت‌وگوی نوبت'"
                    data-keep-enabled @click.stop="openDoctorNote(row)"
                  >
                    <svg class="doctor-note-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5.75h14A1.75 1.75 0 0 1 20.75 7.5v7A1.75 1.75 0 0 1 19 16.25h-6.2L8.2 19.7a.7.7 0 0 1-1.15-.54v-2.91H5A1.75 1.75 0 0 1 3.25 14.5v-7A1.75 1.75 0 0 1 5 5.75z"/><path d="M8.2 10.2h7.6M8.2 13h5"/></svg>
                    <span v-if="canSeeDoctorNoteAlert && row.doctorNoteUnread" class="doctor-note-alert" aria-hidden="true"></span>
                    <span v-else-if="hasDoctorNote(row)" class="doctor-note-check">✓</span>
                  </button>
                </div>
              </td>

              <td v-lock-controls="!colEditable('done', row, day)" v-if="colVisible('done')"
  :style="{ width: columnWidths.done + 'px' }"
  :class="[doneColor(row.done), { 'done-locked': !canChooseDone(row) }]"
  :title="canChooseDone(row) ? '' : 'ابتدا وضعیت نوبت را «آمد» کنید'"
>

  <select v-model="row.done" :disabled="!canChooseDone(row)" @change="onDoneChanged(row)">
                  <option value=""></option>
                  <option>انجام شد</option>
                  <option>انجام نشد</option>
                  <option>ترمیم</option>
                  <option>مشاوره</option>
                </select>

              </td>

              <td v-lock-controls="!colEditable('services', row, day)" v-if="colVisible('services')"
                class="service-col service-cell"
                :style="{ width: columnWidths.service + 'px' }"
                @click.stop
              >

                <button
                  class="service-mini-btn"
                  :class="{ 'service-active': hasService(row) }"
                  :title="serviceButtonTitle(row)"
                  :aria-label="serviceButtonTitle(row)"
                  data-keep-enabled @click.stop="toggleServicePopup(row._rowId)"
                >
                  <span class="service-mini-icon" aria-hidden="true">✦</span>
                </button>

              </td>

              <td v-lock-controls="!colEditable('payment_link', row, day)"
                v-if="(appointmentColumns.payment_link) && colVisible('payment_link')"
                class="payment-link-col"
                :style="{ width: columnWidths.paymentLink + 'px' }"
              >
                <button
                  type="button"
                  class="payment-link-btn"
                  :class="{ sent: Number(row.paymentLinkSentCount || 0) > 0 }"
                  @click.stop="openPaymentLinkModal(day, row)"
                >
                  لینک
                  <span v-if="Number(row.paymentLinkSentCount || 0)">{{ row.paymentLinkSentCount }}</span>
                </button>
              </td>

              <td v-lock-controls="!colEditable('appointment_sms', row, day)" v-if="colVisible('appointment_sms')"
                class="sms-col"
                :style="{ width: columnWidths.appointmentSms + 'px' }"
              >

                <select
                  v-model="row.appointmentSms"
                  :class="smsColor(row.appointmentSms)"
                >
                  <option value=""></option>
                  <option>انتظار</option>
                  <option>ارسال شد</option>
                </select>

              </td>

              <td v-lock-controls="!colEditable('info_sms', row, day)" v-if="colVisible('info_sms')"
                class="sms-col"
                :style="{ width: columnWidths.infoSms + 'px' }"
              >

                <select
                  v-model="row.infoSms"
                  :class="smsColor(row.infoSms)"
                >
                  <option value=""></option>
                  <option>انتظار</option>
                  <option>ارسال شد</option>
                </select>

              </td>

              <td v-lock-controls="!colEditable('amount', row, day)" v-if="colVisible('amount')"
                class="amount-col"
                :style="{ width: columnWidths.amount + 'px' }"
              >
                <div
                  class="amount-finance-cell"
                  :class="{
                    'shows-debt': appointmentDisplayedDebtAmount(row) > 0,
                    'is-paid': appointmentPaymentIsSettled(row)
                  }"
                >
                  <div class="amount-column-display">
                    <input
                      :value="appointmentAmountColumnValue(row)"
                      :title="appointmentAmountColumnTitle(row)"
                      disabled
                      class="auto-amount-input"
                      :class="{
                        'debt-amount-input': appointmentDisplayedDebtAmount(row) > 0,
                        'paid-amount-input': appointmentPaymentIsSettled(row)
                      }"
                    />
                  </div>
                  <button
                    type="button"
                    class="finance-chat-trigger"
                    :class="{
                      danger: isDebtor(row),
                      paid: appointmentPaymentIsSettled(row),
                      credit: Number(row.walletBalance || 0) > 0 && appointmentDisplayedDebtAmount(row) <= 0 && !appointmentPaymentIsSettled(row),
                      'has-financial-balance': showAppointmentPaymentCaption(row)
                    }"
                    :title="financialTriggerTitle(row)"
                    :aria-label="financialTriggerTitle(row)"
                    data-keep-enabled @click.stop="openFinancialPanel(row)"
                  >
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14v10H9l-4 4V5z"/><path d="M9 9h6M9 12h4"/></svg>
                    <em v-if="showAppointmentPaymentCaption(row)">پرداخت</em>
                    <span v-if="isDebtor(row)">!</span>
                  </button>
                </div>

              </td>

              <td v-if="appointmentColumns.photo_status && colVisible('photo_status')" v-lock-controls="!colEditable('photo_status', row, day)" class="photo-status-col">
                <button
                  type="button"
                  class="appointment-photo-light"
                  :class="[photoStatusState(row, 'before'), { 'not-required': !appointmentPhotosRequired(row) }]"
                  :disabled="photoStatusState(row, 'before') === 'gray' || Boolean(photoStatusSavingKey)"
                  :data-tooltip="photoStatusTooltip(row, 'before')"
                  :aria-label="photoStatusTitle(row, 'before')"
                  @click.stop="markAppointmentPhoto(row, 'before')"
                ><span></span></button>
              </td>

              <td v-if="appointmentColumns.photo_status && colVisible('photo_status')" v-lock-controls="!colEditable('photo_status', row, day)" class="photo-status-col">
                <button
                  type="button"
                  class="appointment-photo-light"
                  :class="[photoStatusState(row, 'after'), { 'not-required': !appointmentPhotosRequired(row) }]"
                  :disabled="photoStatusState(row, 'after') === 'gray' || Boolean(photoStatusSavingKey)"
                  :data-tooltip="photoStatusTooltip(row, 'after')"
                  :aria-label="photoStatusTitle(row, 'after')"
                  @click.stop="markAppointmentPhoto(row, 'after')"
                ><span></span></button>
              </td>

              <td class="row-action-col" :class="{ 'action-menu-open': activeRowActionMenu === row._rowId }">
                <button
                  type="button"
                  class="row-actions-trigger"
                  :class="{ active: activeRowActionMenu === row._rowId, 'automatic-sms-alert': automaticSmsSummary(row).active_count > 0 }"
                  title="نمایش عملیات این ردیف"
                  aria-label="نمایش عملیات این ردیف"
                  :aria-expanded="activeRowActionMenu === row._rowId"
                  data-keep-enabled @click.stop="toggleRowActionMenu(row)"
                >
                  <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>
                </button>

                <div v-if="activeRowActionMenu === row._rowId" class="row-actions-menu" role="menu" @click.stop>
                  <header><strong>عملیات نوبت</strong><small>{{ row.lastname || row.time || 'ردیف خالی' }}</small></header>
                  <button v-if="automaticSmsSummary(row).total_count" type="button" role="menuitem" class="automatic-sms-menu-action" data-keep-enabled @click="openAutomaticSmsModal(row)"><i class="action-icon sms">✦</i><span><b>{{ automaticSmsSummary(row).active_count.toLocaleString('fa-IR') }} سناریوی پیامک فعال</b><small>سناریوهای پیگیری این مراجع؛ خاموش یا روشن کنید</small></span></button>
                  <button v-if="can.has('appointments.create')" type="button" role="menuitem" @click="handleRowAction('insert', day, row)"><i class="action-icon add">+</i><span><b>افزودن وقت</b><small>ساخت ردیف بعد از این ساعت</small></span></button>
                  <button type="button" role="menuitem" @click="handleRowAction('tracking', day, row)"><i class="action-icon clock">◷</i><span><b>گزارش زمان</b><small>ورود، انتظار و پایان نوبت</small></span></button>
                  <button type="button" role="menuitem" data-keep-enabled @click="handleRowAction('history', day, row)"><i class="action-icon history">≡</i><span><b>تاریخچه فعالیت</b><small>مشاهده کاربر و زمان تغییرات</small></span></button>
                  <button v-if="can.has('appointments.delete')" type="button" role="menuitem" class="danger" @click="handleRowAction('delete', day, row)"><i class="action-icon remove">×</i><span><b>حذف ردیف</b><small>پاک‌کردن این نوبت یا زمان</small></span></button>
                </div>
              </td>

            </tr>

          </template>

        </tbody>

      </table>
    </div>

    <div v-if="automaticSmsModalRow" class="automatic-sms-modal-overlay" @click.self="closeAutomaticSmsModal">
      <section class="automatic-sms-modal" role="dialog" aria-modal="true" aria-labelledby="automatic-sms-modal-title" @click.stop>
        <header>
          <div class="automatic-sms-modal-heading">
            <span class="automatic-sms-modal-icon">✦</span>
            <div><small>سناریوهای فعال‌شده از پیگیری</small><h3 id="automatic-sms-modal-title">پیامک اتوماتیک این مراجع</h3><p>{{ automaticSmsModalRow.lastname || 'مراجعه‌کننده' }} · {{ automaticSmsModalRow.phone || 'بدون شماره' }}</p></div>
          </div>
          <button data-keep-enabled type="button" class="automatic-sms-modal-close" title="بستن" aria-label="بستن" @click="closeAutomaticSmsModal">×</button>
        </header>

        <div class="automatic-sms-modal-summary">
          <article class="active"><strong>{{ automaticSmsSummary(automaticSmsModalRow).active_count.toLocaleString('fa-IR') }}</strong><span>فعال</span></article>
          <article><strong>{{ automaticSmsSummary(automaticSmsModalRow).sent_count.toLocaleString('fa-IR') }}</strong><span>پیامک ارسال‌شده</span></article>
          <article :class="{ failed: automaticSmsSummary(automaticSmsModalRow).failed_count }"><strong>{{ automaticSmsSummary(automaticSmsModalRow).failed_count.toLocaleString('fa-IR') }}</strong><span>خطا</span></article>
        </div>

        <div class="automatic-sms-modal-list">
          <article
            v-for="item in automaticSmsItems(automaticSmsModalRow)"
            :key="item.enrollment_key"
            :class="[`sms-${item.status === 'active' ? 'scheduled' : item.status}`, { disabled: item.status !== 'active', saving: automaticSmsSavingIds.includes(item.enrollment_key) }]"
          >
            <div class="automatic-sms-item-copy">
              <span class="automatic-sms-item-dot"></span>
              <div><strong>{{ automaticSmsScenarioTitle(item) }} {{ item.status === 'active' ? 'برای این مراجع فعال است' : '' }}</strong><small>{{ automaticSmsItemCaption(item) }}</small></div>
            </div>
            <div class="automatic-sms-item-side">
              <i>{{ automaticSmsStatusLabel(item.status) }}</i>
              <label class="automatic-sms-switch" :title="item.status === 'active' ? 'خاموش کردن این سناریو؛ پیامک‌های ارسال‌نشده‌اش دیگر نمی‌رود' : 'روشن کردن دوبارهٔ این سناریو'">
                <input type="checkbox" :checked="item.status === 'active'" :disabled="!['active', 'disabled'].includes(item.status) || automaticSmsSavingIds.includes(item.enrollment_key)" @change="toggleAppointmentAutomaticSms(automaticSmsModalRow, item, $event.target.checked)">
                <span></span><b>{{ item.status === 'active' ? 'فعال' : (item.status === 'disabled' ? 'خاموش' : automaticSmsStatusLabel(item.status)) }}</b>
              </label>
            </div>
          </article>
          <div v-if="!automaticSmsItems(automaticSmsModalRow).length" class="automatic-sms-modal-empty">برای این مراجع سناریوی پیامک اتوماتیکی از پیگیری فعال نیست.</div>
        </div>

        <footer><p>این سناریوها در پیگیری فعال شده‌اند. اگر مراجع نوبت گرفته و دیگر نیازی به یادآوری نیست، سناریو را خاموش کنید.</p><button data-keep-enabled type="button" @click="closeAutomaticSmsModal">بستن</button></footer>
      </section>
    </div>

    <div v-if="appointmentHistoryOpen" class="appointment-history-overlay" @click.self="closeAppointmentHistory">
      <section class="appointment-history-modal" role="dialog" aria-modal="true" aria-labelledby="appointment-history-title" @click.stop>
        <header><div><small>ردیابی کامل نوبت</small><h3 id="appointment-history-title">تاریخچه فعالیت</h3><p>{{ appointmentHistoryRow?.lastname || 'مراجعه‌کننده' }} · {{ appointmentHistoryRows.length.toLocaleString('fa-IR') }} رویداد</p></div><button data-keep-enabled type="button" title="بستن" @click="closeAppointmentHistory">×</button></header>
        <nav class="appointment-history-filters"><button v-for="filter in appointmentHistoryFilters" :key="filter.value" type="button" :class="{ active: appointmentHistoryFilter === filter.value }" @click="appointmentHistoryFilter = filter.value">{{ filter.label }}</button></nav>
        <div v-if="appointmentHistoryLoading" class="appointment-history-empty">در حال دریافت تاریخچه...</div>
        <div v-else-if="!filteredAppointmentHistory.length" class="appointment-history-empty">برای این نوبت رویدادی ثبت نشده است.</div>
        <div v-else class="appointment-history-timeline"><article v-for="log in filteredAppointmentHistory" :key="log.id"><i></i><div><div class="appointment-history-card-head"><strong>{{ appointmentHistoryLabel(log) }}</strong><time>{{ formatAuditDate(log.created_at) }}</time></div><p>توسط <b>{{ log.user_name || 'سیستم' }}</b></p><small v-if="appointmentHistorySummary(log)">{{ appointmentHistorySummary(log) }}</small></div></article></div>
      </section>
    </div>

    <div v-if="serviceFilterModalOpen" class="service-filter-overlay" @click.self="serviceFilterModalOpen = false">
      <section class="service-filter-modal" role="dialog" aria-modal="true" aria-labelledby="service-filter-title" @click.stop>
        <header><div><small>فیلتر ستون خدمات</small><h3 id="service-filter-title">چه مواردی نمایش داده شوند؟</h3></div><button type="button" @click="serviceFilterModalOpen = false">×</button></header>
        <div class="service-filter-groups">
          <fieldset><legend>بخش‌های دارای نوبت</legend><label v-for="section in serviceFilterRootSectionOptions" :key="section.id"><input v-model="draftServiceSections" type="checkbox" :value="String(section.id)" @change="onDraftServiceSectionsChanged"><span>{{ section.name }}</span></label><p v-if="!serviceFilterRootSectionOptions.length">بخشی در نوبت‌ها استفاده نشده است.</p></fieldset>
          <fieldset><legend>زیربخش‌های دارای نوبت</legend><label v-for="subsection in serviceFilterSubsectionOptions" :key="subsection.id"><input v-model="draftServiceSubsections" type="checkbox" :value="String(subsection.id)"><span>{{ subsection.name }}</span></label><p v-if="!serviceFilterSubsectionOptions.length">{{ draftServiceSections.length ? 'در بخش انتخاب‌شده زیربخشی استفاده نشده است.' : 'زیربخشی در نوبت‌ها استفاده نشده است.' }}</p></fieldset>
          <fieldset><legend>پزشک</legend><label v-for="doctor in serviceFilterDoctorOptions" :key="doctor"><input v-model="draftServiceDoctors" type="checkbox" :value="doctor"><span>{{ doctor }}</span></label><p v-if="!serviceFilterDoctorOptions.length">پزشکی ثبت نشده است.</p></fieldset>
          <fieldset><legend>مشاور</legend><label v-for="consultant in serviceFilterConsultantOptions" :key="consultant"><input v-model="draftServiceConsultants" type="checkbox" :value="consultant"><span>{{ consultant }}</span></label><p v-if="!serviceFilterConsultantOptions.length">مشاوری ثبت نشده است.</p></fieldset>
        </div>
        <footer><button type="button" class="service-filter-clear-action" :disabled="!serviceFilterCount" @click="clearServiceFilters">پاک کردن فیلترها</button><button type="button" class="service-filter-apply" @click="applyServiceFilters">اعمال فیلتر</button></footer>
      </section>
    </div>

    <div v-if="amountFilterModalOpen" class="service-filter-overlay" @click.self="amountFilterModalOpen = false">
      <section class="amount-filter-modal" role="dialog" aria-modal="true" aria-labelledby="amount-filter-title" @click.stop>
        <header><div><small>فیلتر ستون مبلغ</small><h3 id="amount-filter-title">بازه مبلغ پرداخت‌شده</h3></div><button type="button" @click="amountFilterModalOpen = false">×</button></header>
        <div class="amount-filter-body">
          <label><span>از مبلغ</span><div class="amount-filter-input"><input :value="amountFilterDraftMin" type="text" inputmode="numeric" placeholder="مثلاً 100,000" @input="formatAmountFilterInput('amountFilterDraftMin', $event)"><b>تومان</b></div></label>
          <label><span>تا مبلغ</span><div class="amount-filter-input"><input :value="amountFilterDraftMax" type="text" inputmode="numeric" placeholder="مثلاً 5,000,000" @input="formatAmountFilterInput('amountFilterDraftMax', $event)"><b>تومان</b></div></label>
          <label class="amount-card-only"><input v-model="amountFilterDraftCardOnly" type="checkbox"><span>فقط افرادی که مبلغ کارت / کارتخوان برایشان ثبت شده</span></label>
          <label class="amount-card-only amount-debtors-only"><input v-model="amountFilterDraftDebtorsOnly" type="checkbox"><span>فقط بدهکاران</span></label>
          <p>مبلغ پرداخت‌شده از مجموع پرداخت نقدی، کارت و چک ثبت‌شده محاسبه می‌شود.</p>
        </div>
        <footer><button type="button" class="service-filter-clear-action" :disabled="!amountFilterActive" @click="clearAmountFilter">پاک کردن فیلتر</button><button type="button" class="service-filter-apply" @click="applyAmountFilter">اعمال فیلتر</button></footer>
      </section>
    </div>

    <div v-if="emptyTimeFilterModalOpen" class="service-filter-overlay" @click.self="emptyTimeFilterModalOpen = false">
      <section class="amount-filter-modal" role="dialog" aria-modal="true" aria-labelledby="empty-time-filter-title" @click.stop>
        <header><div><small>فیلتر بر اساس وقت خالی</small><h3 id="empty-time-filter-title">نمایش زمان‌های خالی</h3></div><button type="button" @click="emptyTimeFilterModalOpen = false">×</button></header>
        <div class="amount-filter-body time-filter-body">
          <label><span>از ساعت</span><input v-model="emptyTimeFilterDraftFrom" type="time"></label>
          <label><span>تا ساعت</span><input v-model="emptyTimeFilterDraftTo" type="time"></label>
          <p>فقط ردیف‌هایی نمایش داده می‌شوند که در این بازه ساعت هستند و وضعیت نوبت ندارند. «وقت داده شد» و سایر وضعیت‌ها، نوبت پُر محسوب می‌شوند.</p>
        </div>
        <footer><button type="button" class="service-filter-clear-action" :disabled="!emptyTimeFilterActive" @click="clearEmptyTimeFilter">پاک کردن فیلتر</button><button type="button" class="service-filter-apply" @click="applyEmptyTimeFilter">اعمال فیلتر</button></footer>
      </section>
    </div>

    <div v-if="appointmentView === 'timeline'" class="timeline-actions" @click.stop>
      <button
        class="sms-send-btn icon-sms-btn"
        type="button"
        title="ارسال پیامک"
        aria-label="ارسال پیامک"
        @click.stop="openSmsPanel"
      >
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6.5h18v11H3z"/><path d="m4 7 8 6 8-6"/></svg>
      </button>
      <div class="appointment-view-switch" role="tablist" aria-label="حالت نمایش نوبت‌ها">
        <button v-if="canUseTableView" type="button" role="tab" title="نمایش جدولی" aria-label="نمایش جدولی" :aria-selected="appointmentView === 'table'" :class="{ active: appointmentView === 'table' }" @click="switchAppointmentView('table')"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4z"/><path d="M4 10h16M9 5v14M15 5v14"/></svg></button>
        <button v-if="canUseTimelineView" type="button" role="tab" title="نمایش تایم‌لاین" aria-label="نمایش تایم‌لاین" :aria-selected="appointmentView === 'timeline'" :class="{ active: appointmentView === 'timeline' }" @click="switchAppointmentView('timeline')"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/></svg></button>
      </div>
      <button type="button" class="booking-filters-toggle" :class="{ active: bookingFiltersOpen, 'has-filter': bookingTimelineFilterActive || timelineSlotFilter !== 'all' }" title="فیلترها" aria-label="فیلترها" :aria-expanded="bookingFiltersOpen" @click.stop="bookingFiltersOpen = !bookingFiltersOpen">
        <svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg>
      </button>
      <div v-if="bookingFiltersOpen" class="booking-timeline-filters" aria-label="فیلتر وقت‌دهی خدمات">
        <label><select v-model="draftBookingRootSectionFilter" aria-label="بخش" :disabled="timelineScheduleLoading" @change="onDraftBookingRootSectionChanged"><option value="">بخش</option><option v-for="section in enabledBookingRootSectionOptions" :key="section.id" :value="String(section.id)">{{ section.label }}</option></select></label>
        <label v-if="bookingSubsectionFilterOptions.length"><select v-model="draftBookingServiceFilter" aria-label="زیربخش" :disabled="timelineScheduleLoading" @change="onDraftBookingServiceFilterChanged"><option value="">زیربخش</option><option v-for="section in bookingSubsectionFilterOptions" :key="section.id" :value="String(section.id)">{{ section.label }}</option></select></label>
        <label v-if="bookingSecondSubsectionFilterOptions.length"><select v-model="draftBookingSecondSubsectionFilter" aria-label="زیربخش دوم" :disabled="timelineScheduleLoading" @change="onDraftBookingSecondSubsectionFilterChanged"><option value="">زیربخش دوم</option><option v-for="section in bookingSecondSubsectionFilterOptions" :key="section.id" :value="String(section.id)">{{ section.label }}</option></select></label>
        <label v-if="bookingThirdSubsectionFilterOptions.length"><select v-model="draftBookingThirdSubsectionFilter" aria-label="زیربخش سوم" :disabled="timelineScheduleLoading" @change="onDraftBookingThirdSubsectionFilterChanged"><option value="">زیربخش سوم</option><option v-for="section in bookingThirdSubsectionFilterOptions" :key="section.id" :value="String(section.id)">{{ section.label }}</option></select></label>
        <label><select v-model="draftBookingResourceFilter" aria-label="پزشک / اپراتور" :disabled="timelineScheduleLoading"><option value="">پزشک / اپراتور</option><option v-for="resource in bookingResourceFilterOptions" :key="resource.value" :value="resource.value">{{ resource.label }}</option></select></label>
        <button type="button" class="booking-filter-apply" title="اعمال فیلتر" aria-label="اعمال فیلتر" :disabled="timelineScheduleLoading" @click="applyBookingTimelineFilters"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
        <button v-if="bookingTimelineFilterActive" type="button" class="booking-filter-clear" :disabled="timelineScheduleLoading" @click="clearBookingTimelineFilters">پاک کردن</button>
        <div class="booking-slot-filter"><button type="button" :class="{active: timelineSlotFilter === 'all'}" @click="timelineSlotFilter = 'all'">همه ساعت‌ها</button><button type="button" :class="{active: timelineSlotFilter === 'empty'}" @click="timelineSlotFilter = 'empty'">خالی</button><button type="button" :class="{active: timelineSlotFilter === 'filled'}" @click="timelineSlotFilter = 'filled'">پر</button></div>
      </div>
      <div v-if="showBestStaffCard" class="best-staff-month-card">
        <img v-if="bestStaffOfMonth.image" :src="bestStaffOfMonth.image" alt="">
        <span v-else class="best-staff-avatar">{{ bestStaffOfMonth.name.charAt(0) }}</span>
        <span class="best-staff-copy"><small>بهترین پرسنل ماه</small><strong>{{ bestStaffOfMonth.name }}</strong></span>
        <b>{{ bestStaffOfMonth.count.toLocaleString('fa-IR') }} نوبت</b>
      </div>
      <div v-if="canViewMonthlyFinancialSummary" class="monthly-financial-summary" :class="{ 'is-open': monthlyFinancialSummaryOpen }" @click.stop>
        <button type="button" class="monthly-financial-toggle" :title="monthlyFinancialSummaryOpen ? 'بستن خلاصه مالی' : 'نمایش خلاصه مالی ماه'" :aria-label="monthlyFinancialSummaryOpen ? 'بستن خلاصه مالی' : 'نمایش خلاصه مالی ماه'" :aria-expanded="monthlyFinancialSummaryOpen" aria-controls="timeline-monthly-financial-content" @click="monthlyFinancialSummaryOpen = !monthlyFinancialSummaryOpen">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-12a2 2 0 0 1 2-2h12"/><path d="M2 8h16M15 13h5"/><circle cx="15" cy="13" r=".7"/></svg>
        </button>
        <div id="timeline-monthly-financial-content" class="monthly-financial-content" :aria-hidden="!monthlyFinancialSummaryOpen">
          <span class="monthly-financial-period">{{ currentScheduleMonthLabel }}</span>
          <span v-if="canViewMonthlyIncome" class="monthly-financial-item cashbox">
            <small>درآمد ماه</small>
            <strong>{{ formatDisplayMoney(monthlyCashboxTotal) }}</strong>
            <em>تومان</em>
          </span>
          <span v-if="canViewMonthlyProfit" class="monthly-financial-item profit">
            <small>سود کلینیک ماه</small>
            <strong>{{ formatDisplayMoney(monthlyClinicProfit) }}</strong>
            <em>تومان</em>
          </span>
        </div>
      </div>
      <div class="appointment-search-wrap timeline-search-wrap">
        <div class="appointment-search-input-wrap">
          <input v-model="searchQuery" type="text" class="global-search-box timeline-global-search" placeholder="جستجو در کل نوبت‌ها..." aria-label="جستجو در کل نوبت‌ها" @input="scheduleTableSearch" />
          <button v-if="searchQuery" type="button" class="appointment-search-clear" title="پاک‌کردن جستجو" aria-label="پاک‌کردن جستجو" @click.stop="clearAppointmentSearch">×</button>
        </div>
        <div v-if="appliedSearchQuery.trim()" class="appointment-search-navigation">
          <button type="button" title="نتیجه قبلی" aria-label="نتیجه قبلی" :disabled="searchResults.length < 2" @click.stop="navigateSearch(-1)">↑</button>
          <span>{{ searchResults.length ? searchResultIndex + 1 : 0 }} از {{ searchResults.length }}</span>
          <button type="button" title="نتیجه بعدی" aria-label="نتیجه بعدی" :disabled="searchResults.length < 2" @click.stop="navigateSearch(1)">↓</button>
        </div>
      </div>
    </div>

    <section v-if="appointmentView === 'timeline'" class="appointment-timeline" @click.stop>
      <div v-if="timelineScheduleLoading" class="timeline-schedule-loading" role="status" aria-live="polite">
        <span class="timeline-schedule-spinner" aria-hidden="true"></span>
        <strong>در حال دریافت برنامه حضور پزشک…</strong>
        <small>روزها و ساعت‌های قابل نوبت‌دهی تنظیم می‌شوند</small>
      </div>
      <div v-if="pendingTimelineFollowup" class="timeline-followup-pending" role="status">
        <div>
          <strong>روز و ساعت نوبت را انتخاب کنید</strong>
          <span>اطلاعات {{ pendingTimelineFollowup.fullName || 'مراجعه‌کننده' }} بعد از انتخاب زمان، خودکار داخل فرم قرار می‌گیرد.</span>
        </div>
        <button type="button" @click.stop="pendingTimelineFollowup = null">انصراف</button>
      </div>

      <div v-if="!timelineDays.length" class="timeline-empty-state">
        {{ bookingResourceFilter ? 'برای این پزشک یا اپراتور در ماه انتخاب‌شده روز و ساعت فعالی تعریف نشده است.' : 'نوبتی برای نمایش وجود ندارد.' }}
      </div>

      <div
        v-for="day in timelineDays"
        :key="`timeline-${day.id}`"
        class="timeline-day-row"
        :data-day-number="day.dayNum"
        :class="{ 'holiday-day': day.isHoliday, 'today-day': isToday(day) }"
      >
        <aside class="timeline-day-label">
          <strong>{{ timelineDayName(day) }}</strong>
          <span>{{ timelineDayDate(day) }}</span>
          <small v-if="isToday(day)">امروز</small>
          <small v-if="isBookingDayCapacityFull(day)" class="day-capacity-full">تکمیل ظرفیت</small>
          <button
            v-if="canCreateBookingOnDay(day) && can.has('appointments.timeline.create')"
            type="button"
            class="timeline-add-next-day-btn timeline-add-outside"
            title="افزودن نوبت"
            aria-label="افزودن نوبت"
            @click.stop="openNewTimelineAppointment(day)"
          >+</button>
        </aside>

        <div class="timeline-slots" :aria-label="`نوبت‌های ${day.dateLabel}`">
          <template v-for="(row, index) in day.timelineRows" :key="row._rowId">
            <article
              :id="'row-' + row._rowId"
              class="timeline-card"
              :class="[
                timelineCardClass(row),
                pendingTimelineFollowup && isEmptyAppointmentRow(row) ? 'is-followup-target' : '',
                isAppointmentSearchResult(row) ? 'is-search-result' : '',
                highlightedRowId === row._rowId ? 'is-highlighted' : ''
              ]"
              :style="timelineBookingCardStyle(row)"
              @click.stop="openTimelineAppointmentModal(day, row)"
            >
              <div class="timeline-time-chip">{{ timelineTimeLabel(row) }}</div>
              <span v-if="normalizeCustomerLevel(row.customerLevel) === 'gold'" class="timeline-card-crown" aria-label="مشتری طلایی">♛</span>
              <button
                v-if="!isEmptyAppointmentRow(row) && can.has('appointments.delete')"
                type="button"
                class="timeline-delete-appointment-btn"
                title="حذف این نوبت"
                aria-label="حذف این نوبت"
                @click.stop="deleteAppointmentRow(day, row, { preserveTimeSlot: true })"
              >
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M3 6h18" /><path d="M8 6V4h8v2" /><path d="M6 6l1 15h10l1-15" /><path d="M10 11v6" /><path d="M14 11v6" />
                </svg>
              </button>

              <div v-if="!isEmptyAppointmentRow(row)" class="timeline-card-body">
                <div
                  class="timeline-avatar-hitbox"
                  @mouseenter="showAvatarPreview($event, row.profilePhotoUrl || row.profileThumbnailUrl, row.customerLevel)"
                  @mouseleave="hideAvatarPreview"
                  data-keep-enabled @click.stop="openPatientProfileFromRow(row)"
                >
                  <PatientAvatar
                    :src="row.profileThumbnailUrl"
                    :level="row.customerLevel"
                    :patient="{ first_name: row.lastname }"
                    :size="48"
                    clickable
                    title="باز کردن پرونده در صفحه جدید"
                  />
                </div>
                <strong title="باز کردن پرونده در صفحه جدید" data-keep-enabled @click.stop="openPatientProfileFromRow(row)">{{ timelinePatientName(row) }}</strong>
                <span>{{ timelineServiceText(row) }}</span>
                <small>{{ timelineCareTeam(row) }}</small>
              </div>

              <div v-else class="timeline-card-empty" title="ساعت خالی؛ برای ثبت نوبت کلیک کنید">
                <span>+</span>
              </div>
            </article>
            <button
              v-if="can.has('appointments.timeline.update') && timelineNextEmptySlot(day, row)"
              type="button"
              class="timeline-merge-next-btn"
              :class="{ 'is-loading': timelineMergePendingId === row.appointmentId }"
              :disabled="timelineMergePendingId !== null"
              :title="`ادغام نوبت با ساعت ${timelineNextEmptySlot(day, row).time}`"
              aria-label="ادغام نوبت با ساعت بعد"
              @click.stop="confirmTimelineSlotMerge(day, row)"
            >+</button>
          </template>
        </div>
      </div>
    </section>

    <Teleport to="body">
    <div v-if="timelineModalOpen" class="timeline-modal-overlay" @click.self="closeTimelineModal()">
      <section class="timeline-modal" role="dialog" aria-modal="true" aria-labelledby="timeline-modal-title" @click.stop>
        <header class="timeline-modal-header">
          <div>
            <span class="timeline-modal-date">{{ activeTimelineDay?.dateLabel || 'نوبت‌دهی' }}</span>
            <h3 id="timeline-modal-title">{{ timelineModalTitle }}</h3>
          </div>
          <button data-keep-enabled type="button" title="بستن" @click="closeTimelineModal()">×</button>
        </header>

        <div v-if="activeTimelineDraft && timelineTransferMode" class="timeline-modal-body">
          <p>نوبت {{ activeTimelineDraft.lastname }} از {{ activeTimelineDay?.dateLabel }}، ساعت {{ activeTimelineRow?.time }} به زمان زیر منتقل می‌شود.</p>
          <div class="timeline-form-grid compact">
            <label>تاریخ جدید
              <jalali-date-input v-model="timelineTransferDate" format="YYYY-MM-DD" display-format="jYYYY/jMM/jDD"
                input-class="timeline-modal-input" auto-submit append-to="body" @open="raiseTimelineTimePicker" @change="loadTransferAppointments" />
            </label>
            <label>ساعت جدید
              <date-picker v-model="activeTimelineDraft.time" type="time" format="HH:mm" display-format="HH:mm"
                input-class="timeline-modal-input" :jump-minute="appointmentMinuteStep" auto-submit
                append-to="body" @open="raiseTimelineTimePicker" />
            </label>
          </div>
          <div class="transfer-schedule">
            <strong>نوبت‌های روز مقصد</strong>
            <p v-if="timelineTransferLoading">در حال دریافت نوبت‌ها…</p>
            <p v-else-if="timelineTransferLoadError" role="alert">{{ timelineTransferLoadError }} <button type="button" @click="loadTransferAppointments">تلاش مجدد</button></p>
            <table v-else-if="timelineTransferAppointments.length">
              <thead><tr><th>ساعت</th><th>مراجعه‌کننده</th><th>پزشک</th><th>وضعیت</th></tr></thead>
              <tbody><tr v-for="appointment in timelineTransferAppointments" :key="appointment.id">
                <td>{{ appointment.time }}</td><td>{{ appointment.lastname }}</td>
                <td>{{ appointment.doctor || '—' }}</td><td>{{ appointment.status || '—' }}</td>
              </tr></tbody>
            </table>
            <p v-else>نوبتی برای این روز ثبت نشده است.</p>
          </div>
          <p>خدمات، بخش‌ها و پرداخت‌های همین نوبت حفظ می‌شوند.</p>
          <p v-if="timelineTransferError" class="timeline-validation-alert" role="alert">{{ timelineTransferError }}</p>
        </div>
        <div v-else-if="activeTimelineDraft" v-lock-controls="timelineDraftReadonly" class="timeline-modal-body timeline-modal-body--wizard">
          <div v-if="timelineDraftReadonly" class="past-readonly-notice">{{ activeTimelineDay && isDayReadonly(activeTimelineDay) ? 'این نوبت مربوط به روزهای گذشته است و نقش شما فقط اجازهٔ مشاهدهٔ آن را دارد.' : 'نقش شما فقط اجازهٔ مشاهدهٔ این نوبت را دارد.' }}</div>
          <div v-if="timelineValidationSummary" class="timeline-validation-alert" role="alert">
            {{ timelineValidationSummary }}
          </div>

          <nav class="timeline-wizard-steps" aria-label="مراحل ثبت نوبت">
            <button
              v-for="step in timelineWizardSteps"
              :key="step.id"
              type="button"
              class="timeline-wizard-step"
              :class="{
                active: timelineWizardStep === step.id,
                done: timelineWizardStep > step.id,
              }"
              :aria-current="timelineWizardStep === step.id ? 'step' : null"
              @click="setTimelineWizardStep(step.id)"
            >
              <span class="timeline-wizard-step-index">{{ step.id.toLocaleString('fa-IR') }}</span>
              <span class="timeline-wizard-step-copy">
                <strong>{{ step.title }}</strong>
                <small>{{ step.hint }}</small>
              </span>
            </button>
          </nav>

          <div v-show="timelineWizardStep === 1" class="timeline-wizard-panel" data-wizard-step="1">
          <div class="timeline-form-grid compact">
            <label v-lock-controls="!timelineColEditable('time')" :class="{ 'timeline-field-error': timelineValidationErrors.time }">
              ساعت نوبت
              <date-picker
                v-model="activeTimelineDraft.time"
                type="time"
                format="HH:mm"
                display-format="HH:mm"
                :auto-submit="true"
                :editable="false"
                :clearable="false"
                :jump-minute="appointmentMinuteStep"
                :round-minute="appointmentMinuteStep > 1"
                input-class="timeline-modal-input"
                popover-class="time-picker-popover"
                append-to="body"
                @open="raiseTimelineTimePicker"
                @change="clearTimelineValidationError('time')"
              />
              <small v-if="timelineValidationErrors.time" class="timeline-error-text">{{ timelineValidationErrors.time }}</small>
              <span class="timeline-waiting-slot-check" title="بدون تأیید وقت؛ پیامک تأیید ارسال نمی‌شود">
                <input
                  v-model="activeTimelineDraft.waitingForSlot"
                  type="checkbox"
                  @change="onTimelineWaitingSlotToggled"
                >
                <span>در انتظار وقت</span>
              </span>
            </label>

            <label v-if="false">
              وضعیت
              <select v-model="activeTimelineDraft.status" :class="statusColor(activeTimelineDraft.status)">
                <option value=""></option>
                <option value="ÙˆÙ‚Øª Ø¯Ø§Ø¯Ù‡ Ø´Ø¯">وقت داده شد</option>
                <option value="آمد">آمد</option>
                <option value="Ú©Ù†Ø³Ù„ Ø´Ø¯">کنسل شد</option>
                <option value="Ù¾Ø§Ø³Ø® Ù†Ø¯Ø§Ø¯">پاسخ نداد</option>
                <option value="Ù¾ÛŒÚ¯ÛŒØ±ÛŒ">پیگیری</option>
              </select>
            </label>
          </div>

          <div class="timeline-form-grid" :class="{ 'patient-search-open': timelinePatientSearchOpen || timelinePhoneSearchOpen }">
            <label v-if="colVisible('name')" v-lock-controls="!timelineColEditable('name')" class="timeline-patient-search-field" :class="{ 'timeline-field-error': timelineValidationErrors.lastname }">
              نام و نام خانوادگی
              <input
                v-model="activeTimelineDraft.lastname"
                type="text"
                autocomplete="off"
                placeholder="نام یا کد ملی..."
                @input="onTimelinePatientSearch"
                @focus="onTimelinePatientSearch"
                @blur="closeTimelinePatientSearch"
                @keyup.enter.prevent="submitTimelineModalOnEnter"
              >
              <small v-if="timelineValidationErrors.lastname" class="timeline-error-text">{{ timelineValidationErrors.lastname }}</small>
              <div v-if="timelinePatientSearchOpen" class="timeline-patient-results" @mousedown.prevent>
                <div v-if="timelinePatientSearchLoading" class="timeline-patient-search-state">در حال جست‌وجو...</div>
                <button
                  v-for="patient in timelinePatientSearchResults"
                  v-else
                  :key="patient.id || patient.file_number || patient.national_id"
                  type="button"
                  class="timeline-patient-result"
                  @click="selectTimelinePatient(patient)"
                >
                  <PatientAvatar :patient="patient" :level="normalizeCustomerLevel(patient.customer_level)" :size="44" />
                  <span class="timeline-patient-result-info">
                    <strong>{{ `${patient.first_name || ''} ${patient.last_name || ''}`.trim() || 'بدون نام' }}</strong>
                    <small>{{ patientSearchIdentityText(patient) }}</small>
                  </span>
                  <em :class="`level-${normalizeCustomerLevel(patient.customer_level)}`">{{ customerLevelLabel(patient.customer_level) }}</em>
                </button>
                <div v-if="!timelinePatientSearchLoading && !timelinePatientSearchResults.length" class="timeline-patient-search-state">پرونده‌ای با این مشخصات پیدا نشد.</div>
              </div>
            </label>

            <label v-if="canViewPatientPhone" v-lock-controls="!timelineColEditable('phone')" class="timeline-patient-search-field" :class="{ 'timeline-field-error': timelineValidationErrors.phone }">
              شماره تماس
              <input
                v-if="canViewPatientPhone"
                v-model="activeTimelineDraft.phone"
                type="text"
                autocomplete="off"
                placeholder="جستجوی جزئی شماره..."
                @input="onTimelinePhoneSearch"
                @focus="onTimelinePhoneSearch"
                @blur="onTimelinePhoneBlur"
                @keyup.enter.prevent="submitTimelineModalOnEnter"
              >
              <input
                v-else
                :value="displayPatientPhone(activeTimelineDraft.phone)"
                type="text"
                readonly
                class="masked-phone-input"
              >
              <small v-if="timelineValidationErrors.phone" class="timeline-error-text">{{ timelineValidationErrors.phone }}</small>
              <div v-if="timelinePhoneSearchOpen" class="timeline-patient-results" @mousedown.prevent>
                <div v-if="timelinePhoneSearchLoading" class="timeline-patient-search-state">در حال جست‌وجو...</div>
                <button
                  v-for="patient in timelinePhoneSearchResults"
                  v-else
                  :key="patient.id || patient.phone || patient.file_number"
                  type="button"
                  class="timeline-patient-result"
                  @click="selectTimelinePhonePatient(patient)"
                >
                  <PatientAvatar :patient="patient" :level="normalizeCustomerLevel(patient.customer_level)" :size="44" />
                  <span class="timeline-patient-result-info">
                    <strong>{{ `${patient.first_name || ''} ${patient.last_name || ''}`.trim() || 'بدون نام' }}</strong>
                    <small>{{ patientPhoneSearchIdentityText(patient) }}</small>
                  </span>
                  <em :class="`level-${normalizeCustomerLevel(patient.customer_level)}`">{{ customerLevelLabel(patient.customer_level) }}</em>
                </button>
                <div v-if="!timelinePhoneSearchLoading && !timelinePhoneSearchResults.length" class="timeline-patient-search-state">پرونده‌ای با این شماره پیدا نشد.</div>
              </div>
            </label>

            <label v-if="colVisible('file_number')" v-lock-controls="!timelineColEditable('file_number')">
              شماره پرونده
              <input
                v-model="activeTimelineDraft.fileNumber"
                title="شماره پرونده را وارد کنید یا خالی بگذارید تا سیستم تولید کند"
                type="text"
                @input="handleTimelineFileNumberInput"
                @blur="lookupTimelinePatientByFileNumber"
                @keyup.enter.prevent="submitTimelineModalOnEnter"
              >
            </label>

            <label v-if="colVisible('gender')" v-lock-controls="!timelineColEditable('gender')">
              جنسیت
              <select v-model="activeTimelineDraft.gender">
                <option value=""></option>
                <option>زن</option>
                <option>مرد</option>
              </select>
            </label>

            <label v-if="colVisible('source')" v-lock-controls="!timelineColEditable('source')" class="timeline-source-field">
              منبع ورودی / نحوهٔ آشنایی مشتری
              <select v-model="activeTimelineDraft.source" @change="onSourceChanged(activeTimelineDraft)">
                <option value="">انتخاب نحوه آشنایی</option>
                <option
                  v-if="activeTimelineDraft.source && !sourceOptions.some(src => src.name === activeTimelineDraft.source)"
                  :value="activeTimelineDraft.source"
                >{{ activeTimelineDraft.source }}</option>
                <option v-for="src in sourceOptions" :key="src.id" :value="src.name">
                  {{ src.icon ? `${src.icon} ${src.name}` : src.name }}
                </option>
              </select>
            </label>
          </div>
          </div>

          <div v-show="timelineWizardStep === 2" class="timeline-wizard-panel" data-wizard-step="2">
          <section v-if="colVisible('services')" v-lock-controls="!timelineColEditable('services')" class="timeline-service-panel">
            <div class="service-popup-header">
              <div class="service-popup-title">
                خدمات {{ activeTimelineDraft.lastname || 'بیمار' }}
              </div>

              <button type="button" class="add-service-line-btn" :disabled="!activeTimelineDraft.serviceTypes?.length" @click.stop="addTimelineService">
                + افزودن خدمت
              </button>
            </div>

            <div class="referral-section patient-services-referral-actions timeline-referrer-section">
              <div class="referral-field referrer-type-field">
                <span class="referral-field-caption">معرف</span>
                <select :value="activeTimelineDraft.referrerType || ''" class="service-select referrer-type-select" @change="setReferrerType(activeTimelineDraft, $event.target.value)">
                  <option value="">بدون معرف</option>
                  <option value="customer">مشتری</option>
                  <option value="doctor">پزشک</option>
                  <option value="staff">پرسنل</option>
                </select>
              </div>
              <div v-if="activeTimelineDraft.referrerType === 'customer'" class="referral-field referrer-customer-field">
                <span class="referral-field-caption">مشتری معرف</span>
                <div class="referrer-search">
                  <div v-if="(activeTimelineDraft.referrerId || activeTimelineDraft.referrerPhone) && referrerSearch.rowId !== activeTimelineDraft._rowId" class="referrer-chip">
                    <span>
                      <b>{{ activeTimelineDraft.referrerName || referrerInfo(activeTimelineDraft).name || 'مشتری معرف' }}</b>
                      <small v-if="activeTimelineDraft.referrerPhone">{{ displayPatientPhone(activeTimelineDraft.referrerPhone) }}</small>
                    </span>
                    <button type="button" title="تغییر معرف" @click.stop="clearReferrer(activeTimelineDraft)">×</button>
                  </div>
                  <input
                    v-else
                    :value="referrerSearch.rowId === activeTimelineDraft._rowId ? referrerSearch.query : ''"
                    type="text"
                    autocomplete="off"
                    placeholder="نام، موبایل، شماره پرونده یا کد ملی"
                    class="service-select referrer-search-input"
                    @input="searchReferrer(activeTimelineDraft, $event.target.value)"
                    @focus="referrerSearch.rowId = activeTimelineDraft._rowId"
                  />
                  <div v-if="referrerSearch.rowId === activeTimelineDraft._rowId && referrerSearch.query.length >= 2" class="referrer-results" @click.stop>
                    <div v-if="referrerSearch.loading" class="referrer-results-state">در حال جست‌وجو…</div>
                    <button v-for="patient in referrerSearch.results" :key="patient.id" type="button" class="referrer-result" @click.stop="selectReferrerPatient(activeTimelineDraft, patient)">
                      <b>{{ `${patient.first_name || ''} ${patient.last_name || ''}`.trim() || 'بدون نام' }}</b>
                      <small>{{ [patient.file_number && `پرونده ${patient.file_number}`, patient.phone && displayPatientPhone(patient.phone), patient.national_id && `کد ملی ${patient.national_id}`].filter(Boolean).join(' · ') }}</small>
                    </button>
                    <div v-if="!referrerSearch.loading && !referrerSearch.results.length" class="referrer-results-state">مشتری‌ای با این مشخصات پیدا نشد.</div>
                  </div>
                </div>
              </div>
              <div v-if="activeTimelineDraft.referrerType === 'doctor' || activeTimelineDraft.referrerType === 'staff'" class="referral-field referrer-resource-field">
                <span class="referral-field-caption">{{ activeTimelineDraft.referrerType === 'doctor' ? 'پزشک معرف' : 'پرسنل معرف' }}</span>
                <select :value="referrerSelectValue(activeTimelineDraft)" class="service-select" @change="onReferrerResourceChange(activeTimelineDraft, $event)">
                  <option value="">{{ activeTimelineDraft.referrerType === 'doctor' ? 'انتخاب پزشک' : 'انتخاب پرسنل' }}</option>
                  <option v-for="person in referrerResourceOptions(activeTimelineDraft.referrerType)" :key="person.id" :value="String(person.id)">{{ person.name }}</option>
                </select>
                <small class="referrer-resource-hint">{{ referrerResourceHint(activeTimelineDraft) }}</small>
              </div>
            </div>

            <div class="timeline-service-sections" :class="{ 'timeline-field-error': timelineValidationErrors.serviceTypes }">
              <div class="timeline-service-sections-head">
                <strong>بخش</strong>
                <small>یک یا چند بخش را انتخاب کنید</small>
              </div>
              <div class="timeline-service-section-options">
                <label v-for="section in sortedServiceSections" :key="section.id" :class="{ active: activeTimelineDraft.serviceTypes?.map(String).includes(String(section.id)) }">
                  <input v-model="activeTimelineDraft.serviceTypes" type="checkbox" :value="String(section.id)" @change="onRowServiceTypesChanged(activeTimelineDraft); clearTimelineValidationError('serviceTypes')">
                  <span>{{ section.name }}</span>
                </label>
                <p v-if="!sortedServiceSections.length">ابتدا بخش‌های خدمات را در انبار تعریف کنید.</p>
              </div>
              <small v-if="timelineValidationErrors.serviceTypes" class="timeline-error-text">{{ timelineValidationErrors.serviceTypes }}</small>
            </div>

            <div v-if="activeTimelineDraft.serviceTypes?.length" class="timeline-service-list">
              <article v-for="(service, sIndex) in activeTimelineDraft.services" :key="sIndex" v-lock-controls="Boolean(service.finalized)" class="timeline-service-row" :class="{ 'service-item-finalized': service.finalized }">
                <header>
                  <span class="timeline-service-index">{{ (sIndex + 1).toLocaleString('fa-IR') }}</span>
                  <div class="timeline-service-heading">
                    <strong>{{ service.name || `خدمت ${(sIndex + 1).toLocaleString('fa-IR')}` }}</strong>
                    <small v-if="service.doctor || service.consultant">{{ [service.doctor && `پزشک: ${service.doctor}`, service.consultant && `مشاور: ${service.consultant}`].filter(Boolean).join(' · ') }}</small>
                  </div>
                  <button v-if="activeTimelineDraft.services.length > 1 && !service.finalized" type="button" title="حذف خدمت" @click.stop="removeService(activeTimelineDraft, sIndex)">×</button>
                </header>
                <div class="timeline-service-fields">
                  <label v-if="timelineServiceRootSectionIds(activeTimelineDraft).length > 1">
                    <span>بخش خدمت</span>
                    <select :value="service.rootSectionId" @change="setTimelineServiceRootSection(service, $event.target.value)">
                      <option value="">انتخاب بخش</option>
                      <option v-for="sectionId in timelineServiceRootSectionIds(activeTimelineDraft)" :key="sectionId" :value="String(sectionId)">{{ serviceSectionLabel(sectionId) }}</option>
                    </select>
                  </label>
                  <label v-for="level in serviceSectionLevels(service)" :key="`${level.parentId}-${level.depth}`">
                    <span>{{ level.depth === 0 ? 'زیر‌بخش (اختیاری)' : `زیر‌بخش سطح ${Number(level.depth + 2).toLocaleString('fa-IR')} (اختیاری)` }}</span>
                    <select :value="level.value" @change="setTimelineServiceSectionLevel(service, level, $event.target.value)">
                      <option value="">{{ serviceSectionLevelPlaceholder(level) }}</option>
                      <option v-for="sectionId in level.options" :key="sectionId" :value="String(sectionId)">{{ serviceSectionLabel(sectionId) }}</option>
                    </select>
                  </label>
                  <label>
                    <span>خدمت (اختیاری)</span>
                    <Multiselect
                      v-model="service.name"
                      :options="timelineServiceOptionsFor(service, activeTimelineDraft)"
                      :multiple="false"
                      :searchable="true"
                      :internal-search="true"
                      :close-on-select="true"
                      :clear-on-select="false"
                      :allow-empty="true"
                      :disabled="!timelineServiceCanChooseItem(service)"
                      :placeholder="timelineServiceCanChooseItem(service) ? 'نام خدمت را جست‌وجو کنید' : 'ابتدا بخش را انتخاب کنید'"
                      select-label="انتخاب"
                      selected-label="انتخاب شد"
                      deselect-label="حذف"
                      class="timeline-service-multiselect"
                      @select="onServiceNameChanged(service, activeTimelineDraft)"
                      @remove="onServiceNameChanged(service, activeTimelineDraft)"
                    >
                      <template #noResult>خدمتی با این نام پیدا نشد.</template>
                      <template #noOptions>خدمتی در این بخش ثبت نشده است.</template>
                    </Multiselect>
                  </label>
                  <label>
                    <span>پزشک (اختیاری)</span>
                    <select v-model="service.doctor" @change="calculateRowAmount(activeTimelineDraft)">
                      <option value="">بدون پزشک</option>
                      <option v-if="service.doctor && !doctorsForService(activeTimelineDraft, service).some(item => item.name === service.doctor)" :value="service.doctor">{{ service.doctor }}</option>
                      <option v-for="doc in doctorsForService(activeTimelineDraft, service)" :key="doc.id" :value="doc.name">{{ doc.name }}</option>
                    </select>
                  </label>
                  <label>
                    <span>مشاور (اختیاری)</span>
                    <select v-model="service.consultant" @change="calculateRowAmount(activeTimelineDraft)">
                      <option value="">بدون مشاور</option>
                      <option v-if="service.consultant && !consultantOptions.includes(service.consultant)" :value="service.consultant">{{ service.consultant }}</option>
                      <option v-for="cons in consultantOptions" :key="cons" :value="cons">{{ cons }}</option>
                    </select>
                  </label>
                </div>
                <div v-if="service.name" class="timeline-service-tags">
                  <span>نواحی</span>
                  <div v-if="serviceTagsForSelection(service, activeTimelineDraft).length" class="timeline-tag-options">
                    <label v-for="tag in serviceTagsForSelection(service, activeTimelineDraft)" :key="tag" :class="{ active: (service.tags || []).includes(tag) }">
                      <input type="checkbox" :checked="(service.tags || []).includes(tag)" @change="toggleServiceTag(service, tag, activeTimelineDraft)">
                      <span>{{ tag }}</span>
                    </label>
                  </div>
                  <small v-else>برای این خدمت ناحیه‌ای تعریف نشده است.</small>
                </div>
              </article>
            </div>
          </section>
          <div v-else class="timeline-wizard-empty">ستون خدمات در تنظیمات جدول مخفی است؛ می‌توانید این مرحله را رد کنید.</div>
          </div>

          <div v-show="timelineWizardStep === 3" class="timeline-wizard-panel" data-wizard-step="3">
          <div v-if="false" class="timeline-form-grid compact">
            <label>
              مبلغ
              <input :value="activeTimelineDraft.amount" type="text" disabled>
            </label>

            <label>
              بدهی
              <input
                v-model="activeTimelineDraft.debt"
                type="text"
                inputmode="numeric"
                :class="appointmentBalanceClass(activeTimelineDraft)"
                @input="formatSignedMoney(activeTimelineDraft, 'debt')"
              >
            </label>

            <label>
              انجام کار
              <select
                v-model="activeTimelineDraft.done"
                :class="[doneColor(activeTimelineDraft.done), { 'done-locked': !canChooseDone(activeTimelineDraft) }]"
                :disabled="!canChooseDone(activeTimelineDraft)"
                :title="canChooseDone(activeTimelineDraft) ? '' : 'ابتدا وضعیت نوبت را «آمد» کنید'"
              >
                <option value=""></option>
                <option>انجام شد</option>
                <option>انجام نشد</option>
                <option>ترمیم</option>
                <option>مشاوره</option>
              </select>
            </label>
          </div>

          <!-- توضیحات همان ستون «توضیحات» جدول نوبت‌ها است. -->
          <label v-if="colVisible('description')" v-lock-controls="!timelineColEditable('description')" class="timeline-wide-field timeline-description-field timeline-wizard-description">
            توضیحات نوبت
            <textarea v-model="activeTimelineDraft.description" rows="8" placeholder="توضیحات این نوبت (در ستون توضیحات جدول هم نمایش داده می‌شود)"></textarea>
          </label>
          <div v-else class="timeline-wizard-empty">ستون توضیحات در تنظیمات جدول مخفی است؛ می‌توانید این مرحله را رد کنید.</div>
          </div>

          <div v-show="timelineWizardStep === 4" class="timeline-wizard-panel" data-wizard-step="4">
          <section v-lock-controls="!timelineColEditable('appointment_sms')" class="timeline-sms-options timeline-sms-options--wizard">
            <label :class="{ active: activeTimelineDraft.sendAppointmentSms, disabled: activeTimelineDraft.waitingForSlot }">
              <input v-model="activeTimelineDraft.sendAppointmentSms" type="checkbox" :disabled="activeTimelineDraft.waitingForSlot">
              <span><b>پیامک وقت‌دهی</b><small>{{ activeTimelineDraft.waitingForSlot ? 'برای وضعیت در انتظار وقت غیرفعال است' : 'در انتظار ارسال قرار بگیرد' }}</small></span>
            </label>
            <label :class="{ active: activeTimelineDraft.sendInfoSms }">
              <input v-model="activeTimelineDraft.sendInfoSms" type="checkbox">
              <span><b>پیامک اطلاعات</b><small>در انتظار ارسال قرار بگیرد</small></span>
            </label>
          </section>
          <p class="timeline-wizard-final-hint">با «ثبت نوبت» همان قواعد فعلی اعتبارسنجی اعمال می‌شود؛ اطلاعات مراحل قبلی حفظ شده‌اند.</p>
          </div>
        </div>

        <footer class="timeline-modal-footer" :class="{ 'timeline-modal-footer--wizard': !timelineTransferMode }">
          <button data-keep-enabled type="button" class="timeline-modal-cancel" @click="closeTimelineModal()">انصراف</button>
          <template v-if="timelineTransferMode">
            <button type="button" class="timeline-modal-save" :disabled="timelineSaving" @click="saveTimelineModal">
              {{ timelineSaving ? 'در حال ذخیره…' : 'تأیید انتقال نوبت' }}
            </button>
          </template>
          <template v-else>
            <button
              v-if="timelineWizardStep > 1"
              data-keep-enabled
              type="button"
              class="timeline-modal-nav"
              @click="goTimelineWizardPrev"
            >قبلی</button>
            <button
              v-if="!timelineDraftReadonly && timelineWizardStep < 4"
              data-keep-enabled
              type="button"
              class="timeline-modal-skip"
              @click="skipTimelineWizardStep"
            >رد کردن مرحله</button>
            <button
              v-if="!timelineDraftReadonly && timelineWizardStep < 4"
              type="button"
              class="timeline-modal-nav timeline-modal-nav--primary"
              @click="goTimelineWizardNext"
            >بعدی</button>
            <button
              v-if="!timelineDraftReadonly && timelineWizardStep === 4"
              type="button"
              class="timeline-modal-save"
              :disabled="timelineSaving"
              @click="saveTimelineModal"
            >{{ timelineSaving ? 'در حال ذخیره…' : 'ثبت نوبت' }}</button>
          </template>
        </footer>
      </section>
    </div>
    </Teleport>

    <div v-if="trackingModalOpen" class="tracking-modal-overlay" @click.self="closeTrackingModal">
      <section class="tracking-modal" role="dialog" aria-modal="true" aria-labelledby="tracking-modal-title" @click.stop>
        <header>
          <div>
            <span>گزارش زمان‌بندی</span>
            <h3 id="tracking-modal-title">{{ activeTrackingRow?.row?.lastname || 'مراجعه‌کننده' }}</h3>
            <p>{{ activeTrackingRow?.day?.dateLabel || '-' }}</p>
          </div>
          <button data-keep-enabled type="button" title="بستن" @click="closeTrackingModal">×</button>
        </header>

        <div class="tracking-grid">
          <article>
            <small>نوبت ثبت‌شده</small>
            <strong>{{ trackingReport.scheduledTime }}</strong>
          </article>
          <article v-if="isArrivedAppointmentStatus(activeTrackingRow?.row?.status)">
            <small>زمان آمدن</small>
            <button type="button" class="tracking-time-value" @click="openTrackingTimeEditor('arrivedAt')">
              {{ trackingReport.hasArrived ? trackingReport.arrivedTime : 'ثبت ساعت ورود' }}
            </button>
          </article>
          <article v-if="isCompletedAppointmentDone(activeTrackingRow?.row?.done)">
            <small>زمان انجام کار</small>
            <button type="button" class="tracking-time-value" @click="openTrackingTimeEditor('completedAt')">
              {{ trackingReport.hasCompleted ? trackingReport.completedTime : 'ثبت ساعت خروج' }}
            </button>
          </article>
          <article v-if="trackingReport.hasVisitDuration">
            <small>مدت حضور بیمار (از ورود تا انجام کار)</small>
            <strong>{{ trackingReport.visitDurationText }}</strong>
          </article>
        </div>

        <div class="tracking-financial-grid">
          <article>
            <small>هزینه مواد مصرفی</small>
            <strong>{{ formatDisplayMoney(trackingReport.financial.materialCost) }} تومان</strong>
          </article>
          <article :class="{ 'is-awaiting': !trackingReport.financial.commissionsReady }">
            <small>دستمزد پزشک</small>
            <strong>{{ formatTrackingCommissionMoney(trackingReport.financial.doctorWage, trackingReport.financial.commissionsReady) }}</strong>
          </article>
          <article :class="{ 'is-awaiting': !trackingReport.financial.commissionsReady }">
            <small>پورسانت پرسنل</small>
            <strong>{{ formatTrackingCommissionMoney(trackingReport.financial.staffCommission, trackingReport.financial.commissionsReady) }}</strong>
          </article>
          <article :class="{ 'is-awaiting': !trackingReport.financial.commissionsReady }">
            <small>سود کلینیک</small>
            <strong>{{ formatTrackingCommissionMoney(trackingReport.financial.clinicProfit, trackingReport.financial.commissionsReady) }}</strong>
          </article>
        </div>

        <section v-if="trackingReport.financial.referrer" class="tracking-referrer">
          <div class="tracking-referrer-identity">
            <small>معرف</small>
            <strong>{{ trackingReport.financial.referrer.name }}</strong>
            <em v-if="trackingReport.financial.referrer.role">{{ trackingReport.financial.referrer.role }}</em>
          </div>
          <p v-if="trackingReport.financial.commissionsReady">{{ trackingReferrerDetail(trackingReport.financial.referrer) }}</p>
        </section>

        <p v-if="!trackingReport.financial.commissionsReady" class="tracking-commission-note" role="note">
          برای محاسبه درصدها و سود کلینیک، باید پرداخت ثبت شده باشد و وضعیت نوبت «انجام شد» باشد.
        </p>

        <form v-if="trackingTimeEditorOpen" class="tracking-edit-panel" @submit.prevent="saveTrackingTimeEdit">
          <label>
            <span>{{ trackingTimeDraft.label }}</span>
            <input v-model="trackingTimeDraft.value" type="time" step="60" required>
          </label>
          <div>
            <button data-keep-enabled type="button" class="tracking-edit-cancel" @click="closeTrackingTimeEditor">انصراف</button>
            <button type="submit" class="tracking-edit-save" :disabled="trackingTimeSaving">
              {{ trackingTimeSaving ? 'در حال ذخیره...' : 'ثبت تغییر' }}
            </button>
          </div>
        </form>
      </section>
    </div>

    <div v-if="paymentLinkModalOpen" class="payment-link-overlay" @click.self="closePaymentLinkModal">
      <section class="payment-link-modal" role="dialog" aria-modal="true" aria-labelledby="payment-link-title" @click.stop>
        <header>
          <div>
            <span>لینک پرداخت</span>
            <h3 id="payment-link-title">{{ activePaymentLinkRow?.lastname || 'مراجعه‌کننده' }}</h3>
            <p>{{ displayPatientPhone(activePaymentLinkRow?.phone) || 'بدون شماره' }}</p>
          </div>
          <button data-keep-enabled type="button" title="بستن" @click="closePaymentLinkModal">×</button>
        </header>

        <div class="payment-link-body">
          <label>
            لینک
            <input :value="activePaymentLinkRow?.paymentLink || ''" readonly>
          </label>
          <div class="payment-link-meta">
            <span>تعداد ارسال: <b>{{ activePaymentLinkRow?.paymentLinkSentCount || 0 }}</b></span>
            <span>آخرین ارسال: <b>{{ formatPaymentLinkSentAt(activePaymentLinkRow?.paymentLinkLastSentAt) }}</b></span>
          </div>
        </div>

        <footer>
          <button type="button" class="payment-copy-btn" @click="copyPaymentLink">کپی لینک</button>
          <button type="button" class="payment-send-btn" :disabled="paymentLinkSending" @click="confirmSendPaymentLink">
            {{ paymentLinkSending ? 'در حال ارسال...' : (activePaymentLinkRow?.paymentLinkSentCount ? 'ارسال مجدد پیامک' : 'ارسال پیامک') }}
          </button>
        </footer>
      </section>
    </div>

    <div v-if="doctorNoteModalOpen" class="doctor-note-overlay" @click.self="closeDoctorNoteModal">
      <section class="doctor-note-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-note-title" @click.stop>
        <header class="doctor-note-modal-header">
          <div class="doctor-note-patient-head">
            <PatientAvatar
              :src="activeDoctorNoteRow?.profilePhotoUrl || activeDoctorNoteRow?.profileThumbnailUrl"
              :patient="{ first_name: activeDoctorNoteRow?.lastname || '' }"
              :level="activeDoctorNoteRow?.customerLevel"
              :size="58"
            />
            <div>
            <span class="doctor-note-eyebrow">گفت‌وگوی داخلی تیم</span>
            <h3 id="doctor-note-title">یادداشت‌های نوبت</h3>
            <p>{{ activeDoctorNoteRow?.lastname || 'مراجعه‌کننده' }} <span v-if="activeDoctorNoteRow?.fileNumber">— پرونده {{ activeDoctorNoteRow.fileNumber }}</span></p>
            </div>
          </div>
          <button data-keep-enabled type="button" class="doctor-note-close" title="بستن" @click="closeDoctorNoteModal">×</button>
        </header>

        <div ref="doctorNoteChat" class="doctor-note-chat">
          <div v-if="doctorNoteLoading" class="doctor-note-chat-empty">در حال دریافت گفت‌وگو...</div>
          <div v-else-if="!doctorNoteMessages.length" class="doctor-note-chat-empty">
            <b>هنوز پیامی ثبت نشده است</b>
            <span>اولین یادداشت متنی یا صوتی این نوبت را ارسال کنید.</span>
          </div>
          <article v-for="message in doctorNoteMessages" :key="message.id" class="doctor-note-message" :class="{ own: message.can_delete }">
            <span class="doctor-note-author-avatar">
              <img v-if="message.author?.avatar_url" :src="message.author.avatar_url" alt="">
              <b v-else>{{ (message.author?.name || 'ک').charAt(0) }}</b>
            </span>
            <div class="doctor-note-bubble">
              <header>
                <strong>{{ message.author?.name || 'کاربر' }}</strong>
                <span class="doctor-note-message-meta">
                  <time>{{ formatDoctorNoteTime(message.created_at) }}</time>
                  <button v-if="message.can_delete && canWriteDoctorNotes" type="button" class="doctor-note-delete" :disabled="doctorNoteDeletingId === message.id" title="حذف پیام" @click="deleteDoctorNoteMessage(message)">🗑</button>
                </span>
              </header>
              <p v-if="message.message_type === 'text'">{{ message.message }}</p>
              <audio v-else-if="message.message_type === 'audio'" :src="message.audio_url" controls preload="metadata"></audio>
              <a v-else-if="message.message_type === 'image'" class="doctor-note-image-link" :href="message.image_url" target="_blank" rel="noopener">
                <img :src="message.image_url" alt="تصویر نسخه یا پیوست پزشک">
                <span v-if="message.message">{{ message.message }}</span>
              </a>
            </div>
          </article>
        </div>

        <footer v-if="canWriteDoctorNotes" class="doctor-note-composer">
          <textarea ref="doctorNoteEditor" v-model="doctorNoteDraft" maxlength="20000" rows="2" placeholder="پیام بنویسید؛ Enter ارسال، Shift + Enter خط جدید" aria-label="پیام نوت پزشک" @keydown="handleDoctorNoteKeydown"></textarea>
          <label class="doctor-note-image-upload" :class="{ disabled: doctorNoteSending }" title="آپلود عکس نسخه">
            <input type="file" accept="image/*" :disabled="doctorNoteSending" @change="uploadDoctorNoteImage">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v12H4z"/><path d="m8 14 2.5-3 2.5 3 2-2 3 4H6z"/><circle cx="16" cy="9" r="1.5"/></svg>
          </label>
          <button type="button" class="doctor-note-record" :class="{ recording: doctorNoteRecording }" :disabled="doctorNoteSending" @click="toggleDoctorNoteRecording">
            {{ doctorNoteRecording ? `■ توقف ${formatRecordingTime(doctorNoteRecordingSeconds)}` : '🎙 ضبط ویس' }}
          </button>
          <button type="button" class="doctor-note-send" :disabled="doctorNoteSending || !doctorNoteDraft.trim()" @click="saveDoctorNote">
            {{ doctorNoteSending ? 'در حال ارسال...' : 'ارسال' }}
          </button>
        </footer>
      </section>
    </div>

    <div v-if="smsQueueModalOpen" class="sms-queue-overlay" @click.self="closeSmsQueueModal">
      <section class="sms-queue-modal" @click.stop>
        <header><div><span>صف ارسال پیامک</span><h3>{{ !smsQueueConfirmed ? 'تأیید ارسال پیامک‌ها' : smsQueueSending ? 'در حال ارسال پیامک‌ها' : smsQueueCompleted === smsQueue.length ? 'ارسال پیامک‌ها کامل شد' : 'پیامک‌های در انتظار' }}</h3><p>{{ !smsQueueConfirmed ? `${smsQueue.length} پیامک آمادهٔ ارسال است` : `${smsQueueCompleted} از ${smsQueue.length} پیامک پردازش شده است` }}</p></div><button data-keep-enabled type="button" :disabled="smsQueueSending" @click="closeSmsQueueModal">×</button></header>
        <section v-if="!smsQueueConfirmed" class="sms-queue-confirm"><span>✉</span><div><strong>پیامک‌های در انتظار آمادهٔ ارسال هستند</strong><p><b>{{ pendingInfoSmsCount }} پیامک اطلاعات</b><b>{{ pendingAppointmentSmsCount }} پیامک وقت‌دهی</b></p><small>آیا از ارسال {{ smsQueue.length }} پیامک اطمینان دارید؟</small></div></section>
        <template v-else><div class="sms-queue-progress"><span :style="{ width: smsQueue.length ? `${(smsQueueCompleted / smsQueue.length) * 100}%` : '0%' }"></span></div><div class="sms-queue-list"><article v-for="item in smsQueue" :key="item.id" :class="['sms-queue-item', item.status]"><span class="sms-queue-state">{{ item.status === 'sending' ? '…' : item.status === 'sent' ? '✓' : item.status === 'failed' ? '!' : '○' }}</span><div><strong>{{ item.label }}</strong><small>{{ item.row.lastname || 'بیمار' }} — {{ displayPatientPhone(item.row.phone) || 'بدون شماره' }}</small><em v-if="item.status === 'failed'">{{ item.message }} <a v-if="isSmsSettingsDisabled(item.message)" href="#" class="sms-settings-link" @click.prevent="$emit('open-sms-settings')">تنظیمات پیامک</a></em><em v-else-if="item.status === 'sent'">ارسال شد</em><em v-else-if="item.status === 'sending'">در حال ارسال...</em></div></article></div></template>
        <footer v-if="!smsQueueConfirmed"><span>ارسال واقعی پیامک با تأیید شما آغاز می‌شود.</span><div><button data-keep-enabled type="button" class="sms-queue-cancel" @click="closeSmsQueueModal">انصراف</button><button type="button" @click="confirmSmsQueue">ارسال پیامک‌ها</button></div></footer><footer v-else><span v-if="smsQueueSending">لطفاً تا پایان ارسال صبر کنید.</span><span v-else-if="smsQueue.some(item => item.status === 'failed')" class="error">برخی پیامک‌ها ارسال نشدند و در انتظار باقی مانده‌اند.</span><span v-else>همهٔ پیامک‌های در انتظار ارسال شدند.</span><button data-keep-enabled type="button" :disabled="smsQueueSending" @click="closeSmsQueueModal">بستن</button></footer>
      </section>
    </div>

    <div v-if="completionSmsModalOpen" class="completion-sms-overlay" @click.self="closeCompletionSmsModal">
      <section class="completion-sms-modal" @click.stop>
        <header><div><span>پس از انجام درمان</span><h3>ارسال پیامک‌ها</h3><p>{{ activeCompletionSmsRow?.lastname || 'مراجعه‌کننده' }} — {{ displayPatientPhone(activeCompletionSmsRow?.phone) || 'بدون شماره' }}</p></div><button data-keep-enabled @click="closeCompletionSmsModal">×</button></header>
        <div v-if="availableCompletionSmsOptions.length" class="completion-sms-list">
          <label v-for="option in availableCompletionSmsOptions" :key="option.key" :class="['completion-sms-card', { sent: completionSmsWasSent(option.key), failed: completionSmsErrors[option.key] }]">
            <input v-model="selectedCompletionSms" type="checkbox" :value="option.key">
            <span class="completion-sms-card-icon">{{ option.icon }}</span>
            <span class="completion-sms-card-content"><strong>{{ option.title }}</strong><small>{{ option.description }}</small><em v-if="completionSmsWasSent(option.key)">ارسال شده — برای ارسال مجدد انتخاب کنید</em><em v-else-if="completionSmsErrors[option.key]" class="error">{{ completionSmsErrors[option.key] }} <a v-if="isSmsSettingsDisabled(completionSmsErrors[option.key])" href="#" class="sms-settings-link" @click.prevent="$emit('open-sms-settings')">تنظیمات پیامک</a></em></span>
          </label>
        </div>
        <section v-else class="completion-sms-empty">
          <span class="completion-sms-empty-icon">✉</span>
          <div>
            <strong>پیامکی برای ارسال آماده نیست</strong>
            <p>برای فعال‌سازی، نام الگوی SHSMS را در تنظیمات وارد کنید.</p>
          </div>
          <button type="button" @click="$emit('open-sms-settings')">تنظیم پیامک‌ها <span>←</span></button>
        </section>
        <button v-if="automaticSmsSummary(activeCompletionSmsRow).total_count" type="button" class="completion-automatic-sms-button" @click="openAutomaticSmsModal(activeCompletionSmsRow)">
          <span>✦</span>
          <strong>پیامک‌های اتوماتیک</strong>
          <small>{{ automaticSmsSummary(activeCompletionSmsRow).active_count.toLocaleString('fa-IR') }} سناریوی فعال از {{ automaticSmsSummary(activeCompletionSmsRow).total_count.toLocaleString('fa-IR') }}</small>
          <b aria-hidden="true">←</b>
        </button>
        <div v-if="activeCompletionSmsRow?.referrerPhone" class="completion-referral-info">معرف: {{ displayPatientPhone(activeCompletionSmsRow.referrerPhone) }} — مبلغ: {{ formatDisplayMoney(activeCompletionSmsRow.referralScore || 0) }} تومان</div>
        <section v-if="sentCompletionSmsOptions.length" class="completion-sms-history">
          <strong>پیامک‌های ارسال‌شده</strong>
          <span v-for="item in sentCompletionSmsOptions" :key="item.key">✓ {{ item.title }}<small>{{ formatCompletionSmsSentAt(item.sentAt) }}</small></span>
        </section>
        <footer><button data-keep-enabled class="completion-sms-cancel" @click="closeCompletionSmsModal">بعداً</button><button class="completion-sms-send" :disabled="completionSmsSending || !selectedCompletionSms.length" @click="sendSelectedCompletionSms">{{ completionSmsSending ? 'در حال ارسال...' : `ارسال ${selectedCompletionSms.length || ''} پیامک` }}</button></footer>
      </section>
    </div>


    <Teleport to="body">
      <div
        v-if="activeServicePopupRow"
        class="service-popup-overlay"
        @click.self="closeServicePopup"
      >
                <div
                  ref="servicePopupPanel"
                  v-lock-controls="!colEditable('services', activeServicePopupRow, activeServicePopupDay)"
                  class="service-popup"
                  role="dialog"
                  aria-modal="true"
                  aria-label="ثبت خدمات نوبت"
                  @click.stop
                  @wheel.prevent.stop="onServicePopupWheel"
                >

                  <div class="service-popup-header">
                    <div class="service-popup-patient-head">
                      <PatientAvatar
                        :src="activeServicePopupRow.profilePhotoUrl || activeServicePopupRow.profileThumbnailUrl"
                        :patient="{ first_name: activeServicePopupRow.lastname || '' }"
                        :level="activeServicePopupRow.customerLevel"
                        :size="42"
                      />
                      <div class="service-popup-title">
                        {{ activeServicePopupRow.lastname || 'بیمار' }}
                      </div>
                    </div>

                    <div class="service-popup-primary-actions">
                      <button
                        type="button"
                        class="service-popup-close-btn"
                        title="بستن ثبت خدمات"
                        aria-label="بستن ثبت خدمات"
                        data-keep-enabled @click.stop="closeServicePopup"
                      >×</button>
                    </div>
                  </div>

                  <div class="referral-section patient-services-referral-actions">

                    <div class="referral-field referrer-type-field">
                      <span class="referral-field-caption">معرف</span>
                      <select :value="activeServicePopupRow.referrerType || ''" class="service-select referrer-type-select" @change="setReferrerType(activeServicePopupRow, $event.target.value)">
                        <option value="">بدون معرف</option>
                        <option value="customer">مشتری</option>
                        <option value="doctor">پزشک</option>
                        <option value="staff">پرسنل</option>
                      </select>
                    </div>

                    <div v-if="activeServicePopupRow.referrerType === 'customer'" class="referral-field referrer-customer-field">
                      <span class="referral-field-caption">مشتری معرف</span>
                      <div class="referrer-search">
                        <div v-if="(activeServicePopupRow.referrerId || activeServicePopupRow.referrerPhone) && referrerSearch.rowId !== activeServicePopupRow._rowId" class="referrer-chip">
                          <span>
                            <b>{{ activeServicePopupRow.referrerName || referrerInfo(activeServicePopupRow).name || 'مشتری معرف' }}</b>
                            <small v-if="activeServicePopupRow.referrerPhone">{{ displayPatientPhone(activeServicePopupRow.referrerPhone) }}</small>
                          </span>
                          <button type="button" title="تغییر معرف" @click.stop="clearReferrer(activeServicePopupRow)">×</button>
                        </div>
                        <input
                          v-else
                          :value="referrerSearch.rowId === activeServicePopupRow._rowId ? referrerSearch.query : ''"
                          type="text"
                          autocomplete="off"
                          placeholder="نام، موبایل، شماره پرونده یا کد ملی"
                          class="service-select referrer-search-input"
                          @input="searchReferrer(activeServicePopupRow, $event.target.value)"
                          @focus="referrerSearch.rowId = activeServicePopupRow._rowId"
                        />
                        <div v-if="referrerSearch.rowId === activeServicePopupRow._rowId && referrerSearch.query.length >= 2" class="referrer-results" @click.stop>
                          <div v-if="referrerSearch.loading" class="referrer-results-state">در حال جست‌وجو…</div>
                          <button
                            v-for="patient in referrerSearch.results"
                            :key="patient.id"
                            type="button"
                            class="referrer-result"
                            @click.stop="selectReferrerPatient(activeServicePopupRow, patient)"
                          >
                            <b>{{ `${patient.first_name || ''} ${patient.last_name || ''}`.trim() || 'بدون نام' }}</b>
                            <small>{{ [patient.file_number && `پرونده ${patient.file_number}`, patient.phone && displayPatientPhone(patient.phone), patient.national_id && `کد ملی ${patient.national_id}`].filter(Boolean).join(' · ') }}</small>
                          </button>
                          <div v-if="!referrerSearch.loading && !referrerSearch.results.length" class="referrer-results-state">مشتری‌ای با این مشخصات پیدا نشد.</div>
                        </div>
                      </div>
                    </div>

                    <div v-if="activeServicePopupRow.referrerType === 'customer'" class="referral-field">
                      <span class="referral-field-caption">موجودی کیف پول معرف</span>
                      <div
                        class="referrer-wallet-info"
                        :class="`is-${referrerInfo(activeServicePopupRow).state}`"
                        :title="referrerInfoTitle(activeServicePopupRow)"
                        aria-live="polite"
                      >
                        <template v-if="referrerInfo(activeServicePopupRow).state === 'found'">
                          <b>{{ formatDisplayMoney(referrerInfo(activeServicePopupRow).balance) }} تومان</b>
                          <span>{{ referrerInfo(activeServicePopupRow).name || 'معرف' }}</span>
                        </template>
                        <span v-else>{{ activeServicePopupRow.referrerId ? 'پاداش پس از انجام و تسویهٔ کامل به کیف پول او واریز می‌شود' : referrerStatusText(activeServicePopupRow) }}</span>
                      </div>
                    </div>

                    <div v-if="activeServicePopupRow.referrerType === 'doctor' || activeServicePopupRow.referrerType === 'staff'" class="referral-field referrer-resource-field">
                      <span class="referral-field-caption">{{ activeServicePopupRow.referrerType === 'doctor' ? 'پزشک معرف' : 'پرسنل معرف' }}</span>
                      <select :value="referrerSelectValue(activeServicePopupRow)" class="service-select" @change="onReferrerResourceChange(activeServicePopupRow, $event)">
                        <option value="">{{ activeServicePopupRow.referrerType === 'doctor' ? 'انتخاب پزشک' : 'انتخاب پرسنل' }}</option>
                        <option v-for="person in referrerResourceOptions(activeServicePopupRow.referrerType)" :key="person.id" :value="String(person.id)">{{ person.name }}</option>
                      </select>
                      <small class="referrer-resource-hint">{{ referrerResourceHint(activeServicePopupRow) }}</small>
                    </div>

                  </div>

                  <div
                    class="service-popup-meta"
                    @wheel.prevent.stop="onServicePopupMetaWheel"
                  >

                    <div
                      class="service-item"
                      :class="{ 'service-item-layer-active': activeServiceTagPicker === service, 'service-item-finalized': service.finalized }"
                      v-for="(service, sIndex) in activeServicePopupRow.services"
                      :key="sIndex"
                    >
                    <button
                      v-if="activeServicePopupRow.services.length > 1 && !service.finalized"
                      type="button"
                      class="remove-service-btn service-card-remove"
                      title="حذف خدمت"
                      aria-label="حذف خدمت"
                      @click.stop="removeService(activeServicePopupRow, sIndex)"
                    >×</button>
                    <div class="service-lock-scope" v-lock-controls="Boolean(service.finalized)">

                      <div class="service-main-row">
                        <div class="service-choice-row">
                          <div class="service-path-selectors">
                            <Multiselect
                              :model-value="service.rootSectionId"
                              :options="serviceRootSectionOptions(activeServicePopupRow)"
                              :custom-label="serviceSectionLabel"
                              :multiple="false"
                              :searchable="true"
                              :close-on-select="true"
                              :clear-on-select="false"
                              :allow-empty="true"
                              open-direction="below"
                              :max-height="180"
                              placeholder="بخش"
                              select-label=""
                              selected-label=""
                              deselect-label=""
                              class="service-multiselect service-section-multiselect service-root-multiselect"
                              @open="onServiceMultiselectOpen"
                              @close="onServiceMultiselectClose"
                              @search-change="onServiceMultiselectSearchChange"
                              @update:model-value="setServiceRootSection(service, activeServicePopupRow, $event)"
                            >
                              <template #clear>
                                <button
                                  v-if="service.rootSectionId && !service.finalized"
                                  type="button"
                                  class="service-path-clear"
                                  title="پاک کردن بخش"
                                  aria-label="پاک کردن بخش"
                                  @mousedown.prevent.stop="setServiceRootSection(service, activeServicePopupRow, null)"
                                >×</button>
                              </template>
                              <template #noOptions>
                                <span class="service-path-empty">موردی برای نمایش نیست</span>
                              </template>
                              <template #noResult>
                                <span class="service-path-empty">موردی یافت نشد</span>
                              </template>
                            </Multiselect>

                            <Multiselect
                              v-for="level in serviceSectionLevels(service)"
                              :key="`${level.parentId}-${level.depth}`"
                              :model-value="level.value"
                              :options="level.options"
                              :custom-label="serviceSectionLabel"
                              :multiple="false"
                              :searchable="true"
                              :close-on-select="true"
                              :clear-on-select="false"
                              :allow-empty="true"
                              open-direction="below"
                              :max-height="180"
                              :placeholder="serviceSectionLevelPlaceholder(level)"
                              select-label=""
                              selected-label=""
                              deselect-label=""
                              class="service-multiselect service-section-multiselect service-subsection-multiselect"
                              @open="onServiceMultiselectOpen"
                              @close="onServiceMultiselectClose"
                              @search-change="onServiceMultiselectSearchChange"
                              @update:model-value="setServiceSectionLevel(service, activeServicePopupRow, level, $event)"
                            >
                              <template #clear>
                                <button
                                  v-if="level.value && !service.finalized"
                                  type="button"
                                  class="service-path-clear"
                                  title="پاک کردن زیربخش"
                                  aria-label="پاک کردن زیربخش"
                                  @mousedown.prevent.stop="setServiceSectionLevel(service, activeServicePopupRow, level, null)"
                                >×</button>
                              </template>
                              <template #noOptions>
                                <span class="service-path-empty">موردی برای نمایش نیست</span>
                              </template>
                              <template #noResult>
                                <span class="service-path-empty">موردی یافت نشد</span>
                              </template>
                            </Multiselect>

                            <Multiselect
                              v-model="service.name"
                              :options="serviceOptionsFor(service, activeServicePopupRow)"
                              :multiple="false"
                              :searchable="true"
                              :internal-search="true"
                              :close-on-select="true"
                              :clear-on-select="false"
                              :allow-empty="true"
                              open-direction="below"
                              :max-height="180"
                              :disabled="!serviceCanChooseItem(service)"
                              :placeholder="serviceCanChooseItem(service) ? 'خدمت' : 'زیربخش را کامل کنید'"
                              select-label=""
                              selected-label=""
                              deselect-label=""
                              class="service-multiselect service-name-multiselect"
                              @open="onServiceMultiselectOpen"
                              @close="onServiceMultiselectClose"
                              @search-change="onServiceMultiselectSearchChange"
                              @select="onServiceNameChanged(service, activeServicePopupRow)"
                              @remove="onServiceNameChanged(service, activeServicePopupRow)"
                            >
                              <template #clear>
                                <button
                                  v-if="service.name && !service.finalized"
                                  type="button"
                                  class="service-path-clear"
                                  title="پاک کردن خدمت"
                                  aria-label="پاک کردن خدمت"
                                  @mousedown.prevent.stop="service.name = ''; onServiceNameChanged(service, activeServicePopupRow)"
                                >×</button>
                              </template>
                              <template #noOptions>
                                <span class="service-path-empty">موردی برای نمایش نیست</span>
                              </template>
                              <template #noResult>
                                <span class="service-path-empty">موردی یافت نشد</span>
                              </template>
                            </Multiselect>
                          </div>

                          <div v-if="service.name" class="service-tag-picker" @click.stop>
                            <button type="button" class="service-tag-trigger" @click="activeServiceTagPicker = activeServiceTagPicker === service ? null : service">
                              <span>نواحی</span>
                              <b v-if="service.tags?.length">{{ service.tags.length }} مورد</b>
                              <em v-else>انتخاب ناحیه</em>
                              <i>⌄</i>
                            </button>
                            <div v-if="activeServiceTagPicker === service" class="service-tag-menu">
                              <label v-for="tag in serviceTagsForSelection(service, activeServicePopupRow)" :key="tag">
                                <input type="checkbox" :checked="(service.tags || []).includes(tag)" @change="toggleServiceTag(service, tag, activeServicePopupRow)">
                                <span>{{ tag }}</span>
                              </label>
                              <span v-if="!serviceTagsForSelection(service, activeServicePopupRow).length" class="service-tag-menu-empty">
                                ناحیه‌ای برای این خدمت در انبار ثبت نشده است.
                              </span>
                            </div>
                            <div v-if="service.tags?.length" class="service-tag-chips">
                              <button v-for="tag in service.tags" :key="tag" type="button" @click="removeServiceTag(service, tag, activeServicePopupRow)">{{ tag }} <b>×</b></button>
                            </div>
                          </div>
                        </div>
                        <div class="service-details-row">
                      <select
                        v-model="service.doctor"
                        class="service-select"
                        :disabled="!service.sectionId"
                        @change="calculateRowAmount(activeServicePopupRow)"
                      >

                        <option value="">
                          پزشک
                        </option>

                        <option
                          v-for="doc in doctorsForService(activeServicePopupRow, service)"
                          :key="doc.id"
                          :value="doc.name"
                        >
                          {{ doc.name }}
                        </option>

                      </select>

                      <select
                        v-model="service.consultant"
                        class="service-select"
                        @change="calculateRowAmount(activeServicePopupRow)"
                      >

                        <option value="">
                          مشاور
                        </option>

                        <option
                          v-for="cons in consultantOptions"
                          :key="cons"
                          :value="cons"
                        >
                          {{ cons }}
                        </option>

                      </select>

                      <input
                        v-if="serviceShowsQuantity(service)"
                        v-model="service.cc"
                        type="text"
                        placeholder="تعداد / سی‌سی"
                        class="cc-input"
                        @input="sanitizeServiceQuantity(service, activeServicePopupRow)"
                      />

                      <span class="service-price-chip">{{ service.name ? `قیمت: ${formatDisplayMoney(serviceLinePrice(service))} تومان` : 'قیمت خدمت' }}</span>
                  <div class="service-discount-wrap" :class="{ surcharge: service.adjustment_mode === 'surcharge' }">
                    <input v-model="service.discount" type="text" inputmode="numeric" placeholder="مبلغ" class="service-discount-input" @input="handleServiceDiscountInput(service, activeServicePopupRow)">
                    <span>{{ service.adjustment_mode === 'surcharge' ? 'مازاد' : 'تخفیف' }}</span><button type="button" title="تغییر حالت" aria-label="تغییر حالت تخفیف یا مازاد" @click.stop="toggleServiceAdjustment(service, activeServicePopupRow)">↻</button>
                  </div>
                  <label v-if="service.adjustment_mode === 'surcharge'" class="surcharge-commission-toggle"><input v-model="service.surcharge_for_doctor_commission" type="checkbox"> پورسانت پزشک</label>
                  <select v-else :value="service.discount_source || 'shared'" class="discount-source-select" :class="{ 'is-discount-source-disabled': !hasDiscountAmount(service) }" :disabled="!hasDiscountAmount(service)" :title="discountSourceHint(service)" @change="service.discount_source = $event.target.value; calculateRowAmount(activeServicePopupRow)">
                    <option v-for="option in discountSourceOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                  </select>

                      <button type="button" class="service-addon-toggle" :class="{ active: service.addons?.length }" :disabled="!service.name" :aria-expanded="expandedAddonServices.has(service)" :aria-label="expandedAddonServices.has(service) ? 'بستن جانبی‌ها' : 'نمایش جانبی‌ها'" data-keep-enabled @click.stop="toggleServiceAddons(service)">
                        جانبی <span v-if="service.addons?.length">{{ service.addons.length }}</span><b aria-hidden="true">{{ expandedAddonServices.has(service) ? '⌃' : '⌄' }}</b>
                      </button>

                        </div>

                      </div>

                      <div v-if="expandedAddonServices.has(service)" class="service-addons-panel">
                        <div class="service-addons-title"><span>جانبی‌های {{ service.name }}</span><small>{{ service.addons.length }} مورد انتخاب شده</small></div>
                        <div class="service-addon-head" aria-hidden="true"><span>نام جانبی</span><span>تعداد</span><span>مبلغ</span><span>تخفیف / مازاد</span><span></span></div>
                        <div v-for="(addon, addonIndex) in service.addons" :key="addon._key || addonIndex" class="service-addon-row">
                          <Multiselect v-model="addon.name" :options="serviceAddonOptions(service, addon)" :multiple="false" :searchable="true" :close-on-select="true" :allow-empty="true" placeholder="انتخاب جانبی از انبار" select-label="" selected-label="" deselect-label="" class="service-multiselect service-addon-multiselect" @select="onAddonChanged(service, addon, activeServicePopupRow)" @remove="onAddonChanged(service, addon, activeServicePopupRow)" />
                          <input v-model="addon.cc" type="text" inputmode="numeric" placeholder="تعداد/سی‌سی" class="cc-input addon-cc-input" @input="sanitizeServiceQuantity(addon, activeServicePopupRow)">
                          <span class="service-price-chip addon-price-chip">{{ formatDisplayMoney(serviceLinePrice(addon)) }} تومان</span>
                          <div class="addon-adjustment-cell">
                            <div class="service-discount-wrap addon-discount-wrap" :class="{ surcharge: addon.adjustment_mode === 'surcharge' }">
                              <input v-model="addon.discount" type="text" inputmode="numeric" placeholder="مبلغ" class="service-discount-input" @input="handleServiceDiscountInput(addon, activeServicePopupRow)">
                              <span>{{ addon.adjustment_mode === 'surcharge' ? 'مازاد' : 'تخفیف' }}</span><button type="button" title="تغییر حالت" aria-label="تغییر حالت تخفیف یا مازاد" @click.stop="toggleServiceAdjustment(addon, activeServicePopupRow)">↻</button>
                            </div>
                            <select v-if="addon.adjustment_mode !== 'surcharge'" v-bind:value="addon.discount_source || 'shared'" class="discount-source-select addon-discount-source" :class="{ 'is-discount-source-disabled': !hasDiscountAmount(addon) }" :disabled="!hasDiscountAmount(addon)" :title="discountSourceHint(addon)" @change="addon.discount_source = $event.target.value; calculateRowAmount(activeServicePopupRow)">
                              <option v-for="option in discountSourceOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                          </div>
                          <button type="button" class="remove-addon-btn" title="حذف جانبی" @click.stop="removeServiceAddon(service, addonIndex, activeServicePopupRow)">×</button>
                        </div>
                        <button type="button" class="add-another-addon-btn" @click.stop="addServiceAddon(service)">+ افزودن جانبی دیگر</button>
                      </div>

                    </div>
                    <div v-if="service.name" class="service-finalize-bar" :class="{ finalized: service.finalized }">
                      <template v-if="service.finalized">
                        <span class="service-finalized-badge">✓ ثبت نهایی شده</span>
                        <small>{{ finalizedServiceCaption(service) }}</small>
                        <button v-if="canEditFinalizedServices" type="button" class="service-unlock-btn" @click.stop="unlockService(activeServicePopupRow, service)">ویرایش</button>
                      </template>
                      <template v-else>
                        <small>بعد از تکمیل اطلاعات این خدمت، آن را ثبت نهایی کنید.</small>
                        <button type="button" class="service-finalize-btn" :disabled="!canFinalizeService(service)" :title="canFinalizeService(service) ? 'قفل اطلاعات این خدمت' : (serviceShowsQuantity(service) ? 'تعداد / سی‌سی خدمت را وارد کنید' : 'نام خدمت را انتخاب کنید')" @click.stop="finalizeService(activeServicePopupRow, service)">ثبت نهایی</button>
                      </template>
                    </div>

                    </div>

                  </div>

                  <div class="service-popup-footer">
                    <button
                      type="button"
                      class="add-service-line-btn service-popup-add-btn"
                      data-keep-enabled
                      @click.stop="addService(activeServicePopupRow)"
                    >+ افزودن خدمت</button>
                  </div>

                </div>
      </div>
    </Teleport>

    <!-- نوار ماه‌ها در پایین صفحه -->
    <Teleport to="body">
      <div v-if="dailyReportModalOpen" class="daily-report-overlay" @click.self="closeDailyReport">
        <section class="daily-report-modal" @click.stop>
        <header>
          <div>
            <span>{{ activeDailyReport?.day?.dateLabel || 'گزارش روز' }}</span>
            <h3>نمودار وضعیت نوبت‌ها</h3>
          </div>
          <button data-keep-enabled type="button" @click="closeDailyReport">×</button>
        </header>

        <div v-if="activeDailyReport" class="daily-report-body">
          <div class="daily-report-kpis">
            <article class="daily-kpi-scheduled" :style="dailyReportKpiStyle('وقت داده شد')">
              <span>وقت داده شده</span>
              <strong>{{ activeDailyReport.stats.scheduledCount }}</strong>
            </article>
            <article class="daily-kpi-canceled" :style="dailyReportKpiStyle('کنسل شد')">
              <span>کنسل شده</span>
              <strong>{{ activeDailyReport.stats.canceledCount }}</strong>
            </article>
            <article class="daily-kpi-done" :style="dailyReportDoneKpiStyle('انجام شد')">
              <span>کار انجام شده</span>
              <strong>{{ activeDailyReport.stats.doneCount }}</strong>
            </article>
            <article class="daily-kpi-total">
              <span>کل ردیف‌های فعال</span>
              <strong>{{ activeDailyReport.stats.totalAppointments }}</strong>
            </article>
          </div>

          <div class="daily-report-grid">
            <section class="daily-report-panel">
              <h4>وضعیت‌ها</h4>
              <div class="daily-chart-list">
                <div v-for="item in activeDailyReport.stats.statusItems" :key="item.label" class="daily-chart-row">
                  <span>{{ item.label }}</span>
                  <div><i :style="{ width: chartPercent(item.count, activeDailyReport.stats.totalAppointments) + '%', background: item.color }"></i></div>
                  <b>{{ item.count }}</b>
                </div>
              </div>
            </section>

            <section class="daily-report-panel">
              <h4>نحوه آشنایی</h4>
              <div class="daily-chart-list">
                <div v-for="item in activeDailyReport.stats.sourceItems" :key="item.label" class="daily-chart-row daily-chart-row-source">
                  <span class="daily-source-label">
                    <em class="daily-source-icon" aria-hidden="true">{{ item.icon || '📣' }}</em>
                    {{ item.label }}
                  </span>
                  <div><i :style="{ width: chartPercent(item.count, activeDailyReport.stats.maxSourceCount) + '%' }"></i></div>
                  <b>{{ item.count }}</b>
                </div>
              </div>
            </section>

            <section class="daily-report-panel daily-report-panel-wide">
              <h4>پزشک‌ها</h4>
              <table class="daily-report-table">
                <thead><tr><th>نام</th><th>تعداد</th><th>مبلغ خدمات</th><th>پورسانت %</th><th>پورسانت</th></tr></thead>
                <tbody>
                  <tr v-for="item in activeDailyReport.stats.doctorItems" :key="item.label">
                    <td>{{ item.label }}</td>
                    <td>{{ item.count }}</td>
                    <td>{{ formatDisplayMoney(item.amount) }}</td>
                    <td>{{ item.commissionLabel }}</td>
                    <td>{{ formatDisplayMoney(item.commissionAmount) }}</td>
                  </tr>
                  <tr v-if="!activeDailyReport.stats.doctorItems.length"><td colspan="5">موردی ثبت نشده</td></tr>
                </tbody>
              </table>
            </section>

            <section class="daily-report-panel daily-report-panel-wide">
              <h4>مشاورها</h4>
              <table class="daily-report-table">
                <thead><tr><th>نام</th><th>تعداد</th><th>مبلغ خدمات</th><th>پورسانت %</th><th>پورسانت</th></tr></thead>
                <tbody>
                  <tr v-for="item in activeDailyReport.stats.consultantItems" :key="item.label">
                    <td>{{ item.label }}</td>
                    <td>{{ item.count }}</td>
                    <td>{{ formatDisplayMoney(item.amount) }}</td>
                    <td>{{ item.commissionLabel }}</td>
                    <td>{{ formatDisplayMoney(item.commissionAmount) }}</td>
                  </tr>
                  <tr v-if="!activeDailyReport.stats.consultantItems.length"><td colspan="5">موردی ثبت نشده</td></tr>
                </tbody>
              </table>
            </section>

            <section class="daily-report-panel">
              <h4>آمار انجام کار</h4>
              <div class="daily-chart-list">
                <div v-for="item in activeDailyReport.stats.doneItems" :key="item.label" class="daily-chart-row">
                  <span>{{ item.label }}</span>
                  <div><i :style="{ width: chartPercent(item.count, activeDailyReport.stats.maxDoneCount) + '%', background: item.color }"></i></div>
                  <b>{{ item.count }}</b>
                </div>
                <div v-if="!activeDailyReport.stats.doneItems.length" class="daily-chart-empty">موردی ثبت نشده</div>
              </div>
            </section>

            <section class="daily-report-panel daily-report-panel-wide">
              <h4>بخش‌های خدمات</h4>
              <table class="daily-report-table">
                <thead><tr><th>بخش</th><th>تعداد انجام‌شده</th><th>درآمد</th><th>سود کلینیک</th></tr></thead>
                <tbody>
                  <tr v-for="item in activeDailyReport.stats.sectionItems" :key="item.label">
                    <td>{{ item.label }}</td>
                    <td>{{ item.count }}</td>
                    <td>{{ formatDisplayMoney(item.amount) }}</td>
                    <td>{{ formatDisplayMoney(item.clinicProfit) }}</td>
                  </tr>
                  <tr v-if="!activeDailyReport.stats.sectionItems.length"><td colspan="4">موردی ثبت نشده</td></tr>
                </tbody>
              </table>
            </section>
          </div>
        </div>
        </section>
      </div>
    </Teleport>

    <div v-if="balanceAuditModalOpen" class="balance-audit-overlay" @click.self="closeBalanceAuditModal">
      <section class="balance-audit-modal" @click.stop>
        <header>
          <div>
            <span>ردیابی تغییرات طلب و بدهی</span>
            <h3>گزارش تغییرات مالی نوبت‌دهی</h3>
          </div>
          <button data-keep-enabled type="button" @click="closeBalanceAuditModal">×</button>
        </header>

        <div v-if="balanceAuditLoading" class="balance-audit-empty">در حال دریافت گزارش...</div>
        <div v-else-if="!balanceAuditRows.length" class="balance-audit-empty">تغییری ثبت نشده است.</div>
        <div v-else class="balance-audit-table-wrap">
          <table class="balance-audit-table">
            <thead>
              <tr>
                <th>زمان</th>
                <th>کاربر</th>
                <th>بیمار</th>
                <th>پرونده</th>
                <th>قبلی</th>
                <th>جدید</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in balanceAuditRows" :key="item.id">
                <td>{{ formatAuditDate(item.created_at) }}</td>
                <td>{{ item.changed_by_name || 'نامشخص' }}</td>
                <td>{{ item.patient_name || '-' }}</td>
                <td>{{ item.file_number || displayPatientPhone(item.phone) || '-' }}</td>
                <td :class="balanceAuditValueClass(item.old_debt)">{{ formatSignedDisplayMoney(item.old_debt) }}</td>
                <td :class="balanceAuditValueClass(item.new_debt)">{{ formatSignedDisplayMoney(item.new_debt) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <Teleport to="body">
    <div v-if="financialPanelOpen" class="financial-panel-overlay" @click.self="closeFinancialPanel">
      <section class="financial-panel" v-lock-controls="!colEditable('amount', activeFinancialRow)" @click.stop>
        <header data-keep-enabled class="financial-panel-header">
          <div class="financial-panel-head">
            <PatientAvatar
              :src="activeFinancialRow?.profileThumbnailUrl || activeFinancialRow?.profilePhotoUrl"
              :patient="{ first_name: activeFinancialRow?.lastname || '' }"
              :level="normalizeCustomerLevel(activeFinancialRow?.customerLevel)"
              :size="48"
            />
            <h3>{{ activeFinancialRow?.lastname || 'مراجع' }}</h3>
          </div>
          <button data-keep-enabled type="button" title="بستن" aria-label="بستن" @click="closeFinancialPanel">×</button>
        </header>
        <div class="financial-summary">
          <article><span>مبلغ این جلسه</span><strong>{{ formatDisplayMoney(moneyToNumber(activeFinancialRow?.amount)) }}</strong></article>
          <article class="paid"><span>پرداخت ثبت‌شده</span><strong>{{ formatDisplayMoney(financialDraftPaymentTotal()) }}</strong></article>
          <article class="session-debt" :class="{ 'is-pending-visit': !isCompletedAppointmentDone(activeFinancialRow?.done) }"><span>{{ isCompletedAppointmentDone(activeFinancialRow?.done) ? 'بدهی همین جلسه' : 'مانده تا انجام نوبت (بدهی نیست)' }}</span><strong>{{ formatDisplayMoney(financialRemainingDebtPreview()) }}</strong></article>
          <article class="debt"><span>بدهی قبلی</span><strong>{{ formatDisplayMoney(financialTotalDebtPreview()) }}</strong></article>
          <article class="deposit"><span>بیعانه قبلی</span><strong>{{ formatDisplayMoney(activeFinancialRow?.walletBalance || 0) }}</strong></article>
        </div>
        <div class="financial-balance-actions">
          <button v-if="patientDebtAmount(activeFinancialRow) > 0" type="button" class="debt-action" @click="openDebtPaymentDetails"><span>پرداخت بدهی قبلی</span><b>{{ formatDisplayMoney(patientDebtAmount(activeFinancialRow)) }} تومان</b></button>
          <button v-if="Number(activeFinancialRow?.walletBalance || 0) > 0" type="button" class="deposit-action" @click="openDepositDetails"><span>بیعانه‌های گذشته / استفاده در این جلسه</span><b>{{ formatDisplayMoney(activeFinancialRow?.walletBalance || 0) }} تومان</b></button>
        </div>
        <section v-if="financialPreviousDebts.length" class="financial-previous-debts financial-previous-debts-panel">
          <h4>بدهی‌های گذشته</h4>
          <article v-for="item in financialPreviousDebts" :key="item.appointment_id">
            <span>
              <b>{{ item.services.join('، ') || 'نوبت قبلی' }}</b>
              <small>{{ item.date }}</small>
              <small v-for="(detail, detailIndex) in item.details" :key="`${item.appointment_id}-detail-${detailIndex}`">
                {{ (detail.allocations || []).map(allocation => [allocation.service, allocation.parent_service].filter(Boolean).join(' / ')).filter(Boolean).join('، ') || item.services.join('، ') }}
                — {{ detail.reason || item.reason || 'بدون توضیح' }}
                — ثبت: {{ detail.created_by_name || 'سیستم' }}، {{ formatFinancialTransactionDate(detail.created_at) }}
              </small>
              <small v-if="item.settlement" class="previous-debt-settled">
                تسویه: {{ item.settlement.created_by_name || 'سیستم' }}، {{ formatFinancialTransactionDate(item.settlement.created_at) }}
                — {{ [item.settlement.payment_method, item.settlement.payment_account].filter(Boolean).join(' / ') }}
              </small>
            </span>
            <b>{{ formatDisplayMoney(item.amount) }} تومان</b>
            <button v-if="!item.is_settled" type="button" @click="confirmPreviousDebtSettlement(item)">پرداخت بدهی</button>
            <em v-else>تسویه‌شده</em>
          </article>
        </section>
        <section class="financial-invoice-card">
          <button type="button" class="financial-accordion-head" @click="financialServicesOpen = !financialServicesOpen"><span>خدمات انتخابی</span><b>{{ financialServicesOpen ? '⌃' : '⌄' }}</b></button>
          <div v-if="financialServicesOpen" class="financial-invoice-table-wrap">
            <table><thead><tr><th>خدمت</th><th>تعداد</th><th>مبلغ</th><th>تخفیف</th><th>خالص</th></tr></thead><tbody>
              <tr v-for="line in financialInvoiceLines" :key="line.key"><td>{{ line.isAddon ? '↳ ' : '' }}{{ line.service }}<small>{{ [line.section,line.subsection].filter(Boolean).join(' / ') }}</small></td><td>{{ line.quantity }}</td><td>{{ formatDisplayMoney(line.grossAmount) }}</td><td>{{ formatDisplayMoney(line.discountAmount) }}</td><td>{{ formatDisplayMoney(line.netAmount) }}</td></tr>
              <tr v-if="!financialInvoiceLines.length"><td colspan="5">خدمتی برای این نوبت ثبت نشده است.</td></tr>
            </tbody></table>
            <div class="financial-payable-total"><span>مبلغ قابل پرداخت</span><strong>{{ formatDisplayMoney(moneyToNumber(activeFinancialRow?.amount)) }} تومان</strong></div>
          </div>
        </section>
        <button
          v-if="walletSettlementAmount(activeFinancialRow) > 0"
          type="button"
          class="financial-wallet-settle"
          :disabled="financialSaving"
          @click="settleDebtWithWallet"
        >
          <span>تسویه بدهی با بیعانه</span>
          <strong>{{ formatDisplayMoney(walletSettlementAmount(activeFinancialRow)) }} تومان</strong>
          <small>با یک کلیک از اعتبار بیمار کسر می‌شود</small>
        </button>
        <section class="financial-accordion-section">
        <button type="button" class="financial-accordion-head" @click="financialDebtOpen = !financialDebtOpen"><span>بدهی</span><b>{{ financialDebtOpen ? '⌃' : '⌄' }}</b></button>
        <div v-if="financialDebtOpen" class="financial-accordion-body financial-debt-body">
        <p v-if="!isCompletedAppointmentDone(activeFinancialRow?.done)" class="financial-deposit-empty">این نوبت هنوز انجام نشده؛ پیش‌پرداخت و بیعانه بدون بدهی ثبت می‌شوند و مانده بعد از انجام نوبت تسویه می‌شود.</p>
        <section v-else class="financial-debt-lines">
          <header><div><strong>ثبت بدهی برای هر خدمت</strong></div><b>{{ formatDisplayMoney(financialDebtLinesTotal()) }} / {{ formatDisplayMoney(financialRemainingDebtPreview()) }} تومان</b></header>
          <p v-if="!financialDebtLines.length" class="financial-deposit-empty">برای این نوبت هنوز خدمتی انتخاب نشده است.</p>
          <div v-else class="financial-debt-line" v-for="line in financialDebtLines" :key="line.key">
            <div class="financial-deposit-identity"><small>{{ line.is_addon ? 'خدمت جانبی' : 'خدمت' }}</small><b>{{ line.service }}</b><span>{{ [line.section, line.subsection, line.parent_service].filter(Boolean).join(' / ') }}</span></div>
            <label class="financial-debt-line-amount"><span>بدهی این خدمت</span><BufferedInput v-model="line.amount" type="text" inputmode="numeric" placeholder="۰" :format="formatMoneyDraft" @commit="formatFinancialDebtLine(line)" /></label>
            <label class="financial-debt-line-reason"><span>توضیحات</span><BufferedInput :model-value="line.reason" multiline rows="2" maxlength="1000" placeholder="توضیحات بدهی این خدمت" @update:model-value="line.reason = String($event || '').trim()" /></label>
          </div>
          <small v-if="financialRemainingDebtPreview() > 0" class="financial-debt-preview">مانده محاسبه‌شده از مبلغ جلسه و پرداخت‌ها:<b>{{ formatDisplayMoney(financialRemainingDebtPreview()) }} تومان</b></small>
        </section>
        </div></section>
        <section class="financial-accordion-section">
        <button type="button" class="financial-accordion-head" @click="financialDepositOpen = !financialDepositOpen"><span>بیعانه</span><b>{{ financialDepositOpen ? '⌃' : '⌄' }}</b></button>
        <div v-if="financialDepositOpen" class="financial-accordion-body financial-deposit-body">
        <section class="financial-deposit-meta">
          <header><div><strong>ثبت بیعانه / اعتبار بیمار</strong><small>بدون خدمت هم قابل ثبت است و تا مصرف در نوبت بعدی فقط اعتبار می‌ماند</small></div><b>{{ formatDisplayMoney(financialDepositTotal()) }} تومان</b></header>
          <div class="financial-deposit-meta-grid">
            <label>مبلغ بیعانه (اعتبار)<BufferedInput v-model="financialDepositCredit" type="text" inputmode="numeric" placeholder="۰" :format="formatMoneyDraft" @commit="formatFinancialDepositCredit" /></label>
            <label>تاریخ بیعانه
              <date-picker
                v-model="financialDepositDate"
                format="YYYY-MM-DD"
                display-format="jYYYY/jMM/jDD"
                input-class="financial-date-input"
                placeholder="انتخاب تاریخ"
                auto-submit
                color="#2563eb"
                append-to="body"
                @open="raiseTimelineTimePicker"
              />
            </label>
            <label>روش پرداخت
              <select v-model="financialDepositMethod">
                <option value="">انتخاب روش پرداخت</option>
                <option v-for="method in paymentOptions.methods" :key="`deposit-method-${method}`" :value="method">{{ method }}</option>
              </select>
            </label>
            <label v-if="isCashPaymentMethod(financialDepositMethod)">حساب مقصد<span class="financial-cash-account">{{ paymentOptions.cashAccount }}</span></label>
            <label v-else>حساب مقصد
              <select v-model="financialDepositAccount">
                <option value="">انتخاب حساب مقصد</option>
                <option v-for="account in paymentOptions.accounts" :key="`deposit-account-${account}`" :value="account">{{ account }}</option>
              </select>
            </label>
            <label class="financial-deposit-recorder">ثبت‌کننده<input type="text" :value="currentUserName || 'سیستم'" disabled /></label>
          </div>
        </section>
        <section class="financial-deposit-lines">
          <header><div><strong>اختصاص اختیاری به خدمت</strong><small>اگر خدمتی انتخاب نشده، همین مبلغ به‌عنوان اعتبار بیمار می‌ماند</small></div></header>
          <p v-if="!financialDepositLines.length" class="financial-deposit-empty">خدمتی روی این نوبت نیست؛ بیعانه فقط به‌عنوان اعتبار بیمار ثبت می‌شود.</p>
          <div v-else class="financial-deposit-line" v-for="line in financialDepositLines" :key="line.key">
            <div class="financial-deposit-identity">
              <small>{{ line.isAddon ? 'خدمت جانبی' : 'خدمت' }}</small>
              <b>{{ line.service }}</b>
              <span>{{ [line.section, line.subsection, line.parentService].filter(Boolean).join(' / ') }}</span>
            </div>
            <label class="financial-deposit-amount">
              <span>بیعانه این خدمت</span>
              <BufferedInput v-model="line.amount" type="text" inputmode="numeric" placeholder="۰" :format="formatMoneyDraft" @commit="formatFinancialDepositLine(line)" />
            </label>
          </div>
        </section>
        <section v-if="activeFinancialRow?.patientId" class="financial-deposit-history">
          <header><strong>بیعانه‌های ثبت‌شده همین جلسه</strong><small v-if="financialDepositHistoryLoading">در حال دریافت...</small></header>
          <p v-if="!financialDepositHistoryLoading && !financialCurrentDepositHistory().length">موردی ثبت نشده است.</p>
          <article v-for="item in financialCurrentDepositHistory()" :key="item.id">
            <div class="financial-deposit-audit">
              <b>{{ formatDisplayMoney(item.amount) }} تومان</b>
              <small><span>خدمات</span>{{ financialDepositServicesLabel(item) }}</small>
              <small><span>شخص</span>{{ financialDepositPersonLabel(item) }}</small>
              <small><span>تاریخ و ساعت ثبت</span>{{ financialDepositRegisteredAtLabel(item) }}</small>
              <small v-if="financialDepositOccurredLabel(item)"><span>تاریخ بیعانه</span>{{ financialDepositOccurredLabel(item) }}</small>
              <small v-if="financialDepositPaymentLabel(item)"><span>روش / حساب</span>{{ financialDepositPaymentLabel(item) }}</small>
            </div>
            <button type="button" :disabled="financialDepositDeletingId === item.id" @click="deleteFinancialDeposit(item)">{{ financialDepositDeletingId === item.id ? '...' : 'حذف' }}</button>
          </article>
        </section>
        </div></section>
        <section class="financial-accordion-section payment-open">
        <button type="button" class="financial-accordion-head"><span>پرداخت</span><b>باز</b></button>
        <div class="financial-accordion-body financial-payment-body">
        <section v-if="financialTransactions.length" class="financial-transaction-history">
          <header><strong>سوابق ثبت مالی این نوبت</strong><small>{{ financialTransactions.length.toLocaleString('fa-IR') }} رویداد</small></header>
          <article v-for="transaction in financialTransactions" :key="transaction.id">
            <span class="financial-transaction-type" :class="`type-${transaction.type}`">{{ transaction.voided_at ? 'پرداخت ابطال‌شده' : financialTransactionTypeLabel(transaction.type) }}</span>
            <div>
              <b>{{ formatDisplayMoney(transaction.amount) }} تومان</b>
              <small>{{ [transaction.payment_method, transaction.payment_account].filter(Boolean).join(' · ') || financialTransactionTypeLabel(transaction.type) }}</small>
              <small v-for="allocation in transaction.allocations || []" :key="`${transaction.id}-${allocation.id || allocation.service_key}`" class="financial-payment-allocation">
                {{ [allocation.service, allocation.parent_service].filter(Boolean).join(' / ') || 'خدمت' }}:
                {{ formatDisplayMoney(allocation.allocated_amount) }} تومان
              </small>
              <small v-if="transaction.type === 'payment_void'">حذف‌کننده: {{ transaction.metadata?.deleted_by_name || transaction.created_by_name || 'سیستم' }}</small>
              <small v-if="transaction.voided_at">ابطال: {{ transaction.voided_by_name || 'سیستم' }} — {{ formatFinancialTransactionDate(transaction.voided_at) }}</small>
            </div>
            <div class="financial-transaction-audit">
              <span>{{ transaction.registered_by_name || transaction.created_by_name || 'سیستم' }}</span>
              <time v-if="transaction.type === 'deposit'">
                ثبت: {{ formatFinancialTransactionDate(transaction.registered_at || transaction.created_at) }}
                <template v-if="transaction.occurred_at"> · بیعانه: {{ formatFinancialTransactionDate(transaction.occurred_at) }}</template>
              </time>
              <time v-else>{{ formatFinancialTransactionDate(transaction.occurred_at || transaction.created_at) }}</time>
            </div>
            <button
              v-if="transaction.type === 'payment' && !transaction.voided_at"
              type="button"
              class="financial-transaction-delete"
              :disabled="financialPaymentDeletingId === transaction.id"
              @click="deleteFinancialPayment(transaction)"
            >{{ financialPaymentDeletingId === transaction.id ? '...' : 'حذف پرداخت' }}</button>
          </article>
        </section>
        <div class="financial-method-choices">
          <button v-for="method in paymentOptions.methods" :key="method" type="button" :class="{ active: financialPaymentMethodActive(method) }" @click="toggleConfiguredPaymentMethod(method)"><span>{{ financialPaymentMethodActive(method) ? '✓' : '+' }}</span>{{ method }}</button>
        </div>
        <div class="financial-payment-grid">
          <div v-for="line in financialPaymentLines" :key="line.method" class="financial-configured-payment">
            <label>مبلغ {{ line.method }}<BufferedInput v-model="line.amount" type="text" inputmode="numeric" placeholder="۰" :format="formatMoneyDraft" @commit="formatConfiguredPaymentLine(line)" /></label>
            <label v-if="isCashPaymentMethod(line.method)">حساب واریز<span class="financial-cash-account" :title="'پرداخت نقدی حساب نمی‌خواهد'">{{ paymentOptions.cashAccount }}</span></label>
            <label v-else>حساب واریز<select v-model="line.account">
              <option value="">انتخاب حساب واریز</option>
              <option v-for="account in paymentOptions.accounts" :key="`${line.method}-${account}`" :value="account">{{ account }}</option>
            </select></label>
            <label v-if="isCheckPaymentMethod(line.method)">شماره چک<BufferedInput :model-value="line.reference_number" type="text" placeholder="مثلا ۱۲۳۴۵۶" @update:model-value="line.reference_number = String($event || '').trim()" /></label>
            <label v-if="isCheckPaymentMethod(line.method)">تاریخ سررسید
            <date-picker
              v-model="line.due_date"
              format="YYYY-MM-DD"
              display-format="jYYYY/jMM/jDD"
              input-class="financial-date-input"
              placeholder="انتخاب تاریخ"
              auto-submit
              color="#2563eb"
              append-to="body"
              @open="raiseTimelineTimePicker"
            />
          </label>
          </div>
        </div>
        </div>
        </section>
        <div v-if="!activeFinancialRow?.patientId" class="financial-patient-warning">برای ثبت بیعانه، ابتدا بیمار را از پرونده‌های موجود انتخاب کنید.</div>
        <footer>
          <button data-keep-enabled type="button" class="financial-cancel" @click="closeFinancialPanel">انصراف</button>
          <button type="button" class="financial-save" :disabled="financialSaving || financialContextLoading" @click="saveFinancialPanel">{{ financialContextLoading ? 'در حال دریافت اطلاعات مالی...' : (financialSaving ? 'در حال ثبت...' : 'ثبت') }}</button>
        </footer>
      </section>
    </div>
    </Teleport>

    <div v-if="patientProfileModalOpen" class="time-profile-overlay" @click.self="closePatientProfileModal">
      <section class="time-profile-modal" role="dialog" aria-modal="true" aria-labelledby="time-profile-title">
        <header>
          <div class="time-profile-head">
            <PatientAvatar
              :src="patientProfilePhotoUrl(activePatientProfile)"
              :patient="activePatientProfile"
              :level="normalizeCustomerLevel(activePatientProfile?.customer_level)"
              :size="58"
            />
            <div>
              <small>پرونده مراجعه‌کننده</small>
              <h3 id="time-profile-title">{{ patientProfileName(activePatientProfile) }}</h3>
              <p>پرونده {{ activePatientProfile?.file_number || '-' }} · {{ displayPatientPhone(activePatientProfile?.phone) || '-' }}</p>
            </div>
          </div>
          <button data-keep-enabled type="button" title="بستن" aria-label="بستن" @click="closePatientProfileModal">×</button>
        </header>

        <div v-if="patientProfileLoading" class="time-profile-loading">
          <span class="btn-spinner dark"></span>
          <b>در حال دریافت پرونده...</b>
        </div>

        <div v-if="patientProfileError" class="time-profile-error">{{ patientProfileError }}</div>

        <div v-if="!patientProfileLoading && activePatientProfile" class="time-profile-body">
          <div class="time-profile-stats">
            <article><span>جنسیت</span><strong>{{ activePatientProfile.gender || '-' }}</strong></article>
            <article><span>اعتبار</span><strong>{{ formatDisplayMoney(activePatientProfile.wallet_balance || 0) }}</strong></article>
            <article :class="{ danger: Number(activePatientProfile.outstanding_debt || 0) > 0 }"><span>بدهکاری</span><strong>{{ formatDisplayMoney(activePatientProfile.outstanding_debt || 0) }}</strong></article>
            <article><span>تعداد سوابق</span><strong>{{ patientProfileTotalAppointments.toLocaleString('fa-IR') }}</strong></article>
          </div>

          <section class="time-profile-details">
            <div class="time-profile-section-head"><h4>اطلاعات پرونده</h4><span>مشخصات ثبت‌شده مراجعه‌کننده</span></div>
            <div class="time-profile-details-grid">
              <article v-for="item in patientProfileDetails" :key="item.label">
                <span>{{ item.label }}</span>
                <strong>{{ item.value }}</strong>
              </article>
            </div>
          </section>

          <div class="time-profile-notes">
            <article>
              <span>تیپ شخصیتی</span>
              <p>{{ activePatientProfile.patient_history || '-' }}</p>
            </article>
            <article>
              <span>سوابق پزشکی</span>
              <p>{{ activePatientProfile.medical_history || '-' }}</p>
            </article>
          </div>

          <section v-if="patientProfileMediaLoading || patientProfilePhotos.length" class="time-profile-media">
            <div class="time-profile-section-head"><h4>عکس‌های پرونده</h4><span>{{ patientProfileMediaLoading ? 'در حال دریافت...' : `${patientProfilePhotos.length.toLocaleString('fa-IR')} عکس` }}</span></div>
            <div v-if="patientProfilePhotos.length" class="time-profile-photo-list">
              <a v-for="photo in patientProfilePhotos" :key="photo.id" :href="photo.url" target="_blank" rel="noopener" :title="photo.original_name || 'عکس پرونده'">
                <LoadingImage :src="photo.url" :alt="photo.original_name || 'عکس پرونده'" fit="cover" lazy />
              </a>
            </div>
          </section>

          <section class="time-profile-history">
            <div>
              <h4>سوابق نوبت</h4>
              <span>{{ patientProfileAppointments.length.toLocaleString('fa-IR') }} از {{ patientProfileTotalAppointments.toLocaleString('fa-IR') }} مورد</span>
            </div>
            <div v-if="patientProfileHistoryLoading && !patientProfileAppointments.length" class="time-profile-empty">در حال دریافت سوابق...</div>
            <div v-else-if="!patientProfileAppointments.length" class="time-profile-empty">سابقه‌ای برای این پرونده ثبت نشده است.</div>
            <table v-else>
              <thead>
                <tr>
                  <th>تاریخ</th>
                  <th>ساعت</th>
                  <th>خدمات</th>
                  <th>پزشک / مشاور</th>
                  <th>پرداخت</th>
                  <th>وضعیت</th>
                  <th>انجام کار</th>
                  <th>مبلغ</th>
                  <th>بدهی</th>
                  <th>توضیحات</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in patientProfileAppointments" :key="item.id">
                  <td>{{ item.month || '-' }} / {{ item.day_num || '-' }}</td>
                  <td>{{ item.time || '-' }}</td>
                  <td>{{ profileServiceText(item) }}</td>
                  <td>{{ profileAppointmentTeam(item) }}</td>
                  <td>{{ item.payment_method || '-' }}</td>
                  <td>{{ item.status || '-' }}</td>
                  <td>{{ item.done || '-' }}</td>
                  <td>{{ formatDisplayMoney(item.amount || 0) }}</td>
                  <td>{{ formatDisplayMoney(item.debt || 0) }}</td>
                  <td>{{ item.description || '-' }}</td>
                </tr>
              </tbody>
            </table>
            <button
              v-if="patientProfileHasMore"
              type="button"
              class="time-profile-more"
              :disabled="patientProfileHistoryLoading"
              @click="loadPatientProfileAppointments(patientProfileHistoryPage + 1)"
            >
              {{ patientProfileHistoryLoading ? 'در حال دریافت...' : 'نمایش بیشتر' }}
            </button>
          </section>
        </div>
      </section>
    </div>

    <div class="fixed-bottom-bar">

      <label class="schedule-year-picker" title="انتخاب سال نوبت‌دهی">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v3M17 3v3M4 9h16M5 5h14v15H5z"/></svg>
        <select :value="selectedScheduleYear" @change="changeScheduleYear($event.target.value)">
          <option v-for="year in availableScheduleYears" :key="year" :value="year">
            {{ formatScheduleYear(year) }}
          </option>
        </select>
      </label>

      <button
        class="month-action-btn"
        @click.stop="removeMonth"
      >
        -
      </button>

      <div class="months-scroll-area">

        <button
          v-for="item in visibleScheduleMonths"
          :key="item.month"
          type="button"
          class="month-pill"
          :class="{ active: currentMonth === item.index }"
          @click.stop="currentMonth = item.index"
        >
          {{ scheduleMonthLabel(item.month) }}
        </button>

      </div>

      <button
        class="month-action-btn"
        :disabled="String(selectedScheduleYear) !== String(getCurrentJalaliMonth()).slice(0, 4)"
        :title="String(selectedScheduleYear) !== String(getCurrentJalaliMonth()).slice(0, 4) ? 'افزودن ماه فقط برای سال جاری فعال است' : 'افزودن ماه'"
        @click.stop="addMonth"
      >
        +
      </button>

    </div>

    <Teleport to="body">
      <Transition name="avatar-preview">
        <div
          v-if="avatarPreview"
          :class="['appointment-avatar-preview', `level-${avatarPreview.level}`]"
          :style="{ left: avatarPreview.left + 'px', top: avatarPreview.top + 'px' }"
        >
          <img :src="avatarPreview.url" alt="پیش‌نمایش عکس بیمار">
        </div>
      </Transition>
    </Teleport>

  </div>
</template>

<script>
import axios from "axios";
import DatePicker from "vue3-persian-datetime-picker";
import JalaliDateInput from "./JalaliDateInput.vue";
import Swal from "sweetalert2";
import moment from "moment-jalaali";
import Multiselect from "vue-multiselect";
import "vue-multiselect/dist/vue-multiselect.css";
import PatientAvatar from './PatientAvatar.vue';
import BufferedInput from './BufferedInput.vue';
import LoadingImage from './LoadingImage.vue';
import { subscribeAppointmentChanges, subscribeAppointmentNoteChanges } from '../services/presence';
import { isBookingDayCapacityFull as bookingDayCapacityFull } from '../utils/bookingDayCapacity';
import { appointmentPhotosRequired as appointmentNeedsPhotos } from '../utils/appointmentPhotosRequired';
import { serviceShowsQuantity as inventoryShowsQuantity } from '../utils/serviceShowsQuantity';
import { firstRootSubsectionLabel, uniqueServiceSummaryLabels } from '../utils/sectionLeafLabel';
import {
  appointmentStatusChartColor as sharedAppointmentStatusChartColor,
  appointmentStatusCssClass,
  isWaitingSlotStatus,
  normalizeAppointmentStatusName,
  WAITING_SLOT_STATUS,
} from '../utils/appointmentStatusColors';

import { lockControls } from '../utils/lockControls';
import { mergeConflictedRow } from '../utils/appointmentConflictMerge';
import { access, columnAccess, APPOINTMENT_COLUMNS } from '../utils/access';
import { appointmentIncome } from '../utils/appointmentIncome';
import { resolveActiveTableFilterDefaults, applyFilterDefaultsToNewTableRow, revertAutoAppliedTableRowDefaults, rowMatchesRootSectionFilter } from '../utils/tabularFilterBooking';

const directAppointmentSaves = new WeakMap();

const tableFileNumberLookupTimers = new WeakMap();
const patientFileLookupRequests = new WeakMap();

// ردیف‌های باز بیشتر از این تعداد → فقط روزهای نزدیک صفحه رندر می‌شوند.
const DAY_ROWS_WINDOWING_THRESHOLD = 120;
const DAY_ROW_ESTIMATED_HEIGHT = 38;

export default {
  props: {
    permissions: { type: Array, default: () => [] },
    roles: { type: Array, default: () => [] },
    currentUserName: { type: String, default: '' },
    openViewRequest: { type: Object, default: null },
    linkedPatientFile: { type: Object, default: null }
  },

  directives: { lockControls },

  components: {
    BufferedInput,
    DatePicker,
    JalaliDateInput,
    Multiselect,
    PatientAvatar,
    LoadingImage
  },

  data() {
    return {
      expandedAddonServices: new WeakSet(),
      dayRowsRenderedKeys: {},
      pinnedFilterRowIds: {},
      failedSaveRowIds: {},
      appointmentView: "table",
      bookingFiltersOpen: false,
      appointmentReady: false,
      handledOpenViewRequestAt: null,
      handledLinkedPatientFileAt: null,
      searchQuery: "",
      assistantTyping: false,
      // مقدار اعمال‌شدهٔ جستجو؛ با تأخیر کوتاه به‌روز می‌شود تا هر حرف کل ماه را دوباره رندر نکند.
      appliedSearchQuery: "",
      // وضعیت باز/بستهٔ روزها پیش از شروع جستجو؛ با بستن جستجو همان برمی‌گردد (نه بازشدن همهٔ روزها).
      searchCollapseSnapshot: null,
      // وقتی نوبت از صفحهٔ دیگری (مثل پیگیری خدمات) باز می‌شود، جستجو فقط همان نوبت را نشان می‌دهد.
      searchAppointmentId: null,
      searchDebounceTimer: null,
      searchResults: [],
      searchResultIndex: -1,
      // پیش‌فرض فقط ماه جاری؛ با تیک «جست‌وجو در کل سال» همهٔ ماه‌های سال جلالی انتخابی.
      searchEntireYear: false,
      searchYear: "",
      yearSearchLoading: false,
      yearSearchRequestId: 0,
      holidays: {},
      monthEventsCache: {},
      monthAppointmentsCache: {},
      monthDaysCache: {},
      searchMonthDaysCache: {},

      months: ["1405-01"],
      selectedScheduleYear: "",
      avatarPreview: null,
      patientProfileModalOpen: false,
      patientProfileLoading: false,
      patientProfileError: "",
      activePatientProfile: null,
      patientProfileAppointments: [],
      patientProfileHistoryLoading: false,
      patientProfileHistoryPage: 1,
      patientProfileHistoryPerPage: 15,
      patientProfileTotalAppointments: 0,
      patientProfileHasMore: false,
      patientProfileHistoryParams: "",
      patientProfileMedia: [],
      patientProfileMediaLoading: false,
      currentMonth: 0,

      days: [],
      hiddenScheduleDayNumbers: [],

      _idCounter: 0,
      _rowCounter: 0,

      allCollapsed: false,
      activeServicePopup: null,
      // شناسهٔ نوبتِ پنجرهٔ خدمات؛ وقتی جدول دوباره ساخته می‌شود (رفرش، رویداد همزمان، تعارض نسخه)
      // ردیف‌ها شناسهٔ داخلی تازه می‌گیرند و پنجره باید با همین شناسه دوباره ردیف را پیدا کند.
      activeServicePopupAppointmentId: null,
      activeRowActionMenu: null,
      automaticSmsModalRow: null,
      automaticSmsSavingIds: [],
      highlightedRowId: null,
      highlightedRowTimer: null,
      timelineModalOpen: false,
      timelineWizardStep: 1,
      activeTimelineDay: null,
      activeTimelineRow: null,
      activeTimelineDraft: null,
      timelineTransferMode: false,
      timelineTransferDate: "",
      timelineTransferError: "",
      timelineTransferAppointments: [],
      timelineTransferLoading: false,
      timelineTransferLoadError: "",
      timelineTransferRequest: 0,
      activeTimelineFollowup: null,
      pendingTimelineFollowup: null,
      timelineValidationErrors: {},
      timelinePatientSearchResults: [],
      timelinePatientSearchLoading: false,
      timelinePatientSearchOpen: false,
      timelinePatientSearchTimer: null,
      timelinePhoneSearchResults: [],
      timelinePhoneSearchLoading: false,
      timelinePhoneSearchOpen: false,
      timelinePhoneSearchTimer: null,
      timelinePhoneSearchRequest: 0,
      tablePatientSearchRowId: null,
      tablePatientSearchResults: [],
      tablePatientSearchLoading: false,
      tablePatientSearchTimer: null,
      tablePhoneSearchRowId: null,
      tablePhoneSearchResults: [],
      tablePhoneSearchLoading: false,
      tablePhoneSearchTimer: null,
      tablePhoneSearchRequest: 0,
      referrerSearch: { rowId: null, query: '', results: [], loading: false, requestId: 0, timer: null },
      discountSourceOptions: [
        { value: 'clinic', label: 'تخفیف کلینیک', hint: 'هزینهٔ تخفیف با کلینیک است؛ سهم پزشک از مبلغ قبل از تخفیف' },
        { value: 'doctor', label: 'تخفیف پزشک', hint: 'کل تخفیف از سهم پزشک کم می‌شود' },
        { value: 'shared', label: 'تخفیف مشترک', hint: 'تخفیف به نسبت سهم بین پزشک و کلینیک تقسیم می‌شود' },
      ],
      tablePatientSearchRequest: 0,
      timelineFileNumberLookupTimer: null,
      timelineFileNumberLookupRequest: 0,
      suspendScheduleAutosave: false,
      _autosaveSuspendCount: 0,
      activeTimelineCreatedInModal: false,
      activeTimelineInsertAfterRowId: null,
      timelineMergePendingId: null,

      doctorOptions: [],
      doctors: [],
      staff: [],
      consultantOptions: [],
      sourceOptions: [],
      serviceOptions: [],
      serviceSections: [],
      paymentOptions: {
        methods: [],
        accounts: [],
        cashMethods: null,
        cashAccount: ''
      },
      appointmentColumns: {
        payment_method: false,
        payment_account: false,
        payment_link: false,
        best_staff: false,
        photo_status: true
      },
      clinicSchedule: {
        is_configured: false,
        active_days: ["saturday", "monday", "wednesday"],
        interval_minutes: 15,
        day_times: {
          saturday: { start: "09:00", end: "17:00" },
          sunday: { start: "09:00", end: "17:00" },
          monday: { start: "09:00", end: "17:00" },
          tuesday: { start: "09:00", end: "17:00" },
          wednesday: { start: "09:00", end: "17:00" },
          thursday: { start: "09:00", end: "17:00" },
          friday: { start: "09:00", end: "17:00" }
        }
      },
      selectedServiceSections: [],
      showServiceSectionFilter: false,
      categoryFilterLoading: false,
      doctorNoteModalOpen: false,
      activeDoctorNoteRow: null,
      doctorNoteDraft: "",
      doctorNoteMessages: [],
      doctorNoteLoading: false,
      doctorNoteSending: false,
      doctorNoteDeletingId: null,
      doctorNoteRecording: false,
      doctorNoteRecordingSeconds: 0,
      doctorNoteRecorder: null,
      doctorNoteRecordingTimer: null,
      doctorNoteAudioChunks: [],
      doctorNoteAudioStream: null,
      doctorNoteUnreadSnapshot: new Set(),
      doctorNoteUnreadInitialized: false,
      doctorNoteBellLastPlayedAt: 0,
      trackingModalOpen: false,
      activeTrackingRow: null,
      trackingTimeEditorOpen: false,
      trackingTimeSaving: false,
      trackingTimeDraft: {
        field: "",
        label: "",
        value: ""
      },
      paymentLinkModalOpen: false,
      activePaymentLinkRow: null,
      paymentLinkSending: false,
      completionSmsModalOpen: false,
      activeCompletionSmsRow: null,
      selectedCompletionSms: [],
      completionSmsSending: false,
      completionSmsErrors: {},
      enabledCompletionSmsTypes: [],
      smsQueueModalOpen: false,
      smsQueueSending: false,
      smsQueueConfirmed: false,
      smsQueueCompleted: 0,
      smsQueue: [],
      balanceAuditModalOpen: false,
      balanceAuditLoading: false,
      balanceAuditRows: [],
      monthlyFinancialSummaryOpen: false,
      financialPanelOpen: false,
      activeFinancialRow: null,
      financialServicesOpen: true,
      financialDebtOpen: false,
      financialDepositOpen: false,
      financialPreviousDebts: [],
      financialInvoiceLines: [],
      financialTransactions: [],
      appointmentHistoryOpen: false,
      appointmentHistoryLoading: false,
      appointmentHistoryRow: null,
      appointmentHistoryRows: [],
      appointmentHistoryFilter: 'all',
      appointmentHistoryFilters: [
        { value: 'all', label: 'همه' },
        { value: 'status', label: 'وضعیت‌ها' },
        { value: 'service', label: 'خدمات' },
        { value: 'financial', label: 'مالی' },
        { value: 'photo', label: 'عکس‌ها' },
        { value: 'edit', label: 'ویرایش‌ها' },
      ],
      financialPaymentDeletingId: null,
      financialDebtDraft: "",
      financialDebtDescriptionDraft: "",
      financialDebtLines: [],
      financialOriginalRecordedPayment: 0,
      financialOpeningDebt: 0,
      financialDepositLines: [],
      financialDepositCredit: "",
      financialDepositMethod: "",
      financialDepositAccount: "",
      financialDepositDate: "",
      financialDepositHistory: [],
      financialDepositHistoryLoading: false,
      financialDepositDeletingId: null,
      financialWalletApplied: 0,
      financialPaymentTypes: { card: true, cash: false, check: false },
      financialPaymentLines: [],
      financialCashDraft: "",
      financialCardDraft: "",
      financialCashAccountDraft: "",
      financialCardAccountDraft: "",
      financialCheckAccountDraft: "",
      financialCheckOpen: false,
      financialCheckAmountDraft: "",
      financialCheckNumberDraft: "",
      financialCheckDueDateDraft: "",
      financialSaving: false,
      financialContextLoading: false,
      dailyReportModalOpen: false,
      activeDailyReport: null,
      completionSmsOptions: [
        { key: 'treatment_care', icon: '🩺', title: 'توصیه‌های بعد از درمان', description: 'ارسال لینک راهنمای مراقبت و توصیه‌های درمان' },
        { key: 'payment_link', icon: '🔗', title: 'لینک پرداخت', description: 'ارسال لینک و مبلغ پرداخت برای مراجعه‌کننده' },
        { key: 'welcome', icon: '⭐', title: 'نظرسنجی', description: 'ارسال لینک اختصاصی نظرسنجی برای این نوبت' }
      ],
      inventoryItems: [],
      walletSettings: { enabled: false, default_type: 'percent', default_value: 0, expiry_days: 30, service_overrides: [] },
      // نتیجهٔ جست‌وجوی معرف بر اساس شمارهٔ نرمال‌شده: { state, id, name, balance }
      referrerLookups: {},
      referrerLookupTimer: null,
      bookingRootSectionFilter: "",
      bookingServiceFilter: "",
      bookingResourceFilter: "",
      draftBookingRootSectionFilter: "",
      draftBookingServiceFilter: "",
      draftBookingSecondSubsectionFilter: "",
      draftBookingThirdSubsectionFilter: "",
      draftBookingResourceFilter: "",
      timelineScheduleLoading: false,
      timelineScheduleLoadRequest: 0,
      timelineScheduleLoadingTimer: null,
      timelineSlotFilter: "all",
      addonDefinitions: [],
      activeServiceTagPicker: null,
      editingPatientNameRowId: null,

      inventoryStock: {},

      selectedStatuses: [],
      selectedDoctors: [],
      selectedConsultants: [],
      selectedSources: [],
      selectedDone: [],
      selectedGenders: [],
      selectedCustomerLevels: [],
      customerLevelFilterOptions: [
        { value: 'silver', label: 'نقره‌ای' },
        { value: 'blue', label: 'آبی' },
        { value: 'gold', label: 'طلایی' },
        { value: 'problematic', label: 'دردسرساز' },
      ],
      selectedAppointmentSms: [],
      selectedInfoSms: [],
      selectedBeforePhotoStates: [],
      selectedAfterPhotoStates: [],
      photoStateOptions: [
        { value: 'red', label: 'قرمز' },
        { value: 'green', label: 'سبز' }
      ],
      smsFilterOptions: [{ value: '', label: 'بدون وضعیت' }, { value: 'انتظار', label: 'انتظار' }, { value: 'ارسال شد', label: 'ارسال شد' }],
      selectedServiceDoctors: [],
      selectedServiceConsultants: [],
      selectedServiceSubsections: [],
      draftServiceSections: [],
      draftServiceDoctors: [],
      draftServiceConsultants: [],
      draftServiceSubsections: [],
      serviceFilterModalOpen: false,
      amountFilterModalOpen: false,
      amountFilterMin: '',
      amountFilterMax: '',
      amountFilterCardOnly: false,
      amountFilterDebtorsOnly: false,
      amountFilterDraftMin: '',
      amountFilterDraftMax: '',
      amountFilterDraftCardOnly: false,
      amountFilterDraftDebtorsOnly: false,
      emptyTimeFilterModalOpen: false,
      emptyTimeFilterFrom: '',
      emptyTimeFilterTo: '',
      emptyTimeFilterDraftFrom: '',
      emptyTimeFilterDraftTo: '',

      showStatusFilter: false,
      showDoctorFilter: false,
      showConsultantFilter: false,
      showSourceFilter: false,
      showDoneFilter: false,
      showGenderFilter: false,
      showCustomerLevelFilter: false,
      showAppointmentSmsFilter: false,
      showInfoSmsFilter: false,
      showBeforePhotoFilter: false,
      showAfterPhotoFilter: false,
      photoStatusSavingKey: '',

      saveTimeout: null,
      saveRetryTimeout: null,
      saveInProgress: false,
      saveQueued: false,
      _pendingSaveTarget: null,
      _queuedSaveTargets: {},
      _monthSwitchRequestId: 0,
      saveRetryCount: 0,
      saveWaiters: [],
      timelineSaving: false,
      _saveErrorDialogShown: false,
      _saveErrorDialogKey: '',
      // Cross-device deletes: remember IDs so a stale autosave/draft cannot recreate them.
      recentlyDeletedAppointmentIds: {},
      draftRevision: 0,
      lastPersistedScheduleFingerprint: '',
      isFetching: true,
      generatingNewMonth: false,

      columnWidths: {
        lastname: 188,
        gender: 58,
        phone: 112,
        fileNumber: 78,
        time: 92,
        status: 105,
        doctor: 120,
        consultant: 120,
        source: 105,
        description: 230,
        done: 92,
        amount: 165,
        debt: 120,
        paymentMethod: 110,
        paymentAccount: 120,
        paymentLink: 96,
        service: 145,
        serviceType: 120,

        newCustomer: 100,
        appointmentSms: 88,
        infoSms: 88
      },

      resizingColumn: null,
      startX: 0,
      startWidth: 0
    };
  },

  computed: {
    // با تعداد کم ردیف همه روزهای باز کامل رندر می‌شوند؛ فقط وقتی ردیف‌های
    // باز ماه زیاد است رندر به روزهای نزدیک صفحه محدود می‌شود.
    dayRowsWindowingActive() {
      if (this.appointmentView !== 'table') return false;
      let openRows = 0;
      for (const day of this.days || []) {
        if (!day.collapsed) openRows += day.rows?.length || 0;
      }
      return openRows > DAY_ROWS_WINDOWING_THRESHOLD;
    },

    // هر تغییری در فیلترها ارتفاع اندازه‌گیری‌شدهٔ روزهای دور از صفحه را باطل می‌کند.
    dayRowsFilterSignature() {
      return JSON.stringify([
        this.appliedSearchQuery, this.searchAppointmentId, this.searchEntireYear, this.searchYear,
        this.selectedStatuses, this.selectedSources, this.selectedDone,
        this.selectedGenders, this.selectedCustomerLevels, this.selectedAppointmentSms, this.selectedInfoSms,
        this.selectedBeforePhotoStates, this.selectedAfterPhotoStates, this.selectedServiceSections,
        this.selectedServiceDoctors, this.selectedServiceConsultants, this.selectedServiceSubsections,
        this.amountFilterMin, this.amountFilterMax, this.amountFilterCardOnly, this.amountFilterDebtorsOnly,
        this.bookingRootSectionFilter, this.bookingServiceFilter, this.bookingResourceFilter,
        this.timelineSlotFilter, this.emptyTimeFilterActive, this.emptyTimeFilterFrom, this.emptyTimeFilterTo
      ]);
    },

    canSeeDoctorNoteAlert() {
      return !this.roles.some(role => /پزشک|doctor/i.test(String(role)));
    },

    // روزِ ردیفِ پنجرهٔ خدمات؛ تا قفل روزهای گذشته (بدون مجوز ویرایش گذشته) در پنجره هم اعمال شود.
    activeServicePopupDay() {
      const row = this.activeServicePopupRow;
      if (!row) return null;
      return (this.days || []).find(day => (day.rows || []).includes(row)) || null;
    },

    activeServicePopupRow() {
      const id = this.activeServicePopup;
      if (id == null) return null;
      for (const day of this.days || []) {
        const row = (day.rows || []).find(item => item?._rowId === id);
        if (row) return row;
      }
      const appointmentId = Number(this.activeServicePopupAppointmentId || 0);
      if (!appointmentId) return null;
      for (const day of this.days || []) {
        const row = (day.rows || []).find(item => Number(item?.appointmentId) === appointmentId);
        if (row) return row;
      }
      return null;
    },
    availableScheduleYears() {
      return [...new Set((this.months || []).map(month => String(month).slice(0, 4)).filter(year => /^1[34]\d{2}$/.test(year)))]
        .sort((a, b) => Number(b) - Number(a));
    },
    availableSearchYears() {
      const years = new Set(this.availableScheduleYears);
      const current = String(this.getCurrentJalaliMonth?.() || moment().format('jYYYY-jMM')).slice(0, 4);
      if (/^1[34]\d{2}$/.test(current)) years.add(current);
      if (/^1[34]\d{2}$/.test(String(this.searchYear || ''))) years.add(String(this.searchYear));
      if (/^1[34]\d{2}$/.test(String(this.selectedScheduleYear || ''))) years.add(String(this.selectedScheduleYear));
      return [...years].sort((a, b) => Number(b) - Number(a));
    },
    appointmentSearchPlaceholder() {
      return this.searchEntireYear ? 'جست‌وجو در سال' : 'جست‌وجو در ماه';
    },
    activeSearchResultDateLabel() {
      const result = this.searchResults[this.searchResultIndex];
      if (!result?.day) return '';
      const monthKey = result.monthKey || this.months[this.currentMonth] || '';
      const dayNum = Number(result.day?.dayNum || 0);
      if (!monthKey || !dayNum) return result.day?.dateLabel || '';
      const date = moment(`${monthKey}-${String(dayNum).padStart(2, '0')}`, 'jYYYY-jMM-jDD', true);
      return date.isValid() ? date.format('jD jMMMM jYYYY') : (result.day.dateLabel || monthKey);
    },
    visibleScheduleMonths() {
      return (this.months || []).map((month, index) => ({ month, index }))
        .filter(item => String(item.month).startsWith(`${this.selectedScheduleYear}-`));
    },
    filteredAppointmentHistory() {
      if (this.appointmentHistoryFilter === 'all') return this.appointmentHistoryRows
      return this.appointmentHistoryRows.filter(log => {
        const text = `${log.event || ''} ${log.section || ''} ${JSON.stringify(log.new_values || {})}`
        return this.appointmentHistoryFilter === 'financial' ? /مالی|پرداخت|تسویه|بدهی|کیف پول/i.test(text) : this.appointmentHistoryFilter === 'status' ? /وضعیت|done|status|انجام|تایید/i.test(text) : this.appointmentHistoryFilter === 'service' ? /خدمت|service/i.test(text) : this.appointmentHistoryFilter === 'photo' ? /photo/i.test(text) : /ویرایش|updated/i.test(text)
      })
    },
    emptyTimeFilterActive() {
      return Boolean(this.emptyTimeFilterFrom || this.emptyTimeFilterTo);
    },
    amountFilterActive() {
      return this.moneyToNumber(this.amountFilterMin) > 0 || this.moneyToNumber(this.amountFilterMax) > 0 || this.amountFilterCardOnly || this.amountFilterDebtorsOnly;
    },
    tableFilterSignature() {
      return JSON.stringify([
        this.selectedStatuses, this.selectedSources, this.selectedDone,
        this.selectedGenders, this.selectedCustomerLevels, this.selectedAppointmentSms, this.selectedInfoSms,
        this.selectedBeforePhotoStates, this.selectedAfterPhotoStates,
        this.selectedServiceSections, this.selectedServiceDoctors,
        this.selectedServiceConsultants, this.selectedServiceSubsections,
        this.amountFilterMin, this.amountFilterMax,
        this.amountFilterCardOnly, this.amountFilterDebtorsOnly,
        this.emptyTimeFilterFrom, this.emptyTimeFilterTo,
        this.bookingRootSectionFilter, this.bookingServiceFilter,
        this.bookingResourceFilter, this.timelineSlotFilter,
      ]);
    },
    hasActiveTableFilters() {
      return Boolean(
        this.appliedSearchQuery.trim() || this.selectedStatuses.length || this.selectedSources.length ||
        this.selectedDone.length || this.selectedGenders.length || this.selectedCustomerLevels.length ||
        this.selectedAppointmentSms.length || this.selectedInfoSms.length ||
        this.selectedBeforePhotoStates.length || this.selectedAfterPhotoStates.length ||
        this.serviceFilterCount || this.amountFilterActive || this.emptyTimeFilterActive ||
        this.bookingTimelineFilterActive || this.timelineSlotFilter !== 'all'
      );
    },
    enabledBookingServices() {
      return (this.inventoryItems || []).filter(item => item?.active !== false && Boolean(item?.booking_setting?.booking_enabled || item?.bookingSetting?.booking_enabled));
    },
    enabledBookingSectionOptions() {
      const grouped = new Map();
      this.enabledBookingServices.forEach(service => {
        const sectionId = String(service.section_id || service.sectionId || '');
        if (!sectionId) return;
        if (!grouped.has(sectionId)) {
          grouped.set(sectionId, {
            id: sectionId,
            label: this.bookingSectionPathLabel(sectionId),
            services: []
          });
        }
        grouped.get(sectionId).services.push(service);
      });
      return [...grouped.values()].sort((a, b) => a.label.localeCompare(b.label, 'fa'));
    },
    enabledBookingRootSectionOptions() {
      return this.sortedServiceSections.map(section => ({ id: section.id, label: section.name }));
    },
    bookingSubsectionFilterOptions() {
      return this.bookingChildSectionOptions(this.draftBookingRootSectionFilter);
    },
    bookingSecondSubsectionFilterOptions() {
      return this.bookingChildSectionOptions(this.draftBookingServiceFilter);
    },
    bookingThirdSubsectionFilterOptions() {
      return this.bookingChildSectionOptions(this.draftBookingSecondSubsectionFilter);
    },
    bookingResourceOptions() {
      return this.bookingResourcesForFilters(this.bookingRootSectionFilter, this.bookingServiceFilter);
    },
    bookingResourceFilterOptions() {
      return this.bookingResourcesForFilters(this.draftBookingRootSectionFilter, this.draftBookingThirdSubsectionFilter || this.draftBookingSecondSubsectionFilter || this.draftBookingServiceFilter);
    },
    bookingTimelineFilterActive() {
      return Boolean(this.bookingRootSectionFilter || this.bookingServiceFilter || this.bookingResourceFilter);
    },

    serviceFilterCount() {
      return this.selectedServiceSections.length + this.selectedServiceDoctors.length + this.selectedServiceConsultants.length + this.selectedServiceSubsections.length;
    },

    serviceFilterDoctorOptions() {
      const configured = this.doctorOptions.map(item => typeof item === 'string' ? item : item?.name);
      const used = this.days.flatMap(day => day.rows || []).flatMap(row => (row.services || []).map(service => service.doctor));
      return [...new Set([...configured, ...used].map(value => String(value || '').trim()).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'fa'));
    },

    serviceFilterConsultantOptions() {
      const used = this.days.flatMap(day => day.rows || []).flatMap(row => (row.services || []).map(service => service.consultant));
      return [...new Set([...this.consultantOptions, ...used].map(value => String(value || '').trim()).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'fa'));
    },

    serviceFilterRootSectionOptions() {
      const usedIds = new Set(
        this.days.flatMap(day => day.rows || []).flatMap(row =>
          [
            ...this.normalizeServiceSectionIds(row.serviceTypes),
            ...(row.services || []).map(service => service.sectionId || service.section_id || this.sectionIdForService(service.name, row))
          ]
        ).map(String).filter(Boolean)
      );

      const usedRootIds = new Set([...usedIds].map(id => String(this.rootSectionIdFor(id) || id)));
      return this.sortedServiceSections
        .filter(section => usedRootIds.has(String(section.id)))
        .map(section => ({ id: section.id, name: section.name }));
    },

    serviceFilterSubsectionOptions() {
      const usedIds = new Set(
        this.days.flatMap(day => day.rows || []).flatMap(row =>
          (row.services || []).map(service => service.sectionId || service.section_id || this.sectionIdForService(service.name, row))
        ).map(String).filter(Boolean)
      );
      const selectedRoots = new Set(this.draftServiceSections.map(String));

      return (this.serviceSections || [])
        .filter(section => usedIds.has(String(section.id)) && Boolean(section.parent_id || section.parentId))
        .filter(section => !selectedRoots.size || selectedRoots.has(String(this.rootSectionIdFor(section.id) || section.id)))
        .map(section => ({ id: section.id, name: section.name }))
        .sort((a, b) => a.name.localeCompare(b.name, 'fa'));
    },

    can() {
      return access(this.permissions);
    },

    // سطح دسترسی هر ستون جدول: none / view / edit (config/roles.php → ستون‌های جدول نوبت‌دهی).
    appointmentColumnLevels() {
      return columnAccess(this.permissions, 'appointments.columns', APPOINTMENT_COLUMNS);
    },

    canUseTableView() {
      return this.can.has('appointments.table.view');
    },

    canUseTimelineView() {
      return this.can.has('appointments.timeline.view');
    },

    canViewDoctorNotes() {
      return this.can.has('appointments.notes.view');
    },

    canWriteDoctorNotes() {
      return this.can.has('appointments.notes.write');
    },

    canViewPatientPhone() {
      if (!this.can.has("patients.view_phone")) return false;
      return this.appointmentView === 'timeline'
        ? this.can.has('appointments.timeline.phone')
        : this.appointmentColumnLevels.phone !== 'none';
    },

    patientProfileDetails() {
      const patient = this.activePatientProfile || {};
      const details = [
        { label: "سطح مشتری", value: this.customerLevelLabel(patient.customer_level) },
        { label: "شماره تماس", value: this.displayPatientPhone(patient.phone) },
        { label: "شماره تماس دوم", value: this.displayPatientPhone(patient.second_phone) },
        { label: "تاریخ تولد", value: this.formatPatientProfileDate(patient.birth_date) },
        { label: "کد ملی", value: patient.national_id },
        { label: "نام پدر", value: patient.father_name },
        { label: "تاریخ ازدواج", value: this.formatPatientProfileDate(patient.marriage_date) },
        { label: "تحصیلات", value: patient.education },
        { label: "شهر", value: patient.city },
        { label: "محدوده سکونت", value: patient.area },
        { label: "وضعیت مالی", value: patient.financial_status },
        { label: "آدرس", value: patient.address },
      ];

      return details.filter(item => String(item.value || "").trim());
    },

    patientProfilePhotos() {
      return this.patientProfileMedia
        .filter(item => item?.media_type === "image" && item?.url);
    },

    bestStaffOfMonth() {
      const counts = {};
      this.days.forEach(day => {
        (day.rows || []).forEach(row => {
          if (this.isEmptyAppointmentRow(row)) return;
          const consultant = String(row.consultant || row.services?.find(service => service?.consultant)?.consultant || '').trim();
          if (consultant) counts[consultant] = (counts[consultant] || 0) + 1;
        });
      });
      const winner = Object.entries(counts).sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'fa'))[0];
      if (!winner) return null;
      const staff = this.staff.find(item => String(item.name).trim() === winner[0]);
      return {
        name: winner[0],
        count: winner[1],
        image: staff?.avatar_url || staff?.profile_thumbnail_url || staff?.profile_photo_url || ''
      };
    },

    showBestStaffCard() {
      if (!this.appointmentColumns.best_staff || !this.bestStaffOfMonth) return false;
      const viewedMonth = this.months[this.currentMonth] || '';
      const realMonth = this.getCurrentJalaliMonth();
      if (viewedMonth < realMonth) return true;
      if (viewedMonth > realMonth) return false;
      const [year, month] = viewedMonth.split('-').map(Number);
      const monthDays = month <= 6 ? 31 : month <= 11 ? 30 : (moment(`${year}/12/30`, 'jYYYY/jMM/jDD', true).isValid() ? 30 : 29);
      return Number(moment().jDate()) >= monthDays - 2;
    },

    // «مشاهده و ویرایش» / «فقط مشاهده» / «عدم مشاهده» نوبت‌های روزهای گذشته.
    pastAppointmentAccess() {
      if (!this.permissions.includes('appointments.past_view')) return 'none';
      return this.permissions.includes('appointments.past_update') ? 'edit' : 'view';
    },

    canEditFinalizedServices() {
      return this.permissions.includes('appointments.finalized_services_update');
    },

    visibleScheduleDays() {
      if (this.pastAppointmentAccess !== 'none') return this.days;
      return this.days.filter(day => !this.isPastScheduleDay(day));
    },

    timelineDraftReadonly() {
      if (this.activeTimelineRow && !this.canWriteAppointmentRow(this.activeTimelineRow, 'timeline')) return true;
      return Boolean(this.activeTimelineDay) && this.isDayReadonly(this.activeTimelineDay);
    },

    timelineDays() {
      return this.visibleScheduleDays
        .map(day => {
          day.timelineRows = this.getFilteredRows(day);
          return day;
        })
        .filter(day => day.timelineRows.length);
    },

    timelineModalTitle() {
      if (this.timelineTransferMode) return `انتقال نوبت ${this.activeTimelineDraft?.lastname || ""}`;
      if (!this.activeTimelineDraft) return "ثبت نوبت";
      return this.isEmptyAppointmentRow(this.activeTimelineDraft)
        ? "ثبت نوبت"
        : `ویرایش نوبت ${this.activeTimelineDraft.lastname || ""}`.trim();
    },

    timelineWizardSteps() {
      return [
        { id: 1, title: 'اطلاعات اولیه', hint: 'مراجعه‌کننده و نوبت' },
        { id: 2, title: 'بخش و زیربخش', hint: 'خدمات و سلسله‌مراتب' },
        { id: 3, title: 'توضیحات نوبت', hint: 'یادداشت آزاد' },
        { id: 4, title: 'پیامک و ثبت', hint: 'ارسال و تأیید نهایی' },
      ];
    },

    timelineValidationSummary() {
      const messages = Object.values(this.timelineValidationErrors || {}).filter(Boolean);
      return messages.length ? messages.join("، ") : "";
    },

    canViewBalanceAudits() {
      return this.permissions.includes("reports.financial");
    },

    // درآمد و سود روزانه و خلاصهٔ مالی ماه هر کدام مجوز مستقل دارند.
    canViewAppointmentIncome() {
      return this.can.has("appointments.daily_income");
    },

    canViewClinicProfit() {
      return this.can.has("appointments.daily_profit");
    },

    canViewMonthlyIncome() {
      return this.can.has("appointments.monthly_summary") && this.canViewAppointmentIncome;
    },

    canViewMonthlyProfit() {
      return this.can.has("appointments.monthly_summary") && this.canViewClinicProfit;
    },

    canViewMonthlyFinancialSummary() {
      return this.can.has("appointments.monthly_summary") && (this.canViewAppointmentIncome || this.canViewClinicProfit);
    },

    canViewDailyFinancialSummary() {
      return this.canViewAppointmentIncome || this.canViewClinicProfit;
    },

    currentScheduleMonthLabel() {
      const month = this.months[this.currentMonth];
      if (!month) return "ماه انتخاب‌شده";
      return `${this.scheduleMonthLabel(month)} ${this.formatScheduleYear(String(month).slice(0, 4))}`;
    },

    monthlyCashboxTotal() {
      if (!this.canViewAppointmentIncome) return 0;
      return this.days.reduce((sum, day) => sum + this.getDayTotalAmount(day), 0);
    },

    monthlyClinicProfit() {
      if (!this.canViewClinicProfit) return 0;
      return this.days.reduce((sum, day) => sum + this.getDayClinicProfit(day), 0);
    },

    sentCompletionSmsOptions() {
      const statuses = this.activeCompletionSmsRow?.completionSmsStatuses || {};
      return this.completionSmsOptions
        .filter(option => statuses[option.key])
        .map(option => ({ ...option, sentAt: statuses[option.key] }));
    },

    availableCompletionSmsOptions() {
      return this.completionSmsOptions.filter(option => this.enabledCompletionSmsTypes.includes(option.key));
    },

    pendingSmsQueue() {
      const queue = [];
      const queued = new Set();
      this.days.forEach(day => (day.rows || []).forEach(row => {
        const appointmentKey = row.appointmentId || [day.dayNum, row.phone, row.time].join('|');
        const addToQueue = (type, label) => {
          const key = `${appointmentKey}|${type}`;
          if (queued.has(key)) return;
          queued.add(key);
          queue.push({ id: key, type, label, day, row });
        };
        if (row.appointmentSms === 'انتظار' && !isWaitingSlotStatus(row.status)) addToQueue('appointment', 'پیامک وقت‌دهی');
        if (row.infoSms === 'انتظار') addToQueue('info', 'پیامک اطلاعات');
      }));
      return queue;
    },

    pendingAppointmentSmsCount() {
      return this.smsQueue.filter(item => item.type === 'appointment').length;
    },

    pendingInfoSmsCount() {
      return this.smsQueue.filter(item => item.type === 'info').length;
    },

    primaryTimelineService() {
      if (!this.activeTimelineDraft) return {};
      if (!Array.isArray(this.activeTimelineDraft.services) || !this.activeTimelineDraft.services.length) {
        this.activeTimelineDraft.services = [{
          name: "",
          sectionId: "",
          rootSectionId: "",
          cc: "",
          doctor: "",
          consultant: "",
          discount: "",
          _lastSavedCc: 0,
          addons: []
        }];
      }
      return this.activeTimelineDraft.services[0];
    },

    sortedServiceSections() {
      // در نوبت دهی «بخش» فقط دسته های اصلی انبار است. زیرشاخه ها
      // محل تعریف خدمات هستند و نباید به عنوان بخش مستقل انتخاب شوند.
      return (this.serviceSections || []).filter(section => !String(section?.parent_id || section?.parentId || '').trim()).sort((a, b) =>
        String(a?.name || '').localeCompare(String(b?.name || ''), 'fa', { sensitivity: 'base' })
      );
    },
    appointmentTableColspan() {
      const base = ['name', 'gender', 'phone', 'file_number', 'time', 'status', 'source', 'description', 'done',
        'services', 'appointment_sms', 'info_sms', 'amount'].filter(key => this.colVisible(key)).length;
      return base + 1 +
        (this.appointmentColumns.payment_link && this.colVisible('payment_link') ? 1 : 0) +
        (this.appointmentColumns.photo_status && this.colVisible('photo_status') ? 2 : 0);
    },

    appointmentMinuteStep() {
      const interval = Number(this.clinicSchedule?.interval_minutes || 0);
      return interval > 0 ? interval : 1;
    },

    bookingScheduleReady() {
      const schedule = this.clinicSchedule || {};
      const activeDays = Array.isArray(schedule.active_days) ? schedule.active_days : [];
      return Boolean(schedule.is_configured) && activeDays.some(day => {
        const times = schedule.day_times?.[day] || {};
        return /^\d{2}:\d{2}$/.test(String(times.start || ''))
          && /^\d{2}:\d{2}$/.test(String(times.end || ''))
          && String(times.end) > String(times.start);
      });
    },

    allServiceTags() {
      return [...new Set((this.inventoryItems || []).flatMap(item => item.service_tags || item.serviceTags || []))]
        .map(tag => String(tag).trim()).filter(Boolean);
    },

    trackingReport() {
      if (!this.activeTrackingRow) {
        return this.emptyTrackingReport();
      }

      return this.buildTrackingReport(this.activeTrackingRow.day, this.activeTrackingRow.row);
    }
  },

  async mounted() {
    window.addEventListener('scroll', this.scheduleDayRowsWindowUpdate, { passive: true });
    window.addEventListener('resize', this.scheduleDayRowsWindowUpdate, { passive: true });
    document.addEventListener('pointerdown', this.handleAppointmentOutsideClick, true);
    document.addEventListener('keydown', this.handleServicePopupKeydown, true);
    window.addEventListener('beforeunload', this.handleBeforeUnload);
    this.unsubscribeAppointmentChanges = subscribeAppointmentChanges(this.handleRealtimeAppointmentChange);
    // نقشی که فقط نمای تایم‌لاین را دارد مستقیم با تایم‌لاین شروع می‌کند.
    if (!this.canUseTableView && this.canUseTimelineView) this.$nextTick(() => this.switchAppointmentView('timeline'));
    this.unsubscribeAppointmentNoteChanges = subscribeAppointmentNoteChanges(this.handleRealtimeAppointmentNoteChange);

    const savedMonths =
      localStorage.getItem("schedule_months");

    if (savedMonths) {
      this.months = JSON.parse(savedMonths);
    }

    const realCurrentMonth =
      this.getCurrentJalaliMonth();
    this.selectedScheduleYear = realCurrentMonth.slice(0, 4);
    this.searchYear = realCurrentMonth.slice(0, 4);

    if (!this.months.includes(realCurrentMonth)) {
      this.months.push(realCurrentMonth);
    }

    try {
      const { data } = await axios.get('/api/appointment-schedule-months', {
        params: { current_year: realCurrentMonth.slice(0, 4) }
      });
      if (Array.isArray(data)) this.months = data;
      if (!this.months.includes(realCurrentMonth)) this.months.push(realCurrentMonth);
      await axios.post('/api/appointment-schedule-months', { month: realCurrentMonth });
    } catch (error) {
      console.error('خطا در همگام‌سازی ماه‌های نوبت‌دهی', error);
    }

    this.months = this.fillMissingMonths(this.months);
    this.currentMonth =
      this.months.indexOf(realCurrentMonth);

    localStorage.setItem(
      "schedule_current_month",
      this.currentMonth
    );

    this.generatingNewMonth = true;
    this.init().finally(() => {
      this.generatingNewMonth = false;
    });
  },

  updated() {
    if (this.dayRowsWindowingActive || Object.keys(this.dayRowsRenderedKeys).length) {
      this.scheduleDayRowsWindowUpdate();
    }
  },

  beforeUnmount() {
    this.unlockServicePopupScroll();
    this.stopServicePopupFit();
    window.removeEventListener('scroll', this.scheduleDayRowsWindowUpdate);
    window.removeEventListener('resize', this.scheduleDayRowsWindowUpdate);
    if (this._dayRowsWindowFrame) cancelAnimationFrame(this._dayRowsWindowFrame);
    clearTimeout(this._dayRowsWindowTimer);
    this._dayRowsWindowFrame = null;
    document.removeEventListener('pointerdown', this.handleAppointmentOutsideClick, true);
    document.removeEventListener('keydown', this.handleServicePopupKeydown, true);
    window.removeEventListener('beforeunload', this.handleBeforeUnload);
    this.unsubscribeAppointmentChanges?.();
    this.unsubscribeAppointmentNoteChanges?.();
    clearTimeout(this.realtimeRefreshTimer);
    clearTimeout(this.highlightedRowTimer);
    clearTimeout(this.searchDebounceTimer);
    clearTimeout(this.timelinePatientSearchTimer);
    clearTimeout(this.timelinePhoneSearchTimer);
    clearTimeout(this.tablePhoneSearchTimer);
    clearTimeout(this.timelineFileNumberLookupTimer);
    clearTimeout(this.timelineScheduleLoadingTimer);
    clearTimeout(this.saveTimeout);
    clearTimeout(this.saveRetryTimeout);
    // دادهٔ نوبت فقط در سرور معتبر است. در خروج صفحه هیچ snapshot محلی
    // ذخیره نمی‌کنیم که بتواند در بازدید بعدی روی سرور نوشته شود.
  },

  methods: {
    stableInventoryIdForService(service) {
      if (service?.inventory_id) return service.inventory_id
      const matches = this.inventoryItems.filter(item => item.name === service?.name)
      const sectionId = service?.sectionId || service?.section_id
      if (sectionId) return matches.find(item => String(item.section_id) === String(sectionId))?.id || null
      return matches.length === 1 ? matches[0].id : null
    },
    sanitizeServiceQuantity(line, row) {
      const ascii = String(line.cc ?? '').replace(/[۰-۹]/g, digit => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)))
        .replace(/[٠-٩]/g, digit => String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)))
      line.cc = ascii.split(/[.,٫]/, 1)[0].replace(/[^0-9]/g, '')
      this.updateRowAmounts(row)
    },
    onTableContainerScroll() {
      if (this.appointmentView !== 'table') return;
      this.scheduleDayRowsWindowUpdate();
    },

    /* Scroller is direction:ltr while the table is rtl — pin horizontal
       scroll to the physical RIGHT so RTL “start” (نام…) is visible first. */
    syncTableHorizontalScrollOrigin() {
      this.$nextTick(() => {
        const el = this.$refs.tableContainer;
        if (!el || this.appointmentView !== 'table') return;
        const max = Math.max(0, el.scrollWidth - el.clientWidth);
        if (el.scrollLeft !== max) el.scrollLeft = max;
      });
    },

    async switchAppointmentView(view) {
      if (!['table', 'timeline'].includes(view) || this.appointmentView === view) return;
      if (view === 'table' && !this.canUseTableView) return;
      if (view === 'timeline' && !this.canUseTimelineView) return;

      if (view === 'timeline') {
        this.appointmentView = 'timeline';
        await this.refreshBookingTimelineSchedule();
        this.focusTodayInTimeline();
        return;
      }

      const requestId = (this._appointmentViewSwitchRequest || 0) + 1;
      this._appointmentViewSwitchRequest = requestId;
      const month = this.months[this.currentMonth];
      const collapsedByDay = new Map(
        this.days.map(day => [Number(day.dayNum), Boolean(day.collapsed)])
      );

      this.appointmentView = 'table';
      window.scrollTo({ left: 0, top: window.scrollY || 0, behavior: 'auto' });
      if (!month) return;

      // Timeline and table share the same rows, but their cached representation
      // can be stale after edits or realtime events. Flush any unsaved edits
      // before reconciling the current month with the server.
      await this.flushPendingScheduleSave(month, this.days);
      if (requestId !== this._appointmentViewSwitchRequest) return;
      delete this.monthAppointmentsCache[month];
      delete this.monthDaysCache[month];
      delete this.searchMonthDaysCache[month];
      await this.fetchData(true);
      if (requestId !== this._appointmentViewSwitchRequest) return;

      this.days.forEach(day => {
        const dayNumber = Number(day.dayNum);
        if (collapsedByDay.has(dayNumber)) day.collapsed = collapsedByDay.get(dayNumber);
      });
      this.expandMatchingFilteredDays();
      this.syncAllDaysCollapsedState();
      this.syncTableHorizontalScrollOrigin();
    },

    bookingChildSectionOptions(parentId) {
      if (!parentId) return [];
      return (this.serviceSections || [])
        .filter(section => String(section.parent_id || section.parentId || '') === String(parentId))
        .map(section => ({ id: section.id, label: section.name }))
        .sort((a, b) => a.label.localeCompare(b.label, 'fa'));
    },

    bookingSectionsForFilters(rootSectionId = '', subsectionId = '') {
      const selectedBranchIds = subsectionId ? new Set(this.serviceBranchIds(subsectionId).map(String)) : null;
      return this.enabledBookingSectionOptions.filter(section => {
        if (selectedBranchIds && !selectedBranchIds.has(String(section.id))) return false;
        if (!rootSectionId) return true;
        return String(this.rootSectionIdFor(section.id) || section.id) === String(rootSectionId);
      });
    },

    bookingResourcesForFilters(rootSectionId = '', subsectionId = '') {
      const sections = this.bookingSectionsForFilters(rootSectionId, subsectionId);
      const resources = sections.flatMap(section => section.services)
        .flatMap(service => service.booking_resources || service.bookingResources || [])
        .filter(resource => resource.active !== false);
      const sectionIds = [...new Set(sections.flatMap(section => this.serviceSectionScopeIds([section.id])))];
      const sectionDoctors = (this.doctors || [])
        .filter(doctor => {
          if (!sectionIds.length) return true;
          const doctorSectionIds = this.serviceSectionScopeIds(doctor.service_section_ids);
          return doctorSectionIds.some(sectionId => sectionIds.includes(sectionId));
        })
        .map(doctor => ({ role: 'doctor', doctor_id: doctor.id, name: doctor.name }));

      const options = [...resources, ...sectionDoctors].map(resource => {
        const role = resource.role === 'doctor' ? 'doctor' : 'staff';
        const person = role === 'doctor'
          ? this.doctors.find(item => Number(item.id) === Number(resource.doctor_id))
          : this.staff.find(item => Number(item.id) === Number(resource.staff_id));
        const name = String(person?.name || resource.name || '').trim();
        return {
          value: `${role}:${resource.doctor_id || resource.staff_id}`,
          label: `${name || 'منبع بدون نام'} (${role === 'doctor' ? 'پزشک' : 'اپراتور'})`,
          name,
          role
        };
      });
      return [...new Map(options.map(option => [option.value, option])).values()]
        .sort((a, b) => a.label.localeCompare(b.label, 'fa'));
    },

    onDraftBookingRootSectionChanged() {
      this.draftBookingServiceFilter = '';
      this.draftBookingSecondSubsectionFilter = '';
      this.draftBookingThirdSubsectionFilter = '';
      const resourceExists = this.bookingResourceFilterOptions.some(resource => resource.value === this.draftBookingResourceFilter);
      if (!resourceExists) this.draftBookingResourceFilter = '';
    },

    onDraftBookingServiceFilterChanged() {
      this.draftBookingSecondSubsectionFilter = '';
      this.draftBookingThirdSubsectionFilter = '';
      const resourceExists = this.bookingResourceFilterOptions.some(resource => resource.value === this.draftBookingResourceFilter);
      if (!resourceExists) this.draftBookingResourceFilter = '';
    },

    onDraftBookingSecondSubsectionFilterChanged() {
      this.draftBookingThirdSubsectionFilter = '';
      const resourceExists = this.bookingResourceFilterOptions.some(resource => resource.value === this.draftBookingResourceFilter);
      if (!resourceExists) this.draftBookingResourceFilter = '';
    },

    onDraftBookingThirdSubsectionFilterChanged() {
      const resourceExists = this.bookingResourceFilterOptions.some(resource => resource.value === this.draftBookingResourceFilter);
      if (!resourceExists) this.draftBookingResourceFilter = '';
    },

    applyBookingTimelineFilters() {
      this.bookingRootSectionFilter = this.draftBookingRootSectionFilter;
      this.bookingServiceFilter = this.draftBookingThirdSubsectionFilter || this.draftBookingSecondSubsectionFilter || this.draftBookingServiceFilter;
      this.bookingResourceFilter = this.draftBookingResourceFilter;
      if (this.appointmentView === 'timeline') this.refreshBookingTimelineSchedule();
    },

    clearBookingTimelineFilters() {
      this.draftBookingRootSectionFilter = '';
      this.draftBookingServiceFilter = '';
      this.draftBookingSecondSubsectionFilter = '';
      this.draftBookingThirdSubsectionFilter = '';
      this.draftBookingResourceFilter = '';
      this.bookingRootSectionFilter = '';
      this.bookingServiceFilter = '';
      this.bookingResourceFilter = '';
      if (this.appointmentView === 'timeline') this.refreshBookingTimelineSchedule();
    },

    async refreshBookingTimelineSchedule() {
      clearTimeout(this.timelineScheduleLoadingTimer);
      const requestId = ++this.timelineScheduleLoadRequest;
      this.timelineScheduleLoading = true;

      try {
        // Fetch fresh booking rules so changes made in settings or another
        // browser are applied as soon as the resource is selected.
        const { data } = await axios.get('/api/inventory');
        if (requestId !== this.timelineScheduleLoadRequest) return;
        this.inventoryItems = Array.isArray(data) ? data : [];
      } catch (error) {
        console.error('خطا در دریافت برنامه حضور پزشک', error);
      } finally {
        if (requestId === this.timelineScheduleLoadRequest) {
          await this.$nextTick();
          this.timelineScheduleLoadingTimer = setTimeout(() => {
            if (requestId === this.timelineScheduleLoadRequest) this.timelineScheduleLoading = false;
          }, 180);
        }
      }
    },

    formatScheduleYear(year) {
      return Number(year).toLocaleString('fa-IR', { useGrouping: false });
    },
    scheduleMonthLabel(month) {
      const names = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
      return names[Number(String(month).slice(5, 7)) - 1] || month;
    },
    changeScheduleYear(year) {
      this.selectedScheduleYear = String(year);
      const candidates = this.visibleScheduleMonths;
      if (!candidates.length) return;
      const currentJalaliMonth = this.getCurrentJalaliMonth();
      const preferred = candidates.find(item => item.month === currentJalaliMonth)
        || candidates[candidates.length - 1];
      this.currentMonth = preferred.index;
    },
    async openAppointmentHistory(row) {
      const appointmentId = Number(row?.appointmentId || row?.id || 0)
      if (!appointmentId) {
        await Swal.fire({ icon: 'info', title: 'نوبت هنوز ذخیره نشده', text: 'ابتدا نوبت را ذخیره کنید تا تاریخچه آن قابل مشاهده باشد.', confirmButtonText: 'باشه' })
        return
      }
      this.appointmentHistoryOpen = true
      this.appointmentHistoryLoading = true
      this.appointmentHistoryRow = row
      this.appointmentHistoryRows = []
      this.appointmentHistoryFilter = 'all'
      try {
        const { data } = await axios.get('/api/activity-logs', { params: { subject_type: 'App\\Models\\Appointment', subject_id: appointmentId, per_page: 100 } })
        this.appointmentHistoryRows = Array.isArray(data?.data) ? data.data : []
      } catch (error) {
        console.error(error)
        if (error?.response?.status === 403) await Swal.fire({ icon: 'warning', title: 'دسترسی محدود است', text: 'مجوز مشاهده تاریخچه فعالیت برای حساب شما فعال نیست.', confirmButtonText: 'باشه' })
      } finally {
        this.appointmentHistoryLoading = false
      }
    },
    closeAppointmentHistory() {
      this.appointmentHistoryOpen = false
      this.appointmentHistoryLoading = false
      this.appointmentHistoryRow = null
    },
    appointmentHistoryLabel(log) {
      const newValues = log?.new_values || {}
      if (log?.event === 'created') return 'نوبت ثبت شد'
      if (log?.event === 'deleted') return 'نوبت حذف شد'
      if (newValues.appointment_sms || newValues.info_sms || newValues.completion_sms_statuses) return 'وضعیت پیامک تغییر کرد'
      if (newValues.done) return 'وضعیت انجام کار تغییر کرد'
      if (newValues.status) return 'وضعیت نوبت تغییر کرد'
      if (Object.prototype.hasOwnProperty.call(newValues, 'before_photo_taken_at')) return newValues.before_photo_taken_at ? 'عکس قبل ثبت شد' : 'تأیید عکس قبل لغو شد'
      if (Object.prototype.hasOwnProperty.call(newValues, 'after_photo_taken_at')) return newValues.after_photo_taken_at ? 'عکس بعد ثبت شد' : 'تأیید عکس بعد لغو شد'
      if (newValues.services) return 'خدمات نوبت ویرایش شد'
      if (newValues.amount || newValues.debt || newValues.payment_method) return 'اطلاعات مالی نوبت تغییر کرد'
      return 'اطلاعات نوبت ویرایش شد'
    },
    appointmentHistorySummary(log) {
      const oldValues = log?.old_values || {}
      const newValues = log?.new_values || {}
      const labels = { status: 'وضعیت نوبت', done: 'وضعیت انجام کار', services: 'خدمات', amount: 'مبلغ', debt: 'بدهی', payment_method: 'روش پرداخت', lastname: 'نام بیمار', phone: 'شماره تماس', file_number: 'شماره پرونده', time: 'ساعت نوبت', doctor: 'پزشک', consultant: 'مشاور', source: 'نحوه آشنایی', description: 'توضیحات', appointment_sms: 'پیامک نوبت', info_sms: 'پیامک اطلاعات', before_photo_taken_at: 'عکس قبل', after_photo_taken_at: 'عکس بعد' }
      const hiddenKeys = ['id', 'lock_version', 'sort_order', 'month', 'day_num', 'updated_at', 'created_at', 'completed_at', 'arrived_at', 'wait_minutes']
      const keys = Object.keys(newValues).filter(key => !hiddenKeys.includes(key) && labels[key]).slice(0, 4)
      if (newValues.appointment_sms || newValues.info_sms || newValues.completion_sms_statuses) return 'پیامک در وضعیت جدید ثبت شد.'
      if (Object.prototype.hasOwnProperty.call(newValues, 'before_photo_taken_at')) return newValues.before_photo_taken_at ? `عکس قبل در ${this.formatAuditDate(newValues.before_photo_taken_at)} ثبت شد.` : 'تأیید عکس قبل لغو و چراغ دوباره قرمز شد.'
      if (Object.prototype.hasOwnProperty.call(newValues, 'after_photo_taken_at')) return newValues.after_photo_taken_at ? `عکس بعد در ${this.formatAuditDate(newValues.after_photo_taken_at)} ثبت شد.` : 'تأیید عکس بعد لغو و چراغ دوباره قرمز شد.'
      return keys.map(key => {
        const before = this.appointmentHistoryDisplayValue(key, oldValues[key])
        const after = this.appointmentHistoryDisplayValue(key, newValues[key])
        if (key === 'status') return `وضعیت نوبت از «${before}» به «${after}» تغییر کرد.`
        if (key === 'done') return `وضعیت انجام کار از «${before}» به «${after}» تغییر کرد.`
        if (key === 'amount' || key === 'debt') return `${labels[key]} از ${this.formatSignedDisplayMoney(before)} به ${this.formatSignedDisplayMoney(after)} تومان تغییر کرد.`
        if (key === 'services') return 'خدمات نوبت ثبت یا ویرایش شد.'
        return `${labels[key]} از «${before}» به «${after}» تغییر کرد.`
      }).join(' ')
    },
    appointmentHistoryDisplayValue(key, value) {
      if (value === null || value === undefined || value === '') {
        return ['status', 'done'].includes(key) ? 'در انتظار' : 'ثبت نشده'
      }
      if (typeof value === 'boolean' || value === 0 || value === 1 || value === '0' || value === '1') {
        if (['new_customer'].includes(key)) return ['1', 1, true].includes(value) ? 'مشتری جدید' : 'مشتری قبلی'
      }
      const display = { pending: 'در انتظار', done: 'انجام شد', cancelled: 'لغو شد', confirmed: 'تأیید شده', sent: 'ارسال شد', waiting: 'در انتظار ارسال', cash: 'نقدی', card: 'کارت', check: 'چک' }
      return display[String(value).trim().toLowerCase()] || String(value)
    },
    beginAutosaveSuspend() {
      this._autosaveSuspendCount = (this._autosaveSuspendCount || 0) + 1;
      this.suspendScheduleAutosave = true;
    },

    endAutosaveSuspend() {
      this._autosaveSuspendCount = Math.max(0, (this._autosaveSuspendCount || 0) - 1);
      if (this._autosaveSuspendCount === 0) this.suspendScheduleAutosave = false;
    },

    runWithAutosaveSuspended(fn) {
      this.beginAutosaveSuspend();
      try {
        return fn();
      } finally {
        this.$nextTick(() => this.endAutosaveSuspend());
      }
    },

    rememberDeletedAppointment(appointmentId) {
      const id = Number(appointmentId || 0);
      if (!id) return;
      if (!this.recentlyDeletedAppointmentIds || typeof this.recentlyDeletedAppointmentIds !== 'object') {
        this.recentlyDeletedAppointmentIds = {};
      }
      this.recentlyDeletedAppointmentIds[id] = Date.now();
      // Bound growth: drop IDs remembered for more than an hour.
      const cutoff = Date.now() - (60 * 60 * 1000);
      Object.keys(this.recentlyDeletedAppointmentIds).forEach(key => {
        if (Number(this.recentlyDeletedAppointmentIds[key] || 0) < cutoff) {
          delete this.recentlyDeletedAppointmentIds[key];
        }
      });
    },

    isRecentlyDeletedAppointment(appointmentId) {
      const id = Number(appointmentId || 0);
      if (!id) return false;
      const rememberedAt = Number(this.recentlyDeletedAppointmentIds?.[id] || 0);
      if (!rememberedAt) return false;
      if (Date.now() - rememberedAt > (60 * 60 * 1000)) {
        delete this.recentlyDeletedAppointmentIds[id];
        return false;
      }
      return true;
    },

    isAppointmentMissingError(error) {
      const status = Number(error?.response?.status || 0);
      const code = String(error?.response?.data?.code || '');
      if (status === 409 && code === 'appointment_missing') return true;
      if (status === 404) return true;
      const message = String(error?.response?.data?.message || error?.message || '');
      return status === 409 && message.includes('دیگر وجود ندارد');
    },

    /**
     * Drop a locally held booking after the server says it is gone.
     * Never convert it into a recreate-draft — that is what brought deleted
     * rows back and kept autosave toasting.
     */
    dropMissingAppointmentRows(appointmentId, days = this.days, fallbackTime = '') {
      const id = Number(appointmentId || 0);
      if (!id || !Array.isArray(days)) return false;
      this.rememberDeletedAppointment(id);
      let changed = false;
      days.forEach(day => {
        for (let index = (day.rows || []).length - 1; index >= 0; index -= 1) {
          const current = day.rows[index];
          if (Number(current?.appointmentId) !== id) continue;
          changed = true;
          const slotTime = current.time || fallbackTime || '';
          const hasSiblingAtTime = slotTime && day.rows.some((item, itemIndex) =>
            itemIndex !== index && String(item.time || '') === String(slotTime)
          );
          if (hasSiblingAtTime || !slotTime) {
            day.rows.splice(index, 1);
          } else {
            const emptyRow = {
              ...this.createEmptyAppointmentRow(),
              time: slotTime
            };
            emptyRow._persistedStateFingerprint = this.appointmentRowStateFingerprint(day, emptyRow, index);
            day.rows.splice(index, 1, emptyRow);
          }
        }
      });
      return changed;
    },

    removeOrDetachRealtimeRow(day, appointmentId, fallbackTime = '') {
      // Always clear the slot. Converting a "dirty" row into a new draft after a
      // remote delete used to recreate the booking and feed the save-error loop.
      if (!day || !appointmentId) return false;
      return this.dropMissingAppointmentRows(appointmentId, [day], fallbackTime);
    },

    async handleRealtimeAppointmentChange(event) {
      if (!event) return;
      if (event.month) {
        delete this.monthAppointmentsCache[event.month];
        delete this.monthDaysCache[event.month];
        delete this.searchMonthDaysCache[event.month];
      }
      const appointmentId = Number(event.appointment_id || event.appointment?.id || 0);
      if (event.month !== this.months[this.currentMonth]) {
        // An appointment rescheduled out of the currently open month must be
        // removed/detached from the current view so it cannot stay behind as a duplicate.
        if (appointmentId) {
          const wasClean = this.scheduleFingerprint() === this.lastPersistedScheduleFingerprint;
          let removedAny = false;
          this.runWithAutosaveSuspended(() => {
            this.days.forEach(day => {
              if (this.removeOrDetachRealtimeRow(day, appointmentId)) removedAny = true;
            });
            if (removedAny && wasClean) {
              this.lastPersistedScheduleFingerprint = this.scheduleFingerprint();
            }
          });
          if (removedAny) {
            const currentMonthKey = this.months[this.currentMonth];
            if (currentMonthKey) {
              delete this.monthAppointmentsCache[currentMonthKey];
              delete this.monthDaysCache[currentMonthKey];
              delete this.searchMonthDaysCache[currentMonthKey];
            }
          }
        }
        return;
      }
      // رویداد WebSocket فقط شناسهٔ نوبت را دارد؛ نوبت با فیلتر دسترسی همین کاربر دوباره گرفته می‌شود.
      if (event.action !== 'deleted' && event.appointment?.stub) {
        try {
          const { data } = await axios.get(`/api/appointments/${event.appointment_id}`);
          if (!data?.appointment) return;
          event = { ...event, appointment: data.appointment };
        } catch {
          // دسترسی ندارد (مثلاً روز گذشته) یا شبکه قطع است؛ از رویداد صرف‌نظر می‌شود.
          return;
        }
        if (event.month !== this.months[this.currentMonth]) return;
      }
      this.applyRealtimeAppointmentChange(event);
    },

    handleRealtimeAppointmentNoteChange(event) {
      const key = String(event?.appointment_key || '');
      if (!key) return;
      const unread = Boolean(event.doctor_note_unread);
      const wasUnread = this.doctorNoteUnreadSnapshot.has(key);
      if (unread) this.doctorNoteUnreadSnapshot.add(key);
      else this.doctorNoteUnreadSnapshot.delete(key);
      this.emitDoctorNoteUnreadToMenu();

      const month = key.split('|')[0];
      delete this.monthDaysCache[month];
      delete this.monthAppointmentsCache[month];
      delete this.searchMonthDaysCache[month];
      if (month !== this.months[this.currentMonth]) return;

      this.days.forEach(day => day.rows.forEach(row => {
        if (this.appointmentNoteKey(row) !== key) return;
        row.noteMessageCount = Number(event.note_message_count || 0);
        row.doctorNoteUnread = unread;
      }));
      if (unread && !wasUnread && this.doctorNoteUnreadInitialized && this.canSeeDoctorNoteAlert) this.playDoctorNoteBell();
      if (this.doctorNoteModalOpen && this.appointmentNoteKey() === key) {
        this.loadDoctorNoteMessages();
      }
    },

    emitDoctorNoteUnreadToMenu() {
      if (!this.canSeeDoctorNoteAlert) return;
      const appointment_keys = [...(this.doctorNoteUnreadSnapshot || [])];
      window.dispatchEvent(new CustomEvent('app:doctor-note-unread', {
        detail: { count: appointment_keys.length, appointment_keys },
      }));
    },

    applyRealtimeAppointmentChange(event) {
      const appointmentId = Number(event.appointment_id || event.appointment?.id || 0);
      const payload = event.appointment || {};
      // Never hydrate an unexpanded realtime stub into the schedule table.
      if (event.action !== 'deleted' && payload.stub) return;
      // A just-deleted id must not reappear from a late create/update event or
      // a stale tab still broadcasting the pre-delete snapshot.
      if (event.action !== 'deleted' && appointmentId && this.isRecentlyDeletedAppointment(appointmentId)) {
        return;
      }

      const payloadDayNum = Number(payload.day_num || 0);
      let day = payloadDayNum
        ? this.days.find(item => Number(item.dayNum) === payloadDayNum)
        : null;
      const existingDay = this.days.find(item =>
        item.rows?.some(row => Number(row.appointmentId) === appointmentId)
      );

      if (event.action === 'deleted') {
        if (!existingDay && !appointmentId) return;
        const wasClean = this.scheduleFingerprint() === this.lastPersistedScheduleFingerprint;
        this.runWithAutosaveSuspended(() => {
          this.days.forEach(d => {
            this.removeOrDetachRealtimeRow(d, appointmentId, payload.time || '');
          });
          if (wasClean) {
            this.lastPersistedScheduleFingerprint = this.scheduleFingerprint();
          }
        });
        delete this.monthAppointmentsCache[event.month];
        delete this.monthDaysCache[event.month];
        delete this.searchMonthDaysCache[event.month];
        return;
      }

      if (!payload.id) return;
      const wasClean = this.scheduleFingerprint() === this.lastPersistedScheduleFingerprint;

      this.runWithAutosaveSuspended(() => {
        // If an appointment was created or rescheduled onto a day not yet in
        // this.days (e.g. a holiday/off-day without generated empty slots),
        // create that day instead of falling back to existingDay.
        if (!day && payloadDayNum > 0) {
          const { year, month: m } = this.parseJalaliMonth();
          const date = moment(`${year}/${m}/${payloadDayNum}`, 'jYYYY/jM/jD');
          if (date.isValid()) {
            day = this.createScheduleDay(payloadDayNum, date);
            this.days.push(day);
            this.days.sort((a, b) => Number(a.dayNum) - Number(b.dayNum));
          }
        }
        day ||= existingDay;
        if (!day) return;

        // When an appointment is rescheduled to another day in the same month,
        // remove or detach its old card from every other day so two rows never
        // share the same appointmentId.
        this.days.forEach(otherDay => {
          if (otherDay === day) return;
          this.removeOrDetachRealtimeRow(otherDay, appointmentId);
        });

        const byIdIndex = day.rows.findIndex(row => Number(row.appointmentId) === appointmentId);
        const slotIndex = day.rows.findIndex(row =>
          !row.appointmentId && this.isEmptyAppointmentRow(row) && String(row.time || '') === String(payload.time || '')
        );
        const targetIndex = byIdIndex >= 0 ? byIdIndex : slotIndex;
        const target = targetIndex >= 0 ? day.rows[targetIndex] : null;
        const targetHasDraft = Boolean(
          target
          && !this.isEmptyAppointmentRow(target)
          && this.appointmentRowStateFingerprint(day, target, targetIndex) !== target._persistedStateFingerprint
        );
        const serverRow = this.realtimeAppointmentRow(payload);
        let appliedServerRow = false;

        if (byIdIndex >= 0 && targetHasDraft) {
          // The same appointment already has local edits. A realtime update
          // must not add another card with its ID beside that draft.
        } else if (target && !targetHasDraft) {
          // همان شناسهٔ ردیف حفظ می‌شود تا پنجرهٔ باز (خدمات، منوی ردیف، هایلایت) بسته نشود.
          serverRow._rowId = target._rowId;
          day.rows.splice(targetIndex, 1, serverRow);
          appliedServerRow = true;
        } else if (target && this.saveInProgress && !target.appointmentId) {
          // A create event can arrive before the POST response assigns the ID
          // to this draft. Keep the draft; the response will identify it.
        } else {
          // Never overwrite somebody's in-progress form. Add the authoritative
          // booking as its own row and leave the draft available for moving.
          day.rows.push(serverRow);
          appliedServerRow = true;
        }

        this.sortDayRowsByTime(day);
        const serverIndex = day.rows.findIndex(row => Number(row.appointmentId) === appointmentId);
        if (appliedServerRow && serverIndex >= 0) {
          day.rows[serverIndex]._persistedStateFingerprint =
            this.appointmentRowStateFingerprint(day, day.rows[serverIndex], serverIndex);
        }
        this.expandMatchingFilteredDays();
        if (wasClean) {
          this.lastPersistedScheduleFingerprint = this.scheduleFingerprint();
        }
      });

      delete this.monthAppointmentsCache[event.month];
      delete this.monthDaysCache[event.month];
      delete this.searchMonthDaysCache[event.month];
    },

    realtimeAppointmentRow(item) {
      const services = Array.isArray(item.services) && item.services.length
        ? item.services.map((service, serviceIndex) => ({
            name: service.name || '',
            inventory_id: this.stableInventoryIdForService(service),
            sectionId: service.sectionId || service.section_id || this.sectionIdForService(service.name),
            rootSectionId: service.rootSectionId || service.root_section_id || this.rootSectionIdFor(service.sectionId || service.section_id || this.sectionIdForService(service.name)),
            tags: Array.isArray(service.tags) ? service.tags : [],
            cc: service.cc || '',
            doctor: service.doctor || '',
            consultant: service.consultant || '',
            discount: (service.discount || this.legacyServiceDiscount(item, serviceIndex))
              ? this.formatDisplayMoney(service.discount || this.legacyServiceDiscount(item, serviceIndex)) : '',
            adjustment_mode: service.adjustment_mode || 'discount',
            surcharge_for_doctor_commission: Boolean(service.surcharge_for_doctor_commission),
            ...this.serviceMeta(service),
            _lastSavedCc: parseInt(service.cc) || 0,
            addons: Array.isArray(service.addons) ? service.addons.map((addon, index) => ({
              name: addon.name || '', addon_definition_id: addon.addon_definition_id || null,
              cc: addon.cc || '', discount: addon.discount ? this.formatDisplayMoney(addon.discount) : '',
              adjustment_mode: addon.adjustment_mode || 'discount',
              surcharge_for_doctor_commission: Boolean(addon.surcharge_for_doctor_commission),
              discount_source: addon.discount_source || 'shared',
              _key: `addon-realtime-${index}-${Date.now()}`
            })) : []
          }))
        : [{ name: '', sectionId: '', rootSectionId: '', cc: '', doctor: '', consultant: '', discount: '', _lastSavedCc: 0, addons: [] }];
      const realtimeRoots = this.normalizeServiceSectionIds(item.service_types);
      if (realtimeRoots.length === 1) {
        services.forEach(service => {
          if (!service.rootSectionId) service.rootSectionId = realtimeRoots[0];
        });
      }

      return {
        ...this.createEmptyAppointmentRow(),
        appointmentId: item.id,
        lockVersion: Number(item.lock_version || 1),
        registeredBy: item.registered_by || '', registeredAt: item.registered_at || item.created_at || '',
        lastEditedBy: item.last_edited_by || '', lastEditedAt: item.last_edited_at || '',
        patientId: item.patient_id || null, lastname: item.lastname || '', gender: item.gender || '',
        phone: item.phone || '', fileNumber: item.file_number || '', time: item.time || '',
        patientFileComplete: Boolean(item.patient_file_complete),
        durationMinutes: Number(item.duration_minutes || 0),
        status: this.emptyScheduleCellValue(item.status), arrivedAt: item.arrived_at || '',
        waitMinutes: item.wait_minutes == null ? null : Number(item.wait_minutes), doctor: item.doctor || '',
        consultant: item.consultant || '', source: item.source || '', description: item.description || '',
        doctorCommissionEnabled: item.doctor_commission_enabled !== false,
        staffCommissionEnabled: item.staff_commission_enabled !== false,
        referralRewardEnabled: item.referral_reward_enabled !== false,
        _commissionSource: item.source || '',
        _commissionLocked: item.done === 'انجام شد',
        doctorNote: item.doctor_note || '', done: this.emptyScheduleCellValue(item.done),
        completedAt: item.completed_at || '', amount: item.amount ? this.formatDisplayMoney(item.amount) : '',
        originalAmount: item.original_amount ? this.formatDisplayMoney(item.original_amount) : '',
        debt: item.debt ? this.formatDisplayMoney(item.debt) : '', originalDebt: Number(item.debt || 0),
        paymentMethod: item.payment_method || '', paymentAccount: item.payment_account || '',
        paymentDetails: this.normalizePaymentDetails(item.payment_details || {}),
        paymentLink: item.payment_link || '', paymentLinkSentCount: Number(item.payment_link_sent_count || 0),
        paymentLinkLastSentAt: item.payment_link_last_sent_at || '', referrerPhone: item.referrer_phone || '',
        ...this.referrerFieldsFromServer(item),
        ...this.scheduleReferrerFieldsFromServer(item),
        referralScore: item.referral_score ? this.formatDisplayMoney(item.referral_score) : '',
        referralCommissionType: item.referral_commission_type || '',
        referralCommissionValue: Number(item.referral_commission_value || 0),
        walletApplied: item.wallet_applied ? this.formatDisplayMoney(item.wallet_applied) : '',
        discount: item.discount ? this.formatDisplayMoney(item.discount) : '', newCustomer: Boolean(item.new_customer),
        appointmentSms: this.emptyScheduleCellValue(item.appointment_sms),
        infoSms: this.emptyScheduleCellValue(item.info_sms), completionSmsStatuses: item.completion_sms_statuses || {},
        automaticSms: item.automatic_sms || { items: [], total_count: 0, active_count: 0, sent_count: 0, failed_count: 0, has_active: false },
        serviceTypes: this.normalizeServiceSectionIds(item.service_types), services
      };
    },

    async refreshAfterRealtimeChange() {
      const hasLocalChanges = this.timelineModalOpen || this.saveInProgress
        || Boolean(this.saveTimeout)
        || Object.keys(this._queuedSaveTargets || {}).length > 0
        || this.scheduleFingerprint() !== this.lastPersistedScheduleFingerprint;
      if (hasLocalChanges) {
        clearTimeout(this.realtimeRefreshTimer);
        this.realtimeRefreshTimer = setTimeout(() => this.refreshAfterRealtimeChange(), 400);
        return;
      }
      // Rebuilding the month must not collapse the day the operator is
      // currently viewing. Preserve every day's UI state around the forced
      // authoritative refresh.
      const collapsedByDay = new Map(
        this.days.map(day => [Number(day.dayNum), Boolean(day.collapsed)])
      );
      await this.fetchData(true);
      this.days.forEach(day => {
        const dayNumber = Number(day.dayNum);
        if (collapsedByDay.has(dayNumber)) {
          day.collapsed = collapsedByDay.get(dayNumber);
        }
      });
      this.expandMatchingFilteredDays();
      this.syncAllDaysCollapsedState();
    },

    handleBeforeUnload(event) {
      const hasUnsavedChanges = this.saveInProgress
        || Boolean(this.saveTimeout)
        || Object.keys(this._queuedSaveTargets || {}).length > 0
        || this.scheduleFingerprint() !== this.lastPersistedScheduleFingerprint;
      if (!hasUnsavedChanges) return;

      event.preventDefault();
      // Required for the native browser confirmation dialog.
      event.returnValue = '';
    },

    displayPatientPhone(value) {
      const text = String(value || "").trim();
      if (!text) return "";
      if (this.canViewPatientPhone || text.includes("•") || text.includes("*")) return text;
      const digits = text.replace(/\D/g, "");
      if (digits.length <= 4) return "••••";
      return `${digits.slice(0, 3)}••••${digits.slice(-2)}`;
    },

    emptyPaymentDetails() {
      return {
        cash: 0,
        card: 0,
        payment_breakdown: {},
        ledger_total: null,
        manual_overage: 0,
        manual_overage_confirmations: [],
        overpayment_amount: 0,
        check: {
          amount: 0,
          number: "",
          dueDate: "",
        },
      };
    },

    normalizePaymentDetails(details = {}) {
      const check = details?.check || {};
      return {
        cash: Math.max(0, this.moneyToNumber(details.cash || 0)),
        card: Math.max(0, this.moneyToNumber(details.card || 0)),
        payment_breakdown: details?.payment_breakdown && typeof details.payment_breakdown === 'object'
          ? Object.fromEntries(Object.entries(details.payment_breakdown).map(([method, amount]) => [method, Math.max(0, this.moneyToNumber(amount))]))
          : {},
        ledger_total: details?.ledger_total == null ? null : Math.max(0, this.moneyToNumber(details.ledger_total)),
        manual_overage: Math.max(0, this.moneyToNumber(details?.manual_overage || 0)),
        manual_overage_confirmations: Array.isArray(details?.manual_overage_confirmations) ? details.manual_overage_confirmations : [],
        overpayment_amount: Math.max(0, this.moneyToNumber(details?.overpayment_amount || 0)),
        overpayment_confirmed_by_id: details?.overpayment_confirmed_by_id || null,
        overpayment_confirmed_by_name: String(details?.overpayment_confirmed_by_name || ''),
        overpayment_confirmed_at: details?.overpayment_confirmed_at || null,
        check: {
          amount: Math.max(0, this.moneyToNumber(check.amount || 0)),
          number: String(check.number || ""),
          dueDate: String(check.dueDate || check.due_date || ""),
        },
        // تاریخچه پرداخت بدهی در سمت سرور ثبت می‌شود؛ هنگام ذخیره دوباره
        // نوبت نباید این تاریخچه ناخواسته حذف شود.
        debt_payments: Array.isArray(details?.debt_payments) ? details.debt_payments : [],
        debtDescription: String(details?.debtDescription || details?.debt_description || "").trim(),
      };
    },

    activateScheduleDay(day, smooth = true, scroll = true) {
      if (!day) return;
      this.days.forEach(item => {
        item.collapsed = Number(item.dayNum) !== Number(day.dayNum);
      });
      day.collapsed = false;
      this.allCollapsed = false;

      // ورود اولیه به وقت‌دهی جدولی نباید صفحه را جابه‌جا کند؛ اسکرول فقط برای پرش عمدی (جستجو/انتقال).
      if (!scroll) return;

      this.$nextTick(() => {
        window.requestAnimationFrame(() => {
          const element = this.$el?.querySelector(`[data-day-number="${Number(day.dayNum)}"]`);
          element?.scrollIntoView({
            behavior: smooth ? "smooth" : "auto",
            block: "start"
          });
        });
      });
    },

    ensureScheduleDay(date) {
      const dayNumber = Number(date.format("jD"));
      let day = this.days.find(item => Number(item.dayNum) === dayNumber);
      if (day) return day;
      if (!this.isClinicActiveWeekdayDate(date)) return null;
      day = this.createScheduleDay(dayNumber, date);
      day.rows = this.createRowsForAddedDay(date);
      this.sortDayRowsByTime(day);
      this.days.push(day);
      this.days.sort((a, b) => Number(a.dayNum) - Number(b.dayNum));
      return day;
    },

    focusTodayAfterLoad() {
      const today = moment();
      if ((this.months[this.currentMonth] || "") !== today.format("jYYYY-jMM")) return;
      const todayDay = this.ensureScheduleDay(today);
      this.activateScheduleDay(todayDay, false, false);
    },

    focusTodayInTimeline(smooth = true) {
      const today = moment();
      if (this.appointmentView !== 'timeline') return;
      if ((this.months[this.currentMonth] || '') !== today.format('jYYYY-jMM')) return;

      const todayDay = this.ensureScheduleDay(today);
      if (!todayDay) return;
      this.$nextTick(() => {
        window.requestAnimationFrame(() => {
          const element = this.$el?.querySelector(
            `.appointment-timeline .timeline-day-row[data-day-number="${Number(todayDay.dayNum)}"]`
          );
          element?.scrollIntoView({
            behavior: smooth ? 'smooth' : 'auto',
            block: 'center'
          });
        });
      });
    },

    scheduleFingerprint(days = this.days) {
      const transient = new Set([
        'id', 'collapsed', 'dateLabel', 'holidayTitle', 'isHoliday',
        'patientId', 'profileThumbnailUrl', 'profilePhotoUrl', 'hasPatientFile', 'patientFileComplete',
        'doctorCommissionEnabled', 'staffCommissionEnabled', 'referralRewardEnabled',
        'walletBalance', 'originalDebt', 'patientOutstandingDebt', 'customerLevel',
        'noteMessageCount', 'doctorNoteUnread', 'timelineDoctors', 'timelineConsultant'
      ]);
      return JSON.stringify(days, (key, value) => {
        if (key.startsWith('_') || transient.has(key)) return undefined;
        return value;
      });
    },

    hasDirtyRowsInDays(days) {
      if (!Array.isArray(days)) return false;
      for (const day of days) {
        for (let rowIndex = 0; rowIndex < (day?.rows?.length || 0); rowIndex += 1) {
          const row = day.rows[rowIndex];
          if (!this.rowNeedsServerWrite(row)) continue;
          if (!row.appointmentId) return true;
          if (row._persistedStateFingerprint !== this.appointmentRowStateFingerprint(day, row, rowIndex)) {
            return true;
          }
        }
      }
      return false;
    },

    isMonthDaysCacheUsable(days) {
      if (!Array.isArray(days) || !days.length) return false;
      for (const day of days) {
        for (const row of day?.rows || []) {
          if (row?._isSearchStub) return false;
          if (row?.appointmentId && !(Number(row.lockVersion) >= 1)) return false;
        }
      }
      return !this.hasDirtyRowsInDays(days);
    },

    queueSaveTarget(month, days, force = false) {
      if (!month || !Array.isArray(days)) return;
      if (!this._queuedSaveTargets) this._queuedSaveTargets = {};
      const existing = this._queuedSaveTargets[month];
      this._queuedSaveTargets[month] = {
        month,
        days,
        force: Boolean(force || existing?.force)
      };
    },

    async flushPendingScheduleSave(targetMonth = null, targetDays = null) {
      const month = targetMonth || this.months[this.currentMonth];
      const days = targetDays || this.days;
      const hasPendingTimer = Boolean(this.saveTimeout);
      const hasDirty = Boolean(month && Array.isArray(days) && this.hasDirtyRowsInDays(days));
      const hasQueuedForMonth = Boolean(month && this._queuedSaveTargets && this._queuedSaveTargets[month]);

      if (!hasPendingTimer && !hasDirty && !hasQueuedForMonth && !this.saveInProgress) {
        return true;
      }

      if (hasPendingTimer) {
        clearTimeout(this.saveTimeout);
        this.saveTimeout = null;
        if (
          this._pendingSaveTarget
          && this._pendingSaveTarget.month
          && this._pendingSaveTarget.month !== month
          && this.hasDirtyRowsInDays(this._pendingSaveTarget.days)
        ) {
          this.queueSaveTarget(this._pendingSaveTarget.month, this._pendingSaveTarget.days, true);
        }
        this._pendingSaveTarget = null;
      }

      if (month && Array.isArray(days) && (hasDirty || hasPendingTimer || hasQueuedForMonth)) {
        if (this.saveInProgress) {
          this.saveQueued = true;
          this.queueSaveTarget(month, days, true);
          await new Promise(resolve => this.saveWaiters.push(resolve));
          if (this.saveInProgress || (this._queuedSaveTargets && this._queuedSaveTargets[month])) {
            await new Promise(resolve => this.saveWaiters.push(resolve));
          }
          return !this.hasDirtyRowsInDays(days);
        }
        return await this.saveData(0, true, { month, days });
      }

      if (this.saveInProgress) {
        await new Promise(resolve => this.saveWaiters.push(resolve));
      }
      return true;
    },

    appointmentRowStateFingerprint(day, row, _rowIndex = 0) {
      const transient = new Set([
        'appointmentId', 'lockVersion', 'patientId', 'profileThumbnailUrl',
        'profilePhotoUrl', 'hasPatientFile', 'patientFileComplete', 'walletBalance', 'originalDebt',
        'patientOutstandingDebt', 'customerLevel', 'noteMessageCount',
        'doctorCommissionEnabled', 'staffCommissionEnabled', 'referralRewardEnabled',
        'referrerCommission', 'referralCommissionSnapshot',
        'doctorNoteUnread', 'timelineDoctors', 'timelineConsultant',
        'registeredBy', 'registeredAt', 'lastEditedBy', 'lastEditedAt'
      ]);
      // Row order is always derived from `time` via sortDayRowsByTime; omitting
      // sortOrder prevents inserting a realtime row from marking every sibling
      // row in the day dirty and triggering a write/409 storm.
      return JSON.stringify({ dayNum: Number(day?.dayNum || 0), row }, (key, value) => {
        if (key.startsWith('_') || transient.has(key)) return undefined;
        return value;
      });
    },

    async applyOpenViewRequest(request) {
      if (request?.search && request.view !== "timeline") { await this.applySearchRequest(request); return; }
      if (!request || request.view !== "timeline") return;
      this.appointmentView = "timeline";

      const requestKey = request.requestedAt || request.date || "timeline";
      if (this.handledOpenViewRequestAt === requestKey) return;
      if (!request.date) {
        this.handledOpenViewRequestAt = requestKey;
        return;
      }

      const selectedDate = this.requestDate(request.date);
      if (!selectedDate) return;

      const targetMonth = selectedDate.format("jYYYY-jMM");
      if (!this.months.includes(targetMonth)) {
        this.months.push(targetMonth);
        this.months = this.fillMissingMonths(this.months);
      }

      const targetMonthIndex = this.months.indexOf(targetMonth);
      if (targetMonthIndex !== this.currentMonth) {
        await this.flushPendingScheduleSave();
        this.generatingNewMonth = true;
        try {
          this.currentMonth = targetMonthIndex;
          localStorage.setItem("schedule_current_month", this.currentMonth);
          await this.fetchMonthEvents();
          await this.fetchData();
          this.syncAllDaysCollapsedState();
        } finally {
          this.generatingNewMonth = false;
        }
      }

      const day = this.ensureScheduleDay(selectedDate);
      this.activateScheduleDay(day);
      this.handledOpenViewRequestAt = requestKey;
      this.pendingTimelineFollowup = request.followup || null;
    },

    // تاریخ درخواست: شمسی (از دستیار، مثل 1405-08-11) یا میلادی.
    requestDate(value) {
      const text = String(value || '');
      const date = /^1[34]\d{2}-/.test(text) ? moment(text, "jYYYY-jMM-jDD", true) : moment(text, "YYYY-MM-DD", true);
      return date.isValid() ? date : null;
    },

    // دستیار مثل یک کاربر واقعی: ماه را عوض می‌کند و متن را حرف‌به‌حرف در جستجوی بالای جدول تایپ می‌کند.
    async applySearchRequest(request) {
      const requestKey = request.requestedAt || request.search;
      if (this.handledOpenViewRequestAt === requestKey) return;
      this.handledOpenViewRequestAt = requestKey;
      this.appointmentView = "table";
      const selectedDate = this.requestDate(request.date);
      if (selectedDate) {
        const targetMonth = selectedDate.format("jYYYY-jMM");
        if (!this.months.includes(targetMonth)) {
          this.months.push(targetMonth);
          this.months = this.fillMissingMonths(this.months);
        }
        const targetMonthIndex = this.months.indexOf(targetMonth);
        if (targetMonthIndex !== this.currentMonth) {
          await this.flushPendingScheduleSave();
          this.generatingNewMonth = true;
          try {
            this.currentMonth = targetMonthIndex;
            localStorage.setItem("schedule_current_month", this.currentMonth);
            await this.fetchMonthEvents();
            await this.fetchData();
            this.syncAllDaysCollapsedState();
          } finally {
            this.generatingNewMonth = false;
          }
        }
      }
      await this.$nextTick();
      const input = this.$refs.globalSearchInput;
      input?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      input?.focus({ preventScroll: true });
      this.clearAppointmentSearch();
      this.searchAppointmentId = request.appointmentId || null;
      this.assistantTyping = true;
      const text = String(request.search).trim();
      for (const char of text) {
        this.searchQuery += char;
        await new Promise(resolve => setTimeout(resolve, 55));
      }
      this.assistantTyping = false;
      this.searchTable();
    },

    showAvatarPreview(event, url, level = 'blue') {
      if (!url) return;
      const rect = event.currentTarget.getBoundingClientRect();
      const size = 116;
      const gap = 14;
      let left = rect.left - size - gap;
      if (left < 10) left = Math.min(window.innerWidth - size - 10, rect.right + gap);
      const top = Math.max(10, Math.min(window.innerHeight - size - 10, rect.top + (rect.height - size) / 2));
      this.avatarPreview = { url, left, top, level: this.normalizeCustomerLevel(level) };
    },
    hideAvatarPreview() {
      this.avatarPreview = null;
    },
    patientOriginalPhotoUrl(patient) {
      return patient?.profile_photo_url || patient?.avatar_url || patient?.profile_thumbnail_url || '';
    },
    fillMissingMonths(months) {
      const valid = [...new Set((months || []).filter(item => /^\d{4}-\d{2}$/.test(String(item))))].sort();
      return valid.length ? valid : [this.getCurrentJalaliMonth()];
    },
    autoSetAppointmentStatus(row) {
      if (!row || String(row.status || '').trim()) return;
      const hasName = String(row.lastname || '').trim().length > 0;
      const hasPhone = String(row.phone || '').replace(/\D/g, '').length >= 10;
      if (hasName && hasPhone) row.status = 'وقت داده شد';
    },

    isWaitingSlotAppointment(row) {
      return isWaitingSlotStatus(row?.status);
    },

    pinTableRowInFilters(row) {
      const rowId = row?._rowId;
      if (!rowId || this.pinnedFilterRowIds?.[rowId]) return;
      this.pinnedFilterRowIds = { ...this.pinnedFilterRowIds, [rowId]: true };
    },

    unpinTableRowFromFilters(row) {
      const rowId = row?._rowId;
      if (!rowId || !this.pinnedFilterRowIds?.[rowId]) return;
      const next = { ...this.pinnedFilterRowIds };
      delete next[rowId];
      this.pinnedFilterRowIds = next;
    },

    isTableRowPinnedInFilters(row) {
      const rowId = row?._rowId;
      return Boolean(rowId && this.pinnedFilterRowIds?.[rowId]);
    },

    markRowSaveFailed(row) {
      const rowId = row?._rowId;
      if (!rowId) return;
      if (!this.failedSaveRowIds?.[rowId]) {
        this.failedSaveRowIds = { ...this.failedSaveRowIds, [rowId]: true };
      }
      this.pinTableRowInFilters(row);
    },

    clearRowSaveFailed(row) {
      const rowId = row?._rowId;
      if (!rowId || !this.failedSaveRowIds?.[rowId]) return;
      const next = { ...this.failedSaveRowIds };
      delete next[rowId];
      this.failedSaveRowIds = next;
    },

    isRowSaveFailed(row) {
      const rowId = row?._rowId;
      return Boolean(rowId && this.failedSaveRowIds?.[rowId]);
    },

    isTableRowActivelyEdited(row) {
      const rowId = row?._rowId;
      if (!rowId) return false;
      return (
        this.editingPatientNameRowId === rowId
        || this.activeServicePopup === rowId
        || this.tablePatientSearchRowId === rowId
        || this.tablePhoneSearchRowId === rowId
        || this.activeFinancialRow === rowId
        || this.activeRowActionMenu === rowId
      );
    },

    shouldKeepRowVisibleInActiveFilters(row, options = {}) {
      if (options?.forSearch || !row) return false;
      if (this.isRowSaveFailed(row)) return true;
      if (this.isTableRowPinnedInFilters(row)) return true;
      if (this.isTableRowActivelyEdited(row)) return true;
      if (!row.appointmentId && this.rowHasAppointment(row)) return true;
      return false;
    },

    prunePinnedFilterRows() {
      const pinnedKeys = Object.keys(this.pinnedFilterRowIds || {});
      if (!pinnedKeys.length) return;
      const rowsById = new Map();
      (this.days || []).forEach(day => {
        (day?.rows || []).forEach(row => {
          if (row?._rowId) rowsById.set(String(row._rowId), row);
        });
      });
      const next = {};
      pinnedKeys.forEach(key => {
        const row = rowsById.get(String(key));
        if (!row) return;
        const keep = this.isRowSaveFailed(row)
          || this.isTableRowActivelyEdited(row)
          || (!row.appointmentId && this.rowHasAppointment(row));
        if (keep) next[key] = true;
      });
      this.pinnedFilterRowIds = next;
    },

    resetTableFilterVisibilityTracking() {
      this.pinnedFilterRowIds = {};
      this.failedSaveRowIds = {};
      if (this._tableRowAutoDefaults) this._tableRowAutoDefaults.clear();
    },

    activeTableFilterDefaults() {
      const defaults = resolveActiveTableFilterDefaults({
        bookingRootSectionFilter: this.bookingRootSectionFilter,
        bookingServiceFilter: this.bookingServiceFilter,
        bookingResourceFilter: this.bookingResourceFilter,
        bookingResourceOptions: this.bookingResourceOptions,
        selectedServiceSections: this.selectedServiceSections,
        selectedServiceSubsections: this.selectedServiceSubsections,
        selectedServiceDoctors: this.selectedServiceDoctors,
        selectedServiceConsultants: this.selectedServiceConsultants,
        doctors: this.doctors,
        staff: this.staff,
        rootSectionIdFor: sectionId => this.rootSectionIdFor(sectionId),
      });
      if (defaults.subsectionId) {
        defaults.subsectionId = String(
          this.bookingSectionsForFilters(defaults.rootSectionId, defaults.subsectionId)[0]?.id
          || defaults.subsectionId
        );
      }
      return defaults;
    },

    applyTableFilterDefaultsToNewRow(row) {
      if (!row || row.appointmentId) return null;
      const defaults = this.activeTableFilterDefaults();
      const applied = applyFilterDefaultsToNewTableRow(row, defaults, {
        createEmptyServiceLine: () => this.createEmptyAppointmentRow().services[0],
      });
      if (applied && row._rowId) {
        if (!this._tableRowAutoDefaults) this._tableRowAutoDefaults = new Map();
        const existing = this._tableRowAutoDefaults.get(row._rowId) || {};
        this._tableRowAutoDefaults.set(row._rowId, { ...existing, ...applied });
      }
      return applied;
    },

    revertTableRowAutoDefaults(row) {
      const rowId = row?._rowId;
      if (!rowId || !this._tableRowAutoDefaults) return false;
      const applied = this._tableRowAutoDefaults.get(rowId);
      if (!applied) return false;
      const reverted = revertAutoAppliedTableRowDefaults(row, applied);
      this._tableRowAutoDefaults.delete(rowId);
      return reverted;
    },

    clearTableRowAutoDefaults(row) {
      const rowId = row?._rowId;
      if (rowId && this._tableRowAutoDefaults) {
        this._tableRowAutoDefaults.delete(rowId);
      }
    },

    async retryFailedRowSave(row) {
      if (!row) return false;
      this.saveRetryCount = 0;
      this.pinTableRowInFilters(row);
      return await this.persistDirectAppointment(row, true);
    },

    onPatientNameFocus(row) {
      // ذخیرهٔ خودکار در حین تایپ به ردیف جدید شناسهٔ نوبت می‌دهد؛ بدون این
      // خط، فیلد نام وسط تایپ به متن ثابت تبدیل می‌شد و لیست جست‌وجو بسته می‌شد.
      this.editingPatientNameRowId = row?._rowId || null;
      this.searchTablePatients(row);
    },

    onPatientNameInput(row) {
      if (!String(row?.lastname || '').trim()) {
        this.hideAvatarPreview();
        row.profileThumbnailUrl = '';
        row.profilePhotoUrl = '';
        row.hasPatientFile = false;
        row.patientFileComplete = false;
        row.patientId = null;
        row.patientOutstandingDebt = 0;
        row.walletBalance = 0;
        row.customerLevel = 'silver';
        if (!row.appointmentId) {
          this.revertTableRowAutoDefaults(row);
          if (!this.rowHasAppointment(row)) {
            this.clearRowSaveFailed(row);
            this.unpinTableRowFromFilters(row);
          }
        }
      } else {
        this.pinTableRowInFilters(row);
        if (!row.appointmentId) {
          this.applyTableFilterDefaultsToNewRow(row);
        }
      }
      this.autoSetAppointmentStatus(row);
      this.searchTablePatients(row);
      this.saveData();
    },

    patientSearchIdentityText(patient) {
      const parts = [];
      if (patient?.file_number) parts.push(`پرونده ${patient.file_number}`);
      if (patient?.national_id) parts.push(`کد ملی ${patient.national_id}`);
      return parts.join(' · ') || 'بدون شناسه پرونده';
    },

    patientPhoneSearchIdentityText(patient) {
      const parts = [];
      if (patient?.phone) parts.push(this.displayPatientPhone(patient.phone));
      if (patient?.file_number) parts.push(`پرونده ${patient.file_number}`);
      return parts.join(' · ') || 'بدون شماره';
    },

    bookingPatientSearchParams(query) {
      const term = String(query || '').trim();
      if (term.length < 2) return null;
      return { q: term, limit: 50 };
    },

    bookingPatientPhoneSearchParams(query) {
      const digits = this.normalizePhoneDigits(query);
      if (digits.length < 3) return null;
      return { phone: digits, limit: 50 };
    },

    searchTablePatients(row) {
      clearTimeout(this.tablePatientSearchTimer);
      const query = String(row?.lastname || '').trim();
      const rowId = row?._rowId;
      const requestId = ++this.tablePatientSearchRequest;
      const params = this.bookingPatientSearchParams(query);

      if (!rowId || !params) {
        this.tablePatientSearchRowId = null;
        this.tablePatientSearchResults = [];
        this.tablePatientSearchLoading = false;
        return;
      }

      this.tablePatientSearchRowId = rowId;
      this.tablePatientSearchTimer = setTimeout(async () => {
        if (requestId !== this.tablePatientSearchRequest || this.tablePatientSearchRowId !== rowId) return;
        this.tablePatientSearchLoading = true;
        try {
          const { data } = await axios.get('/api/patients/search', { params });
          if (requestId !== this.tablePatientSearchRequest || this.tablePatientSearchRowId !== rowId) return;
          this.tablePatientSearchResults = Array.isArray(data) ? data : [];
        } catch (error) {
          if (requestId !== this.tablePatientSearchRequest) return;
          console.error('خطا در جست‌وجوی بیمار جدول', error);
          this.tablePatientSearchResults = [];
        } finally {
          if (requestId === this.tablePatientSearchRequest) this.tablePatientSearchLoading = false;
        }
      }, 250);
    },

    onTablePhoneInput(row) {
      if (!row) return;
      if (String(row.phone || '').trim()) {
        this.pinTableRowInFilters(row);
      }
      this.autoSetAppointmentStatus(row);
      this.searchTablePatientsByPhone(row);
    },

    searchTablePatientsByPhone(row) {
      clearTimeout(this.tablePhoneSearchTimer);
      const rowId = row?._rowId;
      const requestId = ++this.tablePhoneSearchRequest;
      const params = this.bookingPatientPhoneSearchParams(row?.phone);

      if (!rowId || !params) {
        this.tablePhoneSearchRowId = null;
        this.tablePhoneSearchResults = [];
        this.tablePhoneSearchLoading = false;
        return;
      }

      this.tablePhoneSearchRowId = rowId;
      this.tablePhoneSearchTimer = setTimeout(async () => {
        if (requestId !== this.tablePhoneSearchRequest || this.tablePhoneSearchRowId !== rowId) return;
        this.tablePhoneSearchLoading = true;
        try {
          const { data } = await axios.get('/api/patients/search', { params });
          if (requestId !== this.tablePhoneSearchRequest || this.tablePhoneSearchRowId !== rowId) return;
          this.tablePhoneSearchResults = Array.isArray(data) ? data : [];
        } catch (error) {
          if (requestId !== this.tablePhoneSearchRequest) return;
          console.error('خطا در جست‌وجوی شماره بیمار جدول', error);
          this.tablePhoneSearchResults = [];
        } finally {
          if (requestId === this.tablePhoneSearchRequest) this.tablePhoneSearchLoading = false;
        }
      }, 250);
    },

    onTablePhoneBlur(row) {
      setTimeout(() => {
        if (this.tablePhoneSearchRowId === row?._rowId) {
          this.tablePhoneSearchRequest += 1;
          clearTimeout(this.tablePhoneSearchTimer);
          this.tablePhoneSearchRowId = null;
          this.tablePhoneSearchResults = [];
          this.tablePhoneSearchLoading = false;
        }
        this.fillPatientByPhone(row);
      }, 120);
    },

    async selectTablePhonePatient(row, patient) {
      this.tablePhoneSearchRequest += 1;
      clearTimeout(this.tablePhoneSearchTimer);
      this.pinTableRowInFilters(row);
      if (!row?.appointmentId) {
        this.applyTableFilterDefaultsToNewRow(row);
      }
      this.applyPatientToAppointment(row, patient);
      this.tablePhoneSearchRowId = null;
      this.tablePhoneSearchResults = [];
      this.tablePhoneSearchLoading = false;
      await this.persistDirectAppointment(row);
    },

    closeTablePatientSearch(row) {
      setTimeout(() => {
        if (this.tablePatientSearchRowId === row?._rowId) this.tablePatientSearchRowId = null;
      }, 120);
    },

    rowNeedsPatientFile(row) {
      if (!row || !this.rowHasAppointment(row)) return false;
      if (row.hasPatientFile) return false;
      return !String(row.fileNumber || '').trim();
    },

    splitAppointmentPatientName(value) {
      const parts = String(value || '').trim().split(/\s+/).filter(Boolean);
      if (parts.length < 2) return { first_name: parts[0] || '', last_name: '' };
      return { first_name: parts[0], last_name: parts.slice(1).join(' ') };
    },

    async openCreatePatientFile(row) {
      if (!this.rowNeedsPatientFile(row)) return;
      if (!this.permissions.includes('patients.create') && !this.permissions.includes('patients.view')) {
        await Swal.fire({ icon: 'info', title: 'دسترسی تشکیل پرونده ندارید', confirmButtonText: 'متوجه شدم' });
        return;
      }
      if (!row.appointmentId) await this.persistDirectAppointment(row);
      const { first_name, last_name } = this.splitAppointmentPatientName(row.lastname);
      const phone = String(row.phone || '').trim();
      this.$emit('open-patient-profile', {
        create: true,
        appointmentId: row.appointmentId || null,
        first_name,
        last_name,
        gender: row.gender || '',
        phone: /[•*]/.test(phone) ? '' : phone,
        source: String(row.source || '').trim(),
      });
    },

    applyLinkedPatientFile(request) {
      if (!request?.appointmentId || !request?.patient) return;
      if (this.handledLinkedPatientFileAt === request.requestedAt) return;
      this.handledLinkedPatientFileAt = request.requestedAt;
      const groups = [this.days, ...Object.values(this.monthDaysCache || {})];
      for (const days of groups) {
        for (const day of days || []) {
          const row = (day.rows || []).find(item => Number(item.appointmentId) === Number(request.appointmentId));
          if (!row) continue;
          this.linkCreatedPatientFile(row, request.patient);
          if ((this.days || []).some(current => (current.rows || []).includes(row))) {
            this.persistDirectAppointment(row);
          }
          return;
        }
      }
    },

    linkCreatedPatientFile(row, patient) {
      const fileNumber = String(patient?.file_number || '').trim();
      if (fileNumber) row.fileNumber = fileNumber;
      row.hasPatientFile = true;
      if (patient?.id) row.patientId = patient.id;
      const name = `${patient?.first_name || ''} ${patient?.last_name || ''}`.trim();
      if (name) row.lastname = name;
      if (patient?.gender) row.gender = patient.gender;
      const phone = String(patient?.phone || '').trim();
      if (phone && !/[•*]/.test(phone)) row.phone = phone;
      const thumbnail = this.patientPhotoUrl(patient);
      const photo = this.patientOriginalPhotoUrl(patient);
      if (thumbnail) row.profileThumbnailUrl = thumbnail;
      if (photo) row.profilePhotoUrl = photo;
      if (patient?.customer_level) row.customerLevel = this.normalizeCustomerLevel(patient.customer_level);
      const source = String(patient?.source || '').trim();
      if (source) {
        row.source = source;
        this.calculateReferralRewardForRow(row);
      }
    },

    async selectTablePatient(row, patient) {
      this.tablePatientSearchRequest += 1;
      clearTimeout(this.tablePatientSearchTimer);
      this.pinTableRowInFilters(row);
      if (!row?.appointmentId) {
        this.applyTableFilterDefaultsToNewRow(row);
      }
      this.applyPatientToAppointment(row, patient);
      this.tablePatientSearchRowId = null;
      this.tablePatientSearchResults = [];
      await this.persistDirectAppointment(row);
    },
    openPatientProfileFromRow(row) {
      if (!row?.hasPatientFile) return;
      if (!this.can.has('patients.open')) return;

      const fileNumber = String(row?.fileNumber || "").trim();
      const phone = String(row?.phone || "").trim();
      if (!fileNumber && !phone) return;
      this.hideAvatarPreview();
      const url = new URL(window.location.href);
      url.search = '';
      url.hash = '';
      url.searchParams.set('openPatientProfile', '1');
      if (fileNumber) url.searchParams.set('file_number', fileNumber);
      if (phone) url.searchParams.set('phone', phone);
      window.open(url.toString(), '_blank', 'noopener,noreferrer');
    },

    async loadPatientProfileAppointments(page = 1) {
      if (!this.patientProfileHistoryParams || this.patientProfileHistoryLoading) return;
      this.patientProfileHistoryLoading = true;

      try {
        const params = new URLSearchParams(this.patientProfileHistoryParams);
        params.set("page", String(page));
        params.set("per_page", String(this.patientProfileHistoryPerPage));
        const { data } = await axios.get(`/api/appointments/patient-history?${params.toString()}`);
        const rows = Array.isArray(data?.data) ? data.data : [];
        this.patientProfileAppointments = page === 1
          ? rows
          : [...this.patientProfileAppointments, ...rows];
        this.patientProfileHistoryPage = Number(data?.page || page);
        this.patientProfileTotalAppointments = Number(data?.total || this.patientProfileAppointments.length);
        this.patientProfileHasMore = Boolean(data?.has_more);
      } catch (error) {
        console.error(error);
        if (!this.patientProfileAppointments.length) {
          this.patientProfileError = "دریافت سوابق پرونده انجام نشد.";
        }
      } finally {
        this.patientProfileHistoryLoading = false;
      }
    },

    async loadPatientProfileMedia(patientId) {
      if (!patientId) return;
      this.patientProfileMediaLoading = true;
      try {
        const { data } = await axios.get(`/api/patients/${patientId}/media`, { params: { all: 1 } });
        this.patientProfileMedia = Array.isArray(data?.media) ? data.media : [];
      } catch (error) {
        console.error(error);
      } finally {
        this.patientProfileMediaLoading = false;
      }
    },

    patientProfileFallbackFromRow(row) {
      const [firstName, ...lastNameParts] = String(row?.lastname || "").trim().split(/\s+/).filter(Boolean);
      return {
        id: row?.patientId || null,
        first_name: firstName || row?.lastname || "",
        last_name: lastNameParts.join(" "),
        name: row?.lastname || "",
        phone: row?.phone || "",
        file_number: row?.fileNumber || "",
        gender: row?.gender || "",
        profile_thumbnail_url: row?.profileThumbnailUrl || "",
        profile_photo_url: row?.profilePhotoUrl || "",
        avatar_url: row?.profileThumbnailUrl || row?.profilePhotoUrl || "",
        wallet_balance: row?.walletBalance || 0,
        outstanding_debt: row?.patientOutstandingDebt || 0,
        customer_level: row?.customerLevel || "silver",
        patient_history: "",
        medical_history: "",
      };
    },

    closePatientProfileModal() {
      this.patientProfileModalOpen = false;
      this.patientProfileLoading = false;
      this.patientProfileError = "";
      this.patientProfileHistoryLoading = false;
    },

    patientProfileName(patient) {
      return [patient?.first_name, patient?.last_name].filter(Boolean).join(" ").trim() || patient?.name || "مراجعه‌کننده";
    },

    patientProfilePhotoUrl(patient) {
      return patient?.avatar_url || patient?.profile_thumbnail_url || patient?.profile_photo_url || "";
    },

    formatPatientProfileDate(value) {
      if (!value) return "-";
      const normalized = String(value).trim();
      return normalized.replace(/-/g, "/");
    },

    profileServiceText(item) {
      const services = Array.isArray(item?.services) ? item.services : [];
      const names = services.flatMap(service => [
        service?.name,
        ...(Array.isArray(service?.addons) ? service.addons.map(addon => addon?.name) : [])
      ]).filter(Boolean);
      return names.join("، ") || "-";
    },

    profileAppointmentTeam(item) {
      const names = (Array.isArray(item?.services) ? item.services : [])
        .flatMap(service => [service?.doctor, service?.consultant])
        .filter(Boolean);
      return [...new Set(names)].join("، ") || "-";
    },

    isEmptyAppointmentRow(row) {
      return !this.rowHasAppointment(row);
    },

    openDailyReport(day) {
      this.activeDailyReport = {
        day,
        stats: this.buildDailyReportStats(day)
      };
      this.dailyReportModalOpen = true;
    },

    closeDailyReport() {
      this.dailyReportModalOpen = false;
      this.activeDailyReport = null;
    },

    appointmentStatusChartColor(status) {
      return sharedAppointmentStatusChartColor(status);
    },

    appointmentDoneChartColor(done) {
      const d = String(done || "").trim();
      switch (d) {
        case "انجام شد":
          return "#c8e6c9";
        case "انجام نشد":
          return "#ffcdd2";
        case "ترمیم":
          return "#e1bee7";
        case "انتقال":
          return "#bbdefb";
        case "مشاوره":
          return "#eeeeee";
        default:
          return "#94a3b8";
      }
    },

    dailyReportKpiStyle(status) {
      const color = this.appointmentStatusChartColor(status);
      const key = normalizeAppointmentStatusName(status);
      const lightTextByStatus = {
        "وقت داده شد": "#1e3a8a",
        "آمد": "#14532d",
        "در انتظار وقت": "#713f12",
        "پاسخ نداد": "#7f1d1d",
        "پیگیری": "#1e3a8a",
      };
      return {
        borderColor: color,
        background: color,
        color: lightTextByStatus[key] || "#fff",
        "--daily-kpi-bar": color
      };
    },

    dailyReportDoneKpiStyle(done) {
      const color = this.appointmentDoneChartColor(done);
      return {
        borderColor: color,
        background: color,
        color: "#14532d",
        "--daily-kpi-bar": color
      };
    },

    advertisingSourceIcon(label) {
      const key = String(label || "").trim().toLocaleLowerCase("fa-IR");
      const match = (this.sourceOptions || []).find(src =>
        String(src?.name || "").trim().toLocaleLowerCase("fa-IR") === key
      );
      return String(match?.icon || "").trim() || "📣";
    },

    dailyReportCommissionBucket() {
      return {
        label: "",
        count: 0,
        amount: 0,
        commissionAmount: 0,
        percentSum: 0,
        percentSamples: 0,
        fixedOnly: true
      };
    },

    accumulateDailyReportCommission(map, label, amount, commissionAmount, percent) {
      const key = String(label || "").trim() || "نامشخص";
      const current = map.get(key) || this.dailyReportCommissionBucket();
      current.label = key;
      current.count += 1;
      current.amount += Number(amount || 0);
      current.commissionAmount += Number(commissionAmount || 0);
      if (percent === null || percent === undefined || percent === "") {
        current.fixedOnly = current.fixedOnly && current.percentSamples === 0;
      } else {
        current.percentSum += Number(percent) || 0;
        current.percentSamples += 1;
        current.fixedOnly = false;
      }
      map.set(key, current);
    },

    formatDailyReportCommissionLabel(item) {
      if (item.percentSamples > 0) {
        const avg = item.percentSum / item.percentSamples;
        return `${avg.toLocaleString("fa-IR", { maximumFractionDigits: 1 })}٪`;
      }
      if (item.commissionAmount > 0 && item.amount > 0) {
        return `${((item.commissionAmount / item.amount) * 100).toLocaleString("fa-IR", { maximumFractionDigits: 1 })}٪`;
      }
      return item.commissionAmount > 0 ? "ثابت" : "—";
    },

    buildDailyReportStats(day) {
      const rows = (day?.rows || []).filter(row => !this.isEmptyAppointmentRow(row));
      const statusMap = new Map();
      const sourceMap = new Map();
      const doctorMap = new Map();
      const consultantMap = new Map();
      const doneMap = new Map();
      const sectionMap = new Map();

      const increment = (map, label, amount = 0, extra = {}) => {
        const key = String(label || "").trim() || "نامشخص";
        const current = map.get(key) || { label: key, count: 0, amount: 0, ...extra };
        current.count += 1;
        current.amount += amount;
        Object.keys(extra).forEach(field => {
          if (typeof extra[field] === "number") current[field] = (current[field] || 0) + extra[field];
          else if (!(field in current) || current[field] == null) current[field] = extra[field];
        });
        map.set(key, current);
      };

      rows.forEach(row => {
        const statusLabel = String(row.status || "").trim() || "بدون وضعیت";
        increment(statusMap, statusLabel, 0, { color: this.appointmentStatusChartColor(statusLabel) });

        const sourceLabel = String(row.source || "").trim() || "بدون منبع";
        increment(sourceMap, sourceLabel, 0, { icon: this.advertisingSourceIcon(sourceLabel) });

        const doneLabel = String(row.done || "").trim();
        if (doneLabel) {
          increment(doneMap, doneLabel, 0, { color: this.appointmentDoneChartColor(doneLabel) });
        }

        if (!this.isCompletedRow(row)) return;

        // درآمد فقط سهم پرداخت‌شده است؛ سود کلینیک هم مثل سود روز فقط با پرداخت ثبت‌شده.
        const incomeRatio = this.appointmentIncomeRatio(row);
        const profitReady = this.appointmentCommissionsReady(row);
        this.expandedServices(row)
          .filter(service => service.name)
          .forEach(service => {
            const item = this.getServiceData(service);
            const cc = Number(service.cc || 0);
            const saleAmount = this.serviceNetAmount(service, this.serviceLinePrice(service));
            const amount = saleAmount * incomeRatio;
            const materialCost = item ? Number(item.price || 0) * Math.max(cc, 0) : 0;
            const doctor = this.serviceDoctor(service, row);
            const consultant = this.serviceConsultant(service, row);
            const doctorCommission = this.serviceCommission(doctor, "doctor", row, service, item, cc);
            const staffCommission = this.serviceCommission(consultant, "staff", row, service, item, cc);
            const clinicProfit = profitReady ? saleAmount - materialCost - doctorCommission - staffCommission : 0;

            if (service.doctor) {
              this.accumulateDailyReportCommission(
                doctorMap,
                service.doctor,
                amount,
                doctorCommission,
                this.resourceCustomerPercent(doctor, row)
              );
            }
            if (service.consultant) {
              this.accumulateDailyReportCommission(
                consultantMap,
                service.consultant,
                amount,
                staffCommission,
                this.resourceCustomerPercent(consultant, row)
              );
            }

            const sectionId = String(
              service.rootSectionId
              || this.rootSectionIdFor(service.sectionId || service.section_id || this.sectionIdForService(service.name, row))
              || ""
            );
            const section = (this.serviceSections || []).find(entry => String(entry.id) === sectionId);
            const sectionLabel = section?.name || "بدون بخش";
            increment(sectionMap, sectionLabel, amount, { clinicProfit });
          });
      });

      const sortByCount = items => [...items.values()].sort((a, b) => b.count - a.count || b.amount - a.amount);
      const statusItems = sortByCount(statusMap).map(item => ({
        ...item,
        color: item.color || this.appointmentStatusChartColor(item.label)
      }));
      const sourceItems = sortByCount(sourceMap).map(item => ({
        ...item,
        icon: item.icon || this.advertisingSourceIcon(item.label)
      }));
      const doneItems = sortByCount(doneMap).map(item => ({
        ...item,
        color: item.color || this.appointmentDoneChartColor(item.label)
      }));
      const finalizeStaff = items => sortByCount(items).map(item => ({
        ...item,
        commissionLabel: this.formatDailyReportCommissionLabel(item)
      }));

      return {
        totalAppointments: rows.length,
        scheduledCount: rows.filter(row => this.isScheduledRow(row)).length,
        canceledCount: rows.filter(row => this.isCanceledRow(row)).length,
        doneCount: rows.filter(row => this.isCompletedRow(row)).length,
        statusItems,
        sourceItems,
        doneItems,
        doctorItems: finalizeStaff(doctorMap),
        consultantItems: finalizeStaff(consultantMap),
        sectionItems: sortByCount(sectionMap),
        maxSourceCount: Math.max(1, ...sourceItems.map(item => item.count), 1),
        maxDoneCount: Math.max(1, ...doneItems.map(item => item.count), 1)
      };
    },

    isScheduledRow(row) {
      const status = normalizeAppointmentStatusName(row?.status);
      if (isWaitingSlotStatus(status)) return false;
      return status === "وقت داده شد" || status.includes("وقت داده") || (!!row?.time && !this.isCanceledRow(row) && !isWaitingSlotStatus(row?.status));
    },

    isCanceledRow(row) {
      const status = String(row?.status || "").trim();
      return status.includes("کنسل") || status.includes("لغو") || status.includes("Ú©Ù†Ø³Ù„");
    },

    isCompletedRow(row) {
      const done = String(row?.done || "").trim();
      return done.includes("انجام شد") || done.includes("Ø§Ù†Ø¬Ø§Ù… Ø´Ø¯");
    },

    chartPercent(count, total) {
      const safeTotal = Math.max(Number(total || 0), 1);
      return Math.max(6, Math.round((Number(count || 0) / safeTotal) * 100));
    },

    timelineDayName(day) {
      return String(day?.dateLabel || "").split(" ")[0] || "-";
    },

    timelineDayDate(day) {
      const parts = String(day?.dateLabel || "").split(" ").slice(1).join(" ");
      return parts || day?.dayNum || "-";
    },

    timelineTimeLabel(row) {
      const start = String(row?.time || '').slice(0, 5);
      if (!start) return "بدون ساعت";
      const span = this.timelineSlotSpan(row);
      if (span <= 1 || this.isEmptyAppointmentRow(row)) return start;
      const duration = this.timelineAppointmentDurationMinutes(row);
      return `${start} تا ${this.timeFromMinutes(this.minutesFromTime(start) + duration)}`;
    },

    timelinePatientName(row) {
      if (String(row?.lastname || "").trim()) return row.lastname;
      if (this.isEmptyAppointmentRow(row)) return "";
      return "نوبت ثبت‌شده";
    },

    // کارت تایم‌لاین باید نام خدمت(های) ثبت‌شده را نشان دهد؛ تگ انبار جایگزین نام نیست.
    timelineServiceText(row) {
      const names = [...new Set(
        this.expandedServices(row)
          .map(service => String(service?.name || '').trim())
          .filter(Boolean)
      )];

      return names.length ? names.slice(0, 2).join("، ") : (row?.description || "بدون خدمت");
    },

    timelineCareTeam(row) {
      const names = this.expandedServices(row)
        .flatMap(service => [service.doctor, service.consultant])
        .filter(Boolean);

      return names.length ? names.slice(0, 2).join("، ") : "تیم درمان مشخص نشده";
    },

    timelineCardClass(row) {
      if (this.isEmptyAppointmentRow(row)) return "is-empty";

      const status = String(row?.status || "").trim();
      const canonical = normalizeAppointmentStatusName(status);
      if (canonical === WAITING_SLOT_STATUS || isWaitingSlotStatus(status)) return "is-waiting-slot";
      if (canonical === "انتقال داده شده" || status.includes("انتقال داده") || status.includes("انتقال روز")) return "is-transferred";
      if (status.includes("کنسل")) return "is-canceled";
      if (this.isCreditor(row)) return "is-creditor";
      if (this.isDebtor(row)) return "is-debtor";
      if (status.includes("آمد")) return "is-arrived";
      if (status.includes("پاسخ نداد")) return "is-no-answer";
      if (status.includes("پیگیری")) return "is-follow";
      if (canonical === "وقت داده شد" || status.includes("وقت داده")) return "is-booked";

      return "is-booked";
    },

    timelineSlotSpan(row) {
      if (!row || this.isEmptyAppointmentRow(row)) return 1;
      const baseInterval = Math.max(1, Number(this.clinicSchedule.interval_minutes || 15));
      const duration = Math.max(baseInterval, this.timelineAppointmentDurationMinutes(row));
      return Math.max(1, Math.min(24, Math.ceil(duration / baseInterval)));
    },

    timelineAppointmentDurationMinutes(row) {
      const manualDuration = Number(row?.durationMinutes || 0);
      if (manualDuration > 0) return manualDuration;
      return Math.max(1, Number(this.bookingDurationMinutesForRow(row) || this.clinicSchedule.interval_minutes || 15));
    },

    timelineNextEmptySlot(day, row) {
      if (!row?.appointmentId || this.isEmptyAppointmentRow(row) || !row.time) return null;
      const duration = this.timelineAppointmentDurationMinutes(row);
      const expectedTime = this.timeFromMinutes(this.minutesFromTime(row.time) + duration);
      return (day?.timelineRows || []).find(candidate =>
        this.isEmptyAppointmentRow(candidate) && String(candidate.time || '').slice(0, 5) === expectedTime
      ) || null;
    },

    async confirmTimelineSlotMerge(day, row) {
      const nextSlot = this.timelineNextEmptySlot(day, row);
      if (!nextSlot || this.timelineMergePendingId !== null) return;

      const confirmation = await Swal.fire({
        icon: 'question',
        title: 'ادغام با ساعت بعد؟',
        text: `آیا می‌خواهید این نوبت با ساعت ${String(nextSlot.time).slice(0, 5)} ادغام شود؟`,
        showCancelButton: true,
        confirmButtonText: 'بله، ادغام شود',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#2563eb'
      });
      if (!confirmation.isConfirmed) return;

      const interval = Math.max(1, Number(this.clinicSchedule.interval_minutes || 15));
      const currentDuration = this.timelineAppointmentDurationMinutes(row);
      this.timelineMergePendingId = row.appointmentId;
      try {
        const { data } = await axios.post(`/api/appointments/${row.appointmentId}/extend`, {
          lock_version: Number(row.lockVersion || 1),
          next_time: String(nextSlot.time).slice(0, 5),
          interval_minutes: interval,
          current_duration_minutes: currentDuration
        });
        const appointment = data?.appointment || {};
        row.durationMinutes = Number(appointment.duration_minutes || currentDuration + interval);
        row.lockVersion = Number(appointment.lock_version || row.lockVersion || 1);
        const rowIndex = (day.rows || []).indexOf(row);
        if (rowIndex >= 0) row._persistedStateFingerprint = this.appointmentRowStateFingerprint(day, row, rowIndex);
        delete this.monthAppointmentsCache[this.months[this.currentMonth]];
        await Swal.fire({
          icon: 'success',
          title: 'نوبت با ساعت بعد ادغام شد',
          text: `زمان نوبت اکنون ${this.timelineTimeLabel(row)} است.`,
          timer: 1300,
          showConfirmButton: false
        });
      } catch (error) {
        if (error?.response?.status === 409) await this.fetchData(true);
        await Swal.fire({
          icon: 'error',
          title: 'ادغام انجام نشد',
          text: error?.response?.data?.message || 'لطفاً دوباره تلاش کنید.'
        });
      } finally {
        this.timelineMergePendingId = null;
      }
    },

    timelineBookingCardStyle(row = null) {
      const style = {};
      const span = this.timelineSlotSpan(row);
      if (span > 1) {
        const slotWidth = 126;
        const slotGap = 8;
        style['--timeline-card-width'] = `${(slotWidth * span) + (slotGap * (span - 1))}px`;
      }
      return style;
    },

    focusTimelineRow(day, row) {
      if (!row?._rowId) return;

      this.appointmentView = "table";
      day.collapsed = false;
      this.forceDayRowsRendered(day);
      this.flashRowHighlight(row._rowId);

      this.$nextTick(() => {
        const element = document.getElementById(`row-${row._rowId}`);
        element?.scrollIntoView({ behavior: "smooth", block: "center" });
        element?.querySelector("input, select, button")?.focus();
      });
    },

    cloneTimelineRow(row) {
      const draft = JSON.parse(JSON.stringify(row || this.createEmptyAppointmentRow()));
      if (!Array.isArray(draft.services) || !draft.services.length) {
        draft.services = [{
          name: "",
          sectionId: "",
          rootSectionId: "",
          cc: "",
          doctor: "",
          consultant: "",
          discount: "",
          _lastSavedCc: 0,
          addons: []
        }];
      }
      draft.services = draft.services.map(service => ({
        name: service.name || "",
        inventory_id: this.stableInventoryIdForService(service),
        sectionId: service.sectionId || service.section_id || this.sectionIdForService(service.name, draft),
        rootSectionId: service.rootSectionId || service.root_section_id || this.rootSectionIdFor(service.sectionId || service.section_id || this.sectionIdForService(service.name, draft)),
        tags: Array.isArray(service.tags) ? [...service.tags] : [],
        cc: service.cc || "",
        doctor: service.doctor || "",
        consultant: service.consultant || "",
        discount: service.discount ? this.formatDisplayMoney(service.discount) : "",
        adjustment_mode: service.adjustment_mode || "discount",
        surcharge_for_doctor_commission: Boolean(service.surcharge_for_doctor_commission),
        ...this.serviceMeta(service),
        _lastSavedCc: service._lastSavedCc || 0,
        addons: Array.isArray(service.addons) ? service.addons.map(addon => ({ ...addon, discount: addon.discount ? this.formatDisplayMoney(addon.discount) : "", adjustment_mode: addon.adjustment_mode || "discount", surcharge_for_doctor_commission: Boolean(addon.surcharge_for_doctor_commission), discount_source: addon.discount_source || "shared" })) : []
      }));
      // اگر فقط بخش نوبت ذخیره شده باشد، ریشه را از serviceTypes به خدمت برگردان.
      const draftRoots = this.normalizeServiceSectionIds(draft.serviceTypes);
      if (draftRoots.length === 1) {
        draft.services.forEach(service => {
          if (!service.rootSectionId) service.rootSectionId = draftRoots[0];
        });
      }
      draft.timelineDoctors = Array.isArray(draft.timelineDoctors)
        ? draft.timelineDoctors.slice(0, 1)
        : [...new Set(draft.services.map(service => service.doctor).filter(Boolean))].slice(0, 1);
      // پزشک و مشاور در فرم تایم‌لاین برای هر خدمت جدا انتخاب می‌شود؛ مقدار
      // کلی نوبت فقط خدمت‌هایی را پر می‌کند که هنوز پزشک یا مشاور ندارند.
      if (draft.timelineDoctors[0]) {
        draft.services.forEach(service => { if (!String(service.doctor || '').trim()) service.doctor = draft.timelineDoctors[0]; });
      }
      draft.timelineConsultant = draft.timelineConsultant
        || draft.services.find(service => service.consultant)?.consultant
        || draft.consultant
        || '';
      if (draft.timelineConsultant) {
        draft.services.forEach(service => { if (!String(service.consultant || '').trim()) service.consultant = draft.timelineConsultant; });
      }
      draft.sendAppointmentSms = false;
      draft.sendInfoSms = false;
      draft.waitingForSlot = isWaitingSlotStatus(draft.status);
      return draft;
    },

    onTimelineWaitingSlotToggled() {
      const draft = this.activeTimelineDraft;
      if (!draft) return;
      if (draft.waitingForSlot) {
        draft.sendAppointmentSms = false;
        if (draft.appointmentSms === 'انتظار') draft.appointmentSms = '';
        draft.status = WAITING_SLOT_STATUS;
      } else if (isWaitingSlotStatus(draft.status) || !String(draft.status || '').trim()) {
        draft.status = 'وقت داده شد';
      }
    },

    openTimelineAppointmentModal(day, row) {
      // ساعت خالی فقط با «افزودن نوبت» تایم‌لاین باز می‌شود؛ نوبت ثبت‌شده بدون «تغییر اطلاعات» فقط‌خواندنی است.
      if (!this.rowHasAppointment(row) && !this.can.has('appointments.timeline.create')) return;
      // اول پوستهٔ مودال را باز کن تا کلیک «+» فوری دیده شود؛ پیش‌نویس سنگین را بعد از paint بساز.
      this.activeTimelineDay = day;
      this.activeTimelineRow = row;
      this.activeTimelineDraft = null;
      this.activeTimelineFollowup = null;
      this.activeTimelineCreatedInModal = false;
      this.timelineWizardStep = 1;
      this.timelineValidationErrors = {};
      this.timelinePhoneSearchOpen = false;
      this.timelinePhoneSearchResults = [];
      this.timelinePatientSearchOpen = false;
      this.timelinePatientSearchResults = [];
      this.timelineModalOpen = true;

      const rowRef = row;
      const dayRef = day;
      this.$nextTick(() => {
        if (!this.timelineModalOpen || this.activeTimelineRow !== rowRef) return;
        const draft = this.cloneTimelineRow(rowRef);
        const isNewAppointment = !this.rowHasAppointment(rowRef);
        if (this.pendingTimelineFollowup && isNewAppointment) {
          this.applyFollowupPrefillToDraft(draft, this.pendingTimelineFollowup);
          this.activeTimelineFollowup = this.pendingTimelineFollowup;
          this.pendingTimelineFollowup = null;
        }
        if (isNewAppointment) this.applyTimelineHeaderDefaults(draft);
        if (this.timelineModalOpen && this.activeTimelineRow === rowRef && this.activeTimelineDay === dayRef) {
          this.activeTimelineDraft = draft;
        }
      });
    },

    applyTimelineHeaderDefaults(draft) {
      if (!draft) return;

      const subsectionId = String(this.bookingServiceFilter || '').trim();
      const selectedRootSectionId = String(this.bookingRootSectionFilter || '').trim();
      if (subsectionId) {
        const rootSectionId = String(this.rootSectionIdFor(subsectionId) || subsectionId);
        draft.serviceTypes = [rootSectionId];
        if (!Array.isArray(draft.services) || !draft.services.length) {
          draft.services = [this.createEmptyAppointmentRow().services[0]];
        }
        draft.services[0].sectionId = this.bookingSectionsForFilters(rootSectionId, subsectionId)[0]?.id || subsectionId;
        draft.services[0].rootSectionId = rootSectionId;
      } else if (selectedRootSectionId) {
        draft.serviceTypes = [selectedRootSectionId];
        if (!Array.isArray(draft.services) || !draft.services.length) {
          draft.services = [this.createEmptyAppointmentRow().services[0]];
        }
        draft.services[0].rootSectionId = selectedRootSectionId;
      }

      const [resourceType, resourceId] = String(this.bookingResourceFilter || '').split(':');
      if (!resourceType || !resourceId) return;

      // The timeline resource may come directly from the booking configuration.
      // In that case it can have a valid display name even before/without a
      // matching entry in the general doctors/staff arrays. Preserve the exact
      // selected option name instead of dropping the selection while creating
      // the appointment.
      const selectedResource = this.bookingResourceOptions.find(option => option.value === this.bookingResourceFilter);

      if (resourceType === 'doctor') {
        const doctorName = selectedResource?.name
          || this.doctors.find(item => Number(item.id) === Number(resourceId))?.name
          || '';
        if (!doctorName) return;
        draft.timelineDoctors = [doctorName];
        draft.doctor = doctorName;
        if (draft.services?.[0]) draft.services[0].doctor = doctorName;
        return;
      }

      const staffName = selectedResource?.name
        || this.staff.find(item => Number(item.id) === Number(resourceId))?.name
        || '';
      if (!staffName) return;
      draft.timelineConsultant = staffName;
      draft.consultant = staffName;
      if (draft.services?.[0]) draft.services[0].consultant = staffName;
    },

    openNewTimelineAppointment(day, afterRow = null) {
      if (!this.canCreateBookingOnDay(day)) {
        Swal.fire({
          icon: 'info',
          title: 'این روز کاری غیرفعال است',
          text: 'برای نوبت جدید فقط روزهایی که در «تنظیمات داخلی ← برنامه نوبت‌دهی» فعال هستند باز هستند. نوبت‌های قبلی این روز حفظ می‌شوند.',
          confirmButtonText: 'باشه'
        });
        return;
      }
      // ردیف را فعلاً به جدول روز اضافه نکن؛ باز شدن مودال را با رندر دوبارهٔ تایم‌لاین قفل نکن.
      const newRow = this.createEmptyAppointmentRow();
      this.activeTimelineInsertAfterRowId = afterRow?._rowId || null;
      this.openTimelineAppointmentModal(day, newRow);
      this.activeTimelineCreatedInModal = true;
    },

    closeTimelineModal(keepRow = false) {
      if (this.timelineSaving) return;
      this.timelineTransferMode = false;
      this.timelineTransferRequest++;
      this.timelineTransferError = "";
      if (!keepRow && this.activeTimelineCreatedInModal && this.activeTimelineDay && this.activeTimelineRow) {
        const index = this.activeTimelineDay.rows.findIndex(row => row._rowId === this.activeTimelineRow._rowId);
        if (index >= 0 && !this.rowHasAppointment(this.activeTimelineRow)) {
          this.activeTimelineDay.rows.splice(index, 1);
        }
      }
      this.timelineModalOpen = false;
      this.timelineWizardStep = 1;
      this.activeTimelineDay = null;
      this.activeTimelineRow = null;
      this.activeTimelineDraft = null;
      this.activeTimelineFollowup = null;
      this.activeTimelineCreatedInModal = false;
      this.activeTimelineInsertAfterRowId = null;
      this.timelineValidationErrors = {};
      this.timelinePhoneSearchOpen = false;
      this.timelinePhoneSearchResults = [];
    },

    setTimelineWizardStep(step) {
      const next = Math.max(1, Math.min(4, Number(step) || 1));
      this.timelineWizardStep = next;
      this.timelinePatientSearchOpen = false;
      this.timelinePhoneSearchOpen = false;
    },

    goTimelineWizardPrev() {
      if (this.timelineWizardStep <= 1) return;
      this.setTimelineWizardStep(this.timelineWizardStep - 1);
    },

    goTimelineWizardNext() {
      if (this.timelineWizardStep >= 4) return;
      this.setTimelineWizardStep(this.timelineWizardStep + 1);
    },

    skipTimelineWizardStep() {
      // رد کردن فقط جلو می‌رود؛ دادهٔ واردشده روی پیش‌نویس می‌ماند و اعتبارسنجی فقط در ثبت نهایی است.
      this.goTimelineWizardNext();
    },

    focusTimelineWizardOnErrors() {
      const errors = this.timelineValidationErrors || {};
      if (errors.time || errors.lastname || errors.phone) {
        this.setTimelineWizardStep(1);
        return;
      }
      if (errors.serviceTypes) {
        this.setTimelineWizardStep(2);
      }
    },

    raiseTimelineTimePicker(pickerVm = null) {
      const raise = () => {
        const picker = pickerVm?.$refs?.picker || document.querySelector("body > .vpd-wrapper:last-of-type") || document.querySelector(".vpd-wrapper");
        if (!picker) return;
        picker.classList.add("timeline-time-picker-layer");
        picker.style.setProperty("z-index", "2147483646", "important");
        picker.style.setProperty("position", "fixed", "important");
        const container = picker.querySelector(".vpd-container");
        if (container) {
          container.style.setProperty("z-index", "2147483646", "important");
        }
      };
      this.$nextTick(raise);
      setTimeout(raise, 0);
      setTimeout(raise, 50);
    },

    applyFollowupPrefillToDraft(draft, followup) {
      if (!draft || !followup) return;
      draft.lastname = followup.fullName || draft.lastname || "";
      draft.phone = followup.phone || draft.phone || "";
      draft.gender = followup.gender || draft.gender || "";
      draft.source = followup.source || followup.campaignSource || followup.sourceName || draft.source || "";
      draft.consultant = followup.consultant || draft.consultant || "";
      draft.timelineConsultant = followup.consultant || draft.timelineConsultant || "";
      if (draft.timelineConsultant) {
        (draft.services || []).forEach(service => { if (!String(service.consultant || '').trim()) service.consultant = draft.timelineConsultant; });
      }
      if (followup.avatarUrl && !draft.profileThumbnailUrl && !draft.profilePhotoUrl) {
        draft.profileThumbnailUrl = followup.avatarUrl;
        draft.profilePhotoUrl = followup.avatarUrl;
      }
      const interestLabels = { 1: "کم", 2: "متوسط", 3: "زیاد", ok: "وقت داده شد" };
      const followupDetails = [
        followup.description,
        followup.campaignTitle ? `کمپین: ${followup.campaignTitle}` : "",
        followup.campaignSource || followup.sourceName ? `منبع کمپین: ${followup.campaignSource || followup.sourceName}` : "",
        followup.contactDate ? `تاریخ تماس: ${followup.contactDate}` : "",
        followup.contactTime ? `ساعت تماس: ${followup.contactTime}` : "",
        followup.followUpDate ? `تاریخ پیگیری: ${followup.followUpDate}` : "",
        followup.status ? `وضعیت پیگیری: ${followup.status}` : "",
        followup.interest ? `درجه تمایل: ${interestLabels[followup.interest] || followup.interest}` : "",
        followup.reason ? `علت عدم تبدیل: ${followup.reason}` : "",
        Array.isArray(followup.landingSms) && followup.landingSms.length ? `لندینگ‌ها: ${followup.landingSms.join("، ")}` : "",
      ].filter(Boolean);
      draft.description = [draft.description, ...followupDetails]
        .filter(Boolean)
        .filter((item, index, items) => items.indexOf(item) === index)
        .join(" | ");
      draft.status = draft.status || "وقت داده شد";
      // تا وقتی نوبت قبلی با خدمت و پرداخت ثبت‌شده نباشد مشتری جدید می‌ماند.
      draft.newCustomer = true;
    },

    timelineDayGregorianDate(day) {
      const month = this.months[this.currentMonth] || moment().format("jYYYY-jMM");
      const date = moment(`${month}-${String(day?.dayNum || 1).padStart(2, "0")}`, "jYYYY-jMM-jDD", true);
      return date.isValid() ? date.format("YYYY-MM-DD") : "";
    },

    onTimelineServiceSectionChanged() {
      const service = this.primaryTimelineService;
      if (service.name && !this.serviceOptionsFor(service, this.activeTimelineDraft).includes(service.name)) {
        service.name = "";
        service.cc = "";
        service.addons = [];
      }
      this.calculateRowAmount(this.activeTimelineDraft);
    },

    /** Enter on name/phone/file: next wizard step, or submit on the final step. */
    submitTimelineModalOnEnter() {
      if (this.timelineSaving) return;
      if (this.timelineDraftReadonly && !this.timelineTransferMode) return;
      if (this.timelineTransferMode) return this.saveTimelineModal();
      if (this.timelineWizardStep < 4) {
        this.goTimelineWizardNext();
        return;
      }
      return this.saveTimelineModal();
    },

    async saveTimelineModal() {
      if (this.timelineTransferMode) return this.saveAppointmentTransfer();
      if (this.timelineSaving) return;
      if (!this.activeTimelineDay || !this.activeTimelineRow || !this.activeTimelineDraft) {
        await Swal.fire({
          icon: 'warning',
          title: 'نوبت آماده ثبت نیست',
          text: 'پنجرهٔ نوبت ناقص است. آن را ببندید و دوباره باز کنید، سپس ثبت کنید.',
          confirmButtonText: 'باشه',
        });
        return;
      }
      const draft = this.activeTimelineDraft;
      if (!this.validateTimelineDraft(draft)) {
        this.focusTimelineWizardOnErrors();
        await Swal.fire({ icon:'warning', title:'اطلاعات نوبت کامل نیست', text:this.timelineValidationSummary || 'لطفا فیلدهای اجباری را کامل کنید.' });
        return;
      }
      // پزشک و مشاور فقط داخل هر خدمت انتخاب می‌شوند؛ پزشک و مشاور کلی نوبت
      // از اولین خدمتی گرفته می‌شود که آن را دارد.
      const serviceDoctors = [...new Set((draft.services || []).map(service => String(service.doctor || '').trim()).filter(Boolean))];
      const serviceConsultants = [...new Set((draft.services || []).map(service => String(service.consultant || '').trim()).filter(Boolean))];
      const doctors = serviceDoctors.slice(0, 1);
      const consultant = serviceConsultants[0] || '';
      if (draft.waitingForSlot) {
        draft.status = WAITING_SLOT_STATUS;
        draft.sendAppointmentSms = false;
        if (draft.appointmentSms === 'انتظار') draft.appointmentSms = '';
      } else {
        draft.status = (!String(draft.status || '').trim() || isWaitingSlotStatus(draft.status))
          ? 'وقت داده شد'
          : draft.status;
      }
      draft.doctor = doctors.join('، ');
      draft.consultant = consultant;
      draft.timelineDoctors = doctors;
      draft.timelineConsultant = consultant;

      // بعد از تازه‌سازی ماه/realtime ممکن است ردیف مودال از this.days جدا شده باشد.
      if (!this.reattachTimelineRowToSchedule()) {
        await Swal.fire({
          icon: 'warning',
          title: 'نوبت روی صفحه به‌روز نیست',
          text: 'لیست نوبت‌ها تازه شده است. پنجره را ببندید و دوباره نوبت را باز کنید، سپس ثبت کنید.',
          confirmButtonText: 'باشه',
        });
        return;
      }

      const timelineOccupants = this.slotOccupants(this.activeTimelineDay, draft, this.activeTimelineRow);
      const timelineKey = this.slotConfirmKey(this.activeTimelineDay, draft);
      const movesSlot = !this.activeTimelineRow.appointmentId || (this.activeTimelineRow._persistedTime || '') !== String(draft.time || '');
      if (movesSlot && timelineOccupants.length && draft._occupiedSlotConfirmedFor !== timelineKey) {
        if (!await this.askOccupiedSlot(this.activeTimelineDay, draft.time, timelineOccupants)) return;
        draft._occupiedSlotConfirmedFor = timelineKey;
      }

      if (draft.sendAppointmentSms && !draft.waitingForSlot) draft.appointmentSms = 'انتظار';
      if (draft.sendInfoSms) draft.infoSms = 'انتظار';
      Object.keys(this.activeTimelineRow).forEach(key => {
        if (!(key in this.activeTimelineDraft) && key !== "_rowId") {
          delete this.activeTimelineRow[key];
        }
      });
      Object.assign(this.activeTimelineRow, this.cloneTimelineRow(this.activeTimelineDraft));
      this.activeTimelineRow._rowId = this.activeTimelineRow._rowId || this.activeTimelineDraft._rowId;

      this.sortDayRowsByTime(this.activeTimelineDay);
      this.flashRowHighlight(this.activeTimelineRow._rowId);
      this.timelineSaving = true;
      let saved = false;
      try {
        saved = await this.persistDirectAppointment(this.activeTimelineRow);
      } finally {
        this.timelineSaving = false;
      }
      if (!saved) {
        // اگر saveData خودش Swal نشان داده، دوباره تکرار نکن؛ فقط مسیرهای بی‌صدا را پوشش بده.
        if (!this._saveErrorDialogShown) {
          await Swal.fire({
            icon: 'error',
            title: 'ثبت نوبت انجام نشد',
            text: 'تغییرات روی سرور ذخیره نشد. لطفاً اتصال را بررسی کنید و دوباره «ثبت نوبت» را بزنید. اگر باز هم ذخیره نشد، صفحه را تازه کنید.',
            confirmButtonText: 'باشه',
          });
        }
        this._saveErrorDialogShown = false;
        return;
      }

      const followupResult = this.activeTimelineFollowup
        ? {
            followup: this.activeTimelineFollowup,
            appointmentId: this.activeTimelineRow?.appointmentId || null,
            date: this.timelineDayGregorianDate(this.activeTimelineDay),
            time: draft.time || "",
            patientName: draft.lastname || "",
            phone: draft.phone || "",
          }
        : null;
      this.closeTimelineModal(true);

      await Swal.fire({
        icon: "success",
        title: "نوبت با موفقیت در سرور ثبت شد",
        timer: 1000,
        showConfirmButton: false
      });
      if (followupResult) {
        this.$emit("followup-appointment-created", followupResult);
      }
    },

    /**
     * ردیف مودال تایم‌لاین را به روز زندهٔ this.days وصل می‌کند.
     * اگر بعد از fetch/realtime فقط مرجع کهنه مانده باشد، همان نوبت زنده را پیدا می‌کند.
     */
    reattachTimelineRowToSchedule() {
      const row = this.activeTimelineRow;
      const draft = this.activeTimelineDraft;
      if (!row || !draft) return false;

      let day = this.days.find(item => (item.rows || []).includes(row));
      if (day) {
        this.activeTimelineDay = day;
        return true;
      }

      const dayNum = Number(this.activeTimelineDay?.dayNum);
      day = this.days.find(item => Number(item.dayNum) === dayNum)
        || this.days.find(item => (item.rows || []).some(itemRow =>
          (row.appointmentId && Number(itemRow.appointmentId) === Number(row.appointmentId))
          || (row._rowId && itemRow._rowId === row._rowId)
        ));
      if (!day) return false;

      let live = (day.rows || []).find(itemRow =>
        (row.appointmentId && Number(itemRow.appointmentId) === Number(row.appointmentId))
        || (row._rowId && itemRow._rowId === row._rowId)
      );
      if (!live) {
        const afterId = this.activeTimelineInsertAfterRowId;
        const index = afterId ? (day.rows || []).findIndex(itemRow => itemRow._rowId === afterId) : -1;
        (day.rows || []).splice(index >= 0 ? index + 1 : (day.rows || []).length, 0, row);
        live = row;
      }

      this.activeTimelineDay = day;
      this.activeTimelineRow = live;
      this.activeTimelineInsertAfterRowId = null;
      return true;
    },

    async init() {
      this.isFetching = true;

      try {
        await Promise.all([
          this.fetchDoctorsAndStaff(),
          this.fetchChannels(),
          this.fetchPaymentConfig()
        ]);

        await this.fetchMonthEvents();
        await this.fetchData();
      } catch (e) {
        console.error("خطا در بارگذاری نوبت‌دهی", e);
      } finally {
        this.isFetching = false;
        this.appointmentReady = true;
        if (this.openViewRequest?.date || this.openViewRequest?.search) {
          await this.applyOpenViewRequest(this.openViewRequest);
        } else {
          this.focusTodayAfterLoad();
        }
        this.syncTableHorizontalScrollOrigin();
      }
    },

    patientPhotoUrl(patient) {
      return patient?.avatar_url || patient?.profile_thumbnail_url || patient?.profile_photo_url || "";
    },

    normalizeCustomerLevel(level) {
      return ["problematic", "blue", "silver", "gold"].includes(level) ? level : "silver";
    },

    customerLevelLabel(level) {
      return ({ problematic: 'دردسرساز', blue: 'آبی', silver: 'نقره‌ای', gold: 'طلایی (CIP)' })[this.normalizeCustomerLevel(level)];
    },

    applyPatientToAppointment(row, patient) {
      if (!row || !patient) return;
      row.lastname = `${patient.first_name || ""} ${patient.last_name || ""}`.trim();
      row.gender = patient.gender || "";
      row.phone = patient.phone || "";
      row.fileNumber = patient.file_number || "";
      row.profileThumbnailUrl = this.patientPhotoUrl(patient);
      row.profilePhotoUrl = this.patientOriginalPhotoUrl(patient);
      row.hasPatientFile = true;
      row.customerLevel = this.normalizeCustomerLevel(patient.customer_level);
      row.walletBalance = Number(patient.wallet_balance || 0);
      row.patientId = patient.id || null;
      row.patientOutstandingDebt = Number(patient.outstanding_debt || 0);
      // قدیم فقط اگر سابقهٔ پرداخت خدمت داشته باشد؛ وگرنه برای پیش‌نمایش پورسانت جدید می‌ماند.
      if (Object.prototype.hasOwnProperty.call(patient, 'is_new_customer')) {
        row.newCustomer = Boolean(patient.is_new_customer);
      }
      // نحوه آشنایی پرونده را روی نوبت می‌گذارد؛ کاربر می‌تواند عوض کند.
      const patientSource = String(patient.source || '').trim();
      if (patientSource) {
        row.source = patientSource;
        this.calculateReferralRewardForRow(row);
      }
      this.autoSetAppointmentStatus(row);
      this.clearTimelineValidationError("lastname");
      this.clearTimelineValidationError("phone");
    },

    persistDirectAppointment(row, notify = false) {
      // Blur, patient lookup and the modal can request the same save together.
      // اگر ردیف بعد از شروع ذخیرهٔ قبلی دوباره تغییر کرده (مثلاً توضیحات در مودال)،
      // بعد از تمام شدن آن ذخیره یک بار دیگر ذخیره می‌شود تا تغییر تازه گم نشود.
      if (directAppointmentSaves.has(row)) {
        return directAppointmentSaves.get(row).then(() => {
          const day = this.days.find(item => (item.rows || []).includes(row));
          const rowIndex = day ? day.rows.indexOf(row) : -1;
          const stillDirty = rowIndex >= 0 && row._persistedStateFingerprint !== this.appointmentRowStateFingerprint(day, row, rowIndex);
          return stillDirty ? this.persistDirectAppointment(row, notify) : true;
        });
      }
      const pending = this.confirmDirectAppointment(row, notify)
        .finally(() => directAppointmentSaves.delete(row));
      directAppointmentSaves.set(row, pending);
      return pending;
    },

    async confirmDirectAppointment(row, notify = false) {
      let day = this.days.find(item => (item.rows || []).includes(row));
      // Modal edits can keep a stale row object after a month refresh; prefer
      // the live schedule row with the same appointment / client key.
      if (!day && row) {
        day = this.days.find(item => (item.rows || []).some(itemRow =>
          (row.appointmentId && Number(itemRow.appointmentId) === Number(row.appointmentId))
          || (row._rowId && itemRow._rowId === row._rowId)
        ));
        if (day) {
          const live = day.rows.find(itemRow =>
            (row.appointmentId && Number(itemRow.appointmentId) === Number(row.appointmentId))
            || (row._rowId && itemRow._rowId === row._rowId)
          );
          if (live && live !== row) {
            Object.assign(live, row);
            if (this.activeTimelineRow === row) this.activeTimelineRow = live;
            row = live;
          }
        }
      }
      // Any user-entered value creates the row. The generated clock value by
      // itself is deliberately ignored so untouched slots stay database-free.
      if (!day || !this.rowNeedsServerWrite(row)) return false;

      let confirmed = false;
      for (let attempt = 0; attempt < 3 && !confirmed; attempt += 1) {
        const saved = await this.saveData(0, true);
        const rowIndex = day.rows.indexOf(row);
        confirmed = Boolean(
          row.appointmentId
          && rowIndex >= 0
          && row._persistedStateFingerprint === this.appointmentRowStateFingerprint(day, row, rowIndex)
        );
        // saveData owns API errors and retry policy. Do not stack a generic
        // dialog or retry a validation/conflict error three more times here.
        if (!saved && !confirmed) return false;
      }

      if (!confirmed) return false;
      if (notify) {
        await Swal.fire({ icon: 'success', title: 'نوبت در دیتابیس ثبت شد', timer: 900, showConfirmButton: false });
      }
      return true;
    },

    handleTimelinePhoneInput() {
      this.onTimelinePhoneSearch();
    },

    onTimelinePhoneSearch() {
      if (!this.activeTimelineDraft) return;
      this.autoSetAppointmentStatus(this.activeTimelineDraft);
      this.clearTimelineValidationError("phone");
      clearTimeout(this.timelinePhoneSearchTimer);
      const requestId = ++this.timelinePhoneSearchRequest;
      const params = this.bookingPatientPhoneSearchParams(this.activeTimelineDraft.phone);
      if (!params) {
        this.timelinePhoneSearchResults = [];
        this.timelinePhoneSearchOpen = false;
        this.timelinePhoneSearchLoading = false;
        return;
      }
      this.timelinePhoneSearchOpen = true;
      this.timelinePhoneSearchTimer = setTimeout(async () => {
        if (requestId !== this.timelinePhoneSearchRequest) return;
        this.timelinePhoneSearchLoading = true;
        try {
          const { data } = await axios.get('/api/patients/search', { params });
          if (requestId !== this.timelinePhoneSearchRequest) return;
          this.timelinePhoneSearchResults = Array.isArray(data) ? data : [];
        } catch (error) {
          if (requestId !== this.timelinePhoneSearchRequest) return;
          console.error('خطا در جست‌وجوی شماره بیمار تایم‌لاین', error);
          this.timelinePhoneSearchResults = [];
        } finally {
          if (requestId === this.timelinePhoneSearchRequest) this.timelinePhoneSearchLoading = false;
        }
      }, 250);
    },

    onTimelinePhoneBlur() {
      setTimeout(() => {
        this.timelinePhoneSearchOpen = false;
        if (this.activeTimelineDraft) this.fillPatientByPhone(this.activeTimelineDraft);
      }, 120);
    },

    selectTimelinePhonePatient(patient) {
      this.timelinePhoneSearchRequest += 1;
      clearTimeout(this.timelinePhoneSearchTimer);
      this.applyPatientToAppointment(this.activeTimelineDraft, patient);
      this.timelinePhoneSearchOpen = false;
      this.timelinePhoneSearchResults = [];
      this.timelinePhoneSearchLoading = false;
      this.clearTimelineValidationError("phone");
      this.clearTimelineValidationError("lastname");
    },

    handleTimelineFileNumberInput() {
      clearTimeout(this.timelineFileNumberLookupTimer);
      if (!String(this.activeTimelineDraft?.fileNumber || '').trim()) return;
      this.timelineFileNumberLookupTimer = setTimeout(() => {
        this.lookupTimelinePatientByFileNumber();
      }, 350);
    },

    lookupTimelinePatientByFileNumber() {
      clearTimeout(this.timelineFileNumberLookupTimer);
      if (!this.activeTimelineDraft) return;
      return this.fillPatientByFileNumber(this.activeTimelineDraft);
    },

    handleTableFileNumberInput(row, event) {
      const existingTimer = tableFileNumberLookupTimers.get(row);
      if (existingTimer) clearTimeout(existingTimer);

      this.beginAutosaveSuspend();
      row.fileNumber = event?.target?.value ?? '';
      this.$nextTick(() => { this.endAutosaveSuspend(); });

      if (!String(row.fileNumber || '').trim()) return;
      this.pinTableRowInFilters(row);
      const timer = setTimeout(() => {
        tableFileNumberLookupTimers.delete(row);
        this.fillPatientByFileNumber(row, false, false);
      }, 350);
      tableFileNumberLookupTimers.set(row, timer);
    },

    lookupTablePatientByFileNumber(row, notify = false) {
      const existingTimer = tableFileNumberLookupTimers.get(row);
      if (existingTimer) clearTimeout(existingTimer);
      tableFileNumberLookupTimers.delete(row);
      return this.fillPatientByFileNumber(row, notify, true);
    },

    onTimelinePatientSearch() {
      if (!this.activeTimelineDraft) return;
      this.autoSetAppointmentStatus(this.activeTimelineDraft);
      this.clearTimelineValidationError("lastname");
      clearTimeout(this.timelinePatientSearchTimer);
      const params = this.bookingPatientSearchParams(this.activeTimelineDraft.lastname);
      if (!params) {
        this.timelinePatientSearchResults = [];
        this.timelinePatientSearchOpen = false;
        this.timelinePatientSearchLoading = false;
        return;
      }
      this.timelinePatientSearchOpen = true;
      this.timelinePatientSearchTimer = setTimeout(async () => {
        this.timelinePatientSearchLoading = true;
        try {
          const { data } = await axios.get('/api/patients/search', { params });
          this.timelinePatientSearchResults = Array.isArray(data) ? data : [];
        } catch (error) {
          console.error('خطا در جست‌وجوی بیمار تایم‌لاین', error);
          this.timelinePatientSearchResults = [];
        } finally {
          this.timelinePatientSearchLoading = false;
        }
      }, 250);
    },

    closeTimelinePatientSearch() {
      setTimeout(() => { this.timelinePatientSearchOpen = false; }, 120);
    },

    selectTimelinePatient(patient) {
      this.applyPatientToAppointment(this.activeTimelineDraft, patient);
      this.timelinePatientSearchOpen = false;
      this.timelinePatientSearchResults = [];
    },

    clearTimelineValidationError(field) {
      if (!this.timelineValidationErrors?.[field]) return;
      const nextErrors = { ...this.timelineValidationErrors };
      delete nextErrors[field];
      this.timelineValidationErrors = nextErrors;
    },

    validateTimelineDraft(draft) {
      const errors = {};
      const time = String(draft?.time || "").trim();
      const name = String(draft?.lastname || "").trim();
      const phone = String(draft?.phone || "").trim();

      if (!time) {
        errors.time = "ساعت نوبت را وارد کنید.";
      } else if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(time)) {
        errors.time = "ساعت نوبت باید با فرمت ۲۴ ساعته مثل 14:30 باشد.";
      }

      if (!name) {
        errors.lastname = "نام و نام خانوادگی بیمار را وارد کنید.";
      }

      if (this.canViewPatientPhone && !phone) {
        errors.phone = "شماره تماس بیمار را وارد کنید.";
      } else if ((draft.sendAppointmentSms || draft.sendInfoSms) && this.canViewPatientPhone && !/^09\d{9}$/.test(this.normalizePhoneDigits(phone))) {
        errors.phone = "برای ارسال پیامک، شماره موبایل معتبر وارد کنید.";
      }

      if (this.sortedServiceSections?.length && !(draft?.serviceTypes || []).length) {
        errors.serviceTypes = "حداقل یک بخش را انتخاب کنید.";
      }

      this.timelineValidationErrors = errors;
      return !Object.keys(errors).length;
    },

    normalizePhoneDigits(value) {
      const persian = "۰۱۲۳۴۵۶۷۸۹";
      const arabic = "٠١٢٣٤٥٦٧٨٩";
      return String(value || "")
        .replace(/[۰-۹]/g, digit => persian.indexOf(digit))
        .replace(/[٠-٩]/g, digit => arabic.indexOf(digit))
        .replace(/\D/g, "");
    },

    isProblematicCustomer(row) {
      return row?.customerLevel === "problematic" || row?.customer_level === "problematic";
    },

    getStatusStyle(status) {
      const s = normalizeAppointmentStatusName(status);

      switch (s) {
        case WAITING_SLOT_STATUS:
          return { backgroundColor: "#facc15" };

        case "وقت داده شد":
          return { backgroundColor: "#bfdbfe", color: "#1e3a8a" };

        case "آمد":
          return { backgroundColor: "#bbf7d0", color: "#14532d" };

        case "کنسل شد":
          return { backgroundColor: "#d50000", color: "#fff" };

        case "پاسخ نداد":
          return { backgroundColor: "#e2e3e5" };

        case "پیگیری":
          return { backgroundColor: "#cff4fc" };

        case "انتقال داده شده":
          return { backgroundColor: "#ede9fe" };

        default:
          return {};
      }
    },

    async fillPatientByPhone(row) {
      const phone = (row.phone || "").trim();

      if (!phone) return;
      const isTimelineDraft = row === this.activeTimelineDraft;

      try {
        const res = await axios.get(
          `/api/patients/find-by-phone/${encodeURIComponent(phone)}`
        );

        const patient = res.data;

        if (!patient) {
          if (!isTimelineDraft) await this.persistDirectAppointment(row);
          return;
        }
        if (!isTimelineDraft) {
          this.pinTableRowInFilters(row);
          if (!row.appointmentId) this.applyTableFilterDefaultsToNewRow(row);
        }
        this.applyPatientToAppointment(row, patient);
        if (!isTimelineDraft) await this.persistDirectAppointment(row);

      } catch (e) {
        if (e.response?.status !== 404) {
          console.error("خطا در دریافت اطلاعات بیمار", e);
        }
        if (!isTimelineDraft) await this.persistDirectAppointment(row);
      }
    },

    async fillPatientByFileNumber(row, notify = false, persistMissing = true) {
      const fileNumber = String(row.fileNumber || "").trim();

      if (!fileNumber) return;

      const isTimelineDraft = row === this.activeTimelineDraft;
      const requestId = isTimelineDraft ? ++this.timelineFileNumberLookupRequest : 0;
      const rowRequestId = (patientFileLookupRequests.get(row) || 0) + 1;
      patientFileLookupRequests.set(row, rowRequestId);

      try {
        const res = await axios.get(
          "/api/patients/search",
          { params: { file_number: fileNumber } }
        );

        const patient = Array.isArray(res.data) ? res.data[0] : res.data;

        // Ignore a slower response for an older value when the user keeps typing.
        if (
          patientFileLookupRequests.get(row) !== rowRequestId
          || String(row.fileNumber || '').trim() !== fileNumber
          || (isTimelineDraft && requestId !== this.timelineFileNumberLookupRequest)
        ) return;

        if (!patient) {
          if (!isTimelineDraft && persistMissing) await this.persistDirectAppointment(row, notify);
          return;
        }

        if (!isTimelineDraft) {
          this.beginAutosaveSuspend();
          this.pinTableRowInFilters(row);
          if (!row.appointmentId) this.applyTableFilterDefaultsToNewRow(row);
        }
        this.applyPatientToAppointment(row, patient);
        if (!isTimelineDraft) {
          await this.$nextTick();
          this.endAutosaveSuspend();
          await this.persistDirectAppointment(row, notify);
        }
      } catch (e) {
        console.error("خطا در دریافت اطلاعات بیمار با شماره پرونده", e);
        if (!isTimelineDraft && persistMissing) await this.persistDirectAppointment(row, notify);
      }
    },


    async fetchMonthEvents(force = false) {
      const monthKey = this.months[this.currentMonth];
      if (!monthKey) return;

      if (!force && this.monthEventsCache[monthKey]) {
        this.holidays = this.monthEventsCache[monthKey];
        return;
      }

      const [year, month] = monthKey.split("-").map(Number);

      try {
        const res = await axios.get('/api/calendar/events', { params: { year, month } });
        const holidays = {};

        (res.data?.events || []).forEach(item => {
          holidays[Number(item.day)] = {
            title: item.title || '',
            holiday: item.holiday === true
          };
        });

        this.monthEventsCache[monthKey] = holidays;
        if (this.months[this.currentMonth] === monthKey) {
          this.holidays = holidays;
        }

      } catch (e) {
        console.error("خطا در دریافت مناسبت‌ها", e);
        this.monthEventsCache[monthKey] = {};
        if (this.months[this.currentMonth] === monthKey) {
          this.holidays = {};
        }
      }
    },
    async showDescription(row) {
      if (!row) return;
      const value = String(row.description || '');
      const rowDay = this.days.find(day => (day.rows || []).includes(row));
      if (rowDay && this.isDayReadonly(rowDay)) {
        await Swal.fire({ title: 'توضیحات بیمار', text: value || 'بدون توضیحات', confirmButtonText: 'بستن', width: 700 });
        return;
      }
      const result = await Swal.fire({
        title: 'توضیحات بیمار',
        input: 'textarea',
        inputValue: value,
        inputPlaceholder: 'توضیحات این نوبت را بنویسید...',
        inputAttributes: { dir: 'rtl', rows: '8', 'aria-label': 'توضیحات نوبت' },
        width: 700,
        showCancelButton: true,
        confirmButtonText: 'ذخیره توضیحات',
        cancelButtonText: 'انصراف',
        reverseButtons: true,
        focusConfirm: false,
        preConfirm: input => String(input || '').trim()
      });
      if (!result.isConfirmed) return;
      row.description = result.value || '';
      await this.persistDirectAppointment(row);
    },

    currentDatabaseDateTime() {
      return moment().format("YYYY-MM-DD HH:mm:ss");
    },


    startPatientNameEdit(row) {
      if (!row?.appointmentId) return;
      this.editingPatientNameRowId = row._rowId;
      this.$nextTick(() => {
        const input = document.querySelector(`#row-${row._rowId} .appointment-patient-name input`);
        if (input) {
          input.focus();
          input.select();
        }
      });
    },

    async finishPatientNameEdit(row) {
      this.closeTablePatientSearch(row);
      if (this.editingPatientNameRowId === row?._rowId) this.editingPatientNameRowId = null;
      await this.persistDirectAppointment(row);
    },

    async onAppointmentStatusSelected(row, event) {
      const status = event.target.value;
      if (status === 'انتقال داده شده') {
        event.target.value = row.status || '';
        const day = this.days.find(item => (item.rows || []).includes(row));
        if (!day) return;
        this.openTimelineAppointmentModal(day, row);
        this.timelineTransferMode = true;
        this.timelineTransferDate = this.timelineDayGregorianDate(day);
        this.timelineTransferError = '';
        this.loadTransferAppointments();
        return;
      }
      if (['کنسل شد', 'پاسخ نداد', 'پیگیری'].includes(status)) {
        const followupChoice = await this.promptAppointmentFollowup(row, status);
        if (followupChoice === 'cancelled') { event.target.value = row.status || ''; return; }
      }
      const wasArrived = this.isArrivedAppointmentStatus(row.status);
      row.status = status;
      const saved = await this.onStatusChanged(row);
      if (saved && !wasArrived && this.isArrivedAppointmentStatus(status)) {
        await this.promptPatientFileLandingSms(row);
      }
    },

    activeFollowupDateOptions() {
      const options = {};
      const activeDays = new Set(this.clinicActiveWeekdayKeys());
      (this.months || []).forEach(month => {
        const parts = String(month).split('-').map(Number), year = parts[0], monthNumber = parts[1];
        if (!year || !monthNumber) return;
        const count = moment.jDaysInMonth(year, monthNumber - 1);
        for (let day = 1; day <= count; day++) {
          const date = moment(year + '/' + monthNumber + '/' + day, 'jYYYY/jM/jD');
          if (activeDays.has(this.clinicDayKey(date))) options[date.format('YYYY-MM-DD')] = date.format('jYYYY/jMM/jDD - dddd');
        }
      });
      return options;
    },

    nextActiveFollowupDate(minDays = 1) {
      const options = this.activeFollowupDateOptions();
      const threshold = moment().add(Math.max(1, Number(minDays) || 1), 'days');
      return Object.keys(options).find(value => !moment(value, 'YYYY-MM-DD').isBefore(threshold, 'day')) || Object.keys(options)[0] || '';
    },

    async promptAppointmentFollowup(row, reason) {
      if (!row?.appointmentId) {
        if (!await this.persistDirectAppointment(row)) return 'cancelled';
      }
      if (!row?.appointmentId) return 'cancelled';
      if (reason === 'پاسخ نداد') {
        return this.promptNoAnswerFollowup(row);
      }
      const days = (row.services || []).map(s => Number(this.getServiceData(s)?.followup_days || 0)).filter(Boolean);
      const defaultDate = this.nextActiveFollowupDate(Math.max(1, days.length ? Math.max(...days) : 1));
      const result = await Swal.fire({
        icon: 'question', title: 'ثبت پیگیری بعدی',
        text: `این نوبت در وضعیت «${reason}» قرار می‌گیرد. اگر تمایل دارید بعداً پیگیری کنید، تاریخ پیگیری را وارد کنید.`,
        input: 'select', inputOptions: this.activeFollowupDateOptions(), inputValue: defaultDate,
        showDenyButton: true,
        showCancelButton: true,
        confirmButtonText: 'ثبت در پیگیری‌ها',
        denyButtonText: 'نمی‌خواهم پیگیری کنم',
        cancelButtonText: 'انصراف از تغییر'
      });
      if (result.isDenied) return 'without-followup';
      if (!result.isConfirmed || !result.value) return 'cancelled';
      return this.saveAppointmentFollowup(row, result.value, reason);
    },

    async promptNoAnswerFollowup(row) {
      const choice = await Swal.fire({
        icon: 'question',
        title: 'ثبت پیگیری',
        showDenyButton: true,
        showCancelButton: false,
        confirmButtonText: 'ثبت پیگیری',
        denyButtonText: 'ارسال پیامک کنسلی',
        reverseButtons: true,
        allowOutsideClick: true,
        allowEscapeKey: true,
      });
      if (choice.isDenied) {
        await this.sendNoAnswerCancelSms(row);
        return 'without-followup';
      }
      if (!choice.isConfirmed) {
        // بستن مودال وضعیت انتخاب‌شده را نگه می‌دارد؛ فقط پیگیری ثبت نمی‌شود.
        return 'without-followup';
      }

      const days = (row.services || []).map(s => Number(this.getServiceData(s)?.followup_days || 0)).filter(Boolean);
      const defaultDate = this.nextActiveFollowupDate(Math.max(1, days.length ? Math.max(...days) : 1));
      const dateResult = await Swal.fire({
        icon: 'question',
        title: 'ثبت پیگیری',
        input: 'select',
        inputOptions: this.activeFollowupDateOptions(),
        inputValue: defaultDate,
        showCancelButton: true,
        confirmButtonText: 'ثبت پیگیری',
        cancelButtonText: 'بستن',
        inputValidator: value => (!value ? 'تاریخ پیگیری را انتخاب کنید.' : undefined),
      });
      if (!dateResult.isConfirmed || !dateResult.value) return 'without-followup';
      return this.saveAppointmentFollowup(row, dateResult.value, 'پاسخ نداد');
    },

    async saveAppointmentFollowup(row, dueDate, reason) {
      try {
        const { data } = await axios.post(`/api/appointments/${row.appointmentId}/followups`, { due_date: dueDate, reason });
        const replaced = (data.followups || []).some(item => item.replaced);
        await Swal.fire({ icon: 'success', title: replaced ? 'تاریخ پیگیری به‌روزرسانی شد' : 'پیگیری ثبت شد', timer: 1000, showConfirmButton: false });
        row.nextFollowupDate = dueDate;
        return 'scheduled';
      } catch (error) {
        await Swal.fire({ icon: 'error', title: 'ثبت پیگیری انجام نشد', text: this.saveErrorMessage(error) });
        return 'cancelled';
      }
    },

    async sendNoAnswerCancelSms(row) {
      if (!this.canViewPatientPhone) {
        await Swal.fire({ icon: 'info', title: 'ارسال پیامک برای این نقش غیرفعال است' });
        return;
      }
      const phone = this.normalizePhoneDigits(row?.phone);
      if (!/^09\d{9}$/.test(phone)) {
        await Swal.fire({ icon: 'warning', title: 'شماره موبایل وارد نشده یا معتبر نیست' });
        return;
      }
      const day = this.days.find(item => (item.rows || []).includes(row));
      try {
        const { data } = await axios.post('/api/sms/appointment', {
          types: ['cancel'],
          patient_phone: phone,
          patient_name: row.lastname || '',
          date: day?.dateLabel || '',
          time: row.time || '',
          appointment_id: row.appointmentId || null,
        });
        const result = data.results?.cancel;
        if (!result?.success) throw new Error(result?.message || 'ارسال پیامک ناموفق بود.');
        await Swal.fire({ icon: 'success', title: 'پیامک کنسلی ارسال شد', timer: 1200, showConfirmButton: false });
      } catch (error) {
        await Swal.fire({
          icon: 'error',
          title: 'ارسال پیامک کنسلی انجام نشد',
          text: error.response?.data?.message || error.message || 'ارسال پیامک ناموفق بود.',
        });
      }
    },

    async loadTransferAppointments() {
      const requestId = ++this.timelineTransferRequest;
      const date = moment(this.timelineTransferDate, 'YYYY-MM-DD', true);
      this.timelineTransferAppointments = [];
      this.timelineTransferLoadError = '';
      if (!date.isValid()) return;
      this.timelineTransferLoading = true;
      try {
        const { data } = await axios.get('/api/appointments', { params: { month: date.format('jYYYY-jMM') } });
        if (requestId !== this.timelineTransferRequest) return;
        this.timelineTransferAppointments = (Array.isArray(data) ? data : [])
          .filter(item => Number(item.day_num) === Number(date.format('jD')) && Number(item.id) !== Number(this.activeTimelineRow?.appointmentId))
          .sort((a, b) => String(a.time || '').localeCompare(String(b.time || '')));
      } catch (error) {
        if (requestId === this.timelineTransferRequest) this.timelineTransferLoadError = 'دریافت برنامه روز مقصد انجام نشد.';
      } finally {
        if (requestId === this.timelineTransferRequest) this.timelineTransferLoading = false;
      }
    },

    async saveAppointmentTransfer(allowOccupiedSlot = false) {
      if (this.timelineSaving) return;
      if (!this.activeTimelineRow || !this.activeTimelineDraft) {
        this.timelineTransferError = 'نوبت برای انتقال آماده نیست. پنجره را ببندید و دوباره باز کنید.';
        return;
      }
      const date = moment(this.timelineTransferDate, 'YYYY-MM-DD', true);
      const time = this.activeTimelineDraft.time;
      if (!date.isValid() || !/^([01]\d|2[0-3]):[0-5]\d$/.test(time || '')) {
        this.timelineTransferError = 'تاریخ و ساعت معتبر انتخاب کنید.';
        return;
      }
      if (this.timelineTransferDate === this.timelineDayGregorianDate(this.activeTimelineDay) && time === this.activeTimelineRow.time) {
        this.timelineTransferError = 'روز یا ساعت جدید باید با زمان فعلی متفاوت باشد.';
        return;
      }
      this.timelineSaving = true;
      this.timelineTransferError = '';
      try {
        const row = this.activeTimelineRow;
        // Existing appointments are already persisted. Saving the source row
        // again before rescheduling can race with realtime updates and reject
        // a perfectly valid move before the reschedule endpoint is reached.
        if (!row.appointmentId && !await this.persistDirectAppointment(row)) {
          this.timelineTransferError = this._saveErrorDialogShown
            ? 'ذخیره نوبت مبدأ انجام نشد.'
            : 'ذخیره نوبت مبدأ انجام نشد. لطفاً دوباره تلاش کنید.';
          this._saveErrorDialogShown = false;
          return;
        }
        const { data } = await axios.post(`/api/appointments/${row.appointmentId}/reschedule`, {
          lock_version: row.lockVersion, month: date.format('jYYYY-jMM'),
          day_num: Number(date.format('jD')), time,
          allow_occupied_slot: Boolean(allowOccupiedSlot),
        });
        const targetMonth = date.format('jYYYY-jMM');
        this.timelineSaving = false;
        this.closeTimelineModal(true);

        if (targetMonth !== this.months[this.currentMonth]) {
          await this.flushPendingScheduleSave();
          if (!this.months.includes(targetMonth)) {
            this.months.push(targetMonth);
            this.months = this.fillMissingMonths(this.months);
          }
          this.currentMonth = this.months.indexOf(targetMonth);
          localStorage.setItem('schedule_current_month', this.currentMonth);
          await this.fetchMonthEvents(true);
        }

        delete this.monthAppointmentsCache[targetMonth];
        delete this.monthDaysCache[targetMonth];
        delete this.searchMonthDaysCache[targetMonth];
        await this.fetchData(true);
        const targetDay = this.days.find(day => Number(day.dayNum) === Number(date.format('jD')));
        const targetRow = targetDay?.rows.find(item => Number(item.appointmentId) === Number(data.appointment_id));
        if (targetDay) this.activateScheduleDay(targetDay);
        if (targetRow) this.flashRowHighlight(targetRow._rowId);
        await Swal.fire({ icon: 'success', title: 'نوبت منتقل شد', text: `زمان جدید: ${date.format('jYYYY/jMM/jDD')}، ساعت ${time}` });
      } catch (error) {
        const conflict = error?.response?.data;
        if (
          !allowOccupiedSlot
          && error?.response?.status === 409
          && conflict?.code === 'appointment_slot_occupied_confirmation_required'
        ) {
          this.timelineSaving = false;
          const count = Math.max(1, Number(conflict.occupied_count) || 1);
          const confirmation = await Swal.fire({
            icon: 'warning',
            title: 'این ساعت پر است',
            text: `در این ساعت ${count.toLocaleString('fa-IR')} نوبت ثبت شده است. آیا مطمئن هستید که می‌خواهید این نوبت هم به همین روز و ساعت منتقل شود؟`,
            showCancelButton: true,
            confirmButtonText: 'بله، منتقل شود',
            cancelButtonText: 'انصراف',
            confirmButtonColor: '#dc2626',
            reverseButtons: true,
            focusCancel: true,
          });
          if (confirmation.isConfirmed) {
            return this.saveAppointmentTransfer(true);
          }
          return;
        }
        this.timelineTransferError = this.saveErrorMessage(error);
      } finally {
        this.timelineSaving = false;
      }
    },

    async onStatusChanged(row) {
      const status = String(row.status || "").trim();
      if (this.isArrivedAppointmentStatus(status) && !row.arrivedAt) {
        row.arrivedAt = this.currentDatabaseDateTime();
      }
      if (!this.isArrivedAppointmentStatus(status)) {
        row.arrivedAt = "";
      }
      return await this.persistDirectAppointment(row);
    },

    async clockAppointmentArrival(day, row) {
      if (!this.rowShouldPersist(row)) return;

      // The clock is an arrival action. Once the patient has arrived it keeps
      // its former role as a quick way to inspect/edit the recorded times.
      if (!this.isArrivedAppointmentStatus(row.status)) {
        row.status = "آمد";
        row.arrivedAt = row.arrivedAt || this.currentDatabaseDateTime();
        const saved = await this.persistDirectAppointment(row);
        if (saved) {
          await this.promptPatientFileLandingSms(row);
        }
        return;
      }

      this.openTrackingModal(day, row);
    },

    async copyTextToClipboard(text, container = null) {
      const value = String(text || "");
      if (!value) return false;
      if (navigator.clipboard?.writeText) {
        try {
          await navigator.clipboard.writeText(value);
          return true;
        } catch {
          // Fallback below for non-HTTPS origins or restricted clipboard contexts.
        }
      }
      const host = container || document.body;
      const textarea = document.createElement("textarea");
      textarea.value = value;
      textarea.setAttribute("readonly", "");
      textarea.style.position = "fixed";
      textarea.style.opacity = "0";
      textarea.style.pointerEvents = "none";
      host.appendChild(textarea);
      textarea.focus();
      textarea.select();
      let copied = false;
      try {
        copied = document.execCommand("copy");
      } catch {
        copied = false;
      } finally {
        textarea.remove();
      }
      return copied;
    },

    showQuietCopyToast(message = "لینک کپی شد") {
      const existing = document.querySelector(".pf-quiet-copy-toast");
      if (existing) existing.remove();

      const toast = document.createElement("div");
      toast.className = "pf-quiet-copy-toast";
      toast.setAttribute("role", "status");
      toast.setAttribute("dir", "rtl");
      toast.textContent = message;
      Object.assign(toast.style, {
        position: "fixed",
        top: "18px",
        left: "50%",
        transform: "translateX(-50%)",
        zIndex: "20000",
        padding: "8px 16px",
        borderRadius: "999px",
        background: "#1f6f54",
        color: "#ffffff",
        fontSize: "13px",
        fontWeight: "600",
        fontFamily: "Vazirmatn, sans-serif",
        boxShadow: "0 10px 26px -10px rgba(15, 23, 42, 0.45)",
        opacity: "0",
        transition: "opacity 0.18s ease"
      });
      document.body.appendChild(toast);
      requestAnimationFrame(() => {
        toast.style.opacity = "1";
      });
      window.setTimeout(() => {
        toast.style.opacity = "0";
        window.setTimeout(() => toast.remove(), 220);
      }, 2100);
    },

    findLiveAppointmentRow(row) {
      if (!row) return null;
      for (const day of this.days || []) {
        const match = (day.rows || []).find(item =>
          item === row
          || (row.appointmentId && Number(item.appointmentId) === Number(row.appointmentId))
          || (row._rowId && item._rowId === row._rowId)
        );
        if (match) return match;
      }
      return row;
    },

    async promptPatientFileLandingSms(row) {
      const targetRow = this.findLiveAppointmentRow(row) || row;
      if (!targetRow?.appointmentId) return;
      if (!this.can.has("appointments.sms") || !this.canViewPatientPhone) return;
      if (targetRow.patientFileComplete) return;

      const patientName = String(targetRow.lastname || "").trim();
      const phone = this.normalizePhoneDigits(targetRow.phone);
      const description = phone
        ? `آیا مایلید لینک تکمیل پرونده برای ${patientName || "مراجعه‌کننده"} به شماره ${phone} پیامک شود؟`
        : `شماره موبایل برای ${patientName || "این مراجعه‌کننده"} ثبت نشده است. آیا می‌خواهید ارسال لینک تکمیل پرونده را بررسی کنید؟`;

      let cachedLink = "";
      let copyBusy = false;

      const choice = await Swal.fire({
        icon: "question",
        title: "ارسال لینک تکمیل پرونده",
        html: `<p class="pf-sms-prompt-desc"></p><div class="pf-sms-prompt-link-wrap"><button type="button" class="pf-sms-prompt-copy-link">مشاهده لینک</button></div>`,
        showCancelButton: true,
        confirmButtonText: "ارسال لینک",
        cancelButtonText: "فعلاً نه",
        reverseButtons: true,
        didOpen: popup => {
          const descEl = popup.querySelector(".pf-sms-prompt-desc");
          if (descEl) {
            descEl.textContent = description;
            descEl.style.margin = "0";
          }
          const wrapEl = popup.querySelector(".pf-sms-prompt-link-wrap");
          if (wrapEl) {
            wrapEl.style.marginTop = "10px";
            wrapEl.style.textAlign = "center";
          }
          const btn = popup.querySelector(".pf-sms-prompt-copy-link");
          if (!btn) return;
          Object.assign(btn.style, {
            background: "transparent",
            border: "0",
            padding: "2px 6px",
            color: "currentColor",
            opacity: "0.58",
            fontSize: "12px",
            fontWeight: "500",
            fontFamily: "inherit",
            cursor: "pointer",
            textDecoration: "underline",
            textUnderlineOffset: "3px",
            transition: "opacity 0.15s ease"
          });
          btn.addEventListener("mouseenter", () => {
            btn.style.opacity = "0.9";
          });
          btn.addEventListener("mouseleave", () => {
            btn.style.opacity = "0.58";
          });
          btn.addEventListener("click", async () => {
            if (copyBusy) return;
            copyBusy = true;
            btn.textContent = "در حال آماده‌سازی…";
            try {
              if (!cachedLink) {
                const { data } = await axios.post("/api/patient-file-landing/link", {
                  appointment_id: targetRow.appointmentId
                });
                cachedLink = String(data?.link || "").trim();
              }
              if (!cachedLink) throw new Error("لینک دریافت نشد.");
              const copied = await this.copyTextToClipboard(cachedLink, popup);
              if (copied) {
                btn.textContent = "لینک کپی شد";
                this.showQuietCopyToast("لینک کپی شد");
              } else {
                btn.textContent = "کپی انجام نشد";
                this.showQuietCopyToast("کپی لینک انجام نشد");
              }
            } catch {
              btn.textContent = "خطا در دریافت لینک";
              this.showQuietCopyToast("دریافت لینک انجام نشد");
            } finally {
              copyBusy = false;
              window.setTimeout(() => {
                if (btn.isConnected) btn.textContent = "مشاهده لینک";
              }, 2000);
            }
          });
        }
      });

      if (!choice.isConfirmed) return;

      if (!/^09\d{9}$/.test(phone)) {
        await Swal.fire({
          icon: "warning",
          title: "شماره موبایل معتبر نیست",
          text: "برای ارسال پیامک لینک تکمیل پرونده، ابتدا شماره موبایل ۱۱ رقمی (با ۰۹) را در ردیف نوبت وارد کنید."
        });
        return;
      }

      try {
        await axios.post("/api/sms/patient-file-landing", {
          appointment_id: targetRow.appointmentId,
          patient_phone: phone,
          patient_name: patientName
        });
        Swal.fire({
          toast: true,
          position: "top-end",
          icon: "success",
          title: "لینک تکمیل پرونده با موفقیت پیامک شد",
          timer: 2600,
          showConfirmButton: false
        });
      } catch (err) {
        const message = err?.response?.data?.message || "ارسال پیامک لینک تکمیل پرونده با خطا مواجه شد.";
        await Swal.fire({
          icon: "error",
          title: "خطا در ارسال پیامک",
          text: message
        });
      }
    },

    async onDoneChanged(row) {
      const done = String(row.done || '').trim();
      if (done === 'مشاوره') {
        const followupChoice = await this.promptAppointmentFollowup(row, 'مشاوره');
        if (followupChoice === 'cancelled') { row.done = ''; return; }
      }
      if (!this.isCompletedAppointmentDone(done)) {
        row.completedAt = "";
        row.followupConfirmed = false;
        await this.persistDirectAppointment(row);
        return;
      }
      if (!row.completedAt) {
        row.completedAt = this.currentDatabaseDateTime();
      }
      if (!await this.persistDirectAppointment(row)) return;
      await this.confirmServiceFollowup(row);
      await this.persistDirectAppointment(row);
      const appointmentDay = this.days.find(day => (day.rows || []).includes(row));
      if (appointmentDay) this.ensurePaymentLink(appointmentDay, row);
      this.activeCompletionSmsRow = row;
      this.completionSmsErrors = {};
      // انتخاب پیامک‌ها باید همیشه با تصمیم کاربر انجام شود.
      this.selectedCompletionSms = [];
      if (!this.canViewPatientPhone) {
        this.selectedCompletionSms = [];
        return;
      }
      this.completionSmsModalOpen = true;
    },

    // اگر خدمتِ نوبت در انبار «دوره پیگیری» داشته باشد، قبل از ثبت خودکار
    // پیگیریِ دوره‌ای، تایید کاربر گرفته می‌شود.
    async confirmServiceFollowup(row) {
      if (row.followupConfirmed) return;
      const eligibleItems = (row.services || [])
        .map(service => this.getServiceData(service))
        .filter(item => item && Number(item.followup_days) > 0);

      if (!eligibleItems.length) {
        row.followupConfirmed = false;
        return;
      }

      const uniqueItems = [...new Map(eligibleItems.map(item => [item.id, item])).values()];
      const summary = uniqueItems.length === 1
        ? `${Number(uniqueItems[0].followup_days)} روز دیگر`
        : uniqueItems.map(item => `${item.name} (${Number(item.followup_days)} روز دیگر)`).join('، ');
      const text = uniqueItems.length === 1
        ? `آیا می‌خواهید پیگیری دوره‌ای برای این نوبت ثبت شود و ${summary} به شما پیغام دهیم که دوره پیگیری رسیده است؟`
        : `آیا می‌خواهید پیگیری دوره‌ای برای این نوبت ثبت شود؟ برای خدمات زیر، ${summary} به شما پیغام می‌دهیم که دوره پیگیری رسیده است.`;

      const result = await Swal.fire({
        icon: 'question',
        title: 'ثبت پیگیری دوره‌ای',
        text,
        showCancelButton: true,
        confirmButtonText: 'تأیید و ثبت',
        cancelButtonText: 'خیر'
      });

      row.followupConfirmed = Boolean(result.isConfirmed);
    },

    completionSmsWasSent(type) {
      return Boolean(this.activeCompletionSmsRow?.completionSmsStatuses?.[type]);
    },

    closeCompletionSmsModal() {
      if (this.completionSmsSending) return;
      this.completionSmsModalOpen = false;
      this.activeCompletionSmsRow = null;
      this.selectedCompletionSms = [];
      this.completionSmsErrors = {};
    },

    async openBalanceAuditModal() {
      this.balanceAuditModalOpen = true;
      this.balanceAuditLoading = true;

      try {
        const { data } = await axios.get("/api/appointments/balance-audits", {
          params: { month: this.months[this.currentMonth] || "" }
        });
        this.balanceAuditRows = Array.isArray(data) ? data : [];
      } catch (error) {
        this.balanceAuditRows = [];
        await Swal.fire({
          icon: "error",
          title: "دریافت گزارش انجام نشد",
          text: error.response?.data?.message || "دسترسی یا ارتباط با سرور بررسی شود."
        });
      } finally {
        this.balanceAuditLoading = false;
      }
    },

    closeBalanceAuditModal() {
      this.balanceAuditModalOpen = false;
    },

    formatAuditDate(value) {
      const parsed = moment(value);
      return parsed.isValid() ? parsed.format("jYYYY/jMM/jDD HH:mm") : "-";
    },

    formatCompletionSmsSentAt(value) {
      const date = new Date(value);
      return Number.isNaN(date.getTime())
        ? 'زمان ارسال ثبت شده است'
        : date.toLocaleString('fa-IR', { dateStyle: 'short', timeStyle: 'short' });
    },

    formatSignedDisplayMoney(value) {
      const amount = Number(value || 0);
      if (!amount) return "0";
      return `${amount < 0 ? "-" : ""}${Math.abs(amount).toLocaleString()}`;
    },

    balanceAuditValueClass(value) {
      const amount = Number(value || 0);
      return amount === 0 ? "" : "balance-audit-danger";
    },

    async sendSelectedCompletionSms() {
      const row = this.activeCompletionSmsRow;
      if (!row || !this.selectedCompletionSms.length) return;
      if (!this.canViewPatientPhone) {
        await Swal.fire({ icon:'info', title:'ارسال پیامک برای این نقش غیرفعال است' });
        return;
      }
      if (!row.phone) {
        await Swal.fire({ icon:'warning', title:'شماره موبایل وارد نشده است' });
        return;
      }
      this.completionSmsSending = true;
      this.completionSmsErrors = {};
      try {
        const reference = [this.months[this.currentMonth], row.fileNumber || row.phone, row.time || 'no-time'].join(':');
        const { data } = await axios.post('/api/sms/completion', {
          types: this.selectedCompletionSms,
          patient_phone: row.phone,
          patient_name: row.lastname,
          referrer_phone: row.referrerPhone || null,
          referral_amount: this.moneyToNumber(row.referralScore),
          payment_link: row.paymentLink || null,
          payment_amount: this.moneyToNumber(row.amount),
          appointment_id: row.appointmentId || null,
          reference
        });
        row.completionSmsStatuses = { ...(row.completionSmsStatuses || {}) };
        Object.entries(data.results || {}).forEach(([type,result]) => {
          if (result.success) {
            row.completionSmsStatuses[type] = new Date().toISOString();
            if (type === 'payment_link') {
              row.paymentLinkSentCount = Number(row.paymentLinkSentCount || 0) + 1;
              row.paymentLinkLastSentAt = result.sent_at || this.currentDatabaseDateTime();
            }
          }
          else this.completionSmsErrors[type] = result.message || 'ارسال ناموفق بود';
        });
        this.selectedCompletionSms = [];
        if (!Object.keys(this.completionSmsErrors).length) {
          await Swal.fire({ icon:'success', title:'پیامک‌های انتخاب‌شده ارسال شدند', timer:1500, showConfirmButton:false });
          this.completionSmsSending = false;
          this.closeCompletionSmsModal();
        }
      } catch (error) {
        await Swal.fire({ icon:'error', title:'ارسال انجام نشد', text:error.response?.data?.message || 'ارتباط با سامانه پیامک برقرار نشد.' });
      } finally {
        this.completionSmsSending = false;
      }
    },

    emptyTrackingReport() {
      return {
        scheduledTime: "-",
        arrivedTime: "-",
        completedTime: "-",
        hasArrived: false,
        hasCompleted: false,
        hasVisitDuration: false,
        visitDurationMinutes: null,
        visitDurationText: "-",
        financial: {
          materialCost: 0,
          doctorWage: 0,
          staffCommission: 0,
          clinicProfit: 0,
          commissionsReady: false,
          referrer: null
        }
      };
    },

    // دستمزد/پورسانت/سود فقط وقتی نوبت «انجام شد» است و پرداخت ثبت شده — هم‌راستا با حقوق و دستمزد.
    formatTrackingCommissionMoney(amount, commissionsReady) {
      if (!commissionsReady) return "—";
      return `${this.formatDisplayMoney(amount)} تومان`;
    },

    appointmentHasRegisteredPayment(row) {
      return this.appointmentPaidAmount(row) > 0;
    },

    appointmentCommissionsReady(row) {
      return this.isCompletedAppointmentDone(row?.done)
        && this.appointmentHasRegisteredPayment(row);
    },

    trackingReferrer(row) {
      const local = this.localTrackingReferrer(row);
      if (!local) return null;
      const server = row?.referrerCommission;
      const samePerson = server
        && server.type === local.type
        && Number(server.referrerId || 0) === Number(row?.referrerId || 0);
      if (!samePerson) return local;
      const settled = server.settled === true || local.settled === true;
      const serverAmount = server.amount == null ? null : Number(server.amount);
      let amount = serverAmount == null ? local.amount : serverAmount;
      if (settled && !(Number(amount) > 0) && Number(local.amount) > 0) amount = local.amount;
      return {
        ...local,
        name: server.name || local.name,
        role: server.role || local.role,
        commissionType: server.commissionType || local.commissionType,
        commissionValue: Number(server.commissionValue || local.commissionValue || 0),
        settled,
        amount
      };
    },

    localTrackingReferrer(row) {
      const type = row?.referrerType || (String(row?.referrerPhone || '').trim() ? 'customer' : '');
      const named = String(row?.referrerName || '').trim();
      if (type === 'customer' && !named && !row?.referrerId && !String(row?.referrerPhone || '').trim()) return null;
      if ((type === 'doctor' || type === 'staff') && !row?.referrerId && !named) return null;
      if (!type) return null;

      const roles = { customer: 'مشتری', doctor: 'پزشک', staff: 'پرسنل' };
      const name = named
        || (type === 'customer' ? (this.referrerInfo(row).name || 'مشتری معرف') : '')
        || (type === 'doctor' ? 'پزشک معرف' : 'پرسنل معرف');
      const ready = this.appointmentCommissionsReady(row);
      const rate = this.trackingReferrerRate(row, type);
      let amount = null;
      if (ready) {
        const blocked = row?.referralRewardEnabled === false || this.sourceBlocksCommission(row, 'referral');
        if (blocked || !rate.commissionValue) {
          amount = 0;
        } else if (type === 'customer') {
          amount = this.moneyToNumber(row?.referralScore);
          if (this.appointmentPaymentIsSettled(row) && amount <= 0 && rate.commissionValue > 0) {
            amount = rate.commissionType === 'fixed'
              ? rate.commissionValue
              : Math.round(this.trackingReferralNet(row) * rate.commissionValue / 100);
          }
        } else if (rate.commissionType === 'fixed') {
          amount = rate.commissionValue;
        } else {
          amount = Math.round(this.trackingReferralNet(row) * rate.commissionValue / 100);
        }
      }

      return {
        name,
        role: roles[type] || '',
        type,
        referrerId: row?.referrerId || null,
        commissionType: rate.commissionValue > 0 ? rate.commissionType : null,
        commissionValue: rate.commissionValue,
        settled: this.appointmentPaymentIsSettled(row),
        amount
      };
    },

    trackingReferrerRate(row, type) {
      if (type === 'customer') {
        return {
          commissionType: row?.referralCommissionType || null,
          commissionValue: Number(row?.referralCommissionValue || 0)
        };
      }
      const snapshot = row?.referralCommissionSnapshot;
      const matchesSnapshot = snapshot
        && snapshot.referrer_type === type
        && Number(snapshot.referrer_id) === Number(row?.referrerId);
      if (matchesSnapshot) {
        return {
          commissionType: snapshot.type === 'fixed' ? 'fixed' : 'percent',
          commissionValue: Number(snapshot.value || 0)
        };
      }
      const person = this.referrerResourceOptions(type).find(item => Number(item.id) === Number(row?.referrerId));
      return {
        commissionType: person?.referral_commission_type === 'fixed' ? 'fixed' : 'percent',
        commissionValue: Number(person?.referral_commission_value || 0)
      };
    },

    trackingReferralNet(row) {
      return this.expandedServices(row).reduce((total, service) => {
        const quantity = Number(service?.cc || 0);
        if (quantity <= 0) return total;
        return total + this.serviceNetAmount(service, this.serviceLinePrice(service));
      }, 0);
    },

    trackingReferrerDetail(referrer) {
      if (!referrer) return '';
      const rate = this.trackingReferrerRateLabel(referrer);
      const amount = Number(referrer.amount || 0);
      if ((!rate || Number(referrer.commissionValue) <= 0) && amount <= 0) {
        return 'پورسانت معرفی برای این شخص تعریف نشده است.';
      }
      const money = `${this.formatDisplayMoney(amount)} تومان`;
      if (referrer.type === 'customer' && referrer.settled) {
        if (amount > 0) return rate ? `${rate} — ${money} واریز شد` : `${money} واریز شد`;
        return rate ? `${rate} — به کیف پول معرف واریز شد` : 'به کیف پول معرف واریز شد';
      }
      if (referrer.type === 'customer' && amount <= 0 && rate) {
        return `${rate} — پاداش پس از تسویهٔ کامل به کیف پول معرف واریز می‌شود.`;
      }
      return rate ? `${rate} — ${money}` : money;
    },

    trackingReferrerRateLabel(referrer) {
      const value = Number(referrer?.commissionValue || 0);
      if (!referrer?.commissionType || value <= 0) return '';
      if (referrer.commissionType === 'fixed') return `${this.formatDisplayMoney(value)} تومان ثابت`;
      if (referrer.commissionType === 'mixed') return 'ترکیبی از مبلغ ثابت و درصدی';
      return `${value.toLocaleString('fa-IR')}٪ از مبلغ خدمات`;
    },

    openTrackingModal(day, row) {
      this.activeTrackingRow = { day, row };
      this.trackingModalOpen = true;
    },

    closeTrackingModal() {
      this.trackingModalOpen = false;
      this.activeTrackingRow = null;
      this.closeTrackingTimeEditor();
    },

    openTrackingTimeEditor(field) {
      const row = this.activeTrackingRow?.row;
      if (!row) return;

      const labels = {
        arrivedAt: "زمان آمدن",
        completedAt: "زمان انجام کار"
      };

      if (!labels[field]) return;

      const parsed = this.parseTrackingMoment(row[field]);

      this.trackingTimeDraft = {
        field,
        label: labels[field],
        value: parsed ? parsed.format("HH:mm") : moment().format("HH:mm")
      };
      this.trackingTimeEditorOpen = true;
    },

    closeTrackingTimeEditor() {
      if (this.trackingTimeSaving) return;

      this.trackingTimeEditorOpen = false;
      this.trackingTimeDraft = {
        field: "",
        label: "",
        value: ""
      };
    },

    trackingDateForValue(value) {
      const parsed = this.parseTrackingMoment(value);
      if (parsed) return parsed.format("YYYY-MM-DD");

      const scheduled = this.appointmentMomentForRow(this.activeTrackingRow?.day, this.activeTrackingRow?.row);
      return scheduled ? scheduled.format("YYYY-MM-DD") : moment().format("YYYY-MM-DD");
    },

    trackingDateTimeFromTime(time, previousValue) {
      const value = String(time || "").trim();
      if (!/^\d{2}:\d{2}$/.test(value)) return "";

      return `${this.trackingDateForValue(previousValue)} ${value}:00`;
    },

    async saveTrackingTimeEdit() {
      const row = this.activeTrackingRow?.row;
      const field = this.trackingTimeDraft.field;
      if (!row || !["arrivedAt", "completedAt"].includes(field)) return;

      const nextValue = this.trackingDateTimeFromTime(this.trackingTimeDraft.value, row[field]);
      if (!nextValue) {
        await Swal.fire({
          icon: "warning",
          title: "ساعت معتبر نیست",
          text: "ساعت را با فرمت درست انتخاب کنید."
        });
        return;
      }

      const arrived = field === "arrivedAt"
        ? this.parseTrackingMoment(nextValue)
        : this.parseTrackingMoment(row.arrivedAt);
      const completed = field === "completedAt"
        ? this.parseTrackingMoment(nextValue)
        : this.parseTrackingMoment(row.completedAt);
      if (arrived && completed && completed.isBefore(arrived)) {
        await Swal.fire({
          icon: "warning",
          title: "ترتیب زمان‌ها درست نیست",
          text: "زمان انجام کار نمی‌تواند قبل از زمان آمدن باشد."
        });
        return;
      }

      this.trackingTimeSaving = true;
      const previousValue = row[field];
      row[field] = nextValue;

      try {
        const saved = await this.persistDirectAppointment(row);
        if (!saved) {
          row[field] = previousValue;
          return;
        }
        this.trackingTimeSaving = false;
        this.closeTrackingTimeEditor();
        await Swal.fire({
          icon: "success",
          title: "ساعت ثبت شد",
          timer: 1000,
          showConfirmButton: false
        });
      } finally {
        this.trackingTimeSaving = false;
      }
    },

    appointmentMomentForRow(day, row) {
      if (!day?.dayNum || !row?.time) return null;

      const { year, month } = this.parseJalaliMonth();
      const scheduled = moment(`${year}/${month}/${day.dayNum} ${row.time}`, "jYYYY/jM/jD HH:mm");

      return scheduled.isValid() ? scheduled : null;
    },

    parseTrackingMoment(value) {
      if (!value) return null;

      const parsed = moment(value);
      return parsed.isValid() ? parsed : null;
    },

    formatTrackingMoment(value) {
      const parsed = this.parseTrackingMoment(value);
      return parsed ? parsed.format("HH:mm") : "-";
    },

    formatTrackingDuration(minutes) {
      if (minutes === null || minutes === undefined || Number.isNaN(minutes)) return "-";

      const sign = minutes < 0 ? "-" : "";
      const absolute = Math.abs(Math.round(minutes));
      const hours = Math.floor(absolute / 60);
      const mins = absolute % 60;
      const parts = [];

      if (hours) parts.push(`${hours} ساعت`);
      if (mins || !parts.length) parts.push(`${mins} دقیقه`);

      return `${sign}${parts.join(" و ")}`;
    },

    isArrivedAppointmentStatus(status) {
      return ["آمد", "Ø¢Ù…Ø¯"].includes(String(status || "").trim());
    },

    isCompletedAppointmentDone(done) {
      return ["انجام شد", "Ø§Ù†Ø¬Ø§Ù… Ø´Ø¯"].includes(String(done || "").trim());
    },

    calculateTrackingFinancialRow(row) {
      const financial = {
        totalAmount: 0,
        materialCost: 0,
        doctorWage: 0,
        staffCommission: 0,
        clinicProfit: 0,
        commissionsReady: false,
        referrer: this.trackingReferrer(row)
      };

      if (!row?.services?.length) return financial;

      const commissionsReady = this.appointmentCommissionsReady(row);
      financial.commissionsReady = commissionsReady;

      this.expandedServices(row).forEach(service => {
        const item = this.getServiceData(service);
        if (!item) return;

        const cc = Number(service.cc || 0);
        if (cc <= 0) return;

        const grossServiceAmount = Number(item.amount || 0) * cc;
        const serviceAmount = this.serviceNetAmount(service, grossServiceAmount);
        const materialCost = Number(item.price || 0) * cc;

        financial.totalAmount += serviceAmount;
        financial.materialCost += materialCost;

        // درصد پزشک/پورسانت پرسنل و سود وابسته فقط بعد از «انجام شد» + ثبت پرداخت.
        if (!commissionsReady) return;

        financial.doctorWage += this.serviceCommission(this.serviceDoctor(service, row), 'doctor', row, service, item, cc);
        financial.staffCommission += this.serviceCommission(this.serviceConsultant(service, row), 'staff', row, service, item, cc);
      });

      if (commissionsReady) {
        financial.clinicProfit =
          financial.totalAmount -
          financial.materialCost -
          financial.doctorWage -
          financial.staffCommission;
      }

      return financial;
    },

    buildTrackingReport(day, row) {
      const report = this.emptyTrackingReport();
      const scheduled = this.appointmentMomentForRow(day, row);
      const arrived = this.isArrivedAppointmentStatus(row?.status)
        ? this.parseTrackingMoment(row?.arrivedAt)
        : null;
      const completed = this.isCompletedAppointmentDone(row?.done)
        ? this.parseTrackingMoment(row?.completedAt)
        : null;
      report.financial = this.calculateTrackingFinancialRow(row);

      report.scheduledTime = scheduled ? scheduled.format("HH:mm") : (row?.time || "-");
      report.hasArrived = Boolean(arrived);
      report.hasCompleted = Boolean(completed);
      report.arrivedTime = arrived ? arrived.format("HH:mm") : "-";
      report.completedTime = completed ? completed.format("HH:mm") : "-";

      if (arrived && completed && !completed.isBefore(arrived)) {
        report.hasVisitDuration = true;
        report.visitDurationMinutes = completed.diff(arrived, "minutes");
        report.visitDurationText = this.formatTrackingDuration(report.visitDurationMinutes);
      }

      return report;
    },

    paymentReference(day, row) {
      const parts = [
        this.months[this.currentMonth] || "",
        day?.dayNum || "",
        row.fileNumber || row.phone || "no-file",
        row.time || "no-time"
      ];

      return encodeURIComponent(parts.join("-"));
    },

    ensurePaymentLink(day, row) {
      if (row.paymentLink) return row.paymentLink;

      const base = `${window.location.origin}/payment`;
      row.paymentLink = `${base}/${this.paymentReference(day, row)}?amount=${this.moneyToNumber(row.amount)}`;
      return row.paymentLink;
    },

    openPaymentLinkModal(day, row) {
      if (!this.canViewPatientPhone) {
        Swal.fire({ icon: "info", title: "نمایش و ارسال شماره تماس برای این نقش غیرفعال است" });
        return;
      }
      this.ensurePaymentLink(day, row);
      this.activePaymentLinkRow = row;
      this.paymentLinkModalOpen = true;
    },

    closePaymentLinkModal() {
      if (this.paymentLinkSending) return;
      this.paymentLinkModalOpen = false;
      this.activePaymentLinkRow = null;
    },

    formatPaymentLinkSentAt(value) {
      if (!value) return "-";
      const parsed = moment(value);
      return parsed.isValid() ? parsed.format("YYYY/MM/DD HH:mm") : String(value);
    },

    async copyPaymentLink() {
      const link = this.activePaymentLinkRow?.paymentLink;
      if (!link) return;

      try {
        await navigator.clipboard.writeText(link);
        Swal.fire({ icon: "success", title: "لینک کپی شد", timer: 1100, showConfirmButton: false });
      } catch (e) {
        Swal.fire({ icon: "info", title: "لینک پرداخت", text: link });
      }
    },

    async confirmSendPaymentLink() {
      const row = this.activePaymentLinkRow;
      if (!row) return;

      if (!row.phone) {
        await Swal.fire({ icon: "warning", title: "شماره موبایل وارد نشده است" });
        return;
      }

      const result = await Swal.fire({
        icon: "question",
        title: row.paymentLinkSentCount ? "ارسال مجدد لینک پرداخت؟" : "ارسال لینک پرداخت؟",
        text: `لینک پرداخت برای ${row.lastname || "مراجعه‌کننده"} پیامک شود؟`,
        showCancelButton: true,
        confirmButtonText: "بله، ارسال شود",
        cancelButtonText: "انصراف",
        reverseButtons: true
      });

      if (!result.isConfirmed) return;

      await this.sendPaymentLinkSms(row);
    },

    async sendPaymentLinkSms(row) {
      if (!this.canViewPatientPhone) {
        await Swal.fire({ icon: "info", title: "ارسال پیامک برای این نقش غیرفعال است" });
        return;
      }
      this.paymentLinkSending = true;

      try {
        const { data } = await axios.post("/api/sms/payment-link", {
          patient_phone: row.phone,
          patient_name: row.lastname,
          payment_link: row.paymentLink,
          amount: this.moneyToNumber(row.amount)
        });

        row.paymentLinkSentCount = Number(row.paymentLinkSentCount || 0) + 1;
        row.paymentLinkLastSentAt = data.sent_at || this.currentDatabaseDateTime();
        this.saveData();

        await Swal.fire({ icon: "success", title: "لینک پرداخت ارسال شد", timer: 1300, showConfirmButton: false });
      } catch (error) {
        await Swal.fire({
          icon: "error",
          title: "ارسال انجام نشد",
          text: error.response?.data?.message || "ارتباط با سامانه پیامک برقرار نشد."
        });
      } finally {
        this.paymentLinkSending = false;
      }
    },


    generateMonthDays() {
      const { year, month } = this.parseJalaliMonth();

      const daysInMonth = moment.jDaysInMonth(year, month - 1);

      this.days = [];

      for (let i = 1; i <= daysInMonth; i++) {
        const date = moment(`${year}/${month}/${i}`, "jYYYY/jM/jD");
        // Calendar API returns the event using the actual Jalali day number.
        // Using i + 1 shifted every official holiday onto the following day.
        const event = this.holidays[i] || null;

        this.days.push({
          id: this._idCounter++,
          dayNum: i,
          dateLabel: date.format("dddd jD jMMMM"),
          holidayTitle: event?.title || "",
          isHoliday: date.day() === 5 || event?.holiday === true,
          rows: [],
          collapsed: this.shouldCollapseScheduleDay(i)
        });
      }
    },

    clinicDayKey(date) {
      const map = {
        0: "sunday",
        1: "monday",
        2: "tuesday",
        3: "wednesday",
        4: "thursday",
        5: "friday",
        6: "saturday"
      };

      return map[date.day()];
    },

    normalizeTimeValue(value, fallback) {
      const text = String(value || fallback || "").trim();
      return /^\d{2}:\d{2}$/.test(text) ? text : fallback;
    },

    minutesFromTime(value) {
      const [hour, minute] = value.split(":").map(Number);
      return (hour * 60) + minute;
    },

    timeFromMinutes(totalMinutes) {
      const hour = Math.floor(totalMinutes / 60);
      const minute = totalMinutes % 60;
      return `${String(hour).padStart(2, "0")}:${String(minute).padStart(2, "0")}`;
    },

    generateClinicTimeSlots(dayKey) {
      const interval = Math.max(Number(this.clinicSchedule.interval_minutes || 15), 1);
      const dayTimes = this.clinicSchedule.day_times?.[dayKey] || {};
      const start = this.normalizeTimeValue(dayTimes.start, "09:00");
      const end = this.normalizeTimeValue(dayTimes.end, "17:00");
      const startMinutes = this.minutesFromTime(start);
      const endMinutes = this.minutesFromTime(end);

      if (endMinutes <= startMinutes) return [];

      const slots = [];
      for (let minute = startMinutes; minute < endMinutes; minute += interval) {
        slots.push(this.timeFromMinutes(minute));
      }

      return slots;
    },

    clinicActiveWeekdayKeys() {
      const configured = Array.isArray(this.clinicSchedule?.active_days)
        ? this.clinicSchedule.active_days.filter(Boolean)
        : [];
      // Match backend ClinicSchedule::isActiveWeekday — unconfigured / empty
      // active_days means every weekday is bookable, not "no days".
      if (!this.clinicSchedule?.is_configured || !configured.length) {
        return ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
      }
      return configured;
    },

    createRowsForAddedDay(date) {
      const dayKey = this.clinicDayKey(date);
      const activeDays = new Set(this.clinicActiveWeekdayKeys());

      if (!activeDays.has(dayKey)) {
        return [this.createEmptyAppointmentRow()];
      }

      const slots = this.generateClinicTimeSlots(dayKey);

      if (!slots.length) {
        return [this.createEmptyAppointmentRow()];
      }

      return slots.map(time => ({
        ...this.createEmptyAppointmentRow(),
        time
      }));
    },

    createScheduleDay(dayNum, date) {
      const event = this.holidays[dayNum] || null;

      return {
        id: this._idCounter++,
        dayNum,
        dateLabel: date.format("dddd jD jMMMM"),
        holidayTitle: event?.title || "",
        isHoliday: date.day() === 5 || event?.holiday === true,
        rows: [],
        collapsed: this.shouldCollapseScheduleDay(dayNum)
      };
    },

    generateClinicScheduleForCurrentMonth() {
      const { year, month } = this.parseJalaliMonth();
      if (!year || !month) return;
      const daysInMonth = moment.jDaysInMonth(year, month - 1);
      const activeDays = new Set(this.clinicActiveWeekdayKeys());
      const todayKey = moment().format('jYYYY-jMM-jDD');
      let changed = false;

      for (let i = 1; i <= daysInMonth; i++) {
        const date = moment(`${year}/${month}/${i}`, "jYYYY/jM/jD");
        if (!date.isValid()) continue;
        const dayKey = this.clinicDayKey(date);
        const dateKey = date.format('jYYYY-jMM-jDD');

        if (dateKey < todayKey) continue;
        if (!activeDays.has(dayKey)) continue;

        const slots = this.generateClinicTimeSlots(dayKey);
        if (!slots.length) continue;

        let day = this.days.find(item => Number(item.dayNum) === i);
        if (!day) {
          day = this.createScheduleDay(i, date);
          this.days.push(day);
          changed = true;
        }

        if (!Array.isArray(day.rows)) day.rows = [];

        const existingTimes = new Set(day.rows.map(row => String(row.time || "").trim()).filter(Boolean));
        slots.forEach(time => {
          if (existingTimes.has(time)) return;
          day.rows.push({
            ...this.createEmptyAppointmentRow(),
            time
          });
          changed = true;
        });

        this.sortDayRowsByTime(day);
      }

      this.days.sort((a, b) => Number(a.dayNum) - Number(b.dayNum));
      return changed;
    },

    

    async fetchDoctorsAndStaff() {
      const [doctors, staff, inventory, inventoryContext] =
        await Promise.all([
          axios.get("/api/doctors"),
          axios.get("/api/staff"),
          axios.get("/api/inventory"),
          axios.get("/api/inventory/context")
        ]);

      this.doctors = doctors.data;

      this.doctorOptions = doctors.data;

      this.staff = staff.data;

      this.consultantOptions =
        staff.data.map(s => s.name);

      this.inventoryItems = inventory.data;
      this.addonDefinitions = Array.isArray(inventoryContext.data.addons)
        ? inventoryContext.data.addons
        : [];

      this.serviceSections = (inventoryContext.data.sections || []).slice();

      this.serviceOptions =
        inventory.data.map(i => i.name);

      this.inventoryStock = {};

      inventory.data.forEach(i => {
        this.inventoryStock[i.name] = i.stock;
      });
    },

    async fetchChannels() {
      const res =
        await axios.get("/api/channels");

      this.sourceOptions = res.data;
    },

    async fetchPaymentConfig() {
      const [optionsRes, settingsRes] = await Promise.all([
        axios.get("/api/payment-options"),
        axios.get("/api/settings")
      ]);

      this.paymentOptions = this.normalizePaymentOptions(optionsRes.data);

      if (settingsRes.data.appointment_columns) {
        this.appointmentColumns = {
          ...this.appointmentColumns,
          ...settingsRes.data.appointment_columns
        };
      }
      if (settingsRes.data.wallet_settings) this.walletSettings = { ...this.walletSettings, ...settingsRes.data.wallet_settings };
      const templates = settingsRes.data.sms_settings?.templates || [];
      this.enabledCompletionSmsTypes = templates
        .filter(template => ['treatment_care', 'payment_link', 'welcome'].includes(template.category)
          && template.active && String(template.content || '').trim())
        .map(template => template.category);

      if (settingsRes.data.clinic_schedule) {
        this.clinicSchedule = {
          ...this.clinicSchedule,
          ...settingsRes.data.clinic_schedule,
          day_times: {
            ...this.clinicSchedule.day_times,
            ...(settingsRes.data.clinic_schedule.day_times || {})
          }
        };
        this.monthDaysCache = {};
        this.searchMonthDaysCache = {};
      }
    },

    async fetchPaymentOptions() {
      try {
        const { data } = await axios.get('/api/payment-options');
        this.paymentOptions = this.normalizePaymentOptions(data);
      } catch (error) {
        console.error('دریافت تنظیمات پرداخت انجام نشد', error);
      }
    },

    async fetchData(force = false) {
      const targetMonth = this.months[this.currentMonth];
      if (!targetMonth) return;

      // [] is truthy — an empty, dirty, or search-stub cached month must not
      // short-circuit and hydrate incomplete rows into the editable schedule.
      const cachedDays = this.monthDaysCache[targetMonth];
      if (!force && this.isMonthDaysCacheUsable(cachedDays)) {
        this.isFetching = true;
        this.resetTableFilterVisibilityTracking();
        this.days = cachedDays;
        this.generateClinicScheduleForCurrentMonth();
        this.monthDaysCache[targetMonth] = this.days;
        this.restorePendingDraft();
        this.expandMatchingFilteredDays();
        this.lastPersistedScheduleFingerprint = this.scheduleFingerprint();
        this.isFetching = false;
        this.syncTableHorizontalScrollOrigin();
        return;
      }

      this.isFetching = true;

      try {
        const previousUnreadKeys = new Set(this.doctorNoteUnreadSnapshot || []);
        let data = this.monthAppointmentsCache[targetMonth];

        if (force || !data) {
          const appointmentsRes = await axios.get("/api/appointments", { params: { month: targetMonth } });
          data = Array.isArray(appointmentsRes.data) ? appointmentsRes.data : [];
          this.monthAppointmentsCache[targetMonth] = data;
        }

        // اگر کاربر هنگام دریافت اطلاعات ماه دیگری را انتخاب کرده باشد،
        // پاسخ را برای مراجعه بعدی کش می‌کنیم ولی صفحه فعلی را بازنویسی نمی‌کنیم.
        if (this.months[this.currentMonth] !== targetMonth) {
          this.isFetching = false;
          return;
        }

        const month = targetMonth;
        this.hiddenScheduleDayNumbers = [];
        this.resetTableFilterVisibilityTracking();

        this.days = [];

        data.forEach(item => {
          let day = this.days.find(d => Number(d.dayNum) === Number(item.day_num));

          if (!day) {
            const { year, month: m } = this.parseJalaliMonth();
            const date = moment(`${year}/${m}/${item.day_num}`, "jYYYY/jM/jD");
            const event = this.holidays[Number(item.day_num)] || null;

            day = {
              id: this._idCounter++,
              dayNum: Number(item.day_num),
              dateLabel: date.format("dddd jD jMMMM"),
              holidayTitle: event?.title || "",
              isHoliday: date.day() === 5 || event?.holiday === true,
              rows: [],
              collapsed: this.shouldCollapseScheduleDay(Number(item.day_num))
            };

            this.days.push(day);
          }

          const services = item.services?.length
            ? item.services.map((s, serviceIndex) => ({
                name: s.name || "",
                inventory_id: this.stableInventoryIdForService(s),
                sectionId: s.sectionId || s.section_id || this.sectionIdForService(s.name),
                rootSectionId: s.rootSectionId || s.root_section_id || this.rootSectionIdFor(s.sectionId || s.section_id || this.sectionIdForService(s.name)),
                tags: Array.isArray(s.tags) ? s.tags : [],
                cc: s.cc || "",
                doctor: s.doctor || "",
                consultant: s.consultant || "",
                discount: (s.discount || this.legacyServiceDiscount(item, serviceIndex)) ? this.formatDisplayMoney(s.discount || this.legacyServiceDiscount(item, serviceIndex)) : "",
                adjustment_mode: s.adjustment_mode || "discount",
                surcharge_for_doctor_commission: Boolean(s.surcharge_for_doctor_commission),
                ...this.serviceMeta(s),
                _lastSavedCc: parseInt(s.cc) || 0
                ,addons: (s.addons || []).map((addon, index) => ({ name:addon.name || '', addon_definition_id:addon.addon_definition_id || null, cc:addon.cc || '', discount:addon.discount ? this.formatDisplayMoney(addon.discount) : '', adjustment_mode:addon.adjustment_mode || 'discount', discount_source:addon.discount_source || 'shared', surcharge_for_doctor_commission:Boolean(addon.surcharge_for_doctor_commission), _key:`addon-loaded-${index}-${Date.now()}` }))
              }))
            : [{
                name: "",
                sectionId: "",
                rootSectionId: "",
                cc: "",
                doctor: "",
                consultant: "",
                discount: ""
                ,_lastSavedCc: 0
                ,addons: []
              }];
          // بخش انتخاب‌شده روی نوبت را به ردیف‌های خدمت بدون ریشه برگردان تا در جدول قابل تکمیل بمانند.
          const loadedRoots = this.normalizeServiceSectionIds(item.service_types);
          if (loadedRoots.length === 1) {
            services.forEach(service => {
              if (!service.rootSectionId) service.rootSectionId = loadedRoots[0];
            });
          }

          day.rows.push({
            _rowId: `row-${this._rowCounter++}`,
            appointmentId: item.id || null,
            lockVersion: Number(item.lock_version || 1),
            registeredBy: item.registered_by || "",
            registeredAt: item.registered_at || item.created_at || "",
            lastEditedBy: item.last_edited_by || "",
            lastEditedAt: item.last_edited_at || "",
            patientId: item.patient_id || null,
            lastname: item.lastname || "",
            gender: item.gender || "",
            phone: item.phone || "",
            fileNumber: item.file_number || "",
            profileThumbnailUrl: this.patientPhotoUrl(item),
            profilePhotoUrl: this.patientOriginalPhotoUrl(item),
            hasPatientFile: !!item.has_patient_file,
            patientFileComplete: !!item.patient_file_complete,
            time: item.time || "",
            _persistedTime: item.time || "",
            durationMinutes: Number(item.duration_minutes || 0),
            status: this.emptyScheduleCellValue(item.status),
            arrivedAt: item.arrived_at || "",
            waitMinutes: item.wait_minutes == null ? null : Number(item.wait_minutes),
            doctor: item.doctor || "",
            consultant: item.consultant || "",
            source: item.source || "",
            doctorCommissionEnabled: item.doctor_commission_enabled !== false,
            staffCommissionEnabled: item.staff_commission_enabled !== false,
            referralRewardEnabled: item.referral_reward_enabled !== false,
            _commissionSource: item.source || '',
            _commissionLocked: item.done === 'انجام شد',
            description: item.description || "",
            doctorNote: item.doctor_note || "",
            noteMessageCount: Number(item.note_message_count || 0),
            doctorNoteUnread: Boolean(item.doctor_note_unread),
            done: this.emptyScheduleCellValue(item.done),
            completedAt: item.completed_at || "",
            beforePhotoTakenAt: item.before_photo_taken_at || "",
            beforePhotoTakenById: item.before_photo_taken_by_id || null,
            beforePhotoTakenByName: item.before_photo_taken_by_name || "",
            afterPhotoTakenAt: item.after_photo_taken_at || "",
            afterPhotoTakenById: item.after_photo_taken_by_id || null,
            afterPhotoTakenByName: item.after_photo_taken_by_name || "",
            amount: item.amount ? this.formatDisplayMoney(item.amount) : "",
            originalAmount: item.original_amount ? this.formatDisplayMoney(item.original_amount) : "",
            debt: item.debt ? this.formatDisplayMoney(item.debt) : "",
            originalDebt: Number(item.debt || 0),
            patientOutstandingDebt: Number(item.patient_outstanding_debt || 0),
            paymentMethod: item.payment_method || "",
            paymentAccount: item.payment_account || "",
            paymentDetails: this.normalizePaymentDetails(item.payment_details || {}),
            paymentLink: item.payment_link || "",
            paymentLinkSentCount: Number(item.payment_link_sent_count || 0),
            paymentLinkLastSentAt: item.payment_link_last_sent_at || "",
            referrerPhone: item.referrer_phone || "",
            ...this.referrerFieldsFromServer(item),
            ...this.scheduleReferrerFieldsFromServer(item),
            referralScore: item.referral_score ? this.formatDisplayMoney(item.referral_score) : "",
            referralCommissionType: item.referral_commission_type || "",
            referralCommissionValue: Number(item.referral_commission_value || 0),
            walletBalance: Number(item.wallet_balance || 0),
            walletApplied: item.wallet_applied ? this.formatDisplayMoney(item.wallet_applied) : "",
            discount: item.discount ? this.formatDisplayMoney(item.discount) : "",
            newCustomer: !!item.new_customer,
            customerLevel: this.normalizeCustomerLevel(item.customer_level),
            appointmentSms: this.emptyScheduleCellValue(item.appointment_sms),
            infoSms: this.emptyScheduleCellValue(item.info_sms),
            completionSmsStatuses: item.completion_sms_statuses || {},
            automaticSms: item.automatic_sms || { items: [], total_count: 0, active_count: 0, sent_count: 0, failed_count: 0, has_active: false },
            serviceTypes: this.normalizeServiceSectionIds(item.service_types),
            services
          });
        });

        // Empty time slots are UI schedule, not appointment records. Generate
        // them locally around the small set of persisted, occupied rows.
        this.generateClinicScheduleForCurrentMonth();
        this.days.forEach(day => this.sortDayRowsByTime(day));
        this.days.sort((a, b) => a.dayNum - b.dayNum);
        this.days.forEach(day => {
          day.rows.forEach((row, rowIndex) => {
            row._persistedStateFingerprint = this.appointmentRowStateFingerprint(day, row, rowIndex);
          });
        });
        const monthPrefix = `${targetMonth}|`;
        const nextUnreadKeys = new Set(
          [...(this.doctorNoteUnreadSnapshot || [])].filter(key => !String(key).startsWith(monthPrefix))
        );
        this.days.forEach(day => {
          day.rows.forEach(row => {
            if (row.doctorNoteUnread) nextUnreadKeys.add(this.appointmentNoteKey(row));
          });
        });
        const hasNewUnreadDoctorNote = [...nextUnreadKeys].some(key => !previousUnreadKeys.has(key));
        if (this.doctorNoteUnreadInitialized && hasNewUnreadDoctorNote && this.canSeeDoctorNoteAlert) this.playDoctorNoteBell();
        this.doctorNoteUnreadSnapshot = nextUnreadKeys;
        this.doctorNoteUnreadInitialized = true;
        this.emitDoctorNoteUnreadToMenu();
        this.monthDaysCache[targetMonth] = this.days;

      } catch (e) {
        console.error(e);
        if (this.months[this.currentMonth] === targetMonth) {
          // A temporary API failure must not make the month look deleted.
          // Empty slots are derived from clinic hours and are never persisted.
          // Keep the last successful view when available; otherwise render the
          // configured schedule locally and clearly report the loading error.
          const cachedDays = this.monthDaysCache[targetMonth];
          if (Array.isArray(cachedDays) && cachedDays.length) {
            this.days = cachedDays;
          } else {
            this.days = [];
            this.generateClinicScheduleForCurrentMonth();
          }
          Swal.fire({
            icon: "error",
            title: "دریافت نوبت‌ها انجام نشد",
            text: e.response?.data?.message || "برنامه روزهای کاری نمایش داده شد؛ برای دریافت نوبت‌ها دوباره تلاش کنید."
          });
        }
      }

      // Draftهای نسخه‌های قدیمی هرگز نباید دادهٔ سرور را جایگزین کنند.
      // تنها منبع حقیقت پس از بارگذاری، پاسخ API است.
      this.clearPendingDraft(targetMonth);
      this.lastPersistedScheduleFingerprint = this.scheduleFingerprint();
      this.expandMatchingFilteredDays();
      this.isFetching = false;
      this.syncTableHorizontalScrollOrigin();
    },

    updateRowAmounts(row) {

      let totalAmount = 0;

      this.expandedServices(row).forEach(service => {

        const item =
          this.getServiceData(service);

        if (!item) return;

        const cc =
          Number(service.cc || 0);

        if (cc <= 0) return;

        totalAmount +=
          Number(item.amount || 0) * cc;

      });

      row.originalAmount =
        this.formatDisplayMoney(totalAmount);

      this.calculateReferralRewardForRow(row);
      this.calculateFinalAmount(row);
    },

    calculateFinalAmount(row) {

      const original =
        this.moneyToNumber(row.originalAmount);

      const discount = this.totalServiceDiscount(row);
      const surcharge = this.totalServiceSurcharge(row);
      const manualOverage = Math.max(0, this.moneyToNumber(row?.paymentDetails?.manual_overage || 0));
      row.discount = discount ? this.formatDisplayMoney(discount) : "";

      const walletApplied = Math.min(
        this.moneyToNumber(row.walletApplied),
        Math.max(0, original + surcharge + manualOverage - discount)
      );
      row.walletApplied = walletApplied ? this.formatDisplayMoney(walletApplied) : "";

      const finalAmount =
        Math.max(
          original + surcharge + manualOverage - discount - walletApplied,
          0
        );

      row.amount =
        this.formatDisplayMoney(finalAmount);
    },

    getServiceData(service) {
      const addonDefinitionId = typeof service === 'object' ? service?.addon_definition_id : null
      if (addonDefinitionId) {
        const item = this.addonDefinitions.find(i => Number(i.id) === Number(addonDefinitionId))
        if (item) return item
      }
      const inventoryId = typeof service === 'object' ? service?.inventory_id : null
      if (inventoryId) {
        const item = this.inventoryItems.find(i => Number(i.id) === Number(inventoryId))
        if (item) return item
      }
      const serviceName = typeof service === 'object' ? service?.name : service
      return this.inventoryItems.find(i => i.name === serviceName) || null;
    },

    calculateClinicProfitRow(row) {

      if (!row.services || !row.services.length)
        return 0;

      // بدون «انجام شد» یا پرداخت ثبت‌شده، سود کلینیک (و کسر دستمزد/پورسانت) محاسبه نمی‌شود.
      if (!this.appointmentCommissionsReady(row)) return 0;

      let totalAmount = 0;
      let totalCost = 0;
      let doctorShare = 0;
      let consultantShare = 0;

      this.expandedServices(row).forEach(service => {

        const item =
          this.getServiceData(service);

        if (!item) return;

        const cc =
          Number(service.cc || 0);

        if (cc <= 0) return;

        const grossServiceAmount = Number(item.amount || 0) * cc;
        const serviceAmount = this.serviceNetAmount(service, grossServiceAmount);

        const materialCost =
          Number(item.price || 0) * cc;

        totalAmount += serviceAmount;

        totalCost += materialCost;

        doctorShare += this.serviceCommission(this.serviceDoctor(service, row), 'doctor', row, service, item, cc);

        consultantShare += this.serviceCommission(this.serviceConsultant(service, row), 'staff', row, service, item, cc);

      });

      return (
        totalAmount -
        totalCost -
        doctorShare -
        consultantShare
      );
    },

    moneyToNumber(value) {

      if (
        value === null ||
        value === undefined
      ) return 0;

      const clean =
        value
          .toString()
          .replace(/,/g, "")
          .replace(/[^\d.-]/g, "");

      return Number(clean) || 0;
    },

    formatDisplayMoney(value) {
      // مبلغی که قبلاً جداکننده گرفته («500,000») هم درست خوانده می‌شود؛ قبلاً NaN می‌شد و
      // باز کردن پنجرهٔ تایم‌لاین مبلغ تخفیف/مازاد خدمات را از بین می‌برد.
      const amount = typeof value === 'string' ? this.moneyToNumber(value) : Number(value || 0);
      return (Number.isFinite(amount) ? amount : 0).toLocaleString();
    },

    formatMoney(row, field) {

      if (!row[field]) {
        row[field] = "";
        return;
      }

      let val =
        row[field]
          .toString()
          .replace(/,/g, "");

      row[field] =
        Number(val || 0).toLocaleString();
    },

    pendingDraftKey(month = this.months[this.currentMonth]) {
      return `appointment-pending-draft:${month || 'unknown'}`;
    },

    persistPendingDraft(targetMonth = null, targetDays = null) {
      if (this.isFetching && !targetDays) return;

      const month = targetMonth || this.months[this.currentMonth];
      const days = targetDays || this.days;
      if (!month || !Array.isArray(days)) return;

      try {
        localStorage.setItem(this.pendingDraftKey(month), JSON.stringify({
          version: this.draftRevision,
          savedAt: Date.now(),
          days
        }));
      } catch (error) {
        // Local storage can be unavailable or full; saving to the API still continues.
        console.warn('ذخیره نسخه موقت نوبت‌ها انجام نشد.', error);
      }
    },

    restorePendingDraft() {
      const month = this.months[this.currentMonth];
      if (!month) return false;

      try {
        const draft = JSON.parse(localStorage.getItem(this.pendingDraftKey(month)) || 'null');
        if (!Array.isArray(draft?.days)) return false;

        this.days = draft.days;
        this.draftRevision = Number(draft.version || 0);
        this.days.forEach(day => {
          day.id ||= this._idCounter++;
          day.rows = (day.rows || []).filter(row => {
            if (row.appointmentId && this.isRecentlyDeletedAppointment(row.appointmentId)) {
              return false;
            }
            row._rowId ||= `row-${this._rowCounter++}`;
            if (row.appointmentId) {
              row.lockVersion = Math.max(1, Number(row.lockVersion) || 1);
            }
            row.paymentDetails = this.normalizePaymentDetails(row.paymentDetails || {});
            row.services = Array.isArray(row.services) && row.services.length
              ? row.services
              : this.createEmptyAppointmentRow().services;
            return true;
          });
        });
        return true;
      } catch (error) {
        console.warn('بازیابی نسخه موقت نوبت‌ها انجام نشد.', error);
        return false;
      }
    },

    clearPendingDraft(month = this.months[this.currentMonth]) {
      if (!month) return;
      localStorage.removeItem(this.pendingDraftKey(month));
    },

    // درصد پورسانت منبع برای مشتری جدید یا قدیمی؛ null یعنی برای این نوع مشتری پورسانتی تعریف نشده.
    resourceCustomerPercent(resource, row) {
      if (!resource) return null;
      const isNew = Boolean(row?.newCustomer);
      const field = isNew ? 'new_customer_bonus' : 'existing_customer_bonus';
      if (field in resource) {
        const value = resource[field];
        return value === null || value === '' ? null : Number(value) || 0;
      }
      const scope = resource.commission_customer_scope || "both";
      if (scope === "none" || (scope === "new" && !isNew) || (scope === "existing" && isNew)) return null;
      return Number(resource.bonus || 0);
    },

    sourceBlocksCommission(row, recipientType) {
      const source = String(row?.source || '').trim().toLocaleLowerCase('fa-IR');
      const enabledField = {
        doctor: 'doctorCommissionEnabled',
        staff: 'staffCommissionEnabled',
        referral: 'referralRewardEnabled',
      }[recipientType];
      const storedSource = String(row?._commissionSource || '').trim().toLocaleLowerCase('fa-IR');
      if (row?.appointmentId && enabledField && (source === storedSource || row._commissionLocked)) {
        return row[enabledField] === false;
      }
      if (!source) return false;
      const exclusionField = {
        doctor: 'exclude_doctor_commission',
        staff: 'exclude_staff_commission',
        referral: 'exclude_referral_reward',
      }[recipientType];
      return this.sourceOptions.some(channel =>
        Boolean(channel?.[exclusionField])
        && String(channel?.name || '').trim().toLocaleLowerCase('fa-IR') === source
      );
    },

    // نوبت‌های قدیمی تخفیف را فقط در سطح نوبت دارند؛ فقط وقتی هیچ خدمتی تخفیف یا اضافه‌مبلغ خودش را ندارد
    // روی خدمت اول نشان داده می‌شود تا با محاسبهٔ حقوق یکی باشد و دو بار کم نشود.
    legacyServiceDiscount(item, serviceIndex) {
      if (serviceIndex !== 0) return 0;
      const hasLineAdjustment = (item?.services || []).some(service =>
        this.moneyToNumber(service?.discount) > 0
        || (service?.addons || []).some(addon => this.moneyToNumber(addon?.discount) > 0));
      return hasLineAdjustment ? 0 : this.moneyToNumber(item?.discount);
    },

    serviceDoctor(service, row) {
      const name = String(service?.doctor || row?.doctor || '').trim();
      return this.doctors.find(doctor => String(doctor.name || '').trim() === name) || null;
    },

    serviceConsultant(service, row) {
      const name = String(service?.consultant || row?.consultant || row?.timelineConsultant || '').trim();
      return this.staff.find(person => String(person.name || '').trim() === name) || null;
    },

    // پورسانت یک خدمت با همان قاعدهٔ حقوق: استثنای شخص، قانون زیربخش، قانون بخش، سپس درصد منابع.
    // قانون‌های ساختار خدمات به نوع مشتری وابسته نیستند و تیک «بعد از کسر مواد» در همهٔ حالت‌های درصدی اعمال می‌شود.
    serviceCommission(resource, recipientType, row, service, item, cc) {
      if (!resource || !item || service?.addon_definition_id || cc <= 0) return 0;
      if (this.sourceBlocksCommission(row, recipientType)) return 0;

      const gross = Number(item.amount || 0) * cc;
      const adjustment = Math.max(0, this.moneyToNumber(service?.discount));
      const surcharge = service?.adjustment_mode === 'surcharge' ? adjustment : 0;
      const discount = surcharge ? 0 : Math.min(adjustment, gross);
      const includeSurcharge = recipientType !== 'doctor' || Boolean(service?.surcharge_for_doctor_commission);
      const materials = Number(item.price || 0) * cc;
      const baseFor = lineDiscount => {
        const lineNet = Math.max(0, gross + (includeSurcharge ? surcharge : 0) - lineDiscount);
        return { net: lineNet, base: resource.commission_after_materials ? Math.max(0, lineNet - materials) : lineNet };
      };
      const discounted = baseFor(discount);
      const commissionFor = (type, value, base) => type === 'fixed'
        ? Math.max(0, Number(value) || 0) * Math.max(1, cc)
        : base * Math.max(0, Number(value) || 0) / 100;
      // منبع تخفیف همان قاعدهٔ سرور: کلینیک = پزشک از مبلغ قبل از تخفیف؛ پزشک = کل تخفیف از سهم پزشک
      // (حداقل صفر)؛ مشترک = تخفیف به نسبت سهم. پورسانت مشاور همیشه از مبلغ بعد از تخفیف است.
      const amount = (type, value) => {
        const shared = commissionFor(type, value, discounted.base);
        if (recipientType !== 'doctor' || discount <= 0) return shared;
        const full = baseFor(0);
        const beforeDiscount = commissionFor(type, value, full.base);
        const source = ['clinic', 'doctor'].includes(service?.discount_source) ? service.discount_source : 'shared';
        if (source === 'clinic') return beforeDiscount;
        if (source === 'doctor') return Math.max(0, beforeDiscount - discount);
        return type === 'fixed' ? (full.net > 0 ? beforeDiscount * discounted.net / full.net : 0) : shared;
      };

      const nameKey = value => String(value || '').trim().toLocaleLowerCase('fa-IR');
      const rules = item.commissions || [];
      let exceptions = rules.filter(rule => rule.recipient_type === recipientType
        && ((rule.recipient_id && Number(rule.recipient_id) === Number(resource.id)) || nameKey(rule.recipient_name) === nameKey(resource.name)));
      if (!exceptions.length && resource.user_id) {
        exceptions = rules.filter(rule => rule.recipient_type === 'user' && Number(rule.recipient_id) === Number(resource.user_id));
      }
      if (exceptions.length) return exceptions.reduce((sum, rule) => sum + amount(rule.commission_type, rule.commission_value), 0);

      const sectionRule = this.resolveInventorySectionCommission(item);
      if (sectionRule) return amount(sectionRule.type, sectionRule.value);

      const percent = this.resourceCustomerPercent(resource, row);
      return percent === null ? 0 : amount('percent', percent);
    },

    resolveInventorySectionCommission(item) {
      const sections = this.serviceSections || [];
      let section = sections.find(entry => Number(entry.id) === Number(item?.section_id || item?.sectionId));
      while (section) {
        const type = section.commission_type || section.commissionType;
        if (type === 'percent' || type === 'fixed') {
          return { type, value: Number(section.commission_value ?? section.commissionValue) || 0 };
        }
        const parentId = section.parent_id || section.parentId;
        section = parentId ? sections.find(entry => Number(entry.id) === Number(parentId)) : null;
      }
      return null;
    },

    salesSalaryBonus(resource, totalSales) {
      if (!resource?.sales_bonus_enabled) return 0;
      const tier = (resource.sales_bonus_tiers || [])
        .filter(item => Number(item.sales_from || 0) > 0 && Number(totalSales) >= Number(item.sales_from || 0))
        .sort((a, b) => Number(b.sales_from) - Number(a.sales_from))[0];
      return Number(tier?.salary_addition || 0);
    },

    formatSignedMoney(row, field) {
      const raw = String(row[field] ?? "").replace(/,/g, "").trim();

      if (!raw || raw === "-") {
        row[field] = raw;
        return;
      }

      const isNegative = raw.startsWith("-");
      const digits = raw.replace(/[^\d]/g, "");

      if (!digits) {
        row[field] = isNegative ? "-" : "";
        return;
      }

      row[field] = `${isNegative ? "-" : ""}${Number(digits).toLocaleString()}`;
    },

    saveErrorMessage(error) {
      const validationErrors = error?.response?.data?.errors;
      if (error?.response?.status === 422 && validationErrors && typeof validationErrors === 'object') {
        const messages = [...new Set(Object.values(validationErrors).flat())]
          .filter(message => typeof message === 'string' && message.trim());
        if (messages.length) return messages.join('\n');
      }
      const status = Number(error?.response?.status || 0);
      if (status >= 500) {
        return 'ذخیره نوبت‌ها با خطای غیرمنتظره روبه‌رو شد. تغییرات شما روی این دستگاه حفظ شده است.';
      }
      const message = String(error?.response?.data?.message || '').trim();
      if (message) return message;

      if (!error?.response) {
        return 'ارتباط با سرور نوبت‌دهی برقرار نشد. تغییرات شما روی این دستگاه حفظ شده و با برقراری اتصال دوباره ارسال می‌شود.';
      }

      return 'ذخیره نوبت‌ها با خطای غیرمنتظره روبه‌رو شد. تغییرات شما روی این دستگاه حفظ شده است.';
    },

    isRetriableSaveError(error) {
      const status = Number(error?.response?.status || 0);
      return !status || status === 423 || status === 429 || status >= 500;
    },

    isSmsSettingsDisabled(message) {
      return String(message || '').includes('در تنظیمات غیرفعال است');
    },

    slotConfirmKey(day, row, month = null) {
      return `${month || this.months[this.currentMonth] || ''}|${day?.dayNum || ''}|${String(row?.time || '').slice(0, 5)}`;
    },

    /** نوبت‌های فعال دیگرِ همان روز و ساعت (کنسل و منتقل‌شده ساعت را پر نمی‌کنند). */
    slotOccupants(day, row, self = row) {
      const time = String(row?.time || '').slice(0, 5);
      if (!day || !time) return [];
      return (day.rows || []).filter(other => other !== self && other !== row
        && String(other.time || '').slice(0, 5) === time
        && !this.isEmptyAppointmentRow(other)
        && !['انتقال داده شده', 'کنسل شد'].includes(String(other.status || '').trim()));
    },

    async askOccupiedSlot(day, time, occupants, serverMessage = '') {
      const escape = value => String(value || '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
      const names = occupants.map(item => (typeof item === 'string' ? item : item.lastname) || 'بدون نام').slice(0, 3);
      const dayLabel = day?.dateLabel || (day?.dayNum ? `روز ${day.dayNum}` : '');
      const result = await Swal.fire({
        icon: 'warning',
        title: 'این ساعت قبلاً پر شده است',
        html: `${serverMessage ? `<p>${escape(serverMessage)}</p>` : `<p>نوبت <b>${escape(dayLabel)}</b> ساعت <b>${escape(String(time || '').slice(0, 5))}</b> قبلاً برای «${names.map(escape).join('»، «')}» ثبت شده است.</p>`}<p>آیا اطمینان دارید که می‌خواهید در همین ساعت هم نوبت ثبت کنید؟</p>`,
        showCancelButton: true,
        confirmButtonText: 'بله، ثبت شود',
        cancelButtonText: 'خیر، ثبت نشود',
        reverseButtons: true,
        focusCancel: true,
      });
      return result.isConfirmed;
    },

    /** ردیف رد‌شده: نوبت تازه حذف و جابه‌جایی به ساعت قبلی برمی‌گردد. */
    discardOccupiedSlotRow(day, row) {
      if (!day) return;
      this.clearRowSaveFailed(row);
      this.clearTableRowAutoDefaults(row);
      if (row.appointmentId && row._persistedTime) {
        row.time = row._persistedTime;
        this.sortDayRowsByTime(day);
        return;
      }
      this.unpinTableRowFromFilters(row);
      const index = day.rows.indexOf(row);
      if (index >= 0) day.rows.splice(index, 1);
    },

    async confirmOccupiedSlots(days, month = null) {
      for (const day of days) {
        for (const row of [...(day.rows || [])]) {
          if (!this.rowShouldPersist(row) || !String(row.time || '').trim()) continue;
          const movesSlot = !row.appointmentId || (row._persistedTime !== undefined && row._persistedTime !== row.time);
          const key = this.slotConfirmKey(day, row, month);
          if (!movesSlot || row._occupiedSlotConfirmedFor === key) continue;
          const occupants = this.slotOccupants(day, row);
          if (!occupants.length) continue;
          if (await this.askOccupiedSlot(day, row.time, occupants)) row._occupiedSlotConfirmedFor = key;
          else this.discardOccupiedSlotRow(day, row);
        }
      }
    },

    async resolveOccupiedRejections(rejections, days, month = null) {
      let confirmed = false;
      for (const { row, data } of rejections) {
        const day = days.find(item => (item.rows || []).includes(row));
        if (!day) continue;
        if (await this.askOccupiedSlot(day, row.time, data.occupants || [], data.message || '')) {
          row._occupiedSlotConfirmedFor = this.slotConfirmKey(day, row, month);
          confirmed = true;
        } else {
          this.discardOccupiedSlotRow(day, row);
        }
      }
      return confirmed;
    },

    // وقتی سرور نوبت را خارج از ذخیرهٔ ردیف تغییر می‌دهد (تسویه با بیعانه، پرداخت بدهی و...)،
    // نسخه و «وضعیت ذخیره‌شده» ردیف باید همان لحظه به‌روز شود؛ وگرنه ذخیرهٔ بعدی همین ردیف
    // (مثلاً توضیحات) با نسخهٔ قدیمی رفته و با خطای 409 کل ذخیره رد می‌شد.
    markRowSyncedWithServer(row, lockVersion = null) {
      if (!row) return;
      if (lockVersion) row.lockVersion = Number(lockVersion);
      const day = this.days.find(item => (item.rows || []).includes(row));
      const rowIndex = day ? day.rows.indexOf(row) : -1;
      if (rowIndex >= 0) row._persistedStateFingerprint = this.appointmentRowStateFingerprint(day, row, rowIndex);
    },

    // تعارض نسخه (409): آخرین نسخهٔ سرور گرفته می‌شود و فقط فیلدهایی که کاربر در این صفحه
    // تغییر داده (نسبت به آخرین وضعیت ذخیره‌شده) روی آن می‌نشیند؛ بعد دوباره ذخیره می‌شود.
    async recoverConflictedRows(conflicts, scheduledDays, scheduledMonth = null) {
      const recoveredRows = new Set();
      for (const row of conflicts) {
        if (!row?.appointmentId || !row._persistedStateFingerprint) continue;
        let base;
        try { base = JSON.parse(row._persistedStateFingerprint)?.row; } catch { base = null; }
        if (!base) continue;
        try {
          const { data } = await axios.get(`/api/appointments/${row.appointmentId}`);
          if (!data?.appointment?.id) {
            this.dropMissingAppointmentRows(row.appointmentId, scheduledDays, row.time || '');
            continue;
          }
          const day = scheduledDays.find(item => (item.rows || []).includes(row));
          const rowIndex = day ? day.rows.indexOf(row) : -1;
          if (rowIndex < 0) continue;
          // If the appointment was moved to another month or day on the server,
          // never rebase lockVersion onto the old day (that would move it back).
          if (
            (scheduledMonth && String(data.appointment.month || '') !== String(scheduledMonth))
            || Number(data.appointment.day_num || 0) !== Number(day.dayNum || 0)
          ) {
            continue;
          }
          const server = this.realtimeAppointmentRow(data.appointment);
          const edited = mergeConflictedRow(row, base, server);
          const localEdits = Object.fromEntries(edited.map(key => [key, row[key]]));
          row.lockVersion = Math.max(1, Number(data.appointment.lock_version || row.lockVersion || 1));
          // «ذخیره‌شده» = نسخهٔ سرور؛ پس ویرایش‌های کاربر تغییر به حساب می‌آیند و دوباره فرستاده می‌شوند.
          const snapshot = { ...row, ...Object.fromEntries(Object.keys(localEdits).map(key => [key, server[key]])) };
          row._persistedStateFingerprint = this.appointmentRowStateFingerprint(day, snapshot, rowIndex);
          recoveredRows.add(row);
        } catch (error) {
          if (this.isAppointmentMissingError(error) || Number(error?.response?.status) === 404) {
            this.dropMissingAppointmentRows(row.appointmentId, scheduledDays, row.time || '');
            continue;
          }
          // دسترسی یا شبکه؛ همان خطای معمول به کاربر نشان داده می‌شود.
        }
      }
      return recoveredRows;
    },

    retrySave(error, target = null) {
      if (!this.isRetriableSaveError(error) || this.saveRetryCount >= 3) return false;

      const retryDelays = [700, 1600, 3200];
      const delay = retryDelays[this.saveRetryCount++] || 3200;
      clearTimeout(this.saveRetryTimeout);
      this.saveRetryTimeout = setTimeout(() => this.saveData(0, true, target), delay);
      return true;
    },

    saveData(delay = 700, force = false, target = null, options = {}) {
      if (this.isFetching && !force) return Promise.resolve(false);

      const completion = new Promise(resolve => this.saveWaiters.push(resolve));

      // ماه و آرایه روزها را هنگام زمان‌بندی ذخیره ثابت نگه می‌داریم؛
      // ممکن است کاربر پیش از اجرای debounce ماه دیگری را انتخاب کند.
      const scheduledMonth = target?.month || this.months[this.currentMonth];
      const scheduledDays = target?.days || this.days;
      if (!scheduledMonth || !Array.isArray(scheduledDays)) {
        // این waiter را همان‌جا resolve کن؛ در غیر این صورت تا ذخیرهٔ بعدی معلق می‌ماند.
        const orphaned = this.saveWaiters.pop();
        if (orphaned) orphaned(false);
        return completion;
      }

      if (
        this.saveTimeout
        && this._pendingSaveTarget
        && this._pendingSaveTarget.month
        && this._pendingSaveTarget.month !== scheduledMonth
        && this.hasDirtyRowsInDays(this._pendingSaveTarget.days)
      ) {
        this.queueSaveTarget(this._pendingSaveTarget.month, this._pendingSaveTarget.days, true);
      }

      clearTimeout(this.saveTimeout);
      this._pendingSaveTarget = { month: scheduledMonth, days: scheduledDays };
      const skipFailedFingerprints = options?.skipFailedFingerprints || null;

      this.saveTimeout =
        setTimeout(async () => {
          this.saveTimeout = null;
          this._pendingSaveTarget = null;

          // نوشتن کل ماه در localStorage کار سنگینی است. آن را فقط یک‌بار
          // پس از توقف ویرایش انجام می‌دهیم، نه در هر ضربه کلید.
          this.persistPendingDraft(scheduledMonth, scheduledDays);

          // ارسال هم‌زمانِ یک ماه می‌تواند باعث بازنویسی‌های متداخل شود.
          // تغییر جدید را پس از پایان درخواست فعلی، یک‌بار دیگر ذخیره می‌کنیم.
          if (this.saveInProgress) {
            this.saveQueued = true;
            this.queueSaveTarget(scheduledMonth, scheduledDays, force);
            return;
          }

          this.saveInProgress = true;
          let saveSucceeded = false;
          let authExpired = false;
          let retryScheduled = false;
          let conflictFollowupNeeded = false;
          let skippedFailedRows = false;
          const failedRowFingerprints = new WeakMap();
          const month = scheduledMonth;
          const payload = [];
          const payloadRows = [];
          const payloadFingerprints = [];

          try {
            const isCurrentMonthTarget = this.months[this.currentMonth] === scheduledMonth && this.days === scheduledDays;

            // A watcher may have queued a save while Vue was hydrating the
            // screen.  If the scheduler state is still exactly the server
            // snapshot, opening the page must be a read-only operation.
            if (!force) {
              if (isCurrentMonthTarget && this.scheduleFingerprint(scheduledDays) === this.lastPersistedScheduleFingerprint) {
                saveSucceeded = true;
                return;
              }
              if (!isCurrentMonthTarget && !this.hasDirtyRowsInDays(scheduledDays)) {
                saveSucceeded = true;
                return;
              }
            }

            const draftRevisionAtRequest = this.draftRevision;

            // ثبت در ساعتی که قبلاً نوبت دارد فقط با تأیید کاربر.
            await this.confirmOccupiedSlots(scheduledDays, month);

            scheduledDays.forEach(day => {
              day.rows.forEach((row, rowIndex) => {
                if (!this.rowNeedsServerWrite(row)) return;
                if (row.appointmentId && this.isRecentlyDeletedAppointment(row.appointmentId)) {
                  this.dropMissingAppointmentRows(row.appointmentId, scheduledDays, row.time || '');
                  return;
                }
                const currentRowFingerprint = this.appointmentRowStateFingerprint(day, row, rowIndex);
                // Existing rows which have not changed are not part of this
                // request. This prevents an edit/new appointment from being
                // rejected because of an unrelated row in the same month.
                if (
                  row.appointmentId &&
                  row._persistedStateFingerprint === currentRowFingerprint
                ) {
                  return;
                }
                if (skipFailedFingerprints && skipFailedFingerprints.get(row) === currentRowFingerprint) {
                  skippedFailedRows = true;
                  return;
                }
                // محاسبه مبلغ کل خدمات
let totalAmount = 0

this.expandedServices(row).forEach(service => {

  const item = this.getServiceData(service)

  if(!item) return

  const cc = Number(service.cc || 0)

  // اگر تعداد سی سی خالی بود حساب نکن
  if(cc <= 0) return

  const serviceAmount =
    Number(item.amount || 0) * cc

  totalAmount += serviceAmount

})



// ثبت مبلغ نهایی داخل ستون مبلغ
row.originalAmount =
  this.formatDisplayMoney(totalAmount)

this.calculateFinalAmount(row)

                payload.push({

                  month,
                  appointment_id:
                    row.appointmentId || null,

                  lock_version: row.appointmentId ? Math.max(1, Number(row.lockVersion) || 1) : null,

                  _client_key: row._rowId,

                  confirm_occupied_slot: row._occupiedSlotConfirmedFor === this.slotConfirmKey(day, row, month) || undefined,

                  day_num:
                    day.dayNum,

                  sort_order:
                    rowIndex,

                  lastname:
                    row.lastname,

                  gender:
                    row.gender,

                  phone:
                    row.phone,

                  file_number:
                    row.fileNumber,

                  time:
                    row.time,

                  duration_minutes: Number(row.durationMinutes || 0) || null,

                  status:
                    row.status,

                  arrived_at:
                    row.arrivedAt || null,

                  wait_minutes: row.waitMinutes == null ? null : Number(row.waitMinutes),

                  doctor:
                    row.doctor,

                  consultant:
                    row.consultant,

                  source:
                    row.source,

                  description:
                    row.description,

                  doctor_note:
                    row.doctorNote || null,

                  done:
                    row.done,

                  completed_at:
                    row.completedAt || null,

                  followup_confirmed:
                    Boolean(row.followupConfirmed),

                  amount:
                    this.moneyToNumber(row.amount),

                  original_amount:
                    this.moneyToNumber(row.originalAmount),

                  debt:
                    this.moneyToNumber(row.debt),

                  payment_method:
                    row.paymentMethod,

                  payment_account:
                    row.paymentAccount,

                  payment_details:
                    this.normalizePaymentDetails(row.paymentDetails || {}),

                  payment_link:
                    row.paymentLink || null,

                  payment_link_sent_count:
                    Number(row.paymentLinkSentCount || 0),

                  payment_link_last_sent_at:
                    row.paymentLinkLastSentAt || null,

                  referrer_phone:
                    row.referrerPhone,

                  referrer_type:
                    row.referrerType || null,

                  referrer_id:
                    this.referrerIdPayload(row),

                  referral_score:
                    this.moneyToNumber(row.referralScore),

                  wallet_applied:
                    this.moneyToNumber(row.walletApplied),

                  referral_commission_type:
                    row.referralCommissionType || null,

                  referral_commission_value:
                    Number(row.referralCommissionValue || 0),

                  discount:
                    this.moneyToNumber(row.discount),

                  new_customer:
                    row.newCustomer,

                  appointment_sms:
                    row.appointmentSms,

                  info_sms:
                    row.infoSms,

                  completion_sms_statuses:
                    row.completionSmsStatuses || {},

                  service_types: this.serviceRootSectionIdsForRow(row),

                  services:
                    row.services.map(s => ({
                      name: s.name || "",
                      inventory_id: this.stableInventoryIdForService(s),
                      section_id: s.sectionId || this.sectionIdForService(s.name, row) || null,
                      root_section_id: s.rootSectionId || this.rootSectionIdFor(s.sectionId || this.sectionIdForService(s.name, row)) || null,
                      tags: Array.isArray(s.tags) ? s.tags : [],
                      cc: s.cc || "",
                      doctor: s.doctor || "",
                      consultant: s.consultant || "",
                      discount: this.moneyToNumber(s.discount),
                      adjustment_mode: s.adjustment_mode || 'discount',
                      surcharge_for_doctor_commission: Boolean(s.surcharge_for_doctor_commission),
                      ...this.serviceMeta(s),
                      addons: (s.addons || []).map(addon => ({ name:addon.name || '', addon_definition_id:addon.addon_definition_id || null, cc:addon.cc || '', discount:this.moneyToNumber(addon.discount), adjustment_mode: addon.adjustment_mode || 'discount', discount_source: addon.discount_source || 'shared', surcharge_for_doctor_commission: Boolean(addon.surcharge_for_doctor_commission) }))
                    }))

                });
                payloadRows.push(row);
                // Keep the exact client state represented by this request.
                // The row may be edited again while the request is in flight;
                // its newer state must never be marked as persisted by this
                // older response.
                payloadFingerprints.push(this.appointmentRowStateFingerprint(day, row, rowIndex));

              });

            });

            if (!payload.length) {
              if (isCurrentMonthTarget && !skippedFailedRows) {
                this.lastPersistedScheduleFingerprint = this.scheduleFingerprint(scheduledDays);
              }
              saveSucceeded = true;
              return;
            }
            // Every changed row is now an independent write. A field change
            // (source, status, service, payment, etc.) cannot be hidden inside
            // or invalidated by a month-wide batch request.
            const rowResponses = await Promise.allSettled(
              payload.map(appointment => axios.post('/api/appointments/row', appointment))
            );
            let firstError = null;
            const occupiedRejections = [];
            const versionConflicts = [];
            rowResponses.forEach((result, index) => {
              if (result.status === 'rejected') {
                if (result.reason?.response?.data?.code === 'slot_occupied') {
                  occupiedRejections.push({ row: payloadRows[index], data: result.reason.response.data });
                  return;
                }
                if (this.isAppointmentMissingError(result.reason) && payloadRows[index]?.appointmentId) {
                  this.dropMissingAppointmentRows(
                    payloadRows[index].appointmentId,
                    scheduledDays,
                    payloadRows[index].time || ''
                  );
                  return;
                }
                if (
                  Number(result.reason?.response?.status) === 409
                  && payloadRows[index]?.appointmentId
                  && !this.isAppointmentMissingError(result.reason)
                  && !this._conflictRecoveryUsed
                ) {
                  versionConflicts.push({
                    row: payloadRows[index],
                    fingerprint: payloadFingerprints[index],
                    error: result.reason
                  });
                  return;
                }
                failedRowFingerprints.set(payloadRows[index], payloadFingerprints[index]);
                this.markRowSaveFailed(payloadRows[index]);
                firstError ||= result.reason;
                return;
              }
              const appointment = result.value.data?.appointment;
              if (!appointment?.id) {
                failedRowFingerprints.set(payloadRows[index], payloadFingerprints[index]);
                this.markRowSaveFailed(payloadRows[index]);
                firstError ||= new Error('Missing appointment confirmation');
                return;
              }
              // A different row failing must never discard this row's ID and
              // version, or a retry could create the same booking again.
              const row = payloadRows[index];
              const wasNewAppointment = !row.appointmentId;
              this.clearRowSaveFailed(row);
              this.clearTableRowAutoDefaults(row);
              row.appointmentId = appointment.id;
              // A realtime event may have reached this tab before the POST
              // response. Keep the edited row and remove any second card for
              // the very same database appointment.
              scheduledDays.forEach(day => {
                day.rows = day.rows.filter(item => item === row || Number(item.appointmentId) !== Number(appointment.id));
              });
              row.lockVersion = Math.max(1, Number(appointment.lock_version || 1));
              if (typeof appointment.patient_file_complete === 'boolean') {
                row.patientFileComplete = appointment.patient_file_complete;
              }
              row._persistedTime = appointment.time || '';
              row.registeredBy = appointment.registered_by || row.registeredBy || '';
              row.registeredAt = appointment.registered_at || row.registeredAt || appointment.created_at || '';
              row.lastEditedBy = appointment.last_edited_by || row.lastEditedBy || '';
              row.lastEditedAt = appointment.last_edited_at || row.lastEditedAt || '';
              row.doctorCommissionEnabled = appointment.doctor_commission_enabled !== false;
              row.staffCommissionEnabled = appointment.staff_commission_enabled !== false;
              row.referralRewardEnabled = appointment.referral_reward_enabled !== false;
              row._commissionSource = appointment.source || '';
              row._commissionLocked = appointment.done === 'انجام شد';
              row.automaticSms = appointment.automatic_sms || row.automaticSms || { items: [], total_count: 0, active_count: 0, sent_count: 0, failed_count: 0, has_active: false };
              // بعد از ثبت نوبت تازه، اگر از پیگیری سناریوی پیامک اتوماتیکی برای این مراجع فعال است نشان داده می‌شود
              // تا کسی که نوبت را ثبت کرده بتواند آن را خاموش کند.
              if (wasNewAppointment && row.automaticSms?.has_active) {
                setTimeout(() => { if (!this.automaticSmsModalRow) this.openAutomaticSmsModal(row); }, 1200);
              }
              const rowDay = scheduledDays.find(day => (day.rows || []).includes(row));
              const rowIndex = rowDay?.rows.indexOf(row) ?? -1;
              const unchangedSinceRequest = rowDay && rowIndex >= 0
                && this.appointmentRowStateFingerprint(rowDay, row, rowIndex) === payloadFingerprints[index];
              if (unchangedSinceRequest) {
                this.applySavedServiceMeta(row, appointment);
                row.arrivedAt = appointment.arrived_at || '';
                row.completedAt = appointment.completed_at || '';
                row.waitMinutes = appointment.wait_minutes == null ? null : Number(appointment.wait_minutes);
                row._persistedStateFingerprint = this.appointmentRowStateFingerprint(rowDay, row, rowIndex);
              } else {
                row._persistedStateFingerprint = payloadFingerprints[index];
              }
            });
            if (occupiedRejections.length && await this.resolveOccupiedRejections(occupiedRejections, scheduledDays, month)) {
              this.queueSaveTarget(month, scheduledDays, true);
            }
            if (versionConflicts.length) {
              const recoveredRows = await this.recoverConflictedRows(
                versionConflicts.map(item => item.row),
                scheduledDays,
                month
              );
              versionConflicts.forEach(item => {
                if (!recoveredRows.has(item.row)) {
                  failedRowFingerprints.set(item.row, item.fingerprint);
                  this.markRowSaveFailed(item.row);
                }
              });
              if (recoveredRows.size > 0) {
                conflictFollowupNeeded = true;
                this.queueSaveTarget(month, scheduledDays, true);
              }
              if (recoveredRows.size < versionConflicts.length) {
                const unrecovered = versionConflicts.find(item => !recoveredRows.has(item.row)) || versionConflicts[0];
                firstError ||= unrecovered.error;
              }
            }
            if (firstError) throw firstError;
            saveSucceeded = true;
            this.saveRetryCount = 0;
            this._saveErrorDialogShown = false;
            this._saveErrorDialogKey = '';

            if (!skippedFailedRows && !this.hasDirtyRowsInDays(scheduledDays)) {
              this.monthDaysCache[month] = scheduledDays;
            } else {
              delete this.monthDaysCache[month];
            }
            delete this.monthAppointmentsCache[month];
            delete this.searchMonthDaysCache[month];

            if (!skippedFailedRows && isCurrentMonthTarget && this.draftRevision === draftRevisionAtRequest) {
              this.lastPersistedScheduleFingerprint = this.scheduleFingerprint(scheduledDays);
              this.clearPendingDraft(month);
            } else if (!skippedFailedRows && !isCurrentMonthTarget && !this.hasDirtyRowsInDays(scheduledDays)) {
              this.clearPendingDraft(month);
            } else if (isCurrentMonthTarget && !this.hasDirtyRowsInDays(scheduledDays)) {
              // Missing-appointment rows were dropped; mark the view clean so
              // autosave does not keep retrying and toasting.
              this.lastPersistedScheduleFingerprint = this.scheduleFingerprint(scheduledDays);
              this.clearPendingDraft(month);
            }

          } catch (e) {

            console.error(e);

            if (e.isAuthExpired || [401, 419].includes(e.response?.status)) {
              authExpired = true;
              return;
            }

            if (this.isAppointmentMissingError(e)) {
              const missingId = Number(
                e?.response?.data?.appointment_id
                || payloadRows.find(row => row?.appointmentId)?.appointmentId
                || 0
              );
              if (missingId) {
                this.dropMissingAppointmentRows(missingId, scheduledDays);
              } else {
                // Drop every payload id that may have been deleted cross-device.
                payloadRows.forEach(row => {
                  if (row?.appointmentId) this.dropMissingAppointmentRows(row.appointmentId, scheduledDays, row.time || '');
                });
              }
              if (!this.hasDirtyRowsInDays(scheduledDays)) {
                saveSucceeded = true;
                this._saveErrorDialogShown = false;
                this._saveErrorDialogKey = '';
                this.lastPersistedScheduleFingerprint = this.scheduleFingerprint(scheduledDays);
                this.clearPendingDraft(month);
                return;
              }
            }

            // Invalidate cached representations on any save failure so returning
            // to this month always reconciles with authoritative server state.
            delete this.monthAppointmentsCache[month];
            delete this.monthDaysCache[month];
            delete this.searchMonthDaysCache[month];

            // خطای شبکه و قفل کوتاه‌مدت ماه معمولاً گذرا هستند. ابتدا بدون
            // مزاحمت کاربر دوباره تلاش می‌کنیم؛ نسخهٔ محلی نیز تا موفقیت حذف نمی‌شود.
            retryScheduled = this.retrySave(e, { month, days: scheduledDays });
            if (!retryScheduled) {
              const errorKey = `${Number(e?.response?.status || 0)}:${this.saveErrorMessage(e)}`;
              if (!this._saveErrorDialogShown || this._saveErrorDialogKey !== errorKey) {
                this._saveErrorDialogShown = true;
                this._saveErrorDialogKey = errorKey;
                Swal.fire({
                  icon: "error",
                  title: "ذخیره نوبت‌ها انجام نشد",
                  text: this.saveErrorMessage(e)
                });
              }
            }

          } finally {
            this.saveInProgress = false;
            const queuedEntries = Object.values(this._queuedSaveTargets || {});
            this._queuedSaveTargets = {};
            const hadSaveQueued = this.saveQueued;
            this.saveQueued = false;

            // اول waiterهای فعلی (از جمله ثبت نوبت تایم‌لاین) را resolve کن؛
            // قبلاً با return زودهنگام بعد از saveData مجدد، Promise مودال تا ابد معلق می‌ماند
            // و timelineSaving روی true گیر می‌کرد یا کلیک بعدی بی‌اثر به نظر می‌رسید.
            const waiters = this.saveWaiters.splice(0);
            waiters.forEach(resolve => resolve(saveSucceeded));

            if (!authExpired && (hadSaveQueued || queuedEntries.length)) {
              const nextEntries = queuedEntries.length
                ? queuedEntries
                : [{ month: this.months[this.currentMonth], days: this.days, force: true }];
              const [firstNext, ...restNext] = nextEntries;
              restNext.forEach(entry => this.queueSaveTarget(entry.month, entry.days, entry.force));

              const sameMonthRetryPending = retryScheduled && firstNext.month === scheduledMonth;
              if (!sameMonthRetryPending && firstNext.month && Array.isArray(firstNext.days)) {
                const replayOptions = (!saveSucceeded && firstNext.month === scheduledMonth)
                  ? { skipFailedFingerprints: failedRowFingerprints }
                  : {};
                if (conflictFollowupNeeded && firstNext.month === scheduledMonth) {
                  this._conflictRecoveryUsed = true;
                  this.saveData(0, true, { month: firstNext.month, days: firstNext.days }, replayOptions)
                    .finally(() => { this._conflictRecoveryUsed = false; });
                } else {
                  this.saveData(0, true, { month: firstNext.month, days: firstNext.days }, replayOptions);
                }
              }
            }

          }

        }, delay);
      return completion;
    },

    discountSourceHint(line) {
      const source = line?.discount_source || 'shared';
      return (this.discountSourceOptions.find(option => option.value === source) || {}).hint || '';
    },

    isPastScheduleDay(day) {
      const month = this.months[this.currentMonth] || '';
      if (!month || !day?.dayNum) return false;
      const key = `${month}-${String(day.dayNum).padStart(2, '0')}`;
      return key < moment().format('jYYYY-jMM-jDD');
    },

    isDayReadonly(day) {
      return this.pastAppointmentAccess !== 'edit' && this.isPastScheduleDay(day);
    },

    colVisible(key) {
      return this.appointmentColumnLevels[key] !== 'none';
    },

    // ویرایش یک ستون: مجوز ستون + افزودن (ردیف جدید) یا ویرایش (نوبت ثبت‌شده) در همان نما.
    colEditable(key, row = null, day = null, view = this.appointmentView) {
      if (day && this.isDayReadonly(day)) return false;
      if (this.appointmentColumnLevels[key] !== 'edit') return false;
      return this.canWriteAppointmentRow(row, view);
    },

    // ستون‌ها در فرم جزئیات تایم‌لاین هم همان محدودیت جدول را دارند.
    timelineColEditable(key) {
      return this.colEditable(key, this.activeTimelineRow, this.activeTimelineDay, 'timeline');
    },

    // ستون‌ها در فرم جزئیات تایم‌لاین هم همان محدودیت جدول را دارند.
    timelineColEditable(key) {
      return this.colEditable(key, this.activeTimelineRow, this.activeTimelineDay, 'timeline');
    },

    canWriteAppointmentRow(row = null, view = this.appointmentView) {
      const existing = Boolean(row?.appointmentId);
      if (view === 'timeline') return this.can.has(existing ? 'appointments.timeline.update' : 'appointments.timeline.create');
      return this.can.has(existing ? 'appointments.update' : 'appointments.create');
    },

    serviceShowsQuantity(service, row = null) {
      const inventory = this.inventoryForService(service, row || this.activeServicePopupRow)
        || this.getServiceData(service);
      return inventoryShowsQuantity(inventory);
    },

    ensureServiceQuantityDefault(service, row = null) {
      if (!service || this.serviceShowsQuantity(service, row)) return;
      if (!Number(String(service.cc ?? '').replace(/[^\d.]/g, ''))) {
        service.cc = '1';
      }
    },

    canFinalizeService(service) {
      if (!Boolean(String(service?.name || '').trim())) return false;
      if (!this.serviceShowsQuantity(service)) return true;
      return Number(String(service?.cc ?? '').replace(/[^\d.]/g, '')) > 0;
    },

    finalizedServiceCaption(service) {
      const at = service?.finalized_at ? new Date(service.finalized_at) : null;
      const time = at && !Number.isNaN(at.getTime()) ? at.toLocaleString('fa-IR', { dateStyle: 'short', timeStyle: 'short' }) : '';
      return [service?.finalized_by_name && `توسط ${service.finalized_by_name}`, time].filter(Boolean).join(' — ');
    },

    // ثبت نهایی فقط اطلاعات خدمت را قفل می‌کند؛ نوبت را انجام‌شده نمی‌کند و اثر مالی و انباری ندارد.
    async finalizeService(row, service, save = true) {
      if (!this.canFinalizeService(service)) return;
      const confirmation = await Swal.fire({
        icon: 'question',
        title: `ثبت نهایی «${service.name}»؟`,
        text: 'بعد از ثبت نهایی، اطلاعات این خدمت (تعداد، پزشک، مشاور، تخفیف و خدمات جانبی) قفل می‌شود.',
        showCancelButton: true,
        confirmButtonText: 'ثبت نهایی',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#16a34a',
      });
      if (!confirmation.isConfirmed) return;
      service.finalized = true;
      service.finalized_at = new Date().toISOString();
      service.finalized_by_name = this.currentUserName || service.finalized_by_name || '';
      this.calculateRowAmount(row);
      if (save) this.saveData(0);
    },

    async unlockService(row, service, save = true) {
      if (!this.canEditFinalizedServices) return;
      const day = (this.days || []).find(item => (item.rows || []).includes(row));
      if (day && this.isDayReadonly(day)) return;
      const confirmation = await Swal.fire({
        icon: 'warning',
        title: `ویرایش «${service.name}»؟`,
        text: 'قفل این خدمت باز می‌شود و این کار با نام شما در سوابق فعالیت ثبت می‌شود. بعد از ویرایش دوباره آن را ثبت نهایی کنید.',
        showCancelButton: true,
        confirmButtonText: 'باز کردن قفل',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#d97706',
      });
      if (!confirmation.isConfirmed) return;
      service.finalized = false;
      service.finalized_at = null;
      service.finalized_by_id = null;
      service.finalized_by_name = null;
      if (save) this.saveData(0);
    },

    referrerResourceOptions(type) {
      return (type === 'doctor' ? this.doctors : this.staff || []).filter(person => person?.id && person?.name);
    },

    referrerResourceHint(row) {
      const person = this.referrerResourceOptions(row.referrerType).find(item => Number(item.id) === Number(row.referrerId));
      if (!person) return 'پورسانت معرفی جدا از پورسانت انجام خدمت محاسبه می‌شود.';
      const value = Number(person.referral_commission_value || 0);
      if (!value) return 'برای این شخص پورسانت معرفی تعریف نشده است (منابع).';
      const label = person.referral_commission_type === 'fixed' ? `${this.formatDisplayMoney(value)} تومان` : `${value.toLocaleString('fa-IR')}٪ از مبلغ خدمات`;
      return `پورسانت معرفی: ${label} — بعد از «انجام شد» ثبت می‌شود.`;
    },

    setReferrerType(row, type) {
      row.referrerType = type || '';
      row.referrerId = null;
      row.referrerName = '';
      row.referrerPhone = '';
      this.referrerSearch = { ...this.referrerSearch, rowId: type === 'customer' ? row._rowId : null, query: '', results: [] };
      this.calculateReferralRewardForRow(row);
    },

    referrerSelectValue(row) {
      const id = this.referrerIdPayload(row);
      return id ? String(id) : '';
    },

    // مقدار سلکت بومی رشته است؛ اگر گزینه با آبجکت مقدارگذاری شده باشد _value همان آبجکت است.
    onReferrerResourceChange(row, event) {
      const option = event?.target?.selectedOptions?.[0];
      const raw = option && Object.prototype.hasOwnProperty.call(option, '_value') ? option._value : event?.target?.value;
      this.setReferrerResource(row, raw);
    },

    setReferrerResource(row, id) {
      const raw = id && typeof id === 'object' ? id.id : id;
      const person = this.referrerResourceOptions(row.referrerType).find(item => String(item.id) === String(raw));
      row.referrerId = person ? Number(person.id) : null;
      row.referrerName = person?.name || '';
      row.referrerPhone = '';
      this.calculateReferralRewardForRow(row);
    },

    referrerIdPayload(row) {
      const value = row?.referrerId;
      const id = value && typeof value === 'object' ? value.id : value;
      const number = Number(id);
      return Number.isInteger(number) && number > 0 ? number : null;
    },

    clearReferrer(row) {
      row.referrerId = null;
      row.referrerName = '';
      row.referrerPhone = '';
      this.referrerSearch = { ...this.referrerSearch, rowId: row._rowId, query: '', results: [] };
      this.calculateReferralRewardForRow(row);
    },

    searchReferrer(row, value) {
      const query = String(value || '').trim();
      clearTimeout(this.referrerSearch.timer);
      const requestId = this.referrerSearch.requestId + 1;
      this.referrerSearch = { ...this.referrerSearch, rowId: row._rowId, query, requestId, results: [], loading: query.length >= 2 };
      if (query.length < 2) return;
      this.referrerSearch.timer = setTimeout(async () => {
        try {
          const { data } = await axios.get('/api/patients/search', { params: { q: query } });
          if (requestId !== this.referrerSearch.requestId) return;
          this.referrerSearch.results = (Array.isArray(data) ? data : []).slice(0, 12);
        } catch (error) {
          if (requestId === this.referrerSearch.requestId) this.referrerSearch.results = [];
        } finally {
          if (requestId === this.referrerSearch.requestId) this.referrerSearch.loading = false;
        }
      }, 250);
    },

    async selectReferrerPatient(row, patient) {
      const samePatient = (row.patientId && Number(row.patientId) === Number(patient.id))
        || (row.fileNumber && patient.file_number && String(row.fileNumber) === String(patient.file_number))
        || (row.phone && patient.phone && this.canonicalReferrerPhone(row.phone) === this.canonicalReferrerPhone(patient.phone));
      if (samePatient) {
        await Swal.fire({ icon: 'warning', title: 'مشتری نمی‌تواند معرف خودش باشد' });
        return;
      }
      row.referrerType = 'customer';
      row.referrerId = Number(patient.id);
      row.referrerName = `${patient.first_name || ''} ${patient.last_name || ''}`.trim();
      row.referrerPhone = patient.phone || '';
      this.referrerSearch = { ...this.referrerSearch, rowId: null, query: '', results: [], loading: false };
      const phone = this.canonicalReferrerPhone(row.referrerPhone);
      if (phone.length >= 10) this.lookupReferrer(phone, true);
      this.calculateReferralRewardForRow(row);
    },

    // شناسهٔ ردیف خدمت، وضعیت «ثبت نهایی» و منبع تخفیف همراه خدمت ذخیره و دوباره خوانده می‌شود.
    serviceMeta(service) {
      return {
        line_id: service?.line_id || null,
        finalized: Boolean(service?.finalized),
        finalized_at: service?.finalized_at || null,
        finalized_by_id: service?.finalized_by_id || null,
        finalized_by_name: service?.finalized_by_name || null,
        discount_source: service?.discount_source || 'shared',
      };
    },

    referrerFieldsFromServer(item) {
      const type = item?.referrer_type || (String(item?.referrer_phone || '').trim() ? 'customer' : '');
      return { referrerType: type, referrerId: item?.referrer_id || null, referrerName: item?.referrer_name || '' };
    },

    // پاسخ ذخیره شناسهٔ ردیف و نام/زمان ثبت نهایی را که سرور نوشته به همان ردیف‌ها برمی‌گرداند.
    applySavedServiceMeta(row, appointment) {
      const saved = Array.isArray(appointment?.services) ? appointment.services : [];
      (row.services || []).forEach((service, index) => {
        const server = saved[index];
        if (!server || String(server.name || '') !== String(service.name || '')) return;
        Object.assign(service, this.serviceMeta(server));
      });
      if ('referrer_type' in (appointment || {})) {
        Object.assign(row, this.referrerFieldsFromServer(appointment));
        row.referrerPhone = appointment.referrer_phone || '';
      }
      Object.assign(row, this.scheduleReferrerFieldsFromServer(appointment));
    },

    scheduleReferrerFieldsFromServer(item) {
      if (!item || typeof item !== 'object') return {};
      const fields = {};
      if ('referrer_commission' in item) {
        fields.referrerCommission = this.normalizeScheduleReferrer(item.referrer_commission);
      }
      if ('referral_commission_snapshot' in item) {
        const snapshot = item.referral_commission_snapshot;
        fields.referralCommissionSnapshot = snapshot && typeof snapshot === 'object' ? snapshot : null;
      }
      return fields;
    },

    normalizeScheduleReferrer(value) {
      if (!value || typeof value !== 'object') return null;
      const name = String(value.name || '').trim();
      if (!name) return null;
      return {
        name,
        role: value.role || '',
        type: value.type || '',
        referrerId: value.referrer_id || null,
        commissionType: value.commission_type || null,
        commissionValue: Number(value.commission_value || 0),
        settled: value.settled === true,
        amount: value.amount == null || value.amount === '' ? null : Number(value.amount)
      };
    },

    createEmptyAppointmentRow() {
      return {

        _rowId:
          `row-${this._rowCounter++}`,

        appointmentId: null,
        lastname: "",
        gender: "",
        phone: "",
        fileNumber: "",
        profileThumbnailUrl: "",
        profilePhotoUrl: "",
        hasPatientFile: false,
        patientFileComplete: false,
        customerLevel: "silver",
        time: "",
        durationMinutes: 0,
        status: "",
        arrivedAt: "",
        waitMinutes: null,
        doctor: "",
        consultant: "",
        source: "",
        doctorCommissionEnabled: true,
        staffCommissionEnabled: true,
        referralRewardEnabled: true,
        _commissionSource: '',
        _commissionLocked: false,
        description: "",
        doctorNote: "",
        done: "",
        completedAt: "",
        amount: "",
        debt: "",
        paymentMethod: "",
        paymentAccount: "",
        paymentDetails: this.emptyPaymentDetails(),
        paymentLink: "",
        paymentLinkSentCount: 0,
        paymentLinkLastSentAt: "",

        // پیش‌فرض جدید؛ سرور با سابقهٔ پرداخت خدمت نهایی می‌کند.
        newCustomer: true,

        appointmentSms: "",
        infoSms: "",
        completionSmsStatuses: {},
        automaticSms: { items: [], total_count: 0, active_count: 0, sent_count: 0, failed_count: 0, has_active: false },
        serviceTypes: [],

        referrerPhone: "",
        referrerType: "",
        referrerId: null,
        referrerName: "",
        referrerCommission: null,
        referralCommissionSnapshot: null,
        referralScore: "",
        referralCommissionType: "",
        referralCommissionValue: 0,
        patientId: null,
        patientOutstandingDebt: 0,
        originalDebt: 0,
        walletBalance: 0,
        walletApplied: "",
        discount: "",
        originalAmount: "",

        services: [{
          name: "",
          sectionId: "",
          rootSectionId: "",
          cc: "",
          doctor: "",
          consultant: "",
          discount: ""
          ,_lastSavedCc: 0
          ,addons: []
        }]
      };
    },

    expandedServices(row) {
      return (row.services || []).flatMap(service => [service, ...(service.addons || []).map(addon => ({ ...addon, doctor:addon.doctor || service.doctor, consultant:addon.consultant || service.consultant, isAddon:true }))]);
    },

    serviceLinePrice(service) {
      const item = this.getServiceData(service);
      // مبلغ نوبت از «قیمت کالا»ی انبار (فیلد amount) خوانده می‌شود؛
      // فیلد price فقط هزینه مواد است و در مبلغ دریافتی بیمار دخالت ندارد.
      return item ? Number(item.amount || 0) * Math.max(Number(service?.cc || 0), 0) : 0;
    },

    serviceNetAmount(service, grossAmount = this.serviceLinePrice(service)) {
      const adjustment = Math.max(0, this.moneyToNumber(service?.discount));
      return service?.adjustment_mode === 'surcharge'
        ? grossAmount + adjustment
        : Math.max(0, grossAmount - Math.min(adjustment, grossAmount));
    },

    isDebtor(row) {
      return this.patientDebtAmount(row) > 0 || this.appointmentBalanceAmount(row) > 0;
    },

    debtorWarningAmount(row) {
      return Math.max(this.patientDebtAmount(row), this.appointmentDebtAmount(row));
    },

    isCreditor(row) {
      return this.appointmentBalanceAmount(row) < 0;
    },

    appointmentBalanceAmount(row) {
      return this.moneyToNumber(row?.debt);
    },

    appointmentDebtAmount(row) {
      return Math.max(0, this.appointmentBalanceAmount(row));
    },

    appointmentDebtDescription(row) {
      return this.normalizePaymentDetails(row?.paymentDetails || {}).debtDescription;
    },

    appointmentDisplayedDebtAmount(row) {
      const explicitDebt = this.appointmentDebtAmount(row);
      if (explicitDebt > 0) return explicitDebt;
      // نوبتی که هنوز انجام نشده بدهی ندارد (سرور هم بدهی نمی‌سازد)؛ مبلغ آن فقط «قابل پرداخت» است.
      if (!this.isCompletedAppointmentDone(row?.done)) return 0;

      const serviceAmount = Math.max(0, this.moneyToNumber(row?.amount));
      return Math.max(0, serviceAmount - this.recordedPaymentAmount(row));
    },

    appointmentPaymentIsSettled(row) {
      if (this.appointmentDisplayedDebtAmount(row) > 0) return false;
      return this.appointmentPaidAmount(row) > 0;
    },

    appointmentPaidAmount(row) {
      return Math.max(0, this.recordedPaymentAmount(row) + this.moneyToNumber(row?.walletApplied));
    },

    appointmentAmountColumnValue(row) {
      if (!this.isCompletedAppointmentDone(row?.done) && this.appointmentPaidAmount(row) <= 0) {
        return this.formatDisplayMoney(Math.max(0, this.moneyToNumber(row?.amount)));
      }
      const debt = this.appointmentDisplayedDebtAmount(row);
      return this.formatDisplayMoney(debt > 0 ? debt : this.appointmentPaidAmount(row));
    },

    appointmentAmountColumnTitle(row) {
      if (!this.isCompletedAppointmentDone(row?.done)) {
        const deposit = Math.max(0, Number(row?.walletBalance || 0));
        return `نوبت هنوز انجام نشده — مبلغ نوبت ${this.formatDisplayMoney(Math.max(0, this.moneyToNumber(row?.amount)))} تومان`
          + (this.appointmentPaidAmount(row) > 0 ? ` — پیش‌پرداخت ${this.formatDisplayMoney(this.appointmentPaidAmount(row))} تومان` : '')
          + (deposit > 0 ? ` — بیعانه بیمار ${this.formatDisplayMoney(deposit)} تومان` : '');
      }
      const debt = this.appointmentDisplayedDebtAmount(row);
      if (debt <= 0) return `تسویه‌شده — مبلغ پرداختی ${this.formatDisplayMoney(this.appointmentPaidAmount(row))} تومان`;
      const description = this.appointmentDebtDescription(row);
      return description
        ? `بدهی این نوبت: ${this.formatDisplayMoney(debt)} تومان — ${description}`
        : `بدهی این نوبت: ${this.formatDisplayMoney(debt)} تومان`;
    },

    appointmentBalanceClass(row) {
      if (this.isCreditor(row)) return "creditor-balance-input";
      if (this.isDebtor(row)) return "debtor-balance-input";
      return "";
    },

    patientDebtAmount(row) {
      return Math.max(0, Number(row?.patientOutstandingDebt || 0));
    },

    financialTriggerTitle(row) {
      const debt = this.patientDebtAmount(row);
      const deposit = Number(row?.walletBalance || 0);
      const payment = this.paymentDetailsSummary(row);
      if (debt > 0) return `هشدار بدهکاری: ${this.formatDisplayMoney(debt)} تومان`;
      if (deposit > 0) return `بیعانه موجود: ${this.formatDisplayMoney(deposit)} تومان`;
      if (payment) return payment;
      return "ثبت بدهکاری یا بیعانه";
    },

    hasPaymentDetails(row) {
      return Boolean(this.paymentDetailsSummary(row));
    },

    // بعد از وارد کردن مبلغ و ثبت پرداخت، برچسب «پرداخت» زیر مبلغ دیگر لازم نیست.
    showAppointmentPaymentCaption(row) {
      if (this.appointmentPaidAmount(row) > 0 || this.appointmentPaymentIsSettled(row)) return false;
      return this.appointmentDisplayedDebtAmount(row) > 0 || Number(row?.walletBalance || 0) > 0;
    },

    paymentDetailsSummary(row) {
      const details = this.normalizePaymentDetails(row?.paymentDetails || {});
      const dynamicParts = Object.entries(details.payment_breakdown || {})
        .filter(([, amount]) => Number(amount) > 0)
        .map(([method, amount]) => `${method} ${this.formatDisplayMoney(amount)}`);
      if (dynamicParts.length) return dynamicParts.join('، ');
      const parts = [];
      if (details.cash > 0) parts.push(`نقدی ${this.formatDisplayMoney(details.cash)}`);
      if (details.card > 0) parts.push(`کارت ${this.formatDisplayMoney(details.card)}`);
      if (details.check.amount > 0 || details.check.number || details.check.dueDate) {
        parts.push(`چک ${details.check.amount ? this.formatDisplayMoney(details.check.amount) : ""}`.trim());
      }
      if (row?.paymentMethod) parts.unshift(row.paymentMethod);
      return parts.join("، ");
    },

    walletSettlementAmount(row) {
      const appointmentDebt = Math.max(0, this.moneyToNumber(row?.debt));
      const walletBalance = Math.max(0, this.moneyToNumber(row?.walletBalance));
      return Math.min(appointmentDebt, walletBalance);
    },

    async settleDebtWithWallet() {
      const row = this.activeFinancialRow;
      const amount = this.walletSettlementAmount(row);
      if (!row?.patientId || amount <= 0 || this.financialSaving) return;

      const confirmation = await Swal.fire({
        icon: "question",
        title: "تسویه بدهی با بیعانه؟",
        html: `مبلغ <b>${this.formatDisplayMoney(amount)} تومان</b> از اعتبار بیمار کسر و از بدهی این نوبت کم می‌شود.`,
        showCancelButton: true,
        confirmButtonText: "بله، پرداخت شود",
        cancelButtonText: "انصراف",
        confirmButtonColor: "#16a34a",
        reverseButtons: true
      });
      if (!confirmation.isConfirmed) return;

      this.financialSaving = true;
      try {
        const { data } = await axios.post(`/api/appointments/${row.appointmentId}/settle-debt-with-wallet`, { amount });

        const remainingDebt = Math.max(0, Number(data.appointment?.debt || 0));
        row.walletBalance = Number(data.wallet_balance || 0);
        row.debt = remainingDebt ? this.formatDisplayMoney(remainingDebt) : "";
        row.originalDebt = remainingDebt;
        row.patientOutstandingDebt = Math.max(0, Number(row.patientOutstandingDebt || 0) - amount);
        row.patientOutstandingDebt = Number(data.outstanding_debt || row.patientOutstandingDebt || 0);
        this.financialDebtDraft = remainingDebt ? this.formatDisplayMoney(remainingDebt) : "";
        this.markRowSyncedWithServer(row, data.appointment?.lock_version);

        this.closeFinancialPanel();
        await Swal.fire({
          icon: "success",
          title: "پرداخت انجام شد",
          text: `${this.formatDisplayMoney(amount)} تومان از بیعانه کسر شد.`,
          timer: 1500,
          showConfirmButton: false
        });
      } catch (error) {
        await Swal.fire({
          icon: "error",
          title: "پرداخت انجام نشد",
          text: error.response?.data?.message || "خطا در تسویه بدهی با بیعانه"
        });
      } finally {
        this.financialSaving = false;
      }
    },

    async registerDebtPayment() {
      const row = this.activeFinancialRow;
      const outstanding = this.patientDebtAmount(row);
      if (!row?.patientId || outstanding <= 0 || this.financialSaving) return;

      const { value: form } = await Swal.fire({
        title: 'ثبت پرداخت بدهی',
        html: `<p style="margin:0 0 12px;color:#64748b;font-size:13px">مانده بدهی: <b>${this.formatDisplayMoney(outstanding)} تومان</b></p><input id="debt-payment-amount" class="swal2-input" inputmode="numeric" placeholder="مبلغ پرداختی"><select id="debt-payment-method" class="swal2-select"><option value="">روش پرداخت</option>${this.paymentOptions.methods.map(item => `<option>${this.financialSafeHtml(item)}</option>`).join('')}</select><select id="debt-payment-account" class="swal2-select"><option value="">حساب واریز</option>${this.paymentOptions.accounts.map(item => `<option>${this.financialSafeHtml(item)}</option>`).join('')}</select>`,
        showCancelButton: true,
        confirmButtonText: 'ثبت پرداخت',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#16a34a',
        didOpen: () => this.bindSwalCashAccountToggle('debt-payment-method', 'debt-payment-account'),
        preConfirm: () => {
          const amount = this.moneyToNumber(document.getElementById('debt-payment-amount')?.value);
          if (!amount || amount > outstanding) return Swal.showValidationMessage('مبلغی بین ۱ تا مانده بدهی وارد کنید.');
          const payment_method = document.getElementById('debt-payment-method')?.value || '';
          const payment_account = this.paymentAccountFor(payment_method, document.getElementById('debt-payment-account')?.value);
          if (!payment_method || !payment_account) return Swal.showValidationMessage('روش پرداخت و حساب واریز را انتخاب کنید.');
          return { amount, payment_method, payment_account };
        }
      });
      if (!form) return;

      this.financialSaving = true;
      try {
        const { data } = await axios.post(`/api/patients/${row.patientId}/debt-payment`, form);
        const debts = new Map((data.appointments || []).map(item => [Number(item.id), item]));
        this.days.forEach(day => day.rows.forEach(item => {
          if (!debts.has(Number(item.appointmentId))) return;
          const updated = debts.get(Number(item.appointmentId));
          const debt = Number(updated.debt || 0);
          item.debt = debt ? this.formatDisplayMoney(debt) : '';
          item.originalDebt = debt;
          item.paymentDetails = this.normalizePaymentDetails(updated.payment_details || item.paymentDetails || {});
          item.patientOutstandingDebt = Number(data.outstanding_debt || 0);
          this.markRowSyncedWithServer(item, updated.lock_version);
        }));
        row.patientOutstandingDebt = Number(data.outstanding_debt || 0);
        this.financialDebtDraft = this.moneyToNumber(row.debt) ? this.formatDisplayMoney(this.moneyToNumber(row.debt)) : '';
        await Swal.fire({ icon: 'success', title: 'پرداخت ثبت شد', text: `مانده بدهی: ${this.formatDisplayMoney(data.outstanding_debt || 0)} تومان`, timer: 1700, showConfirmButton: false });
      } catch (error) {
        await Swal.fire({ icon: 'error', title: 'ثبت پرداخت انجام نشد', text: error.response?.data?.message || 'خطا در ثبت پرداخت بدهی' });
      } finally {
        this.financialSaving = false;
      }
    },

    financialSafeHtml(value) {
      return String(value ?? '').replace(/[&<>'"]/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' })[character]);
    },

    financialDebtDetailsHtml() {
      const rows = [];
      if (this.moneyToNumber(this.activeFinancialRow?.debt) > 0) {
        const services = this.financialDebtLines.filter(line => this.moneyToNumber(line.amount) > 0).map(line => `${line.service} — ${this.formatDisplayMoney(this.moneyToNumber(line.amount))} تومان — ${line.reason || 'بدون توضیح'}`);
        rows.push(`<article><b>بدهی همین نوبت</b><small>${services.map(item => this.financialSafeHtml(item)).join('<br>') || this.financialSafeHtml(this.appointmentDebtDescription(this.activeFinancialRow) || 'بدون توضیح')}</small></article>`);
      }
      this.financialPreviousDebts.forEach(item => {
        const details = (item.details || []).flatMap(detail => (detail.allocations || []).map(allocation => [allocation.section, allocation.subsection, allocation.parent_service, allocation.service].filter(Boolean).join(' / ') + ` — ${this.formatDisplayMoney(allocation.allocated_amount || detail.amount)} تومان — ${detail.reason || item.reason || 'بدون توضیح'} — ثبت‌کننده: ${detail.created_by_name || 'سیستم'} — ${this.formatFinancialTransactionDate(detail.created_at)}`));
        rows.push(`<article><b>${this.financialSafeHtml(item.date)} · ${this.formatDisplayMoney(item.amount)} تومان</b><small>${details.map(value => this.financialSafeHtml(value)).join('<br>') || this.financialSafeHtml(`${item.services.join('، ') || 'نوبت'} — ${item.reason || 'بدون توضیح'}`)}</small></article>`);
      });
      return `<div class="swal-financial-details">${rows.join('') || '<p>بدهی فعالی وجود ندارد.</p>'}</div>`;
    },

    async openDebtPaymentDetails() {
      const result = await Swal.fire({ title: 'جزئیات بدهی بیمار', html: this.financialDebtDetailsHtml(), showCancelButton: true, confirmButtonText: 'پرداخت بدهی', cancelButtonText: 'بستن', confirmButtonColor: '#16a34a', width: 680 });
      if (result.isConfirmed) await this.registerDebtPayment();
    },

    async openDepositDetails() {
      await this.loadFinancialDepositHistory();
      const history = this.financialDepositHistory.map(item => {
        const rows = [
          `<div><span>خدمات</span><b>${this.financialSafeHtml(this.financialDepositServicesLabel(item))}</b></div>`,
          `<div><span>شخص</span><b>${this.financialSafeHtml(this.financialDepositPersonLabel(item))}</b></div>`,
          `<div><span>تاریخ و ساعت ثبت</span><b>${this.financialSafeHtml(this.financialDepositRegisteredAtLabel(item))}</b></div>`,
        ];
        const occurred = this.financialDepositOccurredLabel(item);
        if (occurred) rows.push(`<div><span>تاریخ بیعانه</span><b>${this.financialSafeHtml(occurred)}</b></div>`);
        const payment = this.financialDepositPaymentLabel(item);
        if (payment) rows.push(`<div><span>روش / حساب</span><b>${this.financialSafeHtml(payment)}</b></div>`);
        return `<article><b>${this.formatDisplayMoney(item.amount)} تومان</b><div class="swal-deposit-audit">${rows.join('')}</div></article>`;
      }).join('');
      // سقف استفاده = مانده قابل پرداخت این جلسه؛ بدهی پیش‌فرض خودش مانده است و نباید سقف را صفر کند.
      const available = Math.min(Number(this.activeFinancialRow?.walletBalance || 0), Math.max(0, this.moneyToNumber(this.activeFinancialRow?.amount) - this.financialOriginalRecordedPayment));
      const result = await Swal.fire({ title: 'بیعانه‌های گذشته', html: `<div class="swal-financial-details">${history || '<p>جزئیات بیعانه‌ای ثبت نشده است.</p>'}</div><label style="display:grid;gap:7px;margin-top:12px;text-align:right">مبلغ استفاده در این جلسه<input id="wallet-use-amount" class="swal2-input" style="width:100%;margin:0" value="${available ? this.formatDisplayMoney(available) : ''}"></label>`, showCancelButton: true, showConfirmButton: available > 0, confirmButtonText: 'کسر از پرداخت این جلسه', cancelButtonText: 'بستن', confirmButtonColor: '#16a34a', width: 680, preConfirm: () => { const amount = this.moneyToNumber(document.getElementById('wallet-use-amount')?.value); if (!amount || amount > available) return Swal.showValidationMessage(`حداکثر مبلغ قابل استفاده ${this.formatDisplayMoney(available)} تومان است.`); return amount; } });
      if (result.isConfirmed) {
        this.financialWalletApplied = Number(result.value || 0);
        this.syncFinancialPaymentsWithDebt();
        if (this.isCompletedAppointmentDone(this.activeFinancialRow?.done)) this.resetFinancialDebtLinesToRemaining();
      }
    },

    async openFinancialPanel(row) {
      await this.fetchPaymentOptions();
      this.activeFinancialRow = row;
      this.financialContextLoading = true;
      this.financialOpeningDebt = this.appointmentDebtAmount(row);
      this.financialDebtDraft = "";
      this.financialDebtDescriptionDraft = this.appointmentDebtDescription(row);
      this.financialInvoiceLines = this.financialLinesForRow(row);
      this.financialDebtLines = this.debtLinesForInvoice(this.financialInvoiceLines, 0, this.financialDebtDescriptionDraft);
      this.financialDepositLines = this.depositLinesForRow(row);
      this.financialDepositCredit = "";
      this.financialDepositMethod = "";
      this.financialDepositAccount = "";
      this.financialDepositDate = this.todayGregorianDate();
      this.financialPreviousDebts = [];
      this.financialTransactions = [];
      this.financialPaymentDeletingId = null;
      this.financialWalletApplied = 0;
      this.financialServicesOpen = true;
      this.financialDebtOpen = false;
      this.financialDepositOpen = false;
      this.financialDepositHistory = [];
      const details = this.normalizePaymentDetails(row?.paymentDetails || {});
      this.financialOriginalRecordedPayment = this.recordedPaymentAmount(row);
      this.financialCashDraft = "";
      this.financialCardDraft = "";
      this.financialCashAccountDraft = "";
      this.financialCardAccountDraft = "";
      this.financialCheckAccountDraft = "";
      this.financialCheckAmountDraft = "";
      this.financialCheckNumberDraft = "";
      this.financialCheckDueDateDraft = "";
      this.financialCheckOpen = false;
      this.financialPaymentTypes = { card: true, cash: false, check: false };
      // پیش از انجام نوبت، پرداخت کامل پیش‌فرض گذاشته نمی‌شود؛ وگرنه با ثبت فقط بیعانه،
      // مبلغ کل نوبت هم به‌اشتباه به‌عنوان پرداخت ذخیره می‌شد. پیش‌پرداخت دستی همچنان ممکن است.
      const initialPaymentAmount = this.isCompletedAppointmentDone(row?.done)
        ? Math.max(0, this.moneyToNumber(row?.amount) - this.financialOriginalRecordedPayment)
        : 0;
      this.financialCardDraft = "";
      this.financialPaymentLines = this.paymentOptions.methods.length && initialPaymentAmount > 0
        ? [{ method: this.paymentOptions.methods[0], amount: this.formatDisplayMoney(initialPaymentAmount), account: '', reference_number: '', due_date: '' }]
        : [];
      this.financialPanelOpen = true;
      try {
        await Promise.all([this.loadFinancialContext(), this.loadFinancialDepositHistory()]);
        if (this.activeFinancialRow === row) this.applyAppointmentDepositsToCheckout(row);
      } finally {
        if (this.activeFinancialRow === row) this.financialContextLoading = false;
      }
    },

    // بیعانه‌ای که برای همین نوبت گرفته شده، هنگام تسویهٔ نوبت انجام‌شده خودکار از مبلغ کسر می‌شود؛
    // وگرنه کاربر مبلغ نقدی را کم می‌کرد و همان مقدار بیعانه به‌اشتباه بدهی ثبت می‌شد.
    appointmentDepositRemaining(row) {
      if (!row?.appointmentId) return 0;
      return this.financialDepositHistory
        .filter(item => Number(item.appointment_id) === Number(row.appointmentId))
        .reduce((total, item) => total + Math.max(0, Number(item.remaining_amount || 0)), 0);
    },

    applyAppointmentDepositsToCheckout(row) {
      if (!this.isCompletedAppointmentDone(row?.done) || this.financialWalletApplied > 0) return;
      const remainingPayable = Math.max(0, this.moneyToNumber(row?.amount) - this.financialOriginalRecordedPayment);
      // سرور جمع تخصیص به خدمات را با مبلغ برابر می‌خواهد؛ پس فقط به‌اندازهٔ قابل‌تخصیص کسر می‌شود.
      const allocatable = this.allocateFinancialAmount(remainingPayable, 0).reduce((total, line) => total + line.amount, 0);
      const amount = Math.min(this.appointmentDepositRemaining(row), Math.max(0, Number(row?.walletBalance || 0)), remainingPayable, allocatable);
      if (amount <= 0) return;
      this.financialWalletApplied = amount;
      this.syncFinancialPaymentsWithDebt();
      this.resetFinancialDebtLinesToRemaining();
    },

    closeFinancialPanel() {
      this.financialPanelOpen = false;
      this.financialContextLoading = false;
      this.activeFinancialRow = null;
      this.financialDebtDraft = "";
      this.financialDebtDescriptionDraft = "";
      this.financialDebtLines = [];
      this.financialOriginalRecordedPayment = 0;
      this.financialOpeningDebt = 0;
      this.financialDepositLines = [];
      this.financialDepositCredit = "";
      this.financialDepositMethod = "";
      this.financialDepositAccount = "";
      this.financialDepositDate = "";
      this.financialInvoiceLines = [];
      this.financialPreviousDebts = [];
      this.financialTransactions = [];
      this.financialDepositHistory = [];
      this.financialDepositHistoryLoading = false;
      this.financialDepositDeletingId = null;
      this.financialCashDraft = "";
      this.financialCardDraft = "";
      this.financialCashAccountDraft = "";
      this.financialCardAccountDraft = "";
      this.financialCheckAccountDraft = "";
      this.financialCheckOpen = false;
      this.financialCheckAmountDraft = "";
      this.financialCheckNumberDraft = "";
      this.financialCheckDueDateDraft = "";
      this.financialPaymentTypes = { card: true, cash: false, check: false };
      this.financialPaymentLines = [];
      this.financialWalletApplied = 0;
    },

    toggleFinancialPaymentType(type) {
      const active = !this.financialPaymentTypes[type];
      this.financialPaymentTypes = { ...this.financialPaymentTypes, [type]: active };
      if (type === 'cash' && !active) {
        this.financialCashDraft = '';
        this.financialCashAccountDraft = '';
      }
      if (type === 'card') {
        if (!active) {
          this.financialCardDraft = '';
          this.financialCardAccountDraft = '';
        }
        else if (!this.moneyToNumber(this.financialCardDraft)) this.financialCardDraft = this.formatDisplayMoney(Math.max(0, this.moneyToNumber(this.activeFinancialRow?.amount) - this.financialDraftPaymentTotal()));
      }
      if (type === 'check') { this.financialCheckOpen = active; if (!active) { this.financialCheckAmountDraft = ''; this.financialCheckAccountDraft = ''; this.financialCheckNumberDraft = ''; this.financialCheckDueDateDraft = ''; } }
    },

    formatFinancialDraft(field) {
      const amount = this.moneyToNumber(this[field]);
      this[field] = amount ? this.formatDisplayMoney(amount) : "";
    },

    financialDraftPaymentTotal() {
      return Number(this.financialOriginalRecordedPayment || 0)
        + Number(this.financialWalletApplied || 0)
        + this.financialPaymentLines.reduce((total, line) => total + Math.max(0, this.moneyToNumber(line.amount)), 0);
    },

    financialPaymentMethodActive(method) {
      return this.financialPaymentLines.some(line => line.method === method);
    },

    toggleConfiguredPaymentMethod(method) {
      const index = this.financialPaymentLines.findIndex(line => line.method === method);
      if (index >= 0) {
        this.financialPaymentLines.splice(index, 1);
      } else {
        const remainingAmount = this.financialRemainingDebtPreview();
        this.financialPaymentLines.push({
          method,
          amount: remainingAmount ? this.formatDisplayMoney(remainingAmount) : '',
          account: '',
          reference_number: '',
          due_date: ''
        });
      }
      this.resetFinancialDebtLinesToRemaining();
    },

    resetFinancialDebtLinesToRemaining() {
      const reason = this.financialDebtLines.find(line => String(line.reason || '').trim())?.reason
        || this.financialDebtDescriptionDraft;
      this.financialDebtLines = this.debtLinesForInvoice(
        this.financialInvoiceLines,
        this.financialRemainingDebtPreview(),
        reason
      );
    },

    // قالب مبلغ هنگام تایپ در فیلدهای پنل مالی (بدون رسم دوبارهٔ جدول نوبت‌ها)
    formatMoneyDraft(value) {
      const amount = this.moneyToNumber(value);
      return amount ? this.formatDisplayMoney(amount) : '';
    },

    formatConfiguredPaymentLine(line) {
      const amount = this.moneyToNumber(line.amount);
      line.amount = amount ? this.formatDisplayMoney(amount) : '';
    },

    isCheckPaymentMethod(method) {
      return String(method || '').includes('چک');
    },

    normalizePaymentOptions(data = {}) {
      const list = (value) => (Array.isArray(value) ? value.map(item => String(item || '').trim()).filter(Boolean) : []);
      return {
        methods: list(data.methods),
        accounts: list(data.accounts),
        // null یعنی سرور قدیمی است یا چیزی نفرستاده؛ آن وقت قاعدهٔ «نقد در نام روش» اعمال می‌شود.
        cashMethods: Array.isArray(data.cash_methods) ? list(data.cash_methods) : null,
        cashAccount: String(data.cash_account || '').trim() || 'صندوق نقدی',
      };
    },

    // پرداخت نقدی حساب نمی‌خواهد؛ سرور آن را به حساب صندوق مرکز ثبت می‌کند.
    isCashPaymentMethod(method) {
      const name = String(method || '').trim();
      if (!name || ['بیعانه / کیف پول', 'کیف پول'].includes(name)) return false;
      const configured = this.paymentOptions?.cashMethods;
      return Array.isArray(configured) ? configured.includes(name) : name.includes('نقد');
    },

    paymentAccountFor(method, account) {
      const selected = String(account || '').trim();
      if (selected) return selected;
      return this.isCashPaymentMethod(method) ? (this.paymentOptions?.cashAccount || 'صندوق نقدی') : '';
    },

    // در پنجره‌های sweetalert با عوض شدن روش پرداخت، منوی حساب برای نقدی پنهان می‌شود.
    bindSwalCashAccountToggle(methodId, accountId) {
      const method = document.getElementById(methodId);
      const account = document.getElementById(accountId);
      if (!method || !account) return;
      const note = document.createElement('div');
      note.className = 'swal-cash-account-note';
      note.textContent = `پرداخت نقدی به «${this.paymentOptions?.cashAccount || 'صندوق نقدی'}» ثبت می‌شود.`;
      account.insertAdjacentElement('afterend', note);
      const sync = () => {
        const cash = this.isCashPaymentMethod(method.value);
        account.style.display = cash ? 'none' : '';
        note.style.display = cash ? '' : 'none';
        if (cash) account.value = '';
      };
      method.addEventListener('change', sync);
      sync();
    },

    financialRemainingDebtPreview() {
      const payable = Math.max(0, this.moneyToNumber(this.activeFinancialRow?.amount));
      return Math.max(0, payable - this.financialDraftPaymentTotal());
    },

    financialTotalDebtPreview() {
      const persistedTotal = this.patientDebtAmount(this.activeFinancialRow);
      const persistedSessionDebt = Math.max(0, this.moneyToNumber(this.activeFinancialRow?.debt));
      // مانده نوبت انجام‌نشده بدهی نیست و در «بدهی» بیمار جمع نمی‌شود.
      const sessionDebt = this.isCompletedAppointmentDone(this.activeFinancialRow?.done) ? this.financialRemainingDebtPreview() : 0;
      return Math.max(0, persistedTotal - persistedSessionDebt + sessionDebt);
    },

    debtLinesForInvoice(invoiceLines, totalDebt = 0, defaultReason = '') {
      const lines = (invoiceLines || []).map(line => ({ ...line, amount: '', reason: '' }));
      if (lines.length && totalDebt > 0) {
        lines[0].amount = this.formatDisplayMoney(totalDebt);
        lines[0].reason = defaultReason || '';
      }
      return lines;
    },

    formatFinancialDebtLine(line) {
      const amount = this.moneyToNumber(line.amount);
      line.amount = amount ? this.formatDisplayMoney(amount) : '';
      this.syncFinancialPaymentsWithDebt();
    },

    syncFinancialPaymentsWithDebt() {
      const payable = Math.max(0, this.moneyToNumber(this.activeFinancialRow?.amount));
      const target = Math.max(0, payable - this.financialOriginalRecordedPayment - this.financialWalletApplied - this.financialDebtLinesTotal());
      if (!this.financialPaymentLines.length && target > 0 && this.paymentOptions.methods.length) {
        this.financialPaymentLines.push({ method: this.paymentOptions.methods[0], amount: '', account: '', reference_number: '', due_date: '' });
      }
      let difference = target - this.financialPaymentLines.reduce((total, item) => total + this.moneyToNumber(item.amount), 0);
      if (difference > 0 && this.financialPaymentLines.length) {
        const line = this.financialPaymentLines[0];
        line.amount = this.formatDisplayMoney(this.moneyToNumber(line.amount) + difference);
      } else if (difference < 0) {
        for (let index = this.financialPaymentLines.length - 1; index >= 0 && difference < 0; index -= 1) {
          const line = this.financialPaymentLines[index];
          const current = this.moneyToNumber(line.amount);
          const reduction = Math.min(current, Math.abs(difference));
          line.amount = current - reduction ? this.formatDisplayMoney(current - reduction) : '';
          difference += reduction;
        }
      }
    },

    financialDebtLinesTotal() {
      return this.financialDebtLines.reduce((total, line) => total + Math.max(0, this.moneyToNumber(line.amount)), 0);
    },

    depositLinesForRow(row) {
      return (row?.services || []).flatMap((service, index) => {
          if (!String(service?.name || "").trim()) return [];
          const section = this.serviceSections.find(item => String(item.id) === String(service.sectionId || service.section_id || this.sectionIdForService(service.name, row)));
          const parentId = section?.parent_id || section?.parentId;
          const parent = parentId ? this.serviceSections.find(item => String(item.id) === String(parentId)) : null;
          const base = {
            key: `${service.name}-${section?.id || "none"}-${index}`,
            section: parent?.name || section?.name || "",
            subsection: parent ? section?.name || "" : "",
            service: String(service.name).trim(),
            parentService: "",
            isAddon: false,
            amount: ""
          };
          const addons = (service.addons || []).filter(addon => String(addon?.name || '').trim()).map((addon, addonIndex) => ({
            ...base,
            key: `${base.key}-addon-${addon.addon_definition_id || addonIndex}`,
            service: String(addon.name).trim(),
            parentService: String(service.name).trim(),
            isAddon: true,
          }));
          return [base, ...addons];
        });
    },

    financialLinesForRow(row) {
      return (row?.services || []).flatMap((service, index) => {
        if (!String(service?.name || '').trim()) return [];
        const baseAmount = this.serviceLinePrice(service);
        const base = { key: `${service.name}-${index}`, service: String(service.name).trim(), section: '', subsection: '', parent_service: '', is_addon: false, quantity: Math.max(1, Number(service.cc || 1)), grossAmount: baseAmount, discountAmount: this.moneyToNumber(service.discount), netAmount: this.serviceNetAmount(service, baseAmount) };
        return [base, ...(service.addons || []).filter(addon => String(addon?.name || '').trim()).map((addon, addonIndex) => ({ ...base, key: `${base.key}-addon-${addon.addon_definition_id || addonIndex}`, service: String(addon.name).trim(), parent_service: base.service, is_addon: true, grossAmount: this.serviceLinePrice(addon), discountAmount: this.moneyToNumber(addon.discount), netAmount: this.serviceNetAmount(addon, this.serviceLinePrice(addon)) }))];
      });
    },

    async loadFinancialContext() {
      if (!this.activeFinancialRow?.appointmentId) return;
      try {
        const { data } = await axios.get(`/api/appointments/${this.activeFinancialRow.appointmentId}/financial-context`);
        this.financialPreviousDebts = data.previous_debts || [];
        this.financialTransactions = data.transactions || [];
        // مبنای «پرداخت‌شدهٔ قبلی» همان عدد سرور است (پرداخت‌ها + تسویه‌های بدهی)،
        // تا مانده‌ای که اینجا صفر دیده می‌شود در ثبت هزینه بدهی حساب نشود.
        if (data.recorded_payment_total != null) this.financialOriginalRecordedPayment = Number(data.recorded_payment_total) || 0;
        const savedDebtLines = this.financialTransactions.filter(transaction => transaction.type === 'debt').flatMap(transaction => (transaction.allocations || []).map(allocation => ({ key: allocation.service_key, amount: Number(allocation.allocated_amount || 0), reason: transaction.reason || '' })));
        if (savedDebtLines.length) {
          const savedByKey = new Map(savedDebtLines.map(line => [String(line.key || ''), line]));
          this.financialDebtLines.forEach(line => {
            const saved = savedByKey.get(String(line.key));
            if (!saved) return;
            line.amount = saved.amount ? this.formatDisplayMoney(saved.amount) : '';
            line.reason = saved.reason;
          });
          this.syncFinancialPaymentsWithDebt();
        }
        if (this.activeFinancialRow) {
          this.activeFinancialRow.walletBalance = Number(data.wallet_balance || this.activeFinancialRow.walletBalance || 0);
          this.activeFinancialRow.patientOutstandingDebt = Number(data.outstanding_debt || this.activeFinancialRow.patientOutstandingDebt || 0);
        }
      } catch { this.financialPreviousDebts = []; this.financialTransactions = []; }
    },

    financialTransactionTypeLabel(type) {
      return ({ payment: 'پرداخت', payment_void: 'حذف پرداخت', deposit: 'بیعانه', debt: 'بدهی', debt_settlement: 'تسویه بدهی' })[type] || 'رویداد مالی';
    },

    formatFinancialTransactionDate(value) {
      if (!value) return 'زمان نامشخص';
      const date = new Date(value);
      if (Number.isNaN(date.getTime())) return String(value);
      return new Intl.DateTimeFormat('fa-IR', { dateStyle: 'short', timeStyle: 'short' }).format(date);
    },

    async deleteFinancialPayment(transaction) {
      const row = this.activeFinancialRow;
      if (!row?.appointmentId || transaction?.type !== 'payment') return;
      const result = await Swal.fire({
        icon: 'warning',
        title: 'حذف پرداخت؟',
        text: `پرداخت ${this.formatDisplayMoney(transaction.amount)} تومانی حذف و مانده آن به بدهی بیمار اضافه می‌شود.`,
        showCancelButton: true,
        confirmButtonText: 'بله، حذف شود',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#dc2626',
      });
      if (!result.isConfirmed) return;

      this.financialPaymentDeletingId = transaction.id;
      try {
        const { data } = await axios.delete(`/api/appointments/${row.appointmentId}/financial-payments/${transaction.id}`);
        const updated = data.appointment || {};
        const debt = Number(updated.debt || 0);
        row.debt = debt ? this.formatDisplayMoney(debt) : '';
        row.originalDebt = debt;
        row.patientOutstandingDebt = Number(data.outstanding_debt || 0);
        row.paymentDetails = this.normalizePaymentDetails(updated.payment_details || row.paymentDetails || {});
        row.paymentMethod = updated.payment_method || '';
        row.paymentAccount = updated.payment_account || '';
        if (updated.lock_version) row.lockVersion = Number(updated.lock_version);
        this.financialOriginalRecordedPayment = this.recordedPaymentAmount(row);
        this.financialDebtDraft = debt ? this.formatDisplayMoney(debt) : '';
        await this.loadFinancialContext();
        await Swal.fire({ icon: 'success', title: 'پرداخت حذف شد', text: `مانده بدهی این نوبت: ${this.formatDisplayMoney(debt)} تومان`, timer: 1600, showConfirmButton: false });
      } catch (error) {
        await Swal.fire({ icon: 'error', title: 'حذف انجام نشد', text: error.response?.data?.message || 'خطا در حذف پرداخت' });
      } finally {
        this.financialPaymentDeletingId = null;
      }
    },

    async confirmPreviousDebtSettlement(item) {
      const result = await Swal.fire({ icon: 'warning', title: 'تسویه بدهی قبلی؟', text: `آیا می‌خواهید بدهی قبلی خود که برای ${item.services.join('، ') || 'این نوبت'} هست به مبلغ ${this.formatDisplayMoney(item.amount)} تومان تسویه شود؟`, showCancelButton: true, confirmButtonText: 'بله، تسویه شود', cancelButtonText: 'انصراف', confirmButtonColor: '#16a34a' });
      if (!result.isConfirmed || !this.activeFinancialRow?.appointmentId) return;
      const { value: form } = await Swal.fire({ title: 'روش تسویه', html: `<select id="settle-method" class="swal2-select"><option value="">روش پرداخت</option>${this.paymentOptions.methods.map(method => `<option>${method}</option>`).join('')}</select><select id="settle-account" class="swal2-select"><option value="">حساب واریز</option>${this.paymentOptions.accounts.map(account => `<option>${account}</option>`).join('')}</select>`, showCancelButton: true, confirmButtonText: 'ثبت تسویه', cancelButtonText: 'انصراف', didOpen: () => this.bindSwalCashAccountToggle('settle-method', 'settle-account'), preConfirm: () => { const payment_method = document.getElementById('settle-method')?.value || ''; const payment_account = this.paymentAccountFor(payment_method, document.getElementById('settle-account')?.value); if (!payment_method || !payment_account) return Swal.showValidationMessage('روش پرداخت و حساب واریز را از گزینه‌های تنظیمات انتخاب کنید.'); return { payment_method, payment_account }; } });
      if (!form) return;
      try {
        const { data } = await axios.post(`/api/appointments/${this.activeFinancialRow.appointmentId}/settle-previous-debt`, { debt_appointment_id: item.appointment_id, ...form });
        this.applySettledPreviousDebt(data.appointment, data.outstanding_debt);
        await this.loadFinancialContext();
        await Swal.fire({ icon: 'success', title: 'تسویه ثبت شد', text: 'بدهی در نوبت اصلی نیز صفر شد.', timer: 1500, showConfirmButton: false });
      } catch (error) {
        await Swal.fire({ icon: 'error', title: 'تسویه انجام نشد', text: error.response?.data?.message || 'خطا در ثبت تسویه' });
      }
    },

    applySettledPreviousDebt(appointment, outstandingDebt = 0) {
      const appointmentId = Number(appointment?.id || 0);
      if (!appointmentId) return;
      this.days.forEach(day => (day.rows || []).forEach(row => {
        if (Number(row.appointmentId || 0) !== appointmentId) return;
        row.debt = '';
        row.originalDebt = 0;
        row.paymentDetails = this.normalizePaymentDetails(appointment.payment_details || row.paymentDetails || {});
        row.patientOutstandingDebt = Number(outstandingDebt || 0);
        this.markRowSyncedWithServer(row, appointment.lock_version);
      }));
    },

    formatFinancialDepositLine(line) {
      const amount = this.moneyToNumber(line.amount);
      line.amount = amount ? this.formatDisplayMoney(amount) : "";
    },

    formatFinancialDepositCredit() {
      const amount = this.moneyToNumber(this.financialDepositCredit);
      this.financialDepositCredit = amount ? this.formatDisplayMoney(amount) : "";
    },

    todayGregorianDate() {
      const now = new Date();
      const month = String(now.getMonth() + 1).padStart(2, '0');
      const day = String(now.getDate()).padStart(2, '0');
      return `${now.getFullYear()}-${month}-${day}`;
    },

    financialDepositTotal() {
      const serviceTotal = this.financialDepositLines.reduce((total, line) => total + Math.max(0, this.moneyToNumber(line.amount)), 0);
      return serviceTotal + Math.max(0, this.moneyToNumber(this.financialDepositCredit));
    },

    async loadFinancialDepositHistory() {
      const patientId = this.activeFinancialRow?.patientId;
      if (!patientId) return;
      this.financialDepositHistoryLoading = true;
      try {
        const { data } = await axios.get(`/api/patients/${patientId}/wallet/transactions`);
        this.financialDepositHistory = (data.transactions || []).filter(item =>
          item.type === 'deposit' && item.source_type === 'booking_deposit' && !item.reversed_at
        );
        if (this.activeFinancialRow) this.activeFinancialRow.walletBalance = Number(data.wallet_balance || 0);
      } catch {
        this.financialDepositHistory = [];
      } finally {
        this.financialDepositHistoryLoading = false;
      }
    },

    financialDepositServicesLabel(item) {
      const services = (item?.metadata?.services || [])
        .map(service => [service.section, service.subsection, service.parent_service, service.service].filter(Boolean).join(' / '))
        .filter(Boolean);
      if (services.length) return services.join('، ');
      if (item?.metadata?.credit_only || item?.source_type === 'booking_deposit') return 'اعتبار بیمار (بدون خدمت)';
      return 'خدمت ثبت نشده';
    },

    financialDepositPersonLabel(item) {
      return item?.registered_by_name
        || item?.created_by_name
        || item?.metadata?.registered_by_name
        || 'سیستم';
    },

    financialDepositRegisteredAtLabel(item) {
      return this.formatFinancialTransactionDate(
        item?.registered_at || item?.metadata?.registered_at || item?.created_at
      );
    },

    financialDepositOccurredLabel(item) {
      const occurred = item?.occurred_at;
      const registered = item?.registered_at || item?.metadata?.registered_at || item?.created_at;
      if (!occurred) return '';
      const occurredText = this.formatFinancialTransactionDate(occurred);
      const registeredText = this.formatFinancialTransactionDate(registered);
      if (occurredText === registeredText) return '';
      return occurredText;
    },

    financialDepositPaymentLabel(item) {
      return [item?.payment_method || null, item?.payment_account || null].filter(Boolean).join(' · ');
    },

    financialDepositDetailsLabel(item) {
      const parts = [
        `خدمات: ${this.financialDepositServicesLabel(item)}`,
        `شخص: ${this.financialDepositPersonLabel(item)}`,
        `تاریخ و ساعت ثبت: ${this.financialDepositRegisteredAtLabel(item)}`,
      ];
      const occurred = this.financialDepositOccurredLabel(item);
      if (occurred) parts.push(`تاریخ بیعانه: ${occurred}`);
      const payment = this.financialDepositPaymentLabel(item);
      if (payment) parts.push(payment);
      return parts.join(' · ');
    },

    financialCurrentDepositHistory() {
      const appointmentId = Number(this.activeFinancialRow?.appointmentId || 0);
      return this.financialDepositHistory.filter(item => Number(item.appointment_id || 0) === appointmentId);
    },

    async deleteFinancialDeposit(item) {
      const result = await Swal.fire({ icon: 'warning', title: 'حذف بیعانه؟', text: 'مبلغ از کیف پول بیمار کسر می‌شود.', showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'انصراف', confirmButtonColor: '#dc2626' });
      if (!result.isConfirmed || !this.activeFinancialRow?.patientId) return;
      this.financialDepositDeletingId = item.id;
      try {
        const { data } = await axios.delete(`/api/patients/${this.activeFinancialRow.patientId}/wallet/deposits/${item.id}`);
        this.activeFinancialRow.walletBalance = Number(data.wallet_balance || 0);
        await this.loadFinancialDepositHistory();
      } catch (error) {
        await Swal.fire({ icon: 'error', title: 'حذف انجام نشد', text: error.response?.data?.message || 'خطا در حذف بیعانه' });
      } finally {
        this.financialDepositDeletingId = null;
      }
    },

    async saveFinancialPanel() {
      const row = this.activeFinancialRow;
      if (!row || this.financialContextLoading) return;
      // ممکن است ذخیرهٔ خودکار هنوز انجام نشده باشد (ردیف بدون شناسه، یا مبلغ/خدماتی که
      // هنوز به سرور نرسیده). سرور مانده را با مبلغ ذخیره‌شده حساب می‌کند، پس اول ردیف را ذخیره می‌کنیم.
      const hasUnsavedChanges = !row.appointmentId || this.saveInProgress || Boolean(this.saveTimeout)
        || this.scheduleFingerprint() !== this.lastPersistedScheduleFingerprint;
      if (hasUnsavedChanges) {
        const saved = await this.persistDirectAppointment(row);
        if (!saved || !row.appointmentId) {
          await Swal.fire({ icon: 'warning', title: 'ذخیره نوبت انجام نشد', text: 'اطلاعات نوبت را بررسی کنید و دوباره تلاش کنید.' });
          return;
        }
      }

      // پیش از انجام نوبت بدهی ثبت نمی‌شود؛ فقط پیش‌پرداخت و بیعانه، و مانده بعد از انجام تسویه می‌شود.
      const visitDone = this.isCompletedAppointmentDone(row.done);
      const newDebt = visitDone ? this.financialRemainingDebtPreview() : 0;
      const debtLines = visitDone
        ? this.financialDebtLines.map(line => ({ ...line, amount: Math.max(0, this.moneyToNumber(line.amount)), reason: String(line.reason || '').trim() })).filter(line => line.amount > 0)
        : [];
      const debtTotal = debtLines.reduce((total, line) => total + line.amount, 0);
      if (debtTotal < newDebt) {
        const difference = newDebt - debtTotal;
        await Swal.fire({
          icon: 'warning',
          title: 'جمع بدهی خدمات کمتر از مانده است',
          html: `جمع بدهی خدمات <b>${this.formatDisplayMoney(debtTotal)} تومان</b> است، اما مانده قابل پرداخت <b>${this.formatDisplayMoney(newDebt)} تومان</b> است.<br>برای ثبت، باید <b>${this.formatDisplayMoney(difference)} تومان</b> به بدهی خدمات اضافه شود.`,
          confirmButtonText: 'متوجه شدم'
        });
        return;
      }
      let confirmDebtOverage = false;
      if (debtTotal > newDebt) {
        const difference = debtTotal - newDebt;
        const resultingPayable = this.financialDraftPaymentTotal() + debtTotal;
        const payableIncrease = Math.max(0, resultingPayable - this.moneyToNumber(row.amount));
        const confirmation = await Swal.fire({
          icon: 'warning',
          title: 'بدهی بیشتر از مانده قابل پرداخت است',
          html: `جمع بدهی خدمات <b>${this.formatDisplayMoney(debtTotal)} تومان</b> است؛ یعنی <b>${this.formatDisplayMoney(difference)} تومان</b> بیشتر از مانده محاسبه‌شده <b>${this.formatDisplayMoney(newDebt)} تومان</b>.<br><br>با تأیید شما، مبلغ قابل پرداخت نوبت <b>${this.formatDisplayMoney(payableIncrease)} تومان</b> افزایش می‌یابد و به <b>${this.formatDisplayMoney(resultingPayable)} تومان</b> می‌رسد. این افزایش به‌عنوان «مازاد تأییدشده» ثبت می‌شود.`,
          showCancelButton: true,
          confirmButtonText: 'تأیید و ثبت مبلغ بیشتر',
          cancelButtonText: 'بازگشت و اصلاح',
          confirmButtonColor: '#d97706',
          reverseButtons: true,
        });
        if (!confirmation.isConfirmed) return;
        confirmDebtOverage = true;
      }
      if (debtLines.some(line => !line.reason)) {
        await Swal.fire({ icon: 'warning', title: 'توضیحات بدهی ناقص است', text: 'برای هر خدمتی که بدهی دارد، توضیحات همان خدمت را وارد کنید.' });
        return;
      }
      const depositLines = this.financialDepositLines
        .map(line => ({ ...line, amount: Math.max(0, this.moneyToNumber(line.amount)) }))
        .filter(line => line.amount > 0);
      const depositCredit = Math.max(0, this.moneyToNumber(this.financialDepositCredit));
      const deposit = depositLines.reduce((total, line) => total + line.amount, 0) + depositCredit;
      const paymentLines = this.financialPaymentLines.map(line => ({ ...line, amount: Math.max(0, this.moneyToNumber(line.amount)) })).filter(line => line.amount > 0);
      paymentLines.forEach(line => { line.account = this.paymentAccountFor(line.method, line.account); });
      if (paymentLines.some(line => !line.account)) {
        await Swal.fire({ icon: 'warning', title: 'حساب واریز مشخص نیست', text: 'برای هر پرداخت، یکی از حساب‌های ثبت‌شده در تنظیمات را انتخاب کنید.' });
        return;
      }
      if (deposit > 0 && !row.patientId) {
        await Swal.fire({ icon: "warning", title: "پرونده بیمار مشخص نیست", text: "ابتدا بیمار را از پرونده‌های موجود انتخاب کنید." });
        return;
      }
      const depositAccount = this.paymentAccountFor(this.financialDepositMethod, this.isCashPaymentMethod(this.financialDepositMethod) ? '' : this.financialDepositAccount);
      if (deposit > 0 && (!String(this.financialDepositMethod || '').trim() || !depositAccount)) {
        await Swal.fire({ icon: 'warning', title: 'جزئیات بیعانه ناقص است', text: 'برای ثبت بیعانه، روش پرداخت و حساب مقصد را انتخاب کنید.' });
        return;
      }
      if (deposit > 0 && !String(this.financialDepositDate || '').trim()) {
        await Swal.fire({ icon: 'warning', title: 'تاریخ بیعانه مشخص نیست', text: 'تاریخ دریافت بیعانه را انتخاب کنید (پیش‌فرض امروز است و برای گذشته قابل ویرایش است).' });
        return;
      }

      let confirmOverpayment = false;
      const payable = Math.max(0, this.moneyToNumber(row.amount));
      const receivedTotal = this.financialDraftPaymentTotal();
      const overpayment = debtTotal > newDebt ? 0 : Math.max(0, receivedTotal - payable);
      const previouslyConfirmedOverpayment = Math.max(0, this.moneyToNumber(row?.paymentDetails?.overpayment_amount || 0));
      if (overpayment > 0 && previouslyConfirmedOverpayment >= overpayment) {
        confirmOverpayment = true;
      } else if (overpayment > 0) {
        const confirmation = await Swal.fire({
          icon: 'warning',
          title: 'مبلغ پرداختی بیشتر از مبلغ نوبت است',
          html: `مبلغ قابل پرداخت نوبت <b>${this.formatDisplayMoney(payable)} تومان</b> است، اما جمع پرداخت‌ها <b>${this.formatDisplayMoney(receivedTotal)} تومان</b> شده است.<br>مبلغ <b>${this.formatDisplayMoney(overpayment)} تومان</b> به‌عنوان اضافه‌پرداخت ثبت خواهد شد.`,
          showCancelButton: true,
          confirmButtonText: 'تأیید و ثبت اضافه‌پرداخت',
          cancelButtonText: 'بازگشت و اصلاح',
          confirmButtonColor: '#d97706',
          reverseButtons: true,
        });
        if (!confirmation.isConfirmed) return;
        confirmOverpayment = true;
      }

      this.financialSaving = true;
      try {
        let allocationOffset = Number(this.financialWalletApplied || 0);
        const payments = paymentLines.map(line => {
          const payment = { method: line.method, amount: line.amount, account: line.account, reference_number: line.reference_number || '', due_date: line.due_date || null, allocations: this.allocateFinancialAmount(line.amount, allocationOffset) };
          allocationOffset += line.amount;
          return payment;
        });
        const debtAllocations = debtLines.map(line => ({ key: line.key, amount: line.amount, reason: line.reason }));
        const { data } = await axios.post(`/api/appointments/${row.appointmentId}/financial-checkout`, {
          payments, debt_allocations: debtAllocations,
          wallet_payment: this.financialWalletApplied > 0 ? { amount: this.financialWalletApplied, allocations: this.allocateFinancialAmount(this.financialWalletApplied, 0) } : null,
          deposit_allocations: depositLines.map(line => ({ key: line.key, amount: line.amount })),
          deposit: deposit > 0 ? {
            credit_amount: depositCredit || null,
            method: this.financialDepositMethod,
            account: depositAccount,
            occurred_at: this.financialDepositDate,
          } : null,
          service_lines: this.financialInvoiceLines.map(line => ({ key: line.key, service: line.service, section: line.section, subsection: line.subsection, parent_service: line.parent_service, is_addon: line.is_addon, quantity: line.quantity, gross_amount: line.grossAmount, discount_amount: line.discountAmount })),
          confirm_debt_overage: confirmDebtOverage,
          confirm_overpayment: confirmOverpayment,
        });
        const previousDebt = Math.max(0, Number(row.originalDebt || 0));
        const savedDebt = Number(data.appointment?.debt ?? debtTotal);
        const savedPositiveDebt = Math.max(0, savedDebt);
        row.amount = this.formatDisplayMoney(Number(data.appointment?.amount ?? payable));
        row.debt = savedDebt ? this.formatDisplayMoney(savedDebt) : "";
        row.patientOutstandingDebt = Math.max(0, Number(row.patientOutstandingDebt || 0) - previousDebt + savedPositiveDebt);
        row.originalDebt = savedPositiveDebt;
        row.paymentMethod = payments[0]?.method || row.paymentMethod || '';
        row.paymentAccount = payments[0]?.account || row.paymentAccount || '';
        row.paymentDetails = this.normalizePaymentDetails({
          ...row.paymentDetails,
          cash: payments.filter(item => item.method.includes('نقد')).reduce((total, item) => total + item.amount, 0),
          card: payments.filter(item => item.method.includes('کارت')).reduce((total, item) => total + item.amount, 0),
          debtDescription: newDebt > 0 ? debtLines.map(line => `${line.service}: ${line.reason}`).join(' | ') : "",
          check: {
            amount: payments.filter(item => item.method.includes('چک')).reduce((total, item) => total + item.amount, 0),
            number: payments.find(item => item.method.includes('چک'))?.reference_number || '',
            dueDate: payments.find(item => item.method.includes('چک'))?.due_date || '',
          },
        });

        if (data.appointment?.lock_version) row.lockVersion = Number(data.appointment.lock_version);
        if (data.appointment?.payment_details) row.paymentDetails = this.normalizePaymentDetails(data.appointment.payment_details);
        row.walletBalance = Number(data.wallet_balance || row.walletBalance || 0);
        this.financialDepositLines = this.depositLinesForRow(row);
        this.financialDepositCredit = "";
        this.financialDepositMethod = "";
        this.financialDepositAccount = "";
        this.financialDepositDate = this.todayGregorianDate();
        this.financialInvoiceLines = this.financialLinesForRow(row);
        await this.loadFinancialContext();
        await this.loadFinancialDepositHistory();
        this.closeFinancialPanel();
        await Swal.fire({ icon: "success", title: "وضعیت مالی ثبت شد", timer: 1100, showConfirmButton: false });
      } catch (error) {
        await Swal.fire({ icon: "error", title: "ثبت انجام نشد", text: error.response?.data?.message || "خطا در ثبت وضعیت مالی بیمار" });
      } finally {
        this.financialSaving = false;
      }
    },

    allocateFinancialAmount(amount, offset = 0) {
      let remaining = Math.max(0, Number(amount || 0));
      let skipped = Math.max(0, Number(offset || 0));
      return this.financialInvoiceLines.filter(line => line.netAmount > 0).map(line => {
        const lineAmount = Math.max(0, Number(line.netAmount || 0));
        const alreadyCovered = Math.min(skipped, lineAmount);
        skipped -= alreadyCovered;
        const allocated = Math.min(remaining, lineAmount - alreadyCovered);
        remaining -= allocated;
        return allocated > 0 ? { key: line.key, amount: allocated } : null;
      }).filter(Boolean);
    },

    hasDoctorNote(row) {
      return String(row?.doctorNote || "").trim().length > 0 || Number(row?.noteMessageCount || 0) > 0;
    },

    async openDoctorNote(row) {
      this.activeDoctorNoteRow = row;
      this.doctorNoteDraft = "";
      this.doctorNoteMessages = [];
      this.doctorNoteModalOpen = true;
      await this.loadDoctorNoteMessages();
      this.$nextTick(() => this.$refs.doctorNoteEditor?.focus());
    },

    closeDoctorNoteModal() {
      if (this.doctorNoteDraft.trim()) {
        Swal.fire({
          icon: "warning",
          title: "تغییرات ذخیره نشده",
          text: "بدون ارسال از گفت‌وگوی نوبت خارج می‌شوید؟",
          showCancelButton: true,
          confirmButtonText: "خروج بدون ذخیره",
          cancelButtonText: "ادامه ویرایش",
          confirmButtonColor: "#dc2626"
        }).then(result => { if (result.isConfirmed) this.resetDoctorNoteModal(); });
        return;
      }
      this.resetDoctorNoteModal();
    },

    resetDoctorNoteModal() {
      this.doctorNoteModalOpen = false;
      this.stopDoctorNoteRecorder(true);
      this.activeDoctorNoteRow = null;
      this.doctorNoteDraft = "";
      this.doctorNoteMessages = [];
    },

    appointmentNoteKey(row = this.activeDoctorNoteRow) {
      const day = this.days.find(item => (item.rows || []).includes(row));
      return [this.months[this.currentMonth] || '', day?.dayNum || '', row?.fileNumber || row?.phone || '', row?.time || ''].join('|');
    },

    async loadDoctorNoteMessages() {
      if (!this.activeDoctorNoteRow) return;
      this.doctorNoteLoading = true;
      try {
        const { data } = await axios.get('/api/appointment-notes', { params: { appointment_key: this.appointmentNoteKey() } });
        this.doctorNoteMessages = data.messages || [];
        this.activeDoctorNoteRow.noteMessageCount = this.doctorNoteMessages.length;
        this.activeDoctorNoteRow.doctorNoteUnread = Boolean(data.has_unread_doctor_note);
        const key = this.appointmentNoteKey();
        if (this.activeDoctorNoteRow.doctorNoteUnread) this.doctorNoteUnreadSnapshot.add(key);
        else this.doctorNoteUnreadSnapshot.delete(key);
        this.emitDoctorNoteUnreadToMenu();
        this.scrollDoctorNoteChat();
      } catch (error) {
        console.error(error);
        Swal.fire({ icon:'error', title:'خطا', text:'دریافت گفت‌وگوی نوبت انجام نشد' });
      } finally {
        this.doctorNoteLoading = false;
      }
    },

    handleDoctorNoteKeydown(event) {
      if (event.isComposing || event.key !== 'Enter' || event.shiftKey) return;
      event.preventDefault();
      if (!this.doctorNoteSending && this.doctorNoteDraft.trim()) {
        this.saveDoctorNote();
      }
    },
    appendSentDoctorNoteMessage(data, fallbackText = '') {
      this.doctorNoteMessages.push(data);
      if (fallbackText || !String(this.activeDoctorNoteRow.doctorNote || '').trim()) {
        this.activeDoctorNoteRow.doctorNote = fallbackText || data.message || '[پیوست]';
      }
      this.activeDoctorNoteRow.noteMessageCount = this.doctorNoteMessages.length;
      if (data.requires_secretary_attention && !data.secretary_seen_at) this.activeDoctorNoteRow.doctorNoteUnread = true;
      this.saveData();
      this.scrollDoctorNoteChat();
    },
    async saveDoctorNote() {
      const text = this.doctorNoteDraft.trim();
      if (!this.activeDoctorNoteRow || !text || this.doctorNoteSending) return;
      this.doctorNoteSending = true;
      try {
        const { data } = await axios.post('/api/appointment-notes', {
          appointment_key: this.appointmentNoteKey(),
          message_type: 'text', message: text
        });
        this.appendSentDoctorNoteMessage(data, text);
        this.doctorNoteDraft = '';
        this.$nextTick(() => this.$refs.doctorNoteEditor?.focus());
      } catch (error) {
        Swal.fire({ icon:'error', title:'خطا', text:error.response?.data?.message || 'ارسال یادداشت انجام نشد' });
      } finally {
        this.doctorNoteSending = false;
      }
    },

    async uploadDoctorNoteImage(event) {
      const file = event.target.files?.[0];
      event.target.value = '';
      if (!file || !this.activeDoctorNoteRow || this.doctorNoteSending) return;
      if (!String(file.type || '').startsWith('image/')) {
        Swal.fire({ icon:'warning', title:'فایل نامعتبر', text:'برای پیوست نسخه، فقط تصویر انتخاب کنید.' });
        return;
      }
      const form = new FormData();
      form.append('appointment_key', this.appointmentNoteKey());
      form.append('message_type', 'image');
      form.append('image', file);
      if (this.doctorNoteDraft.trim()) form.append('message', this.doctorNoteDraft.trim());
      this.doctorNoteSending = true;
      try {
        const { data } = await axios.post('/api/appointment-notes', form);
        this.appendSentDoctorNoteMessage(data, '[تصویر نسخه]');
        this.doctorNoteDraft = '';
      } catch (error) {
        Swal.fire({ icon:'error', title:'خطا در ارسال عکس', text:error.response?.data?.message || 'تصویر نسخه ذخیره نشد' });
      } finally {
        this.doctorNoteSending = false;
      }
    },

    async toggleDoctorNoteRecording() {
      if (this.doctorNoteRecording) { this.stopDoctorNoteRecorder(false); return; }
      if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') {
        Swal.fire({ icon:'warning', title:'ضبط صدا پشتیبانی نمی‌شود', text:'مرورگر یا دسترسی میکروفن را بررسی کنید.' }); return;
      }
      try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        this.doctorNoteAudioStream = stream;
        this.doctorNoteAudioChunks = [];
        const recorder = new MediaRecorder(stream);
        this.doctorNoteRecorder = recorder;
        recorder.ondataavailable = event => { if (event.data.size) this.doctorNoteAudioChunks.push(event.data); };
        recorder.onstop = () => this.sendDoctorNoteAudio();
        recorder.start();
        this.doctorNoteRecording = true;
        this.doctorNoteRecordingSeconds = 0;
        this.doctorNoteRecordingTimer = setInterval(() => { this.doctorNoteRecordingSeconds += 1; }, 1000);
      } catch {
        Swal.fire({ icon:'warning', title:'دسترسی میکروفن داده نشد', text:'برای ارسال ویس، دسترسی میکروفن مرورگر را فعال کنید.' });
      }
    },

    stopDoctorNoteRecorder(cancel = false) {
      clearInterval(this.doctorNoteRecordingTimer);
      this.doctorNoteRecordingTimer = null;
      if (cancel) this.doctorNoteAudioChunks = [];
      if (this.doctorNoteRecorder?.state === 'recording') this.doctorNoteRecorder.stop();
      this.doctorNoteAudioStream?.getTracks().forEach(track => track.stop());
      this.doctorNoteAudioStream = null;
      this.doctorNoteRecording = false;
    },

    async sendDoctorNoteAudio() {
      if (!this.doctorNoteAudioChunks.length || !this.activeDoctorNoteRow) return;
      const blob = new Blob(this.doctorNoteAudioChunks, { type: this.doctorNoteRecorder?.mimeType || 'audio/webm' });
      const form = new FormData();
      form.append('appointment_key', this.appointmentNoteKey());
      form.append('message_type', 'audio');
      form.append('audio_duration', String(this.doctorNoteRecordingSeconds));
      form.append('audio', blob, `voice-${Date.now()}.webm`);
      this.doctorNoteSending = true;
      try {
        const { data } = await axios.post('/api/appointment-notes', form);
        this.appendSentDoctorNoteMessage(data, '[پیام صوتی]');
      } catch (error) {
        Swal.fire({ icon:'error', title:'خطا در ارسال ویس', text:error.response?.data?.message || 'فایل صوتی ذخیره نشد' });
      } finally {
        this.doctorNoteSending = false;
        this.doctorNoteAudioChunks = [];
        this.doctorNoteRecorder = null;
      }
    },

    scrollDoctorNoteChat() { this.$nextTick(() => { const el = this.$refs.doctorNoteChat; if (el) el.scrollTop = el.scrollHeight; }); },
    formatDoctorNoteTime(value) { return value ? new Date(value).toLocaleString('fa-IR', { dateStyle:'short', timeStyle:'short' }) : ''; },
    formatRecordingTime(seconds) { return `${String(Math.floor(seconds / 60)).padStart(2,'0')}:${String(seconds % 60).padStart(2,'0')}`; },
    playDoctorNoteBell() {
      const now = Date.now();
      if (now - this.doctorNoteBellLastPlayedAt < 3000) return;
      this.doctorNoteBellLastPlayedAt = now;
      try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return;
        const ctx = new AudioContextClass();
        const playTone = (frequency, start, duration) => {
          const oscillator = ctx.createOscillator();
          const gain = ctx.createGain();
          oscillator.type = 'sine';
          oscillator.frequency.value = frequency;
          gain.gain.setValueAtTime(0.0001, ctx.currentTime + start);
          gain.gain.exponentialRampToValueAtTime(0.12, ctx.currentTime + start + 0.02);
          gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + start + duration);
          oscillator.connect(gain);
          gain.connect(ctx.destination);
          oscillator.start(ctx.currentTime + start);
          oscillator.stop(ctx.currentTime + start + duration + 0.02);
        };
        playTone(880, 0, 0.16);
        playTone(1175, 0.18, 0.2);
        setTimeout(() => ctx.close?.(), 700);
      } catch {
        // Browser audio can be blocked before user interaction; the visual alert still works.
      }
    },

    async deleteDoctorNoteMessage(message) {
      if (!message?.can_delete || this.doctorNoteDeletingId) return;
      const result = await Swal.fire({
        icon: 'warning',
        title: 'حذف این پیام؟',
        text: message.message_type === 'audio'
          ? 'پیام صوتی و فایل آن برای همیشه حذف می‌شود.'
          : message.message_type === 'image'
            ? 'تصویر پیوست‌شده برای همیشه حذف می‌شود.'
            : 'این یادداشت برای همیشه از گفت‌وگو حذف می‌شود.',
        showCancelButton: true,
        confirmButtonText: 'بله، حذف شود',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#dc2626'
      });
      if (!result.isConfirmed) return;
      this.doctorNoteDeletingId = message.id;
      try {
        await axios.delete(`/api/appointment-notes/${message.id}`);
        this.doctorNoteMessages = this.doctorNoteMessages.filter(item => item.id !== message.id);
        this.activeDoctorNoteRow.noteMessageCount = this.doctorNoteMessages.length;
        this.activeDoctorNoteRow.doctorNoteUnread = this.doctorNoteMessages.some(item => item.requires_secretary_attention && !item.secretary_seen_at);
        if (!this.doctorNoteMessages.length) this.activeDoctorNoteRow.doctorNote = '';
        this.saveData();
      } catch (error) {
        Swal.fire({ icon:'error', title:'حذف انجام نشد', text:error.response?.data?.message || 'امکان حذف این پیام وجود ندارد.' });
      } finally {
        this.doctorNoteDeletingId = null;
      }
    },

    insertDoctorNoteText(text) {
      const editor = this.$refs.doctorNoteEditor;
      if (!editor) return;
      const start = editor.selectionStart;
      const end = editor.selectionEnd;
      const prefix = start > 0 && this.doctorNoteDraft[start - 1] !== "\n" ? "\n" : "";
      this.doctorNoteDraft = `${this.doctorNoteDraft.slice(0, start)}${prefix}${text}${this.doctorNoteDraft.slice(end)}`;
      this.$nextTick(() => {
        const cursor = start + prefix.length + text.length;
        editor.focus();
        editor.setSelectionRange(cursor, cursor);
      });
    },

    insertDoctorNoteDate() {
      this.insertDoctorNoteText(`تاریخ: ${new Date().toLocaleDateString('fa-IR')}\n`);
    },

    addRow(day) {
      if (!this.canCreateBookingOnDay(day)) return;
      const newRow = this.createEmptyAppointmentRow();
      day.rows.push(newRow);
      this.pinTableRowInFilters(newRow);
    },

    nextTimeForInsertedRow(row) {
      const time = String(row?.time || "").trim();
      if (!/^\d{1,2}:\d{2}$/.test(time)) return "";
      const nextMinutes = this.timeSortValue(time) + this.appointmentMinuteStep;
      if (!Number.isFinite(nextMinutes)) return "";
      return this.timeFromMinutes(nextMinutes);
    },

    insertRowAfter(day, row) {
      if (!this.canCreateBookingOnDay(day)) {
        Swal.fire({
          icon: 'info',
          title: 'این روز کاری غیرفعال است',
          text: 'ثبت نوبت جدید برای روزهای غیرفعال در برنامه نوبت‌دهی مجاز نیست. نوبت‌های قبلی حفظ می‌شوند.',
          confirmButtonText: 'باشه'
        });
        return;
      }
      const index = day.rows.findIndex(item => item._rowId === row._rowId);
      const newRow = this.createEmptyAppointmentRow();
      newRow.time = this.nextTimeForInsertedRow(row);
      day.rows.splice(index >= 0 ? index + 1 : day.rows.length, 0, newRow);
      this.pinTableRowInFilters(newRow);
      this.$nextTick(() => {
        const element = document.getElementById(`row-${newRow._rowId}`);
        element?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        element?.querySelector('input')?.focus();
      });
    },

    timeSortValue(value) {
      const time = String(value || "").trim();
      if (!/^\d{1,2}:\d{2}$/.test(time)) return Number.POSITIVE_INFINITY;

      const [hour, minute] = time.split(":").map(part => Number(part));
      if (Number.isNaN(hour) || Number.isNaN(minute)) return Number.POSITIVE_INFINITY;
      if (hour < 0 || hour > 23 || minute < 0 || minute > 59) return Number.POSITIVE_INFINITY;

      return (hour * 60) + minute;
    },

    compareAppointmentRowsByTime(a, b) {
      const diff = this.timeSortValue(a.row.time) - this.timeSortValue(b.row.time);
      return diff || a.index - b.index;
    },

    sortDayRowsByTime(day) {
      if (!day?.rows?.length) return;

      day.rows = day.rows
        .map((row, index) => ({ row, index }))
        .sort(this.compareAppointmentRowsByTime)
        .map(item => item.row);
    },

    // مودال خدمات full-page است؛ فقط فهرست خدمت‌ها اسکرول می‌شود و دراپ‌داون‌ها داخل همان بدنه می‌مانند.
    fitServicePopup(revealLast = false) {
      if (revealLast !== true) return;
      const popup = this.$refs.servicePopupPanel;
      const list = popup?.querySelector?.('.service-popup-meta');
      const lines = popup?.querySelectorAll?.('.service-item');
      const target = lines?.[lines.length - 1];
      if (!list || !target) return;
      const listRect = list.getBoundingClientRect();
      const targetRect = target.getBoundingClientRect();
      const nextTop = list.scrollTop + (targetRect.bottom - listRect.bottom) + 16;
      if (targetRect.bottom > listRect.bottom - 4) {
        list.scrollTo({ top: Math.max(0, nextTop), behavior: 'smooth' });
      }
    },

    /**
     * Nested menus (path Multiselect / نواحی / معرف) keep their own scroll;
     * otherwise the services list scrolls and the page/table never chains.
     */
    scrollServicePopupNestedOrList(event, list) {
      const nested = event.target?.closest?.(
        '.multiselect__content-wrapper, .service-tag-menu, .referrer-results'
      );
      const target = nested && nested.scrollHeight > nested.clientHeight + 1 ? nested : list;
      if (!target) return;
      const max = Math.max(0, target.scrollHeight - target.clientHeight);
      if (max <= 0) return;
      const next = Math.min(max, Math.max(0, target.scrollTop + event.deltaY));
      if (next !== target.scrollTop) target.scrollTop = next;
    },

    onServicePopupMetaWheel(event) {
      const list = event.currentTarget;
      this.scrollServicePopupNestedOrList(event, list);
    },

    onServicePopupWheel(event) {
      const popup = event.currentTarget;
      const list = popup?.querySelector?.('.service-popup-meta');
      // Outside the list (header / referrer / footer): swallow so the page does not move.
      if (!list || !(list === event.target || list.contains(event.target))) return;
      this.scrollServicePopupNestedOrList(event, list);
    },

    clearServicePathDropdownPin() {
      clearTimeout(this._servicePathDropdownRepinTimer);
      this._servicePathDropdownRepinTimer = null;
      const panel = this.$refs.servicePopupPanel;
      panel?.classList?.remove('is-path-dropdown-open');
      panel?.querySelectorAll?.('.service-path-selectors .multiselect__content-wrapper').forEach((el) => {
        el.classList.remove('service-path-dropdown-fixed', 'service-path-dropdown-empty');
        el.style.position = '';
        el.style.top = '';
        el.style.bottom = '';
        el.style.left = '';
        el.style.right = '';
        el.style.width = '';
        el.style.maxHeight = '';
        el.style.removeProperty('max-height');
        el.style.zIndex = '';
        el.style.removeProperty('z-index');
      });
      panel?.querySelectorAll?.('.service-path-selectors .multiselect--above').forEach((el) => {
        el.classList.remove('multiselect--above');
      });
      if (this._servicePathDropdownScrollEl) {
        this._servicePathDropdownScrollEl.removeEventListener('scroll', this.repositionServicePathDropdown);
        this._servicePathDropdownScrollEl = null;
      }
      window.removeEventListener('resize', this.repositionServicePathDropdown);
      this._servicePathDropdownEl = null;
      this._servicePathDropdownAnchor = null;
    },

    getServicePathDropdownBounds() {
      const panel = this.$refs.servicePopupPanel;
      if (!panel) {
        return {
          top: 8,
          bottom: window.innerHeight - 8,
        };
      }
      const panelRect = panel.getBoundingClientRect();
      const header = panel.querySelector('.service-popup-header');
      const footer = panel.querySelector('.service-popup-footer');
      const addBtn = footer?.querySelector?.('.service-popup-add-btn, .add-service-line-btn');
      const headerBottom = header ? header.getBoundingClientRect().bottom : panelRect.top;
      const footerRect = footer ? footer.getBoundingClientRect() : null;
      const btnRect = addBtn ? addBtn.getBoundingClientRect() : null;
      // Stop above the sticky footer / «افزودن خدمت» button — never tuck under it.
      const footerCeiling = footerRect
        ? Math.min(footerRect.top, btnRect ? btnRect.top : footerRect.top) - 8
        : panelRect.bottom - 8;
      return {
        top: Math.max(panelRect.top + 4, headerBottom + 4),
        bottom: Math.min(panelRect.bottom - 4, footerCeiling),
      };
    },

    repositionServicePathDropdown() {
      const dropdown = this._servicePathDropdownEl;
      const active = this._servicePathDropdownAnchor;
      if (!dropdown || !active || !active.isConnected || !dropdown.isConnected) {
        this.clearServicePathDropdownPin();
        return;
      }
      if (!active.classList.contains('multiselect--active')) {
        this.clearServicePathDropdownPin();
        return;
      }

      const anchor = active.querySelector('.multiselect__tags') || active;
      const rect = anchor.getBoundingClientRect();
      const gap = 4;
      const bounds = this.getServicePathDropdownBounds();
      const spaceBelow = Math.max(0, bounds.bottom - rect.bottom - gap);
      const spaceAbove = Math.max(0, rect.top - bounds.top - gap);

      // Empty #noOptions / #noResult is a short strip — pin to natural height so the
      // message does not float at the top of a 180px shell above the field.
      const isEmpty = !!dropdown.querySelector('.service-path-empty');
      dropdown.classList.toggle('service-path-dropdown-empty', isEmpty);
      if (isEmpty) {
        dropdown.style.removeProperty('max-height');
        dropdown.style.maxHeight = 'none';
      }
      const naturalEmpty = isEmpty
        ? Math.max(40, Math.ceil(dropdown.scrollHeight) || 48)
        : 0;
      const idealMax = isEmpty ? naturalEmpty : 180;
      // Prefer under the trigger; flip sooner when the footer pocket is tight so the
      // list never sits under «افزودن خدمت».
      const flipThreshold = isEmpty ? 44 : Math.min(120, idealMax);
      const useAbove = spaceBelow < flipThreshold && spaceAbove > spaceBelow;
      const room = useAbove ? spaceAbove : spaceBelow;
      const clampedHeight = Math.max(0, Math.min(idealMax, room > 0 ? room : idealMax));

      this.$refs.servicePopupPanel?.classList?.add('is-path-dropdown-open');

      dropdown.classList.add('service-path-dropdown-fixed');
      dropdown.style.position = 'fixed';
      dropdown.style.left = `${Math.round(rect.left)}px`;
      dropdown.style.width = `${Math.round(rect.width)}px`;
      dropdown.style.right = 'auto';
      dropdown.style.setProperty('z-index', '2147483647', 'important');
      dropdown.style.setProperty('max-height', `${Math.round(clampedHeight)}px`, 'important');

      if (useAbove) {
        active.classList.add('multiselect--above');
        // Bottom-align empty strip to the trigger so text sits just above the field.
        const top = Math.max(bounds.top, rect.top - gap - clampedHeight);
        dropdown.style.bottom = 'auto';
        dropdown.style.top = `${Math.round(top)}px`;
      } else {
        active.classList.remove('multiselect--above');
        const top = Math.min(rect.bottom + gap, bounds.bottom - clampedHeight);
        dropdown.style.bottom = 'auto';
        dropdown.style.top = `${Math.round(Math.max(bounds.top, top))}px`;
      }
    },

    onServiceMultiselectOpen() {
      this.activeServiceTagPicker = null;
      this.clearServicePathDropdownPin();
      this.$nextTick(() => {
        requestAnimationFrame(() => {
          const panel = this.$refs.servicePopupPanel;
          const list = panel?.querySelector?.('.service-popup-meta');
          const active = list?.querySelector?.('.service-path-selectors .multiselect--active')
            || panel?.querySelector?.('.service-path-selectors .multiselect--active');
          if (!active) return;
          const dropdown = active.querySelector('.multiselect__content-wrapper');
          if (!dropdown) return;

          this._servicePathDropdownEl = dropdown;
          this._servicePathDropdownAnchor = active;
          this.repositionServicePathDropdown();
          // vue-multiselect reapplies maxHeight after open — clamp again next frames.
          requestAnimationFrame(() => this.repositionServicePathDropdown());
          clearTimeout(this._servicePathDropdownRepinTimer);
          this._servicePathDropdownRepinTimer = setTimeout(() => this.repositionServicePathDropdown(), 40);

          if (list) {
            this._servicePathDropdownScrollEl = list;
            list.addEventListener('scroll', this.repositionServicePathDropdown, { passive: true });
          }
          window.addEventListener('resize', this.repositionServicePathDropdown, { passive: true });
        });
      });
    },

    onServiceMultiselectSearchChange() {
      // Filtering to/from empty changes content height — re-pin under the trigger.
      this.$nextTick(() => {
        requestAnimationFrame(() => this.repositionServicePathDropdown());
      });
    },

    onServiceMultiselectClose() {
      this.$nextTick(() => this.clearServicePathDropdownPin());
    },

    handleServicePopupKeydown(event) {
      if (event.key !== 'Escape' || this.activeServicePopup == null) return;
      event.preventDefault();
      event.stopPropagation();
      this.closeServicePopup();
    },

    lockServicePopupScroll() {
      if (this._servicePopupScrollLocked) return;
      this._servicePopupScrollLocked = true;
      this._servicePopupBodyOverflow = document.body.style.overflow;
      document.body.style.overflow = 'hidden';
    },

    unlockServicePopupScroll() {
      if (!this._servicePopupScrollLocked) return;
      document.body.style.overflow = this._servicePopupBodyOverflow || '';
      this._servicePopupScrollLocked = false;
      this._servicePopupBodyOverflow = '';
    },

    stopServicePopupFit() {
      this._servicePopupObserver?.disconnect();
      this._servicePopupObserver = null;
      window.removeEventListener('resize', this.fitServicePopup);
    },

    addService(row) {
      row.services.push({
        name: "",
        sectionId: "",
        rootSectionId: "",
        tags: [],
        cc: "",
        doctor: "",
        consultant: "",
        discount_source: "shared",
        discount: ""
        ,_lastSavedCc: 0
        ,addons: []
      });
      // خط جدید را داخل بدنهٔ مودال در دید نگه دار.
      if (this.activeServicePopup != null && row?._rowId === this.activeServicePopup) {
        this.$nextTick(() => this.fitServicePopup(true));
      }

    },

    addTimelineService() {
      if (!this.activeTimelineDraft) return;
      this.addService(this.activeTimelineDraft);
      const addedService = this.activeTimelineDraft.services[this.activeTimelineDraft.services.length - 1];
      const selectedRoots = this.normalizeServiceSectionIds(this.activeTimelineDraft.serviceTypes);
      if (addedService && selectedRoots.length === 1) {
        addedService.rootSectionId = selectedRoots[0];
        addedService.sectionId = this.defaultServiceSectionId(this.activeTimelineDraft);
      }
      // خدمت تازه پزشک و مشاور خدمت قبلی را پیش‌فرض می‌گیرد و قابل تغییر است.
      const previousService = this.activeTimelineDraft.services[this.activeTimelineDraft.services.length - 2];
      if (addedService && !addedService.doctor) {
        addedService.doctor = previousService?.doctor || this.activeTimelineDraft.timelineDoctors?.[0] || '';
      }
      if (addedService && !addedService.consultant) {
        addedService.consultant = previousService?.consultant || this.activeTimelineDraft.timelineConsultant || '';
      }
      this.$nextTick(() => {
        const rows = this.$el.querySelectorAll('.timeline-service-row');
        const addedRow = rows[rows.length - 1];
        if (!addedRow) return;

        addedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        addedRow.classList.add('timeline-service-row-new');
        setTimeout(() => addedRow.classList.remove('timeline-service-row-new'), 1200);
        setTimeout(() => addedRow.querySelector('select')?.focus({ preventScroll: true }), 450);
      });
    },

    syncTimelineDoctorToServices() {
      this.$nextTick(() => {
        if (!this.activeTimelineDraft) return;
        const doctor = this.activeTimelineDraft.timelineDoctors?.[0] || '';
        (this.activeTimelineDraft.services || []).forEach(service => { service.doctor = doctor; });
        this.calculateRowAmount(this.activeTimelineDraft);
      });
    },

    removeService(row, i) {

      row.services.splice(i, 1);

      if (!row.services.length) {

        row.services.push({
          name: "",
          sectionId: "",
          rootSectionId: "",
          cc: "",
          doctor: "",
          consultant: "",
          discount: ""
          ,_lastSavedCc: 0
          ,addons: []
        });

      }

      this.syncRowServiceTypesFromServices(row, false);

    },

    initMonth() {
      this.generateMonthDays();

      this.days.forEach(day => {
        this.addRow(day);
      });
    },

    scheduleDateForDay(day) {
      const { year, month } = this.parseJalaliMonth();
      const dayNum = Number(day?.dayNum);
      if (!year || !month || !dayNum) return null;
      const date = moment(`${year}/${month}/${dayNum}`, 'jYYYY/jM/jD');
      return date.isValid() ? date : null;
    },

    isClinicActiveWeekdayDate(date) {
      if (!date?.isValid?.()) return false;
      const activeDays = new Set(this.clinicActiveWeekdayKeys());
      return activeDays.has(this.clinicDayKey(date));
    },

    canCreateBookingOnDay(day) {
      if (this.isDayReadonly(day)) return false;
      const date = this.scheduleDateForDay(day);
      return date ? this.isClinicActiveWeekdayDate(date) : false;
    },

    dayRowsKey(day) {
      return String(day?.id ?? day?.dayNum ?? '');
    },

    isDayRowsRendered(day) {
      return !this.dayRowsWindowingActive || Boolean(this.dayRowsRenderedKeys[this.dayRowsKey(day)]);
    },

    // ارتفاع جای‌نگهدار فقط روی اسکرول اثر دارد؛ اگر روز قبلاً اندازه گرفته
    // شده و تعداد ردیف‌هایش عوض نشده، فیلتر سنگین ردیف‌ها دوباره اجرا نمی‌شود.
    dayRowsPlaceholderHeight(day) {
      const cached = this._dayRowsHeightCache?.get(this.dayRowsKey(day));
      const rowsLength = day.rows?.length || 0;
      if (cached && cached.rowsLength === rowsLength && cached.filters === this.dayRowsFilterSignature) return cached.height;
      const count = this.getFilteredRows(day).length;
      return Math.round(count * (this._dayRowsAverageHeight || DAY_ROW_ESTIMATED_HEIGHT));
    },

    // روزی که باید به ردیفش اسکرول کنیم (جست‌وجو، رفتن از تایم‌لاین) حتی اگر
    // دور از صفحه باشد چند ثانیه رندر می‌ماند تا ردیفش در DOM پیدا شود.
    forceDayRowsRendered(day) {
      const key = this.dayRowsKey(day);
      if (!key) return;
      if (!this._dayRowsPins) this._dayRowsPins = new Map();
      this._dayRowsPins.set(key, Date.now() + 4000);
      if (!this.dayRowsRenderedKeys[key]) {
        this.dayRowsRenderedKeys = { ...this.dayRowsRenderedKeys, [key]: true };
      }
    },

    // requestAnimationFrame در تب پس‌زمینه اجرا نمی‌شود؛ تایمر پشتیبان باعث
    // می‌شود ردیف‌ها آنجا هم بعد از لحظه‌ای رندر شوند.
    scheduleDayRowsWindowUpdate() {
      if (this._dayRowsWindowFrame) return;
      const run = () => {
        if (!this._dayRowsWindowFrame) return;
        cancelAnimationFrame(this._dayRowsWindowFrame);
        clearTimeout(this._dayRowsWindowTimer);
        this._dayRowsWindowFrame = null;
        this.updateDayRowsWindow();
      };
      this._dayRowsWindowFrame = requestAnimationFrame(run);
      this._dayRowsWindowTimer = setTimeout(run, 150);
    },

    updateDayRowsWindow() {
      if (!this.dayRowsWindowingActive) {
        if (Object.keys(this.dayRowsRenderedKeys).length) this.dayRowsRenderedKeys = {};
        return;
      }
      const table = this.$el?.querySelector?.('.main-schedule-table');
      if (!table) return;

      const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 800;
      const margin = Math.max(400, Math.round(viewportHeight * 0.75));
      const now = Date.now();
      const activeElement = document.activeElement;
      const busyRowIds = new Set([
        this.activeRowActionMenu,
        this.tablePatientSearchRowId,
        this.tablePhoneSearchRowId,
        this.editingPatientNameRowId,
        this.highlightedRowId
      ].filter(Boolean));
      const daysByKey = new Map((this.days || []).map(day => [this.dayRowsKey(day), day]));
      if (!this._dayRowsHeightCache) this._dayRowsHeightCache = new Map();
      const next = {};
      let measuredHeight = 0;
      let measuredRows = 0;

      table.querySelectorAll(':scope > tbody[data-day-rows-key]').forEach(tbody => {
        const key = tbody.dataset.dayRowsKey;
        const day = daysByKey.get(key);
        if (!day || day.collapsed) return;

        const rect = tbody.getBoundingClientRect();
        const rows = tbody.querySelectorAll(':scope > tr.data-row');
        if (rows.length) {
          const separatorHeight = tbody.querySelector(':scope > tr.day-separator-row')?.getBoundingClientRect().height || 0;
          const height = Math.max(0, Math.round(rect.height - separatorHeight));
          this._dayRowsHeightCache.set(key, { height, rowsLength: day.rows?.length || 0, filters: this.dayRowsFilterSignature });
          measuredHeight += height;
          measuredRows += rows.length;
        }

        const nearViewport = rect.bottom >= -margin && rect.top <= viewportHeight + margin;
        const pinned = (this._dayRowsPins?.get(key) || 0) > now;
        const holdsFocus = activeElement && activeElement !== document.body && tbody.contains(activeElement);
        const busy = busyRowIds.size && (day.rows || []).some(row => busyRowIds.has(row._rowId));
        if (nearViewport || pinned || holdsFocus || busy) next[key] = true;
      });

      if (measuredRows) this._dayRowsAverageHeight = measuredHeight / measuredRows;

      const current = this.dayRowsRenderedKeys;
      const currentKeys = Object.keys(current);
      const nextKeys = Object.keys(next);
      if (currentKeys.length !== nextKeys.length || nextKeys.some(key => !current[key])) {
        this.dayRowsRenderedKeys = next;
      }
    },

    toggleDay(day) {
      this.runWithAutosaveSuspended(() => {
        day.collapsed = !day.collapsed;
      });
      this.syncAllDaysCollapsedState();
    },

    expandMatchingFilteredDays() {
      if (this.appointmentView !== 'table' || !this.hasActiveTableFilters) return;
      const daysToExpand = this.days.filter(day => day.collapsed && this.getFilteredRows(day).length);
      if (!daysToExpand.length) return;
      this.runWithAutosaveSuspended(() => {
        daysToExpand.forEach(day => {
          day.collapsed = false;
        });
      });
      this.syncAllDaysCollapsedState();
    },

    toggleAllDays() {

      this.allCollapsed =
        !this.allCollapsed;

      this.runWithAutosaveSuspended(() => {
        this.days.forEach(d => {
          d.collapsed =
            this.allCollapsed;
        });
      });

    },

    syncAllDaysCollapsedState() {
      this.allCollapsed = this.days.length > 0 && this.days.every(day => day.collapsed);
    },

    closeAllPopupsAndFilters() {
      this.clearServicePathDropdownPin();
      this.activeServicePopup = null;
      this.activeServicePopupAppointmentId = null;
      this.activeServiceTagPicker = null;
      this.activeRowActionMenu = null;
      this.monthlyFinancialSummaryOpen = false;

      this.showStatusFilter = false;
      this.showDoctorFilter = false;
      this.showConsultantFilter = false;
      this.showSourceFilter = false;
      this.showDoneFilter = false;
      this.showGenderFilter = false;
      this.showCustomerLevelFilter = false;
      this.showAppointmentSmsFilter = false;
      this.showInfoSmsFilter = false;
      this.showBeforePhotoFilter = false;
      this.showAfterPhotoFilter = false;
      this.showServiceSectionFilter = false;
      document.querySelectorAll('.service-type-picker[open]').forEach(details => { details.open = false; });
    },

    toggleRowActionMenu(row) {
      const shouldOpen = this.activeRowActionMenu !== row?._rowId;
      this.closeAllPopupsAndFilters();
      this.activeRowActionMenu = shouldOpen ? row._rowId : null;
    },

    openAutomaticSmsModal(row) {
      if (!row || !this.automaticSmsSummary(row).total_count) return;
      this.closeAllPopupsAndFilters();
      this.activeRowActionMenu = null;
      this.automaticSmsModalRow = row;
    },

    closeAutomaticSmsModal() {
      this.automaticSmsModalRow = null;
    },

    automaticSmsSummary(row) {
      return row?.automaticSms || { items: [], total_count: 0, active_count: 0, sent_count: 0, failed_count: 0, has_active: false };
    },

    automaticSmsItems(row) {
      return Array.isArray(this.automaticSmsSummary(row).items) ? this.automaticSmsSummary(row).items : [];
    },

    automaticSmsScenarioTitle(item) {
      const name = String(item?.scenario_name || '').trim();
      return name.startsWith('سناریو') ? name : `سناریوی ${name}`;
    },

    automaticSmsStatusLabel(status) {
      return ({ active: 'فعال', disabled: 'خاموش', completed: 'تمام شد', cancelled: 'لغو' })[status] || status || 'نامشخص';
    },

    automaticSmsItemCaption(item) {
      const progress = `${Number(item.steps_sent || 0).toLocaleString('fa-IR')} از ${Number(item.steps_total || 0).toLocaleString('fa-IR')} پیامک ارسال شده`;
      const next = item.status === 'active' && item.next_at ? `پیامک بعدی ${new Date(item.next_at).toLocaleDateString('fa-IR')}` : '';
      const by = item.status === 'disabled' && item.disabled_by ? `خاموش‌شده توسط ${item.disabled_by}` : '';
      return [item.inventory_tag, progress, next, by].filter(Boolean).join(' · ');
    },

    // خاموش یا روشن کردن یک سناریوی پیگیری برای این مراجع؛ پیامک‌های ارسال‌شده دست نمی‌خورند.
    async toggleAppointmentAutomaticSms(row, item, enabled) {
      const key = item?.enrollment_key;
      if (!key || this.automaticSmsSavingIds.includes(key)) return;
      this.automaticSmsSavingIds.push(key);
      try {
        const { data } = await axios.patch(`/api/followup-automatic-sms/enrollments/${key}`, { enabled });
        Object.assign(item, data?.enrollment || {});
        const items = this.automaticSmsItems(row);
        row.automaticSms = {
          ...this.automaticSmsSummary(row),
          active_count: items.filter(entry => entry.status === 'active').length,
          has_active: items.some(entry => entry.status === 'active'),
        };
      } catch (error) {
        await Swal.fire({ icon: 'error', title: 'تغییر سناریو انجام نشد', text: error?.response?.data?.message || 'دوباره تلاش کنید.', confirmButtonText: 'باشه' });
      } finally {
        this.automaticSmsSavingIds = this.automaticSmsSavingIds.filter(id => id !== key);
      }
    },

    async handleRowAction(action, day, row) {
      this.activeRowActionMenu = null;
      if (action === 'insert') return this.insertRowAfter(day, row);
      if (action === 'tracking') return this.clockAppointmentArrival(day, row);
      if (action === 'history') return this.openAppointmentHistory(row);
      if (action === 'delete') {
        return this.deleteAppointmentRow(day, row, {
          preserveTimeSlot: this.rowHasAppointment(row)
        });
      }
    },

    flashRowHighlight(rowId, duration = 1300) {
      clearTimeout(this.highlightedRowTimer);
      this.highlightedRowId = rowId;
      this.highlightedRowTimer = setTimeout(() => {
        if (this.highlightedRowId === rowId) this.highlightedRowId = null;
      }, duration);
    },

    handleAppointmentOutsideClick(event) {
      const target = event.target;
      if (!(target instanceof Element)) return;

      // کلیک روی سایر کنترل‌های پنجرهٔ خدمات نیز باید فهرست تگ را ببندد.
      if (this.activeServiceTagPicker && !target.closest('.service-tag-picker')) {
        this.activeServiceTagPicker = null;
      }

      // مودال خدمات روی body است؛ کلیک داخل آن یا روی دکمهٔ خدمات نباید ببنددش.
      if (this.activeServicePopup != null && target.closest('.service-popup-overlay, .service-popup, .service-mini-btn')) {
        return;
      }

      const isInsideOpenControl = target.closest([
        '.filter-dropdown',
        '.filter-btn',
        '.service-popup',
        '.service-mini-btn',
        '.row-actions-menu',
        '.row-actions-trigger',
        '.swal2-container',
        '.section-filter-menu',
        '.section-filter-toggle',
        '.service-type-picker'
      ].join(','));

      if (!isInsideOpenControl) {
        this.closeAllPopupsAndFilters();
      }
    },

    onServiceTypePickerToggle(event) {
      const current = event.currentTarget;
      if (!current?.open) return;
      document.querySelectorAll('.service-type-picker[open]').forEach(details => {
        if (details !== current) details.open = false;
      });
    },
    toggleServiceSectionFilter() {
      const shouldOpen = !this.showServiceSectionFilter;
      this.closeAllPopupsAndFilters();
      this.showServiceSectionFilter = shouldOpen;
    },

    normalizeAppointmentSearchText(value) {
      return String(value ?? '')
        .toLowerCase()
        .replace(/[۰-۹]/g, digit => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)))
        .replace(/[٠-٩]/g, digit => String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)))
        .replace(/ي/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/\s+/g, ' ')
        .trim();
    },

    appointmentSearchText(row) {
      const servicesText = (row.services || [])
        .map(service => `${service.name || ''} ${service.doctor || ''} ${service.consultant || ''} ${(service.addons || []).map(addon => addon.name).join(' ')}`)
        .join(' ');

      return this.normalizeAppointmentSearchText([
        row.lastname, row.gender, row.phone, row.fileNumber, row.time,
        row.status, row.source, row.description, row.doctorNote, row.done,
        row.amount, row.debt, row.appointmentSms, row.infoSms, servicesText
      ].filter(Boolean).join(' '));
    },

    isAppointmentSearchResult(row) {
      return Boolean(this.appliedSearchQuery.trim())
        && this.searchResults.some(result => result.row._rowId === row?._rowId);
    },

    appointmentSearchResultCountForDay(day) {
      if (!this.appliedSearchQuery.trim()) return 0;
      const currentMonthKey = this.months[this.currentMonth] || '';
      return this.searchResults.reduce((count, result) => {
        const sameDay = Number(result.day?.dayNum) === Number(day?.dayNum);
        const sameMonth = String(result.monthKey || currentMonthKey) === String(currentMonthKey);
        return count + (sameDay && sameMonth ? 1 : 0);
      }, 0);
    },

    async showSearchResult(index) {
      if (!this.searchResults.length) {
        this.searchResultIndex = -1;
        this.highlightedRowId = null;
        return;
      }

      this.searchResultIndex = (index + this.searchResults.length) % this.searchResults.length;
      const result = this.searchResults[this.searchResultIndex];
      clearTimeout(this.highlightedRowTimer);

      if (result.monthKey) {
        await this.jumpToScheduleMonth(result.monthKey);
        const remapped = this.findSearchResultInCurrentDays(result);
        if (remapped) {
          result.day = remapped.day;
          result.row = remapped.row;
        }
      }

      if (result.day) {
        result.day.collapsed = false;
        this.forceDayRowsRendered(result.day);
      }
      this.syncAllDaysCollapsedState();
      this.highlightedRowId = result.row?._rowId || null;

      this.$nextTick(() => {
        window.requestAnimationFrame(() => {
          const el = document.getElementById(`row-${result.row?._rowId}`);
          if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
        });
      });
    },

    navigateSearch(direction) {
      if (!this.searchResults.length) return;
      this.showSearchResult(this.searchResultIndex + direction);
    },

    clearAppointmentSearch() {
      clearTimeout(this.highlightedRowTimer);
      clearTimeout(this.searchDebounceTimer);
      this.searchQuery = '';
      this.appliedSearchQuery = '';
      this.searchAppointmentId = null;
      this.searchResults = [];
      this.searchResultIndex = -1;
      this.highlightedRowId = null;
      this.yearSearchLoading = false;
      this.yearSearchRequestId += 1;
      this.restoreSearchCollapseSnapshot();
    },

    // روزی که کاربر پیش از جستجو در آن بود: روز بازی که در صفحه دیده می‌شود (یا اولین روز باز).
    visibleOpenScheduleDayNum() {
      const open = (this.days || []).filter(day => !day.collapsed);
      if (!open.length) return null;
      if (open.length === 1) return Number(open[0].dayNum);
      let best = null;
      let bestDistance = Infinity;
      open.forEach(day => {
        const element = this.$el?.querySelector?.(`[data-day-number="${Number(day.dayNum)}"]`);
        if (!element) return;
        const rect = element.getBoundingClientRect();
        // روزی که بالای آن نزدیک‌ترین به بالای صفحه است و هنوز دیده می‌شود.
        const distance = rect.bottom < 0 ? Infinity : Math.abs(rect.top);
        if (distance < bestDistance) { bestDistance = distance; best = Number(day.dayNum); }
      });
      return best ?? Number(open[0].dayNum);
    },

    captureSearchCollapseSnapshot() {
      if (this.searchCollapseSnapshot || this.appointmentView !== 'table') return;
      this.searchCollapseSnapshot = {
        month: this.months[this.currentMonth] || null,
        collapsed: Object.fromEntries((this.days || []).map(day => [Number(day.dayNum), Boolean(day.collapsed)])),
        focusDayNum: this.visibleOpenScheduleDayNum(),
      };
    },

    restoreSearchCollapseSnapshot() {
      const snapshot = this.searchCollapseSnapshot;
      this.searchCollapseSnapshot = null;
      if (!snapshot || this.appointmentView !== 'table') return;
      const sameMonth = snapshot.month === (this.months[this.currentMonth] || null);
      if (sameMonth) {
        this.days.forEach(day => {
          const saved = snapshot.collapsed[Number(day.dayNum)];
          day.collapsed = saved === undefined ? true : saved;
        });
      }
      const focusDay = sameMonth && snapshot.focusDayNum != null
        ? this.days.find(day => Number(day.dayNum) === Number(snapshot.focusDayNum))
        : null;
      if (focusDay) {
        focusDay.collapsed = false;
        this.syncAllDaysCollapsedState();
        this.$nextTick(() => window.requestAnimationFrame(() => {
          this.$el?.querySelector?.(`[data-day-number="${Number(focusDay.dayNum)}"]`)
            ?.scrollIntoView({ behavior: 'auto', block: 'start' });
        }));
        return;
      }
      // جستجوی سالانه ماه را عوض کرده بود: فقط روزی که الان رویش هستیم باز بماند.
      const current = this.days.find(day => Number(day.dayNum) === Number(this.visibleOpenScheduleDayNum()));
      if (current) this.activateScheduleDay(current, false, true);
      else this.syncAllDaysCollapsedState();
    },

    onSearchEntireYearChanged() {
      if (this.searchEntireYear && !this.searchYear) {
        this.searchYear = String(this.selectedScheduleYear || this.getCurrentJalaliMonth().slice(0, 4));
      }
      this.scheduleTableSearch();
    },

    onSearchYearChanged() {
      if (!this.searchEntireYear) return;
      this.scheduleTableSearch();
    },

    scheduleTableSearch() {
      clearTimeout(this.searchDebounceTimer);
      this.searchAppointmentId = null;
      if (!this.searchQuery.trim()) {
        this.searchTable();
        return;
      }
      this.searchDebounceTimer = setTimeout(() => this.searchTable(), 250);
    },

    jalaliYearMonthKeys(year) {
      const y = String(year || '').trim();
      if (!/^1[34]\d{2}$/.test(y)) return [];
      return Array.from({ length: 12 }, (_, index) => `${y}-${String(index + 1).padStart(2, '0')}`);
    },

    async jumpToScheduleMonth(monthKey) {
      if (!monthKey || monthKey === this.months[this.currentMonth]) return;
      await this.flushPendingScheduleSave();
      if (!this.months.includes(monthKey)) {
        this.months = this.fillMissingMonths([...this.months, monthKey]);
      }
      this.selectedScheduleYear = String(monthKey).slice(0, 4);
      const index = this.months.indexOf(monthKey);
      if (index < 0) return;
      if (index === this.currentMonth) return;
      // جلوگیری از fetch دوباره توسط watcherِ currentMonth؛ خودمان ماه را بار می‌کنیم.
      this.generatingNewMonth = true;
      this.currentMonth = index;
      this.generatingNewMonth = false;
      await this.fetchMonthEvents();
      await this.fetchData();
    },

    findSearchResultInCurrentDays(result) {
      const appointmentId = Number(result?.row?.appointmentId || 0);
      const dayNum = Number(result?.day?.dayNum || 0);
      const time = String(result?.row?.time || '').slice(0, 5);
      for (const day of this.days || []) {
        if (dayNum && Number(day.dayNum) !== dayNum) continue;
        for (const row of day.rows || []) {
          if (appointmentId && Number(row.appointmentId) === appointmentId) return { day, row };
          if (!appointmentId && time && String(row.time || '').slice(0, 5) === time
            && this.normalizeAppointmentSearchText(row.lastname) === this.normalizeAppointmentSearchText(result.row?.lastname)
            && this.normalizeAppointmentSearchText(row.phone) === this.normalizeAppointmentSearchText(result.row?.phone)) {
            return { day, row };
          }
        }
      }
      return null;
    },

    async ensureYearMonthsCached(year) {
      const keys = this.jalaliYearMonthKeys(year);
      const currentKey = this.months[this.currentMonth];

      await Promise.all(keys.map(async (monthKey) => {
        if (monthKey === currentKey && this.days?.length) {
          return;
        }
        if (this.isMonthDaysCacheUsable(this.monthDaysCache[monthKey])) return;
        if (Object.prototype.hasOwnProperty.call(this.searchMonthDaysCache, monthKey)) return;

        let data = this.monthAppointmentsCache[monthKey];
        if (!data) {
          try {
            const response = await axios.get('/api/appointments', { params: { month: monthKey } });
            data = Array.isArray(response.data) ? response.data : [];
            this.monthAppointmentsCache[monthKey] = data;
          } catch (error) {
            console.error('سال‌جستجو: دریافت ماه انجام نشد', monthKey, error);
            this.searchMonthDaysCache[monthKey] = [];
            return;
          }
        }
        // Keep lightweight search stubs strictly separated from monthDaysCache
        // so opening that month always hydrates complete editable rows with
        // authoritative lockVersion and _persistedStateFingerprint.
        this.searchMonthDaysCache[monthKey] = this.buildSearchMonthDays(monthKey, data);
      }));
    },

    buildSearchMonthDays(monthKey, appointments) {
      const [year, month] = String(monthKey).split('-').map(Number);
      const daysByNum = new Map();

      (appointments || []).forEach(item => {
        const dayNum = Number(item.day_num);
        if (!dayNum) return;
        let day = daysByNum.get(dayNum);
        if (!day) {
          const date = moment(`${year}/${month}/${dayNum}`, 'jYYYY/jM/jD');
          day = {
            id: `search-${monthKey}-${dayNum}`,
            dayNum,
            dateLabel: date.isValid() ? date.format('dddd jD jMMMM') : `${dayNum}`,
            monthKey,
            rows: [],
            collapsed: true,
          };
          daysByNum.set(dayNum, day);
        }
        day.rows.push(this.mapApiAppointmentToSearchRow(item));
      });

      return [...daysByNum.values()].sort((a, b) => a.dayNum - b.dayNum);
    },

    mapApiAppointmentToSearchRow(item) {
      const services = item.services?.length
        ? item.services.map((s, serviceIndex) => ({
            name: s.name || '',
            inventory_id: this.stableInventoryIdForService(s),
            sectionId: s.sectionId || s.section_id || this.sectionIdForService(s.name),
            rootSectionId: s.rootSectionId || s.root_section_id || this.rootSectionIdFor(s.sectionId || s.section_id || this.sectionIdForService(s.name)),
            tags: Array.isArray(s.tags) ? s.tags : [],
            cc: s.cc || '',
            doctor: s.doctor || '',
            consultant: s.consultant || '',
            discount: (s.discount || this.legacyServiceDiscount(item, serviceIndex)) ? this.formatDisplayMoney(s.discount || this.legacyServiceDiscount(item, serviceIndex)) : '',
            addons: (s.addons || []).map((addon, index) => ({
              name: addon.name || '',
              cc: addon.cc || '',
              _key: `search-addon-${index}`,
            })),
          }))
        : [];

      return {
        _rowId: `search-row-${item.id || `${item.day_num}-${item.time}`}`,
        _isSearchStub: true,
        appointmentId: item.id || null,
        lockVersion: Math.max(1, Number(item.lock_version || 1)),
        lastname: item.lastname || '',
        gender: item.gender || '',
        phone: item.phone || '',
        fileNumber: item.file_number || '',
        time: item.time || '',
        status: this.emptyScheduleCellValue(item.status),
        doctor: item.doctor || '',
        consultant: item.consultant || '',
        source: item.source || '',
        description: item.description || '',
        doctorNote: item.doctor_note || '',
        done: this.emptyScheduleCellValue(item.done),
        amount: item.amount ? this.formatDisplayMoney(item.amount) : '',
        debt: item.debt ? this.formatDisplayMoney(item.debt) : '',
        paymentDetails: this.normalizePaymentDetails(item.payment_details || {}),
        appointmentSms: this.emptyScheduleCellValue(item.appointment_sms),
        infoSms: this.emptyScheduleCellValue(item.info_sms),
        beforePhotoTakenAt: item.before_photo_taken_at || '',
        afterPhotoTakenAt: item.after_photo_taken_at || '',
        hasPatientFile: !!item.has_patient_file,
        patientFileComplete: !!item.patient_file_complete,
        customerLevel: this.normalizeCustomerLevel(item.customer_level),
        serviceTypes: this.normalizeServiceSectionIds(item.service_types),
        services,
      };
    },

    collectSearchResultsFromDays(days, search, monthKey = null) {
      return (days || []).flatMap(day =>
        (day.rows || [])
          .filter(row => !this.isEmptyAppointmentRow(row))
          .filter(row => this.appointmentSearchText(row).includes(search))
          .filter(row => this.rowMatchesActiveTableFilters(day, row, { forSearch: true }))
          .map(row => ({ day, row, monthKey: monthKey || day.monthKey || this.months[this.currentMonth] || null }))
      );
    },

    async searchTable() {
      clearTimeout(this.searchDebounceTimer);
      this.appliedSearchQuery = this.searchQuery;
      const search = this.normalizeAppointmentSearchText(this.appliedSearchQuery);
      clearTimeout(this.highlightedRowTimer);
      this.highlightedRowId = null;
      this.searchResults = [];
      this.searchResultIndex = -1;
      if (!search) {
        this.yearSearchLoading = false;
        // متن جستجو پاک شد (با Backspace): روزها مثل پیش از جستجو.
        this.restoreSearchCollapseSnapshot();
        return;
      }
      this.captureSearchCollapseSnapshot();

      const requestId = ++this.yearSearchRequestId;

      if (this.searchEntireYear) {
        const year = String(this.searchYear || this.selectedScheduleYear || this.getCurrentJalaliMonth().slice(0, 4));
        this.searchYear = year;
        this.yearSearchLoading = true;
        try {
          await this.ensureYearMonthsCached(year);
          if (requestId !== this.yearSearchRequestId) return;
          this.searchResults = this.jalaliYearMonthKeys(year).flatMap(monthKey => {
            const days = monthKey === this.months[this.currentMonth]
              ? this.days
              : (this.isMonthDaysCacheUsable(this.monthDaysCache[monthKey])
                ? this.monthDaysCache[monthKey]
                : (this.searchMonthDaysCache[monthKey] || []));
            return this.collectSearchResultsFromDays(days, search, monthKey);
          });
        } finally {
          if (requestId === this.yearSearchRequestId) this.yearSearchLoading = false;
        }
      } else {
        this.yearSearchLoading = false;
        this.searchResults = this.collectSearchResultsFromDays(this.days, search, this.months[this.currentMonth] || null);
      }

      if (this.searchAppointmentId) {
        const only = this.searchResults.filter(result => Number(result.row?.appointmentId) === Number(this.searchAppointmentId));
        // اگر همان نوبت با این متن پیدا نشد، همهٔ نتایج جستجو نمایش داده می‌شود.
        if (only.length) this.searchResults = only;
        else this.searchAppointmentId = null;
      }
      this.expandMatchingFilteredDays();
      await this.showSearchResult(0);
    },

    openSmsPanel() {
      const pending = this.pendingSmsQueue.filter(item =>
        /^09\d{9}$/.test(this.normalizePhoneDigits(item.row?.phone))
      );
      if (!pending.length) return;

      this.smsQueue = pending.map(item => ({ ...item, status: 'waiting', message: '' }));
      this.smsQueueCompleted = 0;
      this.smsQueueConfirmed = false;
      this.smsQueueModalOpen = true;
    },

    confirmSmsQueue() {
      if (!this.smsQueue.length) return;
      this.smsQueueConfirmed = true;
      this.$nextTick(() => this.sendPendingSmsQueue());
    },

    closeSmsQueueModal() {
      if (this.smsQueueSending) return;
      this.smsQueueModalOpen = false;
      this.smsQueue = [];
      this.smsQueueConfirmed = false;
    },

    async sendPendingSmsQueue() {
      if (this.smsQueueSending) return;
      this.smsQueueSending = true;

      for (const item of this.smsQueue) {
        item.status = 'sending';
        try {
          if (!/^09\d{9}$/.test(this.normalizePhoneDigits(item.row?.phone))) {
            throw new Error('شماره موبایل این ردیف وارد نشده یا معتبر نیست.');
          }
          // اگر پزشک ردیف خالی است، پزشکِ ثبت‌شده روی خدمات همان نوبت فرستاده می‌شود.
          const rowDoctors = String(item.row.doctor || '').split('،').map(value => value.trim()).filter(Boolean);
          const serviceDoctors = (item.row.services || []).map(service => String(service?.doctor || '').trim()).filter(Boolean);
          const doctors = [...new Set(rowDoctors.length ? rowDoctors : serviceDoctors)].slice(0, 2);
          const { data } = await axios.post('/api/sms/appointment', {
            types: [item.type],
            patient_phone: item.row.phone,
            patient_name: item.row.lastname,
            date: item.day.dateLabel || '',
            time: item.row.time || '',
            doctors,
            consultant: item.row.consultant || '',
            appointment_id: item.row.appointmentId || null
          });
          const result = data.results?.[item.type];
          if (!result?.success) throw new Error(result?.message || 'ارسال پیامک ناموفق بود.');

          item.status = 'sent';
          if (item.type === 'appointment') item.row.appointmentSms = 'ارسال شد';
          if (item.type === 'info') item.row.infoSms = 'ارسال شد';
        } catch (error) {
          item.status = 'failed';
          const validationMessage = error.response?.data?.errors?.patient_phone?.[0];
          item.message = validationMessage
            || (error.response?.status === 422 && !error.response?.data?.message ? 'شماره موبایل این ردیف وارد نشده یا معتبر نیست.' : '')
            || error.response?.data?.message
            || error.message
            || 'ارسال پیامک ناموفق بود.';
        } finally {
          this.smsQueueCompleted += 1;
        }
      }

      this.smsQueueSending = false;
      this.saveData(0);
    },

    startResize(event, column) {
      if (event.button !== 0) return;

      event.preventDefault();
      const startX = event.clientX;
      const startWidth = Number(this.columnWidths[column] || 80);
      const minimums = {
        lastname: 110,
        gender: 52,
        phone: 96,
        fileNumber: 70,
        time: 82,
        status: 88,
        serviceType: 95,
        source: 84,
        description: 120,
        done: 90,
        amount: 165,
        paymentMethod: 95,
        paymentAccount: 100,
        paymentLink: 88,
        appointmentSms: 80,
        infoSms: 80,
        service: 100
      };

      const onMove = (moveEvent) => {
        const width = startWidth + (startX - moveEvent.clientX);
        this.columnWidths[column] = Math.min(360, Math.max(minimums[column] || 60, width));
      };
      const onUp = () => {
        document.removeEventListener('mousemove', onMove);
        document.removeEventListener('mouseup', onUp);
        document.body.style.cursor = '';
        document.body.style.userSelect = '';
      };

      document.body.style.cursor = 'col-resize';
      document.body.style.userSelect = 'none';
      document.addEventListener('mousemove', onMove);
      document.addEventListener('mouseup', onUp);
    },

    autoFitColumn(event, column) {
      const header = event.currentTarget.closest('th');
      const table = header?.closest('table');
      if (!header || !table) return;

      const index = header.cellIndex;
      const values = [header.innerText.trim()];
      table.querySelectorAll('tr.data-row').forEach((row) => {
        const cell = row.children[index];
        if (!cell) return;
        const field = cell.querySelector('input, select');
        const summary = cell.querySelector('summary');
        const button = cell.querySelector('button');
        if (field?.tagName === 'SELECT') {
          values.push(field.selectedOptions?.[0]?.text || '');
        } else {
          values.push(field?.value || summary?.innerText || button?.innerText || cell.innerText || '');
        }
      });

      const canvas = document.createElement('canvas');
      const context = canvas.getContext('2d');
      context.font = '12px Vazir, sans-serif';
      const contentWidth = Math.max(...values.map((value) => context.measureText(String(value).trim()).width));
      const minimums = { lastname: 110, gender: 52, fileNumber: 70, time: 82, amount: 155, service: 100, appointmentSms: 80, infoSms: 80 };
      const extras = { lastname: 48, fileNumber: 14, amount: 62, description: 48, serviceType: 30 };
      this.columnWidths[column] = Math.ceil(
        Math.min(column === 'fileNumber' ? 160 : 280, Math.max(minimums[column] || 64, contentWidth + (extras[column] || 24)))
      );
    },

    toggleStatusFilter() {
      const shouldOpen = !this.showStatusFilter;
      this.closeAllPopupsAndFilters();
      this.showStatusFilter = shouldOpen;
    },

    toggleSourceFilter() {
      const shouldOpen = !this.showSourceFilter;
      this.closeAllPopupsAndFilters();
      this.showSourceFilter = shouldOpen;
    },

    toggleDoneFilter() {
      const shouldOpen = !this.showDoneFilter;
      this.closeAllPopupsAndFilters();
      this.showDoneFilter = shouldOpen;
    },

    toggleGenderFilter() {
      const shouldOpen = !this.showGenderFilter;
      this.closeAllPopupsAndFilters();
      this.showGenderFilter = shouldOpen;
    },

    toggleCustomerLevelFilter() {
      const shouldOpen = !this.showCustomerLevelFilter;
      this.closeAllPopupsAndFilters();
      this.showCustomerLevelFilter = shouldOpen;
    },

    toggleAppointmentSmsFilter() {
      const shouldOpen = !this.showAppointmentSmsFilter;
      this.closeAllPopupsAndFilters();
      this.showAppointmentSmsFilter = shouldOpen;
    },

    toggleInfoSmsFilter() {
      const shouldOpen = !this.showInfoSmsFilter;
      this.closeAllPopupsAndFilters();
      this.showInfoSmsFilter = shouldOpen;
    },

    openEmptyTimeFilterModal() {
      this.emptyTimeFilterDraftFrom = this.emptyTimeFilterFrom;
      this.emptyTimeFilterDraftTo = this.emptyTimeFilterTo;
      this.emptyTimeFilterModalOpen = true;
    },

    applyEmptyTimeFilter() {
      this.emptyTimeFilterFrom = this.emptyTimeFilterDraftFrom;
      this.emptyTimeFilterTo = this.emptyTimeFilterDraftTo;
      this.emptyTimeFilterModalOpen = false;
      this.expandMatchingFilteredDays();
    },

    clearEmptyTimeFilter() {
      this.emptyTimeFilterFrom = '';
      this.emptyTimeFilterTo = '';
      this.emptyTimeFilterDraftFrom = '';
      this.emptyTimeFilterDraftTo = '';
      this.emptyTimeFilterModalOpen = false;
    },

    openServiceFilterModal() {
      this.closeAllPopupsAndFilters();
      this.draftServiceSections = this.selectedServiceSections.map(String);
      this.draftServiceDoctors = [...this.selectedServiceDoctors];
      this.draftServiceConsultants = [...this.selectedServiceConsultants];
      this.draftServiceSubsections = [...this.selectedServiceSubsections];
      this.serviceFilterModalOpen = true;
    },

    clearServiceFilters() {
      this.selectedServiceSections = [];
      this.selectedServiceDoctors = [];
      this.selectedServiceConsultants = [];
      this.selectedServiceSubsections = [];
      this.draftServiceSections = [];
      this.draftServiceDoctors = [];
      this.draftServiceConsultants = [];
      this.draftServiceSubsections = [];
      this.serviceFilterModalOpen = false;
    },

    applyServiceFilters() {
      this.selectedServiceSections = [...this.draftServiceSections];
      this.selectedServiceDoctors = [...this.draftServiceDoctors];
      this.selectedServiceConsultants = [...this.draftServiceConsultants];
      this.selectedServiceSubsections = [...this.draftServiceSubsections];
      this.serviceFilterModalOpen = false;
      this.expandMatchingFilteredDays();
    },

    onDraftServiceSectionsChanged() {
      const allowedSubsections = new Set(this.serviceFilterSubsectionOptions.map(section => String(section.id)));
      this.draftServiceSubsections = this.draftServiceSubsections.filter(id => allowedSubsections.has(String(id)));
    },

    clearAmountFilter() {
      this.amountFilterMin = '';
      this.amountFilterMax = '';
      this.amountFilterCardOnly = false;
      this.amountFilterDebtorsOnly = false;
      this.amountFilterDraftMin = '';
      this.amountFilterDraftMax = '';
      this.amountFilterDraftCardOnly = false;
      this.amountFilterDraftDebtorsOnly = false;
      this.amountFilterModalOpen = false;
    },

    openAmountFilterModal() {
      this.amountFilterDraftMin = this.amountFilterMin;
      this.amountFilterDraftMax = this.amountFilterMax;
      this.amountFilterDraftCardOnly = this.amountFilterCardOnly;
      this.amountFilterDraftDebtorsOnly = this.amountFilterDebtorsOnly;
      this.amountFilterModalOpen = true;
    },

    applyAmountFilter() {
      this.amountFilterMin = this.amountFilterDraftMin;
      this.amountFilterMax = this.amountFilterDraftMax;
      this.amountFilterCardOnly = this.amountFilterDraftCardOnly;
      this.amountFilterDebtorsOnly = this.amountFilterDraftDebtorsOnly;
      this.amountFilterModalOpen = false;
      this.expandMatchingFilteredDays();
    },

    formatAmountFilterInput(field, event) {
      const normalized = String(event.target.value || '')
        .replace(/[۰-۹]/g, digit => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)))
        .replace(/[٠-٩]/g, digit => String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)))
        .replace(/\D/g, '');
      const formatted = normalized ? Number(normalized).toLocaleString('en-US') : '';
      this[field] = formatted;
      event.target.value = formatted;
    },

    recordedPaymentAmount(row) {
      const details = this.normalizePaymentDetails(row?.paymentDetails || {});
      const settledDebt = (details.debt_payments || []).reduce(
        (total, payment) => total + Math.max(0, this.moneyToNumber(payment?.amount)),
        0
      );
      if (details.ledger_total != null) return Number(details.ledger_total || 0) + settledDebt;
      const breakdownTotal = Object.values(details.payment_breakdown || {}).reduce((total, amount) => total + Math.max(0, Number(amount || 0)), 0);
      if (breakdownTotal > 0) return breakdownTotal + settledDebt;
      return Number(details.cash || 0) + Number(details.card || 0) + Number(details.check?.amount || 0) + settledDebt;
    },

    rowHasAppointment(row) {
      if (!row) return false;

      const meaningfulTextFields = [
        "lastname",
        "gender",
        "phone",
        "fileNumber",
        "status",
        "arrivedAt",
        "doctor",
        "consultant",
        "source",
        "description",
        "doctorNote",
        "done",
        "completedAt",
        "paymentMethod",
        "paymentAccount",
        "paymentLink",
        "paymentLinkLastSentAt",
        "referrerPhone",
        "referrerType",
        "appointmentSms",
        "infoSms"
      ];

      const meaningfulMoneyFields = [
        "amount",
        "debt",
        "referralScore",
        "discount",
        "originalAmount",
        "paymentLinkSentCount"
      ];

      const hasTextValue = meaningfulTextFields.some(field =>
        String(row[field] ?? "").trim() !== ""
      );

      const hasMoneyValue = meaningfulMoneyFields.some(field =>
        Math.abs(this.moneyToNumber(row[field])) > 0
      );

      const hasServiceValue = (row.services || []).some(service => {
        const hasServiceName = String(service.name ?? "").trim() !== "";
        const hasServiceCc = Number(service.cc || 0) > 0;
        const hasAddon = (service.addons || []).some(addon => String(addon.name || '').trim() || Number(addon.cc || 0) > 0);
        // خدمت ناقص تایم‌لاین (فقط بخش/پزشک/مشاور) هم باید در جدول دیده و تکمیل شود.
        const hasPath = Boolean(service.rootSectionId || service.root_section_id || service.sectionId || service.section_id);
        const hasStaff = String(service.doctor || '').trim() !== '' || String(service.consultant || '').trim() !== '';

        return hasServiceName || hasServiceCc || hasAddon || hasPath || hasStaff;
      });

      // newCustomer دیگر نشانهٔ «ردیف پر» نیست؛ پیش‌فرض جدید است و سرور نهایی می‌کند.
      const hasStructuredValue = (Array.isArray(row.serviceTypes) && row.serviceTypes.length > 0)
        || Object.values(row.paymentDetails || {}).some(value => {
          if (value && typeof value === "object") return Object.values(value).some(Boolean);
          return Boolean(value);
        })
        || Object.values(row.completionSmsStatuses || {}).some(Boolean);

      return hasTextValue || hasMoneyValue || hasServiceValue || hasStructuredValue;
    },

    rowShouldPersist(row) {
      // Time slots are regenerated from clinic settings. Persisting them as
      // empty appointments made every page load and save unnecessarily heavy.
      return this.rowHasAppointment(row);
    },

    rowNeedsServerWrite(row) {
      // A saved appointment whose fields were all cleared (e.g. the patient
      // name was erased) must still reach the server, otherwise the old values
      // come back after a reload. The server keeps the record, so its history
      // and financial links survive, while the empty row no longer loads.
      return this.rowShouldPersist(row) || Boolean(row?.appointmentId);
    },

    toggleServiceAddons(service) {
      if (!service.name) return;
      if (this.expandedAddonServices.has(service)) {
        this.expandedAddonServices.delete(service);
      } else {
        if (!service.addons?.length) this.addServiceAddon(service);
        this.expandedAddonServices.add(service);
      }
    },

    addServiceAddon(service) {
      if (!service.name) return;
      if (!Array.isArray(service.addons)) service.addons = [];
      service.addons.push({
        name: "", cc: "1", discount: "", addon_definition_id: null, discount_source: "shared",
        parent_service: service.name,
        _key: `addon-${Date.now()}-${Math.random()}`
      });
    },

    inventoryForService(service, row = null) {
      if (service?.inventory_id) {
        const byId = this.inventoryItems.find(item => Number(item.id) === Number(service.inventory_id))
        if (byId && service?.name && byId.name === service.name) return byId
      }
      const rootSectionId = service?.rootSectionId || this.rootSectionIdFor(service?.sectionId)
      const allowedSectionIds = new Set(this.serviceSectionScopeIds(rootSectionId ? [rootSectionId] : row?.serviceTypes).map(String))
      const selectedSectionId = String(service?.sectionId || '')
      return this.inventoryItems.find(item =>
        item.name === service?.name &&
        (!selectedSectionId || String(item.section_id) === selectedSectionId) &&
        (!allowedSectionIds.size || allowedSectionIds.has(String(item.section_id)))
      ) || null
    },

    newAddonFromInventory(item, service) {
      return {
        name: item.name || '', cc: '1', discount: '', addon_definition_id: item.id || null,
        parent_service: service.name || '',
        adjustment_mode: 'discount', surcharge_for_doctor_commission: false,
        _key: `addon-default-${item.id || Date.now()}-${Math.random()}`
      }
    },

    applyDefaultAddons(service, row) {
      const inventory = this.inventoryForService(service, row)
      if (!inventory) return
      if (!Array.isArray(service.addons)) service.addons = []
      const selectedIds = new Set(service.addons.map(addon => Number(addon.addon_definition_id)).filter(Boolean))
      ;(inventory.addon_definitions || inventory.addonDefinitions || []).forEach(addon => {
        if (addon?.active === false || !addon?.id || selectedIds.has(Number(addon.id))) return
        service.addons.push(this.newAddonFromInventory(addon, service))
      })
    },

    removeServiceAddon(service, index, row) {
      service.addons.splice(index, 1);
      this.updateRowAmounts(row);
    },

    serviceAddonOptions(service, currentAddon) {
      const selected = new Set((service.addons || []).filter(addon => addon !== currentAddon).map(addon => addon.name));
      return this.addonDefinitions
        .filter(item => item.active !== false)
        .map(item => item.name)
        .filter(name => name && !selected.has(name));
    },

    onAddonChanged(service, addon, row) {
      const definition = this.addonDefinitions.find(item => item.name === addon.name);
      addon.addon_definition_id = definition?.id || null;
      addon.parent_service = service.name || '';
      if (!addon.name) addon.cc = '';
      this.calculateRowAmount(row);
    },

    sectionIdForService(serviceName, row = null) {
      if (!serviceName) return "";
      const allowedSectionIds = new Set(this.serviceSectionScopeIds(row?.serviceTypes));
      return this.inventoryItems.find(item =>
        item.name === serviceName &&
        (!allowedSectionIds.size || allowedSectionIds.has(String(item.section_id)))
      )?.section_id || "";
    },

    serviceSectionTimeColor(sectionId) {
      const defaultColor = '#417df4';
      if (!sectionId) return defaultColor;
      sectionId = String(sectionId);
      const visited = new Set();

      while (sectionId && !visited.has(sectionId)) {
        visited.add(sectionId);
        const section = this.serviceSections.find(item => String(item.id) === sectionId);
        if (!section) break;
        const color = String(section.color || '').trim();
        if (/^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test(color)) return color;
        sectionId = String(section.parent_id || section.parentId || '');
      }

      return defaultColor;
    },

    rowServiceTimeColors(row) {
      let sectionIds = this.normalizeServiceSectionIds(row?.serviceTypes);

      // داده‌های قدیمی ممکن است بخش اصلی را نداشته باشند اما بخش خدمت
      // داخل خود ردیف خدمت ذخیره شده باشد.
      if (!sectionIds.length) {
        sectionIds = (row?.services || [])
          .filter(service => String(service?.name || '').trim())
          .map(service => service.sectionId || service.section_id || this.sectionIdForService(service.name, row))
          .filter(Boolean);
      }

      return sectionIds.length
        ? sectionIds.map(sectionId => this.serviceSectionTimeColor(sectionId))
        : ['#417df4'];
    },

    rowServiceTimeGradient(row) {
      const colors = this.rowServiceTimeColors(row);
      if (colors.length === 1) return `linear-gradient(to left, ${colors[0]}, ${colors[0]})`;

      const stops = colors.flatMap((color, index) => {
        const start = (index * 100) / colors.length;
        const end = ((index + 1) * 100) / colors.length;
        return [`${color} ${start}%`, `${color} ${end}%`];
      });
      return `linear-gradient(to left, ${stops.join(', ')})`;
    },

    serviceSectionLabel(sectionId) {
      return this.serviceSections.find(section => String(section.id) === String(sectionId))?.name || "";
    },

    rootSectionIdFor(sectionId) {
      let section = this.serviceSections.find(item => String(item.id) === String(sectionId));
      const visited = new Set();
      while (section && (section.parent_id || section.parentId) && !visited.has(String(section.id))) {
        visited.add(String(section.id));
        section = this.serviceSections.find(item => String(item.id) === String(section.parent_id || section.parentId));
      }
      return section?.id || '';
    },

    serviceSectionPathLabel(sectionId) {
      const names = [];
      let section = this.serviceSections.find(item => String(item.id) === String(sectionId));
      const visited = new Set();
      while (section && !visited.has(String(section.id))) {
        names.unshift(section.name);
        visited.add(String(section.id));
        section = this.serviceSections.find(item => String(item.id) === String(section.parent_id || section.parentId || ''));
      }
      return names.join(' / ');
    },

    bookingSectionPathLabel(sectionId) {
      const names = [];
      let section = this.serviceSections.find(item => String(item.id) === String(sectionId));
      const visited = new Set();
      while (section && !visited.has(String(section.id))) {
        names.unshift(String(section.name || '').trim());
        visited.add(String(section.id));
        section = this.serviceSections.find(item => String(item.id) === String(section.parent_id || section.parentId || ''));
      }
      const subsectionNames = names.length > 1 ? names.slice(1) : names;
      return subsectionNames.filter(Boolean).join(' - ') || 'زیر‌بخش بدون نام';
    },

    serviceRootSectionOptions() {
      return this.sortedServiceSections.map(section => section.id);
    },

    directServiceChildSectionIds(parentId) {
      const parentKey = String(parentId || '');
      if (!parentKey) return [];
      return (this.serviceSections || [])
        .filter(section => String(section.parent_id || section.parentId || '') === parentKey)
        .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || String(a.name || '').localeCompare(String(b.name || ''), 'fa'))
        .map(section => section.id);
    },

    serviceSelectedSectionPath(service) {
      const rootId = String(service?.rootSectionId || this.rootSectionIdFor(service?.sectionId) || '');
      if (!rootId || !service?.sectionId) return [];

      const path = [];
      let current = this.serviceSections.find(section => String(section.id) === String(service.sectionId));
      const visited = new Set();
      while (current && String(current.id) !== rootId && !visited.has(String(current.id))) {
        visited.add(String(current.id));
        path.unshift(current.id);
        current = this.serviceSections.find(section => String(section.id) === String(current.parent_id || current.parentId || ''));
      }
      return current && String(current.id) === rootId ? path : [];
    },

    serviceSectionLevels(service) {
      const rootId = service?.rootSectionId || this.rootSectionIdFor(service?.sectionId);
      if (!rootId) return [];

      const selectedPath = this.serviceSelectedSectionPath(service);
      const levels = [];
      let parentId = rootId;
      for (let depth = 0; depth < 12; depth += 1) {
        const options = this.directServiceChildSectionIds(parentId);
        if (!options.length) break;
        const selectedId = selectedPath[depth];
        const value = options.find(id => String(id) === String(selectedId || '')) || '';
        levels.push({ parentId, depth, options, value });
        if (!value) break;
        parentId = value;
      }
      return levels;
    },

    serviceSectionLevelPlaceholder(level) {
      if (Number(level?.depth || 0) === 0) return 'زیربخش';
      return `زیربخش سطح ${(Number(level.depth) + 2).toLocaleString('fa-IR')}`;
    },

    serviceCanChooseItem(service) {
      const selectedSectionId = service?.sectionId || service?.rootSectionId;
      if (!selectedSectionId) return false;
      return !this.directServiceChildSectionIds(selectedSectionId).length;
    },

    // در تایم‌لاین زیربخش اجباری نیست؛ با انتخاب بخش می‌توان خدمت را هم انتخاب کرد.
    timelineServiceCanChooseItem(service) {
      return Boolean(service?.rootSectionId || service?.sectionId);
    },

    // وقتی مسیر زیربخش ناقص است، همهٔ خدمات زیر همان بخش/زیربخش فعلی را نشان بده.
    timelineServiceOptionsFor(service, row = null) {
      if (this.serviceCanChooseItem(service)) {
        return this.serviceOptionsFor(service, row);
      }
      const scopeId = service?.sectionId || service?.rootSectionId;
      const allowedSections = new Set(this.serviceSectionScopeIds(scopeId ? [scopeId] : row?.serviceTypes));
      return this.inventoryItems
        .filter(item => item.active !== false)
        .filter(item => allowedSections.size > 0 && allowedSections.has(String(item.section_id)))
        .map(item => item.name)
        .filter(Boolean);
    },

    serviceSubsectionOptions(service, row) {
      const rootSectionId = String(service?.rootSectionId || this.rootSectionIdFor(service?.sectionId) || '');
      if (!rootSectionId) {
        const legacyRoots = new Set(this.normalizeServiceSectionIds(row?.serviceTypes));
        return this.serviceSectionScopeIds(row?.serviceTypes)
          .filter(id => !legacyRoots.has(String(id)));
      }
      return this.serviceSectionScopeIds([rootSectionId])
        .filter(id => String(id) !== rootSectionId);
    },

    serviceBranchIds(sectionId) {
      const ids = new Set();
      const visit = id => {
        const key = String(id);
        if (!key || ids.has(key)) return;
        ids.add(key);
        this.serviceSections
          .filter(section => String(section.parent_id || section.parentId || '') === key)
          .forEach(section => visit(section.id));
      };
      if (sectionId) visit(sectionId);
      return [...ids];
    },

    normalizeServiceSectionIds(values) {
      return [...new Set((Array.isArray(values) ? values : []).map(value => {
        const direct = this.serviceSections.find(section => String(section.id) === String(value));
        const candidate = direct || this.serviceSections.find(section => String(section.name).trim() === String(value).trim());
        if (!candidate) return null;

        // نوبت های قدیمی ممکن است شناسهٔ زیرشاخه را ذخیره کرده باشند.
        // آن را به ریشهٔ خودش تبدیل می کنیم تا انتخاب بخش و خدمات همیشه
        // با ساختار جدید یکسان باشد.
        let root = candidate;
        const visited = new Set();
        while ((root?.parent_id || root?.parentId) && !visited.has(String(root.id))) {
          visited.add(String(root.id));
          root = this.serviceSections.find(section => String(section.id) === String(root.parent_id || root.parentId));
        }
        if (root) return String(root.id);
      }).filter(Boolean))];
    },

    serviceSectionScopeIds(values) {
      const selectedIds = this.normalizeServiceSectionIds(values).map(String);
      const childrenByParent = new Map();
      (this.serviceSections || []).forEach(section => {
        const parentId = String(section?.parent_id || section?.parentId || '');
        if (!parentId) return;
        if (!childrenByParent.has(parentId)) childrenByParent.set(parentId, []);
        childrenByParent.get(parentId).push(String(section.id));
      });

      const scopedIds = new Set();
      const addChildren = sectionId => {
        (childrenByParent.get(sectionId) || []).forEach(childId => {
          if (scopedIds.has(childId)) return;
          scopedIds.add(childId);
          addChildren(childId);
        });
      };
      selectedIds.forEach(sectionId => {
        // برای سازگاری با انبارهای قدیمی که خدمت را مستقیماً روی بخش
        // اصلی ثبت کرده اند، همان بخش فقط در صورت نداشتن زیرشاخه مجاز است.
        if (!(childrenByParent.get(sectionId) || []).length) scopedIds.add(sectionId);
        addChildren(sectionId);
      });
      return [...scopedIds];
    },

    defaultServiceSectionId(row) {
      const selectedIds = this.normalizeServiceSectionIds(row?.serviceTypes);
      if (selectedIds.length !== 1) return '';
      const selectedId = String(selectedIds[0]);
      return this.inventoryItems.some(item => String(item.section_id) === selectedId) ? selectedId : '';
    },

    serviceTypeSummary(row) {
      const names = this.normalizeServiceSectionIds(row?.serviceTypes)
        .map(id => this.serviceSectionLabel(id)).filter(Boolean);
      if (!names.length) return '';
      // نام دو بخش می‌توانست از عرض ستون بیشتر شود و کل ردیف را جابه‌جا کند.
      // نامِ یک بخش خواناست؛ از دو بخش به بعد خلاصهٔ ثابت نمایش می‌دهیم.
      return names.length === 1 ? names[0] : `${names.length} بخش انتخاب شده`;
    },

    emptyScheduleCellValue(value) {
      const normalized = String(value ?? '').trim();
      return ['-', '–', '—'].includes(normalized) ? '' : normalized;
    },

    serviceSectionOptionsForRow(row) {
      return this.normalizeServiceSectionIds(row?.serviceTypes).map(id => {
        const section = this.serviceSections.find(item => String(item.id) === String(id));
        return section?.id;
      }).filter(value => value !== undefined);
    },

    onRowServiceTypesChanged(row) {
      row.serviceTypes = this.normalizeServiceSectionIds(row.serviceTypes);
      const selectedRoots = new Set(row.serviceTypes.map(String));
      const allowed = new Set(this.serviceSectionScopeIds(row.serviceTypes));
      (row.services || []).forEach(service => {
        const serviceRootId = String(service.rootSectionId || this.rootSectionIdFor(service.sectionId) || '');
        if (serviceRootId && !selectedRoots.has(serviceRootId)) {
          service.sectionId = '';
          service.rootSectionId = '';
          service.name = '';
          service.tags = [];
          service.doctor = '';
          service.cc = '';
          service.addons = [];
          service.inventory_id = null;
        }
        if (row.serviceTypes.length === 1 && !service.rootSectionId) {
          service.rootSectionId = row.serviceTypes[0];
        }
        if (!service.sectionId) service.sectionId = this.defaultServiceSectionId(row);
        if (!service.rootSectionId) service.rootSectionId = this.rootSectionIdFor(service.sectionId);
        if (service.sectionId && !allowed.has(String(service.sectionId))) {
          service.sectionId = '';
          service.rootSectionId = '';
          service.name = '';
          service.tags = [];
          service.doctor = '';
          service.cc = '';
          service.addons = [];
        }
        if (service.doctor && !this.doctorsForService(row, service).some(doctor => doctor.name === service.doctor)) {
          service.doctor = '';
        }
      });
      this.calculateRowAmount(row);
    },

    syncRowServiceTypesFromServices(row, preserveWhenEmpty = true) {
      const roots = [...new Set((row?.services || []).map(service =>
        String(service?.rootSectionId || this.rootSectionIdFor(service?.sectionId) || '')
      ).filter(Boolean))];
      if (roots.length || !preserveWhenEmpty) row.serviceTypes = roots;
      return roots;
    },

    serviceRootSectionIdsForRow(row) {
      const serviceRoots = [...new Set((row?.services || []).map(service =>
        String(service?.rootSectionId || this.rootSectionIdFor(service?.sectionId) || '')
      ).filter(Boolean))];
      if (serviceRoots.length) return serviceRoots;
      return this.normalizeServiceSectionIds(row?.serviceTypes);
    },

    timelineServiceRootSectionIds(row) {
      return this.normalizeServiceSectionIds(row?.serviceTypes);
    },

    serviceOptionsFor(service, row = null) {
      const rootSectionId = service?.rootSectionId || this.rootSectionIdFor(service?.sectionId);
      const allowedSections = new Set(this.serviceSectionScopeIds(rootSectionId ? [rootSectionId] : row?.serviceTypes));
      const serviceSections = service?.sectionId
        ? new Set([String(service.sectionId)])
        : null;
      return this.inventoryItems
        .filter(item => item.active !== false)
        .filter(item => allowedSections.size > 0 && allowedSections.has(String(item.section_id)))
        .filter(item => !serviceSections || serviceSections.has(String(item.section_id)))
        .map(item => item.name)
        .filter(Boolean);
    },

    serviceTagsForSelection(service, row = null) {
      const inventory = this.inventoryForService(service, row);
      if (!inventory || inventory.active === false) return [];

      return [...new Set((inventory.service_tags || inventory.serviceTags || [])
        .map(tag => String(tag).trim())
        .filter(Boolean))].sort((a, b) => a.localeCompare(b, 'fa'));
    },

    toggleServiceTag(service, tag, row) {
      const selected = Array.isArray(service.tags) ? [...service.tags] : [];
      const index = selected.indexOf(tag);
      if (index === -1) selected.push(tag);
      else selected.splice(index, 1);
      service.tags = selected;
      this.calculateRowAmount(row);
    },

    removeServiceTag(service, tag, row) {
      service.tags = (service.tags || []).filter(item => item !== tag);
      this.calculateRowAmount(row);
    },

    onServiceSectionChanged(service, row, selectedSectionId = service.sectionId) {
      const matchingSection = this.serviceSections.find(section => String(section.id) === String(selectedSectionId || ''));
      const nextSectionId = matchingSection?.id || '';
      const previousSectionId = String(service.sectionId || '');
      const subsectionChanged = previousSectionId !== String(nextSectionId);

      service.sectionId = nextSectionId;
      // پاک‌کردن زیربخش نباید بخش والد را هم پاک کند. در انتخاب یک
      // زیربخش معتبر، والد را از خود ساختار درخت دوباره قطعی می‌کنیم.
      if (nextSectionId) service.rootSectionId = this.rootSectionIdFor(nextSectionId);

      if (subsectionChanged) {
        service.name = '';
        service.tags = [];
        service.doctor = '';
        service.cc = '';
        service.addons = [];
        service.inventory_id = null;
      }

      this.syncRowServiceTypesFromServices(row);
      this.calculateRowAmount(row);
    },

    setServiceSectionLevel(service, row, level, selectedSectionId) {
      const fallbackSectionId = Number(level?.depth || 0) > 0 ? level.parentId : '';
      this.onServiceSectionChanged(service, row, selectedSectionId || fallbackSectionId);
    },

    setTimelineServiceRootSection(service, sectionId) {
      if (!this.activeTimelineDraft) return;
      const selectedRoots = [...this.activeTimelineDraft.serviceTypes];
      this.setServiceRootSection(service, this.activeTimelineDraft, sectionId);
      this.activeTimelineDraft.serviceTypes = selectedRoots;
    },

    setTimelineServiceSectionLevel(service, level, sectionId) {
      if (!this.activeTimelineDraft) return;
      const selectedRoots = [...this.activeTimelineDraft.serviceTypes];
      this.setServiceSectionLevel(service, this.activeTimelineDraft, level, sectionId);
      this.activeTimelineDraft.serviceTypes = selectedRoots;
    },

    setServiceRootSection(service, row, sectionId) {
      const matchingSection = this.sortedServiceSections.find(section => String(section.id) === String(sectionId));
      const nextRootId = matchingSection?.id || '';
      const previousRootId = String(service.rootSectionId || this.rootSectionIdFor(service.sectionId) || '');
      const currentSubsectionRoot = String(this.rootSectionIdFor(service.sectionId) || '');
      service.rootSectionId = nextRootId;
      if (!nextRootId || previousRootId !== String(nextRootId) || (currentSubsectionRoot && currentSubsectionRoot !== String(nextRootId))) {
        service.sectionId = '';
        service.name = '';
        service.tags = [];
        service.doctor = '';
        service.cc = '';
        service.addons = [];
        service.inventory_id = null;
      }
      this.syncRowServiceTypesFromServices(row, false);
      this.calculateRowAmount(row);
    },

    onServiceNameChanged(service, row) {
      this.$nextTick(() => {
        const inventory = this.inventoryForService(service, row)
        const sectionId = inventory?.section_id || this.sectionIdForService(service.name, row);
        const serviceChanged = Number(service.inventory_id || 0) !== Number(inventory?.id || 0)
        if (sectionId && String(service.sectionId || "") !== String(sectionId)) {
          service.sectionId = sectionId;
          service.rootSectionId = this.rootSectionIdFor(sectionId);
          service.addons = [];
        }
        this.syncRowServiceTypesFromServices(row);
        if (serviceChanged) service.addons = []
        service.inventory_id = inventory?.id || null
        const allowedTags = new Set(this.serviceTagsForSelection(service, row))
        service.tags = (service.tags || []).filter(tag => allowedTags.has(tag))
        if (!service.name) {
          service.cc = "";
          service.addons = [];
          service.inventory_id = null
        } else {
          this.ensureServiceQuantityDefault(service, row)
          this.applyDefaultAddons(service, row)
        }
        this.calculateRowAmount(row);
        // اگر خدمتِ دارای دورهٔ پیگیری بعد از «انجام شد» به نوبت اضافه شود، همان پرسش پیگیری
        // دوره‌ای که هنگام «انجام شد» پرسیده می‌شود این‌جا هم پرسیده می‌شود.
        if (service.name && Number(inventory?.followup_days) > 0 && this.isCompletedAppointmentDone(row.done)) {
          this.confirmFollowupForCompletedRow(row);
        }
      });
    },

    async confirmFollowupForCompletedRow(row) {
      // اگر پیگیری این نوبت قبلاً تأیید شده، ذخیرهٔ بعدی پیگیری خدمت تازه را هم ثبت می‌کند.
      if (!row.followupConfirmed) await this.confirmServiceFollowup(row);
      if (row.followupConfirmed) await this.persistDirectAppointment(row);
    },

    applyServiceSectionFilter() {
      this.categoryFilterLoading = true;
      clearTimeout(this.categoryFilterTimeout);
      this.categoryFilterTimeout = setTimeout(() => { this.categoryFilterLoading = false; }, 250);
    },

    clearServiceSectionFilter() {
      this.selectedServiceSections = [];
      this.applyServiceSectionFilter();
    },

    async confirmDeleteFilledRows(count = 1, deleteWholeDay = false) {
      const result = await Swal.fire({
        icon: "warning",
        title: deleteWholeDay
          ? "حذف موقت روز"
          : count > 1 ? "حذف کلی نوبت‌ها" : "حذف ردیف نوبت",
        text: deleteWholeDay
          ? `روز از برنامه پنهان می‌شود؛ ${count} نوبت یا ردیف آن حفظ شده و با افزودن دوباره همان روز برمی‌گردد. مطمئنید؟`
          : count > 1
          ? `در این بخش ${count} ردیف دارای نوبت یا اطلاعات است. مطمئنید حذف شود؟`
          : "این ردیف دارای نوبت یا اطلاعات است. مطمئنید حذف شود؟",
        showCancelButton: true,
        confirmButtonText: "بله، حذف شود",
        cancelButtonText: "انصراف",
        confirmButtonColor: "#dc2626",
        reverseButtons: true
      });

      return result.isConfirmed;
    },

    async deleteAppointmentRow(day, row, { preserveTimeSlot = false } = {}) {
      const index = day.rows.findIndex(item => item._rowId === row._rowId);
      if (index === -1) return;

      // نوبتی که پرداخت دارد: کاربر صریحاً انتخاب می‌کند مبلغ به کیف پول بیمار برگردد یا نه.
      let refundToWallet = false;
      let refundChoiceAsked = false;
      if (row.appointmentId) {
        const choice = await this.askAppointmentDeleteRefund(row);
        if (choice === 'cancel') return;
        if (choice !== 'none') {
          refundChoiceAsked = true;
          refundToWallet = choice === 'refund';
        }
      }

      if (this.rowHasAppointment(row) && !refundChoiceAsked) {
        const confirmed = preserveTimeSlot
          ? (await Swal.fire({
              icon: 'warning',
              title: 'حذف نوبت این ساعت',
              text: `نوبت ساعت ${row.time || 'انتخاب‌شده'} پاک می‌شود و این ساعت خالی می‌ماند. مطمئنید؟`,
              showCancelButton: true,
              confirmButtonText: 'بله، نوبت پاک شود',
              cancelButtonText: 'انصراف',
              confirmButtonColor: '#dc2626',
              reverseButtons: true
            })).isConfirmed
          : await this.confirmDeleteFilledRows(1);
        if (!confirmed) return;
      }

      // The avatar preview is rendered outside the row (fixed positioning),
      // so removing a hovered row does not necessarily fire mouseleave.
      // Clear it explicitly or the deleted patient's photo can remain visible.
      this.hideAvatarPreview();
      if (this.patientProfileModalOpen && (
        (row.patientId && this.activePatientProfile?.id === row.patientId) ||
        (row.fileNumber && this.activePatientProfile?.file_number === row.fileNumber)
      )) {
        this.closePatientProfileModal();
      }

      const deletedAppointmentId = Number(row.appointmentId || 0);
      if (deletedAppointmentId) {
        try {
          await axios.delete(`/api/appointments/${deletedAppointmentId}`, {
            data: { lock_version: Math.max(1, Number(row.lockVersion) || 1), refund_to_wallet: refundToWallet }
          });
          this.rememberDeletedAppointment(deletedAppointmentId);
          const deletedMonth = this.months[this.currentMonth];
          if (deletedMonth) {
            delete this.monthAppointmentsCache[deletedMonth];
            delete this.searchMonthDaysCache[deletedMonth];
          }
        } catch (error) {
          if (error.response?.status === 409) {
            await this.fetchData(true);
          }
          Swal.fire({ icon: 'error', title: 'حذف نوبت انجام نشد', text: error.response?.data?.message || 'لطفاً دوباره تلاش کنید.' });
          return;
        }
      }
      this.clearRowSaveFailed(row);
      this.unpinTableRowFromFilters(row);
      this.clearTableRowAutoDefaults(row);
      if (preserveTimeSlot && row.time) {
        const otherEmptySlot = day.rows.some((item, itemIndex) =>
          itemIndex !== index && item.time === row.time && this.isEmptyAppointmentRow(item)
        );
        if (otherEmptySlot) {
          day.rows.splice(index, 1);
        } else {
          const emptyRow = { ...this.createEmptyAppointmentRow(), time: row.time };
          emptyRow._persistedStateFingerprint = this.appointmentRowStateFingerprint(day, emptyRow, index);
          day.rows.splice(index, 1, emptyRow);
        }
      } else {
        day.rows.splice(index, 1);
      }
      if (this.activeServicePopup === row._rowId) {
        this.activeServicePopup = null;
        this.activeServicePopupAppointmentId = null;
      }
      // Local delete already hit the DELETE endpoint. Mark the schedule clean so
      // autosave does not POST the removed id and toast «ذخیره نوبت‌ها انجام نشد».
      this.lastPersistedScheduleFingerprint = this.scheduleFingerprint();
      this.clearPendingDraft(this.months[this.currentMonth]);
      if (this.hasDirtyRowsInDays(this.days)) {
        this.saveData();
      }
    },

    /**
     * اگر نوبت پرداخت دارد می‌پرسد مبلغ به کیف پول بیمار برگردد یا نه.
     * خروجی: 'none' (پرداختی ندارد)، 'refund'، 'keep' یا 'cancel'.
     */
    async askAppointmentDeleteRefund(row) {
      let preview;
      try {
        ({ data: preview } = await axios.get(`/api/appointments/${row.appointmentId}/delete-preview`));
      } catch (error) {
        await Swal.fire({ icon: 'error', title: 'بررسی پرداخت‌های نوبت انجام نشد', text: error.response?.data?.message || 'لطفاً دوباره تلاش کنید.' });
        return 'cancel';
      }
      const total = Number(preview?.total || 0);
      if (total <= 0) return 'none';

      const money = value => `${Number(value || 0).toLocaleString('fa-IR')} تومان`;
      const escape = value => String(value || '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
      const lines = [
        Number(preview.paid_amount) > 0 ? `<li><span>نقد، کارت، چک و تسویه بدهی</span><b>${money(preview.paid_amount)}</b></li>` : '',
        Number(preview.wallet_amount) > 0 ? `<li><span>پرداخت‌شده از کیف پول</span><b>${money(preview.wallet_amount)}</b></li>` : '',
      ].join('');
      const patientName = escape(preview.patient_name || row.lastname || 'بیمار');
      const html = `
        <div class="delete-refund-dialog">
          <p>برای نوبت <b>${escape(row.lastname || 'این بیمار')}</b>${row.time ? ` (ساعت ${escape(row.time)})` : ''} این مبالغ ثبت شده است:</p>
          <ul>${lines}<li class="total"><span>جمع</span><b>${money(total)}</b></li></ul>
          ${preview.has_patient
            ? `<p>آیا می‌خواهید این مبلغ به کیف پول <b>${patientName}</b> بازگشت داده شود؟</p>`
            : '<p class="warn">پروندهٔ بیمار مشخص نیست؛ مبلغ فقط می‌تواند بدون بازگشت به کیف پول حذف شود.</p>'}
        </div>`;

      const result = await Swal.fire({
        icon: 'warning',
        title: 'حذف نوبت دارای پرداخت',
        html,
        showCancelButton: true,
        showConfirmButton: Boolean(preview.has_patient),
        showDenyButton: true,
        confirmButtonText: 'حذف و بازگشت به کیف پول',
        denyButtonText: 'حذف بدون بازگشت مبلغ',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#2563eb',
        denyButtonColor: '#dc2626',
        reverseButtons: true,
        focusCancel: true,
      });
      if (result.isConfirmed) return 'refund';
      if (result.isDenied) return 'keep';
      return 'cancel';
    },

    async removeRow(day) {
      if (!day.rows.length) return;
      await this.deleteAppointmentRow(day, day.rows[day.rows.length - 1]);
    },

    // هم‌تراز با «درآمد کل» گزارش: فقط پولِ دریافت‌شده برای نوبت‌های «انجام شد» (حداکثر تا مبلغ نوبت).
    // نوبت انجام‌شدهٔ پرداخت‌نشده درآمد ندارد و به‌صورت بدهی (قرمز) در ستون مبلغ دیده می‌شود.
    getDayTotalAmount(day) {
      return day.rows.reduce((sum, row) => sum + this.appointmentIncomeAmount(row), 0);
    },

    appointmentIncomeAmount(row) {
      return appointmentIncome({
        done: this.isCompletedAppointmentDone(row?.done),
        value: this.moneyToNumber(row?.amount) + this.moneyToNumber(row?.walletApplied),
        paid: this.appointmentPaidAmount(row),
      });
    },

    // سهم دریافت‌شده از مبلغ نوبت؛ برای تقسیم درآمد بین بخش‌ها و پزشکان در گزارش روزانه.
    appointmentIncomeRatio(row) {
      const value = this.moneyToNumber(row?.amount) + this.moneyToNumber(row?.walletApplied);
      return value > 0 ? this.appointmentIncomeAmount(row) / value : 0;
    },

    getDayClinicProfit(day) {
      return day.rows.reduce((sum, row) => {
        if (!this.isCompletedAppointmentDone(row?.done)) return sum;
        return sum + this.calculateClinicProfitRow(row);
      }, 0);
    },

    bookingScheduleAllowsRow(day, row) {
      if (!this.bookingTimelineFilterActive) return true;
      const sections = this.bookingSectionsForFilters(this.bookingRootSectionFilter, this.bookingServiceFilter);
      if (!sections.length && !this.bookingResourceFilter) return true;

      // Never make an already registered appointment disappear merely because
      // its time is not aligned with the newly selected booking interval.
      if (!this.isEmptyAppointmentRow(row)) return true;

      let resources = sections.flatMap(section => section.services)
        .flatMap(service => service.booking_resources || service.bookingResources || []);
      if (this.bookingResourceFilter) {
        const [type, id] = String(this.bookingResourceFilter).split(':');
        resources = resources.filter(resource => type === 'doctor'
          ? resource.role === 'doctor' && Number(resource.doctor_id) === Number(id)
          : resource.role !== 'doctor' && Number(resource.staff_id) === Number(id));
      }
      const availabilities = resources.flatMap(resource => resource.availabilities || []).filter(item => item.active !== false);
      const month = this.months[this.currentMonth];
      const date = moment(`${month}-${String(day.dayNum).padStart(2, '0')}`, 'jYYYY-jMM-jDD');
      const weekday = (date.day() + 1) % 7;
      const time = String(row.time || '').slice(0, 5);
      if (!time) return false;

      // Service duration controls how long a registered appointment occupies;
      // it must not change the clinic's base 15-minute grid.
      if (!availabilities.length) {
        const dayKey = this.clinicDayKey(date);
        const dayTimes = this.clinicSchedule.day_times?.[dayKey] || {};
        const start = this.normalizeTimeValue(dayTimes.start, '09:00');
        const end = this.normalizeTimeValue(dayTimes.end, '17:00');
        return time >= start && time < end;
      }

      return availabilities.some(availability => {
        if (Number(availability.weekday) !== weekday) return false;
        const start = String(availability.start_time || '').slice(0, 5);
        const end = String(availability.end_time || '').slice(0, 5);
        if (!start || !end || time < start || time >= end) return false;
        return !(availability.breaks || []).some(item => item.active !== false && time >= String(item.start_time || '').slice(0, 5) && time < String(item.end_time || '').slice(0, 5));
      });
    },

    activeBookingServicesForDuration() {
      if (!this.bookingServiceFilter) return [];
      const services = this.bookingSectionsForFilters(this.bookingRootSectionFilter, this.bookingServiceFilter)
        .flatMap(section => section.services);
      if (!services.length) return [];
      if (!this.bookingResourceFilter) return services;

      const [type, id] = String(this.bookingResourceFilter).split(':');
      const assigned = services.filter(service =>
        (service.booking_resources || service.bookingResources || []).some(resource =>
          type === 'doctor'
            ? resource.role === 'doctor' && Number(resource.doctor_id) === Number(id)
            : resource.role !== 'doctor' && Number(resource.staff_id) === Number(id)
        )
      );
      return assigned.length ? assigned : services;
    },

    bookingDurationMinutesForRow(row) {
      const configuredServices = this.activeBookingServicesForDuration();
      if (!configuredServices.length) return Number(this.clinicSchedule.interval_minutes || 15);

      const selectedSectionId = String(this.bookingServiceFilter || '');
      const selectedBranchIds = new Set(this.serviceBranchIds(selectedSectionId).map(String));
      const explicitNames = new Set((row.services || [])
        .filter(service => selectedBranchIds.has(String(service.sectionId || service.section_id || this.sectionIdForService(service.name, row) || '')))
        .map(service => String(service.name || '').trim())
        .filter(Boolean));
      const durationServices = explicitNames.size
        ? configuredServices.filter(service => explicitNames.has(String(service.name || '').trim()))
        : configuredServices;
      const durations = durationServices
        .map(service => Number((service.booking_setting || service.bookingSetting || {}).slot_interval_minutes || 0))
        .filter(duration => duration > 0);

      return durations.length
        ? durations.reduce((total, duration) => total + duration, 0)
        : Number(this.clinicSchedule.interval_minutes || 15);
    },

    bookingRowMatchesSelectedResource(row) {
      if (!this.bookingResourceFilter) return true;
      const selected = this.bookingResourceOptions.find(option => option.value === this.bookingResourceFilter);
      const name = String(selected?.name || '').trim();
      if (!name) return false;
      if (selected.role === 'doctor') {
        return String(row.doctor || '').split('،').map(value => value.trim()).includes(name)
          || (row.services || []).some(service => String(service.doctor || '').trim() === name);
      }
      return String(row.consultant || '').trim() === name
        || (row.services || []).some(service => String(service.consultant || '').trim() === name);
    },

    bookingSlotIsOccupied(day, row) {
      if (!this.bookingServiceFilter || !this.isEmptyAppointmentRow(row)) return false;
      const selectedBranchIds = new Set(this.serviceBranchIds(this.bookingServiceFilter).map(String));
      const candidateTime = String(row.time || '').slice(0, 5);
      if (!candidateTime) return false;
      const candidateMinute = this.minutesFromTime(candidateTime);

      return (day.rows || []).some(appointment => {
        if (this.isEmptyAppointmentRow(appointment) || !this.bookingRowMatchesSelectedResource(appointment)) return false;
        const appointmentServices = appointment.services || [];
        const matchesSection = appointmentServices.some(service =>
          selectedBranchIds.has(String(service.sectionId || service.section_id || this.sectionIdForService(service.name, appointment) || ''))
        );
        if (!matchesSection) return false;
        const startTime = String(appointment.time || '').slice(0, 5);
        if (!startTime) return false;
        const startMinute = this.minutesFromTime(startTime);
        const endMinute = startMinute + this.bookingDurationMinutesForRow(appointment);
        return candidateMinute >= startMinute && candidateMinute < endMinute;
      });
    },

    bookingFilledRowMatchesFilters(row) {
      if (this.isEmptyAppointmentRow(row)) return false;
      const services = row.services || [];
      if (this.bookingRootSectionFilter) {
        const rootOk = rowMatchesRootSectionFilter(row, this.bookingRootSectionFilter, {
          normalizeServiceSectionIds: values => this.normalizeServiceSectionIds(values),
          rootSectionIdFor: sectionId => this.rootSectionIdFor(sectionId),
          sectionIdForService: (name, itemRow) => this.sectionIdForService(name, itemRow),
        });
        if (!rootOk) return false;
      }
      if (this.bookingServiceFilter) {
        const bookingBranchIds = new Set(this.serviceBranchIds(this.bookingServiceFilter).map(String));
        const serviceOk = services.some(service => {
          const sectionId = service.sectionId || service.section_id || this.sectionIdForService(service.name, row);
          return bookingBranchIds.has(String(sectionId || ''));
        });
        if (!serviceOk) return false;
      }
      if (this.bookingResourceFilter && !this.bookingRowMatchesSelectedResource(row)) return false;
      return true;
    },

    isBookingDayCapacityFull(day) {
      if (!this.bookingTimelineFilterActive || !day) return false;

      let emptyBookableCount = 0;
      let matchingFilledCount = 0;

      for (const row of day.rows || []) {
        if (this.isEmptyAppointmentRow(row)) {
          if (!this.bookingScheduleAllowsRow(day, row)) continue;
          if (this.manualDurationSlotIsOccupied(day, row)) continue;
          if (this.bookingSlotIsOccupied(day, row)) continue;
          emptyBookableCount += 1;
          continue;
        }
        if (this.bookingFilledRowMatchesFilters(row)) matchingFilledCount += 1;
      }

      return bookingDayCapacityFull({
        filterActive: true,
        emptyBookableCount,
        matchingFilledCount,
      });
    },

    manualDurationSlotIsOccupied(day, row) {
      if (!this.isEmptyAppointmentRow(row)) return false;
      const candidateTime = String(row.time || '').slice(0, 5);
      if (!candidateTime) return false;
      const candidateMinute = this.minutesFromTime(candidateTime);
      const baseInterval = Math.max(1, Number(this.clinicSchedule.interval_minutes || 15));

      return (day.rows || []).some(appointment => {
        const duration = Number(appointment.durationMinutes || 0);
        // شرط ارزان اول: این تابع برای هر ردیف روی همهٔ ردیف‌های روز صدا زده
        // می‌شود و بررسی خالی‌بودن ردیف برای هر جفت، باز کردن روزها را کند می‌کرد.
        if (duration <= baseInterval || this.isEmptyAppointmentRow(appointment)) return false;
        const start = String(appointment.time || '').slice(0, 5);
        if (!start) return false;
        const startMinute = this.minutesFromTime(start);
        return candidateMinute > startMinute && candidateMinute < startMinute + duration;
      });
    },

    rowMatchesActiveTableFilters(day, row, options = {}) {
      const forSearch = Boolean(options.forSearch);
      if (!forSearch && this.shouldKeepRowVisibleInActiveFilters(row, options)) {
        return true;
      }
      const statusOk =
        !this.selectedStatuses.length ||
        this.selectedStatuses.includes(row.status);

      const sourceOk =
        !this.selectedSources.length ||
        this.selectedSources.includes(row.source);

      const doneOk =
        !this.selectedDone.length ||
        this.selectedDone.includes(row.done);

      const genderOk = !this.selectedGenders.length || this.selectedGenders.includes(row.gender);
      // customerLevel روی ردیف همان خروجی decorate در CustomerLevelService است که حلقهٔ آواتار نشان می‌دهد.
      // اسلات خالی و نوبت بدون پرونده سطح ذخیره‌شده یا پیش‌فرض نقره‌ای دارند و در این فیلتر نمی‌آیند.
      const customerLevelOk = !this.selectedCustomerLevels.length || (
        Boolean(row.hasPatientFile) &&
        this.selectedCustomerLevels.includes(this.normalizeCustomerLevel(row.customerLevel))
      );
      const appointmentSmsOk = !this.selectedAppointmentSms.length || this.selectedAppointmentSms.includes(row.appointmentSms || '');
      const infoSmsOk = !this.selectedInfoSms.length || this.selectedInfoSms.includes(row.infoSms || '');
      const beforePhotoOk = !this.selectedBeforePhotoStates.length || this.selectedBeforePhotoStates.includes(this.photoStatusState(row, 'before'));
      const afterPhotoOk = !this.selectedAfterPhotoStates.length || this.selectedAfterPhotoStates.includes(this.photoStatusState(row, 'after'));

      const sectionOk = !this.selectedServiceSections.length ||
        this.selectedServiceSections.some(selected =>
          rowMatchesRootSectionFilter(row, selected, {
            normalizeServiceSectionIds: values => this.normalizeServiceSectionIds(values),
            rootSectionIdFor: sectionId => this.rootSectionIdFor(sectionId),
            sectionIdForService: (name, itemRow) => this.sectionIdForService(name, itemRow),
          })
        ) ||
        (row.services || []).some(service => {
          const sectionId = service.sectionId || service.section_id || this.sectionIdForService(service.name, row);
          return this.selectedServiceSections.some(selected =>
            this.serviceSectionScopeIds([selected]).includes(String(sectionId))
          );
        });

      const services = row.services || [];
      const doctorOk = !this.selectedServiceDoctors.length ||
        this.selectedServiceDoctors.includes(String(row.doctor || '').trim()) ||
        services.some(service => this.selectedServiceDoctors.includes(String(service.doctor || '').trim()));
      const consultantOk = !this.selectedServiceConsultants.length ||
        this.selectedServiceConsultants.includes(String(row.consultant || '').trim()) ||
        services.some(service => this.selectedServiceConsultants.includes(String(service.consultant || '').trim()));
      const subsectionOk = !this.selectedServiceSubsections.length || services.some(service => {
        const sectionId = service.sectionId || service.section_id || this.sectionIdForService(service.name, row);
        return this.selectedServiceSubsections.includes(String(sectionId || ''));
      });
      const paymentAmount = this.recordedPaymentAmount(row);
      const minimum = this.moneyToNumber(this.amountFilterMin);
      const maximum = this.moneyToNumber(this.amountFilterMax);
      const amountOk = (!minimum || paymentAmount >= minimum) && (!maximum || paymentAmount <= maximum);
      const cardOk = !this.amountFilterCardOnly || this.normalizePaymentDetails(row?.paymentDetails || {}).card > 0;
      const debtorOk = !this.amountFilterDebtorsOnly || this.isDebtor(row);
      const hasAppointment = !this.isEmptyAppointmentRow(row);
      const keepEmptyBookingSlot = !forSearch && !hasAppointment;
      const bookingRootSectionOk = !this.bookingRootSectionFilter || keepEmptyBookingSlot || rowMatchesRootSectionFilter(row, this.bookingRootSectionFilter, {
        normalizeServiceSectionIds: values => this.normalizeServiceSectionIds(values),
        rootSectionIdFor: sectionId => this.rootSectionIdFor(sectionId),
        sectionIdForService: (name, itemRow) => this.sectionIdForService(name, itemRow),
      });
      const bookingBranchIds = this.bookingServiceFilter ? new Set(this.serviceBranchIds(this.bookingServiceFilter).map(String)) : null;
      const bookingServiceOk = !bookingBranchIds || keepEmptyBookingSlot || services.some(service => {
        const sectionId = service.sectionId || service.section_id || this.sectionIdForService(service.name, row);
        return bookingBranchIds.has(String(sectionId || ''));
      });
      const bookingResourceOk = !this.bookingResourceFilter || keepEmptyBookingSlot || this.bookingRowMatchesSelectedResource(row);
      const timelineSlotOk = this.timelineSlotFilter === 'all' || (this.timelineSlotFilter === 'empty' ? !hasAppointment : hasAppointment);
      const bookingScheduleOk = !forSearch || !day ? true : this.bookingScheduleAllowsRow(day, row);
      const bookingCapacityOk = forSearch || !day
        ? true
        : (!this.manualDurationSlotIsOccupied(day, row) && !this.bookingSlotIsOccupied(day, row));
      const rowTime = String(row.time || '').slice(0, 5);
      const emptyTimeOk = !this.emptyTimeFilterActive || (
        !String(row.status || '').trim() &&
        Boolean(rowTime) &&
        (!this.emptyTimeFilterFrom || rowTime >= this.emptyTimeFilterFrom) &&
        (!this.emptyTimeFilterTo || rowTime <= this.emptyTimeFilterTo)
      );

      return statusOk && sourceOk && doneOk && genderOk && customerLevelOk && appointmentSmsOk && infoSmsOk && beforePhotoOk && afterPhotoOk && sectionOk && doctorOk && consultantOk && subsectionOk && amountOk && cardOk && debtorOk && emptyTimeOk && bookingRootSectionOk && bookingServiceOk && bookingResourceOk && timelineSlotOk && bookingScheduleOk && bookingCapacityOk;
    },

    getFilteredRows(day) {
      const appointmentSearch = this.normalizeAppointmentSearchText(this.appliedSearchQuery);
      const currentMonthKey = this.months[this.currentMonth] || null;

      let rows = (day.rows || []).filter(row => {
        if (appointmentSearch) {
          if (!this.appointmentSearchText(row).includes(appointmentSearch)) return false;
          if (this.searchAppointmentId && Number(row.appointmentId) !== Number(this.searchAppointmentId)) return false;
          if (this.searchEntireYear) {
            const matched = this.searchResults.some(result =>
              Number(result.day?.dayNum) === Number(day?.dayNum)
              && String(result.monthKey || currentMonthKey) === String(currentMonthKey)
              && (
                (result.row?.appointmentId && Number(result.row.appointmentId) === Number(row.appointmentId))
                || result.row?._rowId === row._rowId
              )
            );
            if (!matched) return false;
          }
          return this.rowMatchesActiveTableFilters(day, row, { forSearch: true });
        }
        return this.rowMatchesActiveTableFilters(day, row);
      });

      return rows
        .map((row, index) => ({ row, index }))
        .sort(this.compareAppointmentRowsByTime)
        .map(item => item.row);
    },

    statusColor(status) {
      return appointmentStatusCssClass(status);
    },

    togglePhotoFilter(kind) {
      const before = kind === 'before';
      const shouldOpen = before ? !this.showBeforePhotoFilter : !this.showAfterPhotoFilter;
      this.closeAllPopupsAndFilters();
      if (before) this.showBeforePhotoFilter = shouldOpen;
      else this.showAfterPhotoFilter = shouldOpen;
    },

    appointmentPhotosRequired(row) {
      return appointmentNeedsPhotos(
        row,
        this.serviceSections || [],
        (service, appointmentRow) => this.sectionIdForService(service?.name, appointmentRow)
      );
    },

    photoStatusState(row, kind) {
      // خدمات بدون الزام عکس (مثل لیزر) همیشه خاکستری می‌مانند و در فیلتر قرمز/سبز نمی‌آیند.
      if (!this.appointmentPhotosRequired(row)) return 'gray';
      const takenAt = kind === 'before' ? row?.beforePhotoTakenAt : row?.afterPhotoTakenAt;
      if (takenAt) return 'green';
      return String(row?.status || '').trim() === 'آمد' ? 'red' : 'gray';
    },

    photoStatusTitle(row, kind) {
      const label = kind === 'before' ? 'عکس قبل' : 'عکس بعد';
      if (!this.appointmentPhotosRequired(row)) return 'برای این خدمت ثبت عکس قبل و بعد الزامی نیست.';
      const state = this.photoStatusState(row, kind);
      if (state === 'gray') return `${label}: بیمار هنوز نیامده است`;
      if (state === 'red') return `${label}: در انتظار ثبت توسط عکاس؛ برای تأیید کلیک کنید`;
      const user = kind === 'before' ? row?.beforePhotoTakenByName : row?.afterPhotoTakenByName;
      const takenAt = kind === 'before' ? row?.beforePhotoTakenAt : row?.afterPhotoTakenAt;
      return `${label}: ثبت‌شده توسط ${user || 'سیستم'} در ${this.formatAuditDate(takenAt)}`;
    },

    photoStatusTooltip(row, kind) {
      const label = kind === 'before' ? 'عکس قبل' : 'عکس بعد';
      if (!this.appointmentPhotosRequired(row)) return 'برای این خدمت ثبت عکس قبل و بعد الزامی نیست.';
      const state = this.photoStatusState(row, kind);
      if (state === 'gray') return `خاکستری — ${label}: بیمار هنوز در وضعیت «آمد» قرار نگرفته است.`;
      if (state === 'red') return `قرمز — ${label}: بیمار آمده، اما عکس هنوز ثبت نشده است. عکاس برای تأیید روی چراغ کلیک کند.`;
      const user = kind === 'before' ? row?.beforePhotoTakenByName : row?.afterPhotoTakenByName;
      const takenAt = kind === 'before' ? row?.beforePhotoTakenAt : row?.afterPhotoTakenAt;
      return `سبز — ${label}: عکس توسط ${user || 'سیستم'} در ${this.formatAuditDate(takenAt)} ثبت شده است. برای لغو تأیید و قرمزکردن دوباره کلیک کنید.`;
    },

    async markAppointmentPhoto(row, kind) {
      if (!row?.appointmentId || this.photoStatusState(row, kind) === 'gray') return;
      const savingKey = `${row._rowId}:${kind}`;
      if (this.photoStatusSavingKey) return;
      this.photoStatusSavingKey = savingKey;
      try {
        const { data } = await axios.patch(`/api/appointments/${row.appointmentId}/photo-status`, { kind });
        const appointment = data?.appointment || {};
        row.lockVersion = Number(appointment.lock_version || row.lockVersion || 1);
        row.beforePhotoTakenAt = appointment.before_photo_taken_at || '';
        row.beforePhotoTakenById = appointment.before_photo_taken_by_id || null;
        row.beforePhotoTakenByName = appointment.before_photo_taken_by_name || '';
        row.afterPhotoTakenAt = appointment.after_photo_taken_at || '';
        row.afterPhotoTakenById = appointment.after_photo_taken_by_id || null;
        row.afterPhotoTakenByName = appointment.after_photo_taken_by_name || '';
        row._persistedStateFingerprint = this.appointmentRowStateFingerprint(
          this.days.find(day => (day.rows || []).includes(row)), row,
          this.days.find(day => (day.rows || []).includes(row))?.rows.indexOf(row) || 0
        );
      } catch (error) {
        await Swal.fire({
          icon: 'error',
          title: 'ثبت وضعیت عکس انجام نشد',
          text: error?.response?.data?.message || 'لطفاً دوباره تلاش کنید.',
          confirmButtonText: 'باشه'
        });
      } finally {
        this.photoStatusSavingKey = '';
      }
    },

// انجام کار فقط وقتی معنا دارد که بیمار آمده باشد.
canChooseDone(row) {
  return String(row?.status || "").trim() === "آمد";
},

doneColor(done) {
  const d = (done || "").trim();

  switch (d) {
    case "انجام شد":
      return "dn-yes";
    case "انجام نشد":
      return "dn-no";
    case "ترمیم":
      return "dn-rep";
    case "انتقال":
      return "dn-trans";
    case "مشاوره":
      return "dn-cons";
    default:
      return "";
  }
},

smsColor(val) {
  const v = (val || "").trim();

  switch (v) {
    case "انتظار":
      return "sms-wait";
    case "ارسال شد":
      return "sms-sent";
    default:
      return "";
  }
},

    hasService(row) {
      return row.services?.some(s => s.name);
    },

    // در ستون خدمات اولین زیربخش مستقیم زیر ریشه نشان داده می‌شود
    // (مثلاً لیزر←الکساندرایت←بانوان←خدمت → «الکساندرایت»)؛ چند خدمت یکتا و با «، ».
    // فقط برچسب دکمه خلاصه عوض می‌شود؛ مسیر کامل مودال و نام خدمت دست‌نخورده می‌مانند.
    serviceButtonLabels(row) {
      return uniqueServiceSummaryLabels(
        (row?.services || []).map(service => this.serviceSubsectionLabel(service))
      );
    },

    serviceSubsectionLabel(service) {
      const name = String(service?.name || '').trim();
      const sectionId = service?.sectionId || this.getServiceData(service)?.section_id || '';
      const rootId = service?.rootSectionId || this.rootSectionIdFor(sectionId);
      return firstRootSubsectionLabel({
        sectionId,
        rootSectionId: rootId,
        sections: this.serviceSections,
        serviceName: name,
      });
    },

    serviceButtonTitle(row) {
      const names = [...new Set((row?.services || [])
        .map(service => String(service?.name || '').trim())
        .filter(Boolean))];
      return names.length
        ? names.join('، ')
        : 'خدمات';
    },

    toggleServicePopup(id) {
      const shouldOpen = this.activeServicePopup !== id;
      this.closeAllPopupsAndFilters();
      this.activeServicePopup = shouldOpen ? id : null;
      if (shouldOpen) {
        const row = this.days.flatMap(day => day.rows || []).find(item => item._rowId === id);
        this.activeServicePopupAppointmentId = row?.appointmentId || null;
        // موجودی معرف ممکن است از آخرین باز شدن پنل تغییر کرده باشد.
        if (row?.referrerPhone) this.lookupReferrer(this.canonicalReferrerPhone(row.referrerPhone), true);
      }
    },

    canonicalReferrerPhone(value) {
      let digits = this.normalizePhoneDigits(value);
      if (digits.startsWith("0098")) digits = `0${digits.slice(4)}`;
      else if (digits.length === 12 && digits.startsWith("98")) digits = `0${digits.slice(2)}`;
      else if (digits.length === 10 && digits.startsWith("9")) digits = `0${digits}`;
      return digits;
    },

    onReferrerPhoneInput(row, event) {
      const normalized = this.normalizePhoneDigits(event?.target?.value).slice(0, 15);
      if (event?.target && event.target.value !== normalized) event.target.value = normalized;
      row.referrerPhone = normalized;
      this.calculateReferralRewardForRow(row);
      clearTimeout(this.referrerLookupTimer);
      const phone = this.canonicalReferrerPhone(normalized);
      if (phone.length >= 11) {
        this.referrerLookupTimer = setTimeout(() => this.lookupReferrer(phone), 300);
      }
    },

    onReferrerPhoneBlur(row) {
      const phone = this.canonicalReferrerPhone(row.referrerPhone);
      if (phone && phone !== row.referrerPhone) {
        row.referrerPhone = phone;
        this.calculateReferralRewardForRow(row);
        this.saveData();
      }
      if (phone.length >= 10) this.lookupReferrer(phone);
    },

    async lookupReferrer(phone, refresh = false) {
      if (!phone || phone.length < 10) return;
      const current = this.referrerLookups[phone];
      if (current && !refresh && ["found", "missing", "loading"].includes(current.state)) return;
      // هنگام تازه‌سازی، نتیجهٔ قبلی نمایش داده می‌ماند تا پنل چشمک نزند.
      if (!current || current.state !== "found") this.referrerLookups[phone] = { state: "loading" };
      try {
        const { data } = await axios.get(`/api/patients/find-by-phone/${encodeURIComponent(phone)}`);
        this.referrerLookups[phone] = data
          ? {
              state: "found",
              id: data.id,
              name: `${data.first_name || ""} ${data.last_name || ""}`.trim(),
              balance: Number(data.wallet_balance || 0),
            }
          : { state: "missing" };
      } catch (error) {
        this.referrerLookups[phone] = { state: error?.response?.status === 404 ? "missing" : "error" };
      }
    },

    referrerInfo(row) {
      const phone = this.canonicalReferrerPhone(row?.referrerPhone);
      if (!phone) return { state: "empty" };
      if (phone.length < 10) return { state: "typing" };
      const entry = this.referrerLookups[phone] || { state: "loading" };
      if (entry.state === "found") {
        const samePatient = (row?.patientId && Number(entry.id) === Number(row.patientId))
          || this.canonicalReferrerPhone(row?.phone) === phone;
        if (samePatient) return { ...entry, state: "self" };
      }
      return entry;
    },

    referrerStatusText(row) {
      return ({
        empty: "ابتدا شمارهٔ معرف را وارد کنید",
        typing: "شمارهٔ کامل معرف را وارد کنید",
        loading: "در حال جست‌وجوی معرف…",
        missing: "این شماره پرونده ندارد؛ پاداش ثبت نمی‌شود",
        self: "معرف نمی‌تواند خود بیمار باشد",
        error: "دریافت موجودی معرف ممکن نشد",
      })[this.referrerInfo(row).state] || "";
    },

    referrerInfoTitle(row) {
      const info = this.referrerInfo(row);
      if (info.state !== "found") return this.referrerStatusText(row);
      const reward = this.moneyToNumber(row?.referralScore);
      const rewardText = !this.walletSettings?.enabled
        ? "پاداش معرفی در تنظیمات باشگاه مشتریان غیرفعال است."
        : reward > 0
          ? `پاداش این نوبت پس از «انجام شد» و تسویهٔ کامل: ${this.formatDisplayMoney(reward)} تومان`
          : "برای خدمات این نوبت پاداشی تعریف نشده است.";
      return `${info.name || "معرف"} — موجودی کیف پول: ${this.formatDisplayMoney(info.balance)} تومان\n${rewardText}`;
    },

    closeServicePopup() {
      this.clearServicePathDropdownPin();
      this.activeServicePopup = null;
      this.activeServicePopupAppointmentId = null;
      this.activeServiceTagPicker = null;
      this.unlockServicePopupScroll();
    },

    applyReferralScore(row) {
      this.calculateReferralRewardForRow(row);
    },

    onSourceChanged(row) {
      this.calculateReferralRewardForRow(row);
      this.saveData(0);
    },

    calculateReferralRewardForRow(row) {
      if (!row) return 0;
      if (!String(row.referrerPhone || '').trim() || (row.referrerType && row.referrerType !== 'customer') || this.sourceBlocksCommission(row, 'referral')) {
        row.referralScore = '';
        row.referralCommissionType = '';
        row.referralCommissionValue = 0;
        return 0;
      }
      const rules = [];
      let total = 0;
      this.expandedServices(row).forEach(service => {
        const item = this.getServiceData(service);
        if (!item) return;
        const quantity = Math.max(Number(service.cc || 1), 1);
        const override = (this.walletSettings.service_overrides || []).find(rule => Number(rule.service_id) === Number(item.id));
        const type = (override?.type || this.walletSettings.default_type) === 'fixed' ? 'fixed' : 'percent';
        const value = Number(override?.value ?? this.walletSettings.default_value ?? 0);
        const base = Number(item.amount || 0) * quantity;
        total += type === 'fixed' ? value * quantity : base * value / 100;
        rules.push({ type, value });
      });
      const types = [...new Set(rules.map(rule => rule.type))];
      const values = [...new Set(rules.map(rule => rule.value))];
      row.referralCommissionType = types.length === 1 ? types[0] : (types.length ? 'mixed' : '');
      row.referralCommissionValue = values.length === 1 ? values[0] : 0;
      row.referralScore = total > 0 ? this.formatDisplayMoney(Math.round(total)) : '';
      return total;
    },

    referralRuleLabel(row) {
      const type = row?.referralCommissionType;
      const value = Number(row?.referralCommissionValue || 0);
      if (type === 'percent') return `پاداش معرف: ${value.toLocaleString('fa-IR')} درصد از خدمات`;
      if (type === 'fixed') return `پاداش معرف: ${this.formatDisplayMoney(value)} تومان ثابت`;
      if (type === 'mixed') return 'پاداش معرف: ترکیبی از مبلغ ثابت و درصدی';
      return 'نوع پاداش از تنظیمات باشگاه مشتریان هر خدمت خوانده می‌شود.';
    },

    applyWalletBalance(row) {
      if (this.moneyToNumber(row.walletApplied) > 0) {
        row.walletApplied = '';
      } else {
        const payable = Math.max(0, this.moneyToNumber(row.originalAmount) + this.totalServiceSurcharge(row) - this.totalServiceDiscount(row));
        const amount = Math.min(payable, this.moneyToNumber(row.walletBalance));
        row.walletApplied = amount > 0 ? this.formatDisplayMoney(amount) : '';
      }
      this.calculateFinalAmount(row);
      this.saveData();
    },

    hasDiscountAmount(line) {
      return line?.adjustment_mode !== 'surcharge' && this.moneyToNumber(line?.discount) > 0;
    },

    syncDiscountSourceForAmount(line) {
      if (!line || line.adjustment_mode === 'surcharge') return;
      if (this.moneyToNumber(line.discount) <= 0) {
        line.discount_source = 'shared';
      } else if (!['clinic', 'doctor', 'shared'].includes(line.discount_source)) {
        line.discount_source = 'shared';
      }
    },

    handleServiceDiscountInput(service, row) {
      const price = this.serviceLinePrice(service);
      const amount = Math.max(0, this.moneyToNumber(service.discount));
      const adjustment = service.adjustment_mode === 'surcharge' ? amount : Math.min(amount, price);
      service.discount = adjustment ? this.formatDisplayMoney(adjustment) : "";
      this.syncDiscountSourceForAmount(service);
      this.updateRowAmounts(row);
    },

    async toggleServiceAdjustment(service, row) {
      const surcharge = service.adjustment_mode !== 'surcharge';
      const result = await Swal.fire({
        icon: 'info',
        title: surcharge ? 'تغییر به مازاد' : 'تغییر به تخفیف',
        text: surcharge ? 'مبلغی که وارد می‌کنید به مبلغ خدمت اضافه می‌شود.' : 'مبلغی که وارد می‌کنید از مبلغ خدمت کم می‌شود.',
        showCancelButton: true,
        confirmButtonText: 'تأیید',
        cancelButtonText: 'انصراف'
      });
      if (!result.isConfirmed) return;
      service.adjustment_mode = surcharge ? 'surcharge' : 'discount';
      this.handleServiceDiscountInput(service, row);
    },

    totalServiceDiscount(row) {
      return this.expandedServices(row).reduce((total, service) =>
        total + (service.adjustment_mode === 'surcharge' ? 0 : Math.min(this.moneyToNumber(service.discount), this.serviceLinePrice(service))), 0);
    },

    totalServiceSurcharge(row) {
      return this.expandedServices(row).reduce((total, service) =>
        total + (service.adjustment_mode === 'surcharge' ? Math.max(0, this.moneyToNumber(service.discount)) : 0), 0);
    },

    calculateRowAmount(row) {
      this.updateRowAmounts(row);
    },

    serviceOutOfStock(serviceName) {
      return this.inventoryStock[serviceName] <= 0;
    },

    getAvailableDoctors() {
      return this.doctors;
    },

    doctorsForService(row, service) {
      const selectedSections = service?.sectionId
        ? this.serviceSectionScopeIds([service.sectionId])
        : this.serviceSectionScopeIds(row?.serviceTypes);
      if (!selectedSections.length) return [];
      return (this.doctors || []).filter(doctor => {
        if (!String(doctor?.name || '').trim()) return false;
        const doctorSections = this.serviceSectionScopeIds(doctor.service_section_ids);
        // پزشکانی که در «منابع» برایشان بخش خدماتی تعیین نشده،
        // محدودیت تخصصی ندارند و باید در همهٔ خدمات قابل انتخاب باشند.
        // فقط پزشکِ دارای بخش‌های مشخص به خدمات همان بخش‌ها محدود می‌شود.
        if (!doctorSections.length) return true;
        return doctorSections.some(sectionId => selectedSections.includes(sectionId));
      });
    },

    async removeMonth() {

      if (this.months.length <= 1)
        return;

      clearTimeout(this.saveTimeout);

      const removedMonth = this.months[this.currentMonth];
      this.months.splice(this.currentMonth, 1);

      try {
        await axios.delete(`/api/appointment-schedule-months/${removedMonth}`);
      } catch (error) {
        console.error('خطا در حذف ماه نوبت‌دهی از سرور', error);
      }

      if (this.currentMonth > 0) {
        this.currentMonth--;
      }

    },

    async addMonth() {
      const next = this.nextJalaliMonth();

      if (!this.months.includes(next)) {
        this.months.push(next);
        this.months.sort();
      }

      try {
        await axios.post('/api/appointment-schedule-months', { month: next });
      } catch (error) {
        console.error('خطا در ثبت ماه نوبت‌دهی روی سرور', error);
        await Swal.fire({ icon: 'error', title: 'ماه روی سرور ثبت نشد', text: 'اتصال را بررسی کنید و دوباره تلاش کنید.' });
        return;
      }

      await this.flushPendingScheduleSave();
      this.generatingNewMonth = true;
      this.currentMonth = this.months.indexOf(next);
      this.selectedScheduleYear = next.slice(0, 4);

      try {
        await this.fetchMonthEvents();
        await this.fetchData();
      } finally {
        this.isFetching = false;
        this.$nextTick(() => {
          this.generatingNewMonth = false;
        });
      }
    },

    nextJalaliMonth() {
      const currentMonthText = this.months[this.currentMonth] || this.getCurrentJalaliMonth();
      const nextOfCurrent = this.shiftJalaliMonth(currentMonthText, 1);

      if (!this.months.includes(nextOfCurrent)) {
        return nextOfCurrent;
      }

      const sortedMonths = [...this.months].filter(month => /^\d{4}-\d{2}$/.test(String(month))).sort();
      const lastMonthText = sortedMonths[sortedMonths.length - 1] || currentMonthText;

      return this.shiftJalaliMonth(lastMonthText, 1);
    },

    shiftJalaliMonth(monthText, step = 1) {
      let [year, month] = String(monthText || this.getCurrentJalaliMonth()).split("-").map(Number);

      if (!Number.isFinite(year) || !Number.isFinite(month)) {
        [year, month] = this.getCurrentJalaliMonth().split("-").map(Number);
      }

      month += step;
      if (month > 12) {
        year += Math.floor((month - 1) / 12);
        month = ((month - 1) % 12) + 1;
      } else if (month < 1) {
        const yearsBack = Math.ceil(Math.abs(month - 1) / 12);
        year -= yearsBack;
        month += yearsBack * 12;
      }

      return `${year}-${String(month).padStart(2, "0")}`;
    },

    parseJalaliMonth() {

      const monthText =
        this.months[this.currentMonth] || "1405-01";

      const [year, month] =
        monthText.split("-").map(Number);

      return { year, month };
    },

    isToday(day) {
      const today = moment();
      const currentMonth = this.months[this.currentMonth] || '';
      return currentMonth === today.format('jYYYY-jMM') && Number(day?.dayNum) === Number(today.format('jD'));
    },

    shouldCollapseScheduleDay(dayNum) {
      const today = moment();
      const currentMonth = this.months[this.currentMonth] || '';
      const isRealTodayInCurrentMonth =
        currentMonth === today.format('jYYYY-jMM') &&
        Number(dayNum) === Number(today.format('jD'));

      return !isRealTodayInCurrentMonth;
    },

    getCurrentJalaliMonth() {
      return moment().format("jYYYY-jMM");
    },

    jalaliToGregorian(jy, jm, jd) {

      return {
        gy: 2026,
        gm: 1,
        gd: jd
      };

    },
  },

  watch: {
    // پنجرهٔ خدمات همراه ردیفش می‌ماند: شناسهٔ نوبت (بعد از اولین ذخیره) و شناسهٔ ردیفِ تازه را نگه می‌دارد.
    activeServicePopupRow(row) {
      if (!row) {
        if (this.activeServicePopup == null) this.activeServicePopupAppointmentId = null;
        return;
      }
      if (row.appointmentId) this.activeServicePopupAppointmentId = row.appointmentId;
      if (row._rowId !== this.activeServicePopup) this.activeServicePopup = row._rowId;
    },
    // نوبت تازه: پنجره قبل از اولین ذخیره باز شده و شناسهٔ نوبت بعد از ذخیره روی همان ردیف می‌نشیند.
    'activeServicePopupRow.appointmentId'(appointmentId) {
      if (appointmentId && this.activeServicePopup != null) this.activeServicePopupAppointmentId = appointmentId;
    },
    // هر مسیری (درخواست باز کردن نما، جست‌وجو و...) که به نمای غیرمجاز برسد به نمای مجاز برمی‌گردد.
    appointmentView(view) {
      if (view === 'table' && !this.canUseTableView && this.canUseTimelineView) this.$nextTick(() => this.switchAppointmentView('timeline'));
      if (view === 'timeline' && !this.canUseTimelineView && this.canUseTableView) this.$nextTick(() => this.switchAppointmentView('table'));
    },

    activeServicePopup(id) {
      this.stopServicePopupFit();
      if (id == null) {
        this.unlockServicePopupScroll();
        return;
      }
      this.lockServicePopupScroll();
    },

    tableFilterSignature() {
      this.prunePinnedFilterRows();
      this.$nextTick(() => {
        this.expandMatchingFilteredDays();
        if (this.appliedSearchQuery.trim()) this.searchTable();
      });
    },

    openViewRequest: {
      immediate: true,
      deep: true,
      handler(request) {
        if (request?.view === "timeline") {
          this.appointmentView = "timeline";
          if (this.appointmentReady) this.applyOpenViewRequest(request);
        } else if (request?.search && this.appointmentReady) {
          this.applyOpenViewRequest(request);
        }
      }
    },

    linkedPatientFile: {
      deep: true,
      handler(request) {
        this.applyLinkedPatientFile(request);
      }
    },

    days: {

      handler() {
        if (this.suspendScheduleAutosave) return;
        // Hydration is already protected by isFetching and the server
        // fingerprint. Do not suppress a later change: it may be the user's
        // first and only edit (for example selecting a patient in one action).
        if (this.isFetching) {
          this.lastPersistedScheduleFingerprint = this.scheduleFingerprint();
          return;
        }
        if (!this.isFetching) {
          const month = this.months[this.currentMonth];
          if (month && !this.hasDirtyRowsInDays(this.days)) {
            this.monthDaysCache[month] = this.days;
          }
          this.draftRevision++;
        }
        this.saveData();
      },
      deep: true

    },

    months: {

      handler(val) {

        localStorage.setItem(
          "schedule_months",
          JSON.stringify(val)
        );

      },

      deep: true
    },

    async currentMonth(val, oldVal) {
      const oldMonth = this.months[oldVal];
      const oldDays = this.days;
      if (oldMonth && Array.isArray(oldDays) && oldDays.length) {
        if (this.hasDirtyRowsInDays(oldDays) || this.saveTimeout) {
          delete this.monthDaysCache[oldMonth];
        } else {
          this.monthDaysCache[oldMonth] = oldDays;
        }
      }
      localStorage.setItem(
        "schedule_current_month",
        val
      );

      if (this.generatingNewMonth) return;

      const requestId = ++this._monthSwitchRequestId;
      this.isFetching = true;
      try {
        if (oldMonth && Array.isArray(oldDays) && oldDays.length) {
          await this.flushPendingScheduleSave(oldMonth, oldDays);
        }
        if (requestId !== this._monthSwitchRequestId) return;

        // Drop blank, dirty, or search-stub cached months before loading.
        const nextMonth = this.months[val];
        if (nextMonth && !this.isMonthDaysCacheUsable(this.monthDaysCache[nextMonth])) {
          delete this.monthDaysCache[nextMonth];
        }
        await this.fetchMonthEvents();
        if (requestId !== this._monthSwitchRequestId) return;
        await this.fetchData();
      } catch (error) {
        console.error('خطا در بارگذاری ماه نوبت‌دهی', error);
      } finally {
        if (requestId === this._monthSwitchRequestId) {
          this.isFetching = false;
        }
      }
    }

  }

};
</script>


<style>
/* پرداخت نقدی: به‌جای منوی حساب، حساب صندوق فقط نمایش داده می‌شود. */
.financial-cash-account { height: 46px; display: flex; align-items: center; gap: 6px; box-sizing: border-box; padding: 0 12px; border: 1px dashed #86efac; border-radius: 11px; background: #f0fdf4; color: #15803d; font-size: 12px; font-weight: 900; }
.financial-cash-account::before { content: '✓'; font-size: 11px; }
.swal-cash-account-note { margin: 10px auto 0; width: max-content; max-width: 90%; padding: 8px 12px; border: 1px dashed #86efac; border-radius: 10px; background: #f0fdf4; color: #15803d; font-size: 12px; font-weight: 800; }
/* دیالوگ حذف نوبت دارای پرداخت (داخل SweetAlert، بیرون از کامپوننت) */
.delete-refund-dialog { direction: rtl; text-align: right; color: #334155; font-size: 13px; line-height: 1.9; }
.delete-refund-dialog p { margin: 0 0 8px; }
.delete-refund-dialog ul { display: grid; gap: 6px; margin: 4px 0 12px; padding: 10px 12px; border-radius: 12px; background: #f8fafc; list-style: none; }
.delete-refund-dialog li { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.delete-refund-dialog li span { color: #64748b; }
.delete-refund-dialog li b { color: #0f172a; font-weight: 900; white-space: nowrap; }
.delete-refund-dialog li.total { margin-top: 2px; padding-top: 7px; border-top: 1px dashed #cbd5e1; }
.delete-refund-dialog li.total b { color: #b91c1c; font-size: 14px; }
.delete-refund-dialog .warn { color: #b45309; font-weight: 700; }
.global-search-box.is-assistant-typing { border-color: #2563eb !important; box-shadow: 0 0 0 4px rgba(37, 99, 235, .18) !important; }

@import '@/scss/main.scss';
.transfer-schedule{margin:16px 0;max-height:260px;overflow:auto;border:1px solid #e2e8f0;border-radius:10px;padding:12px}.transfer-schedule table{width:100%;border-collapse:collapse;margin-top:10px}.transfer-schedule th,.transfer-schedule td{padding:8px;text-align:right;border-bottom:1px solid #e2e8f0}


.main-schedule-table tbody[data-day-number],
.timeline-day-row[data-day-number] {
  scroll-margin-top: 92px;
}

.main-schedule-table tr.day-rows-placeholder > td {
  padding: 0 !important;
  border: 0 !important;
  background: transparent !important;
}

.amount-finance-cell{display:flex;align-items:center;justify-content:center;gap:6px}.amount-finance-cell .auto-amount-input{min-width:0;flex:1}.finance-chat-trigger{position:relative;width:34px;height:34px;flex:0 0 34px;display:grid;place-items:center;padding:0;border:1px solid #bfdbfe;border-radius:50%;background:#eff6ff;color:#2563eb;box-shadow:0 5px 13px rgba(37,99,235,.13);transition:.16s}.finance-chat-trigger:hover{background:#dbeafe;transform:translateY(-1px)}.finance-chat-trigger svg{width:17px;height:17px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}.finance-chat-trigger>span{position:absolute;top:-6px;left:-5px;width:18px;height:18px;display:grid;place-items:center;border:2px solid #fff;border-radius:50%;background:#dc2626;color:#fff;font-size:11px;font-weight:1000;animation:debtorPulse 1.8s infinite}.finance-chat-trigger.danger{border-color:#fca5a5;background:#fee2e2;color:#dc2626;box-shadow:0 5px 15px rgba(220,38,38,.2)}.finance-chat-trigger.credit,.finance-chat-trigger.paid{border-color:#86efac;background:#dcfce7;color:#15803d;box-shadow:0 5px 15px rgba(22,163,74,.18)}
.amount-column-display{min-width:0;flex:1;display:grid;gap:3px}.amount-finance-cell .amount-column-display .auto-amount-input{width:100%;min-width:0}.amount-finance-cell.shows-debt{align-items:flex-start}.debt-amount-input{color:#b91c1c!important;-webkit-text-fill-color:#b91c1c!important;background:#fff1f2!important;border-color:#fca5a5!important;font-weight:1000!important;opacity:1!important}.paid-amount-input{color:#15803d!important;-webkit-text-fill-color:#15803d!important;background:#f0fdf4!important;border-color:#86efac!important;font-weight:1000!important;opacity:1!important}.main-schedule-table .auto-amount-input:disabled{opacity:1!important}.amount-finance-cell.is-paid .auto-amount-input{color:#15803d!important;-webkit-text-fill-color:#15803d!important;background:#f0fdf4!important;border-color:#86efac!important;font-weight:1000!important;opacity:1!important}.amount-finance-cell.shows-debt .auto-amount-input{color:#b91c1c!important;-webkit-text-fill-color:#b91c1c!important;background:#fff1f2!important;border-color:#fca5a5!important;font-weight:1000!important;opacity:1!important}.main-schedule-table tr.search-result-row .paid-amount-input,.main-schedule-table tr.search-highlight-row .paid-amount-input{color:#15803d!important;-webkit-text-fill-color:#15803d!important;background:#f0fdf4!important;border-color:#86efac!important}.main-schedule-table tr.search-result-row .debt-amount-input,.main-schedule-table tr.search-highlight-row .debt-amount-input{color:#b91c1c!important;-webkit-text-fill-color:#b91c1c!important;background:#fff1f2!important;border-color:#fca5a5!important}.appointment-debt-reason{display:block;overflow:hidden;padding:2px 5px;border-radius:5px;background:#fee2e2;color:#991b1b;font-size:8px;line-height:1.5;text-align:right;text-overflow:ellipsis;white-space:nowrap}.appointment-debt-reason b{margin-left:3px;color:#dc2626}.financial-debt-description textarea{min-height:76px;box-sizing:border-box;padding:10px 12px;border:1px solid #fecaca;border-radius:11px;background:#fffafa;font-family:inherit;line-height:1.8;resize:vertical}
.financial-panel-overlay{position:fixed;inset:0;z-index:1000003;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.58);backdrop-filter:blur(5px)}.financial-panel{width:min(620px,96vw);max-height:92vh;overflow:auto;box-sizing:border-box;padding:20px;border:1px solid rgba(255,255,255,.75);border-radius:23px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.34);direction:rtl}.financial-panel>header,.financial-panel-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px}.financial-panel-head{min-width:0;display:flex;align-items:center;gap:12px}.financial-panel-head .patient-avatar{flex:0 0 auto}.financial-panel h3{margin:0;color:#0f172a;font-size:20px;font-weight:1000;line-height:1.35}.financial-panel header button{width:36px;height:36px;border:0;border-radius:11px;background:#f1f5f9;color:#64748b;font-size:23px}.financial-summary{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px}.financial-summary article{display:grid;gap:4px;padding:13px;border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc}.financial-summary article.debt,.financial-summary article.session-debt{border-color:#fecaca;background:#fff7f7}.financial-summary article.deposit{border-color:#bbf7d0;background:#f0fdf4}.financial-summary article.paid{border-color:#bfdbfe;background:#eff6ff}.financial-summary article.deposit:last-child{grid-column:1/-1}.financial-summary span{color:#64748b;font-size:10px;font-weight:900}.financial-summary strong{font-size:20px}.financial-summary .debt strong,.financial-summary .session-debt strong{color:#dc2626}.financial-summary article.session-debt.is-pending-visit{border-color:#e2e8f0;background:#f8fafc}.financial-summary .session-debt.is-pending-visit strong{color:#475569}.financial-summary .deposit strong{color:#15803d}.financial-summary .paid strong{color:#2563eb}.financial-summary small{color:#94a3b8;font-size:9px}.financial-panel>label,.financial-payment-grid label,.financial-check-grid label{display:grid;gap:7px;margin-top:11px;color:#334155;font-size:12px;font-weight:900}.financial-panel input,.financial-panel select{height:43px;box-sizing:border-box;padding:0 12px;border:1px solid #cbd5e1;border-radius:11px;background:#fff;text-align:right;font-family:inherit}.financial-panel>label small{color:#64748b;font-size:9px;font-weight:600}.financial-payment-grid,.financial-check-grid{display:grid;grid-template-columns:1fr 1fr;gap:0 10px;margin-top:6px}.financial-advanced-toggle{width:100%;height:42px;display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:13px;padding:0 12px;border:1px solid #dbeafe;border-radius:12px;background:#f8fbff;color:#2563eb;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.financial-advanced-toggle svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}.financial-advanced-toggle span{margin-left:auto}.financial-advanced-toggle b{padding:4px 8px;border-radius:999px;background:#dbeafe;color:#1d4ed8;font-size:9px}.financial-advanced-toggle.active{border-color:#93c5fd;background:#eff6ff}.financial-check-grid{padding:10px;margin-top:8px;border:1px dashed #bfdbfe;border-radius:13px;background:#f8fbff}.financial-patient-warning{margin-top:12px;padding:10px;border:1px solid #fde68a;border-radius:10px;background:#fffbeb;color:#92400e;font-size:10px;font-weight:900}.financial-panel>footer{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}.financial-panel>footer button{height:40px;padding:0 16px;border-radius:11px;font-family:inherit;font-size:11px;font-weight:900}.financial-cancel{border:1px solid #e2e8f0;background:#f8fafc;color:#64748b}.financial-save{border:1px solid #2563eb;background:#2563eb;color:#fff;box-shadow:var(--ui-action-shadow)}@media(max-width:520px){.financial-summary,.financial-payment-grid,.financial-check-grid{grid-template-columns:1fr}.financial-summary article.deposit:last-child{grid-column:auto}}
.finance-chat-trigger.has-financial-balance{width:auto;min-width:76px;flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:0 9px;border-radius:10px}.finance-chat-trigger.has-financial-balance svg{width:15px;height:15px}.finance-chat-trigger>em{font-size:10px;font-style:normal;font-weight:1000;white-space:nowrap}.financial-wallet-settle{width:100%;display:grid;grid-template-columns:1fr auto;align-items:center;gap:4px 12px;margin:0 0 14px;padding:12px 14px;border:1px solid #86efac;border-radius:14px;background:linear-gradient(135deg,#f0fdf4,#dcfce7);color:#166534;font-family:inherit;text-align:right;cursor:pointer;transition:.18s ease}.financial-wallet-settle:hover{border-color:#22c55e;transform:translateY(-1px);box-shadow:0 8px 20px rgba(34,197,94,.14)}.financial-wallet-settle span{font-size:12px;font-weight:1000}.financial-wallet-settle strong{font-size:14px}.financial-wallet-settle small{grid-column:1/-1;color:#15803d;font-size:9px}.financial-wallet-settle:disabled{opacity:.55;cursor:wait;transform:none}

.appointment-view-switch {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 7px;
  border: 1px solid #e7edf5;
  border-radius: 16px;
  background: #f1f5f9;
  box-shadow: inset 0 1px 0 rgba(255,255,255,.7);
}

.appointment-view-switch button {
  min-width: 112px;
  height: 45px;
  padding: 0 18px;
  border: 0;
  border-radius: 12px;
  background: transparent;
  color: #475569;
  font-family: inherit;
  font-size: 15px;
  font-weight: 1000;
  cursor: pointer;
  transition: .18s ease;
}

.appointment-view-switch button:hover {
  color: #1d4ed8;
}

.appointment-view-switch button.active {
  background: #fff;
  color: #2563eb;
  box-shadow: 0 8px 20px rgba(15, 23, 42, .10);
}

.timeline-actions {
  position: sticky;
  top: 0;
  right: 0;
  left: 0;
  z-index: 1390;
  width: 100vw;
  max-width: none;
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 10px;
  flex-wrap: wrap;
  padding: 12px;
  margin-right: calc(50% - 50vw);
  margin-left: calc(50% - 50vw);
  margin-bottom: 10px;
  background: #f4f7fb;
  direction: rtl;
}

.booking-timeline-filters { display:flex; align-items:end; gap:7px; padding:6px 8px; border:1px solid #dbe5f1; border-radius:11px; background:#fff; box-shadow:0 3px 12px rgba(15,23,42,.05); }
.booking-filters-toggle{width:34px;height:32px;display:inline-grid;place-items:center;padding:0;border:0;border-radius:9px;background:transparent;color:#64748b;font-family:inherit;cursor:pointer;box-shadow:none;transition:color .18s ease,background .18s ease}.booking-filters-toggle:hover,.booking-filters-toggle.active{background:rgba(15,23,42,.04);color:#0f172a}.booking-filters-toggle i,.booking-filters-toggle>span{display:none}
.booking-filters-toggle.has-filter:not(.active){color:#334155}.booking-filters-toggle.has-filter:not(.active)::before{content:'';position:absolute;top:6px;left:7px;width:5px;height:5px;border-radius:50%;background:#64748b;box-shadow:0 0 0 2px rgba(15,23,42,.06)}.booking-filters-toggle{position:relative}
.booking-timeline-filters label { display:grid; gap:3px; color:#64748b; font-size:9px; font-weight:800; }
.booking-timeline-filters select { width:155px; min-height:31px; padding:4px 8px; border:1px solid #dbe5f1; border-radius:8px; background:#f8fafc; color:#334155; font-family:inherit; font-size:10px; }
.booking-filter-apply,.booking-filter-clear { min-height:31px; padding:0 11px; border-radius:8px; font-family:inherit; font-size:9px; font-weight:900; cursor:pointer; white-space:nowrap; }
.booking-filter-apply { width:31px; min-width:31px; padding:0; display:inline-grid; place-items:center; border:1px solid #2563eb; background:#2563eb; color:#fff; box-shadow:0 3px 8px rgba(37,99,235,.2); }
.booking-filter-apply svg { width:14px; height:14px; display:block; fill:currentColor; }
.booking-filter-clear { border:1px solid #cbd5e1; background:#fff; color:#64748b; }
.booking-filter-apply:disabled,.booking-filter-clear:disabled { opacity:.58; cursor:wait; }
.booking-timeline-filters > label > span { display:none; }
.booking-slot-filter { display:flex; gap:2px; padding:2px; border-radius:8px; background:#eef2f7; }
.booking-slot-filter button { min-height:27px; padding:0 8px; border:0; border-radius:6px; background:transparent; color:#64748b; font-family:inherit; font-size:9px; font-weight:900; cursor:pointer; }
.booking-slot-filter button.active { background:#2563eb; color:#fff; box-shadow:0 3px 8px rgba(37,99,235,.22); }

.appointment-timeline {
  position: relative;
  direction: rtl;
  display: flex;
  flex-direction: column;
  gap: 0;
  width: 100%;
  max-width: 100%;
  margin: 0 0 74px;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  background: #f8fafc;
  overflow: hidden;
}

.timeline-schedule-loading {
  position: absolute;
  inset: 0;
  z-index: 30;
  min-height: 210px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 7px;
  background: rgba(248, 250, 252, .9);
  color: #1e3a8a;
  backdrop-filter: blur(3px);
}

.timeline-schedule-loading strong { font-size: 13px; font-weight: 1000; }
.timeline-schedule-loading small { color: #64748b; font-size: 10px; font-weight: 800; }
.timeline-schedule-spinner {
  width: 31px;
  height: 31px;
  border: 3px solid #bfdbfe;
  border-top-color: #2563eb;
  border-radius: 50%;
  animation: timelineScheduleSpin .7s linear infinite;
}
@keyframes timelineScheduleSpin { to { transform: rotate(360deg); } }

.timeline-empty-state {
  margin: 26px;
  padding: 28px;
  border: 1px dashed #cbd5e1;
  border-radius: 8px;
  background: #fff;
  color: #64748b;
  text-align: center;
  font-weight: 900;
}

.timeline-day-row {
  display: grid;
  grid-template-columns: 110px minmax(0, 1fr);
  width: 100%;
  min-width: 0;
  min-height: 186px;
  border-bottom: 1px solid #e5e7eb;
  background: #fff;
  overflow: hidden;
}

.timeline-day-label {
  position: sticky;
  right: 0;
  z-index: 5;
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: flex-start;
  gap: 5px;
  padding: 18px 20px;
  border-left: 1px solid #e5e7eb;
  background: #fff;
  color: #111827;
  overflow: visible;
}

.timeline-day-label strong {
  font-size: 14px;
  font-weight: 1000;
}

.timeline-day-label span {
  color: #64748b;
  font-size: 12px;
  font-weight: 800;
}

.timeline-day-label small {
  width: fit-content;
  padding: 2px 8px;
  border-radius: 999px;
  background: #dbeafe;
  color: #1d4ed8;
  font-size: 10px;
  font-weight: 1000;
}

.timeline-day-actions {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 8px;
}

.timeline-day-actions button {
  height: 28px;
  min-width: 28px;
  padding: 0 9px;
  border: 1px solid #bfdbfe;
  border-radius: 7px;
  background: #eff6ff;
  color: #1d4ed8;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  cursor: pointer;
}

.timeline-day-actions button:hover {
  background: #2563eb;
  color: #fff;
}

.timeline-day-actions .timeline-add-next-day-btn,
.timeline-add-outside {
  width: 28px;
  min-width: 28px;
  height: 28px;
  padding: 0;
  border: 0;
  border-radius: 8px;
  background: #e5e7eb;
  color: #64748b;
  font-size: 18px;
  font-weight: 1000;
  cursor: pointer;
}

.timeline-day-actions .timeline-add-next-day-btn:hover,
.timeline-add-outside:hover {
  background: #d1d5db;
  color: #475569;
}

.timeline-add-outside {
  position: absolute;
  left: -14px;
  bottom: 12px;
  z-index: 6;
  box-shadow: none;
}

.timeline-day-actions button svg,
.delete-all-day-btn svg {
  width: 15px;
  height: 15px;
  display: block;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.timeline-day-actions .timeline-delete-day-btn {
  width: 28px;
  min-width: 28px;
  padding: 0;
  display: inline-grid;
  place-items: center;
  border-color: #fecaca;
  background: #fef2f2;
  color: #dc2626;
}

.timeline-day-actions .timeline-delete-day-btn:hover {
  border-color: #dc2626;
  background: #dc2626;
  color: #fff;
}

.timeline-day-row.holiday-day .timeline-day-label {
  box-shadow: inset -4px 0 0 #881337;
}

.timeline-day-row.today-day .timeline-day-label {
  box-shadow: inset -4px 0 0 #2563eb;
}

.timeline-slots {
  width: 100%;
  max-width: 100%;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 22px 16px 24px;
  overflow-x: auto;
  overflow-y: hidden;
  scroll-snap-type: x proximity;
  background: #fff;
}

.timeline-slots::-webkit-scrollbar {
  height: 10px;
}

.timeline-slots::-webkit-scrollbar-track {
  background: #edf2f7;
  border-radius: 999px;
}

.timeline-slots::-webkit-scrollbar-thumb {
  background: #cbd5e1;
  border-radius: 999px;
}

.timeline-card {
  position: relative;
  flex: 0 0 148px;
  width: 148px;
  height: 154px;
  scroll-snap-align: start;
  border: 1px solid #93c5fd;
  border-radius: 12px;
  background: #bfdbfe;
  box-shadow: 0 6px 16px rgba(59, 130, 246, .12);
  cursor: pointer;
  transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
}

.timeline-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 12px 22px rgba(15, 23, 42, .12);
}

.timeline-delete-appointment-btn {
  position: absolute;
  z-index: 12;
  top: 8px;
  left: 8px;
  width: 27px;
  height: 27px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  color: #64748b;
  cursor: pointer;
  opacity: .7;
  transition: .16s ease;
}

.timeline-delete-appointment-btn svg { width: 14px; height: 14px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.timeline-card:hover .timeline-delete-appointment-btn { opacity: 1; }
.timeline-delete-appointment-btn:hover { border-color: transparent; background: transparent; color: #dc2626; transform: scale(1.08); }

.timeline-card.is-empty {
  border: 1px dashed #d1d5db;
  background: #f3f4f6;
  box-shadow: none;
}

.timeline-card.is-arrived {
  background: #bbf7d0;
  border-color: #86efac;
}

.timeline-card.is-follow {
  background: #eff6ff;
  border-color: #bfdbfe;
}

.timeline-card.is-canceled {
  background: #d50000;
  border-color: #b91c1c;
}

.timeline-card.is-no-answer {
  background: #ffcdd2;
  border-color: #fca5a5;
}

.timeline-card.is-debtor {
  background: #fff7ed;
  border-color: #fed7aa;
}

.timeline-card.is-creditor {
  background: #fff7f7;
  border-color: #fca5a5;
  box-shadow: 0 6px 16px rgba(220, 38, 38, .12);
}

.timeline-card.is-highlighted {
  border-color: #f59e0b;
  box-shadow: 0 0 0 3px rgba(245, 158, 11, .20), 0 12px 22px rgba(15, 23, 42, .12);
}

.timeline-time-chip {
  position: absolute;
  top: -13px;
  right: 50%;
  transform: translateX(50%);
  min-width: 64px;
  height: 28px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0 11px;
  border-radius: 6px 6px 3px 3px;
  background: #93c5fd;
  color: #1e3a8a;
  font-size: 12px;
  font-weight: 1000;
  box-shadow: none;
}

.timeline-card.is-empty .timeline-time-chip {
  min-width: 70px;
  height: 30px;
  background: #e2e8f0;
  color: #64748b;
  font-size: 13px;
  box-shadow: none;
}

.timeline-card.is-arrived .timeline-time-chip {
  background: #86efac;
  color: #14532d;
  box-shadow: none;
}

.timeline-card.is-canceled .timeline-time-chip {
  background: #b91c1c;
  color: #fff;
}

.timeline-card.is-no-answer .timeline-time-chip {
  background: #ffcdd2;
  color: #991b1b;
  box-shadow: none;
}

.timeline-card.is-follow .timeline-time-chip {
  background: #bbdefb;
  color: #1e40af;
  box-shadow: none;
}

.timeline-card-body,
.timeline-card-empty {
  height: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-start;
  gap: 3px;
  padding: 18px 10px 8px;
  text-align: center;
}

.timeline-card-body strong {
  min-height: 20px;
  max-width: 100%;
  overflow: hidden;
  color: #1e3a8a;
  font-size: 12px;
  font-weight: 1000;
  line-height: 1.65;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.timeline-card:has(.patient-avatar.level-problematic) .timeline-card-body strong {
  color: #dc2626;
}

.timeline-card-body span,
.timeline-card-body small {
  max-width: 100%;
  overflow: hidden;
  color: #1e40af;
  font-size: 10px;
  font-weight: 800;
  line-height: 1.65;
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  white-space: normal;
  text-overflow: ellipsis;
}

.timeline-card-body>span{min-height:26px}.timeline-card-body>small{min-height:16px}.timeline-avatar-hitbox{position:relative;z-index:4;width:52px;height:46px;display:grid;place-items:center;flex:0 0 46px;cursor:pointer}.timeline-avatar-hitbox .patient-avatar.has-crown::before{display:none!important}.timeline-avatar-hitbox:hover .patient-avatar{transform:scale(1.08)!important;filter:brightness(1.03)}.timeline-card-crown{position:absolute;z-index:8;top:-15px;left:13px;width:28px;height:28px;display:grid;place-items:center;color:#d4a72c;font-size:21px;font-weight:1000;line-height:1;text-shadow:0 1px 0 #fff,0 3px 7px rgba(146,64,14,.28);pointer-events:none}
.timeline-add-card{flex:0 0 148px!important;width:148px!important;background:#f3f4f6!important;border:1.5px dashed #d1d5db!important;box-shadow:none!important}.timeline-add-card:hover{border-color:#94a3b8!important;background:#e5e7eb!important;box-shadow:none!important}.timeline-add-card .timeline-time-chip{min-width:68px;background:#e2e8f0!important;color:#64748b!important;font-size:9px}.timeline-add-card .timeline-card-empty span{border-color:#d1d5db;background:#fff;color:#64748b;transition:.18s}.timeline-add-card:hover .timeline-card-empty span{transform:scale(1.06);background:#e2e8f0;color:#334155}.timeline-add-card .timeline-card-empty strong{color:#64748b;font-size:12px}.timeline-add-card:hover .timeline-card-empty strong{color:#334155}

.timeline-card-body small {
  color: #1e40af;
  -webkit-line-clamp: 1;
}

.timeline-status-label {
  max-width: 100%;
  overflow: hidden;
  padding: 2px 7px;
  border-radius: 999px;
  background: #dbeafe;
  color: #1e3a8a;
  font-size: 8px;
  font-style: normal;
  font-weight: 1000;
  line-height: 1.5;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.timeline-card.is-arrived .timeline-card-body strong,
.timeline-card.is-arrived .timeline-card-body span,
.timeline-card.is-arrived .timeline-card-body small,
.timeline-card.is-arrived .timeline-status-label,
.timeline-card.is-no-answer .timeline-card-body strong,
.timeline-card.is-no-answer .timeline-card-body span,
.timeline-card.is-no-answer .timeline-card-body small,
.timeline-card.is-no-answer .timeline-status-label,
.timeline-card.is-follow .timeline-card-body strong,
.timeline-card.is-follow .timeline-card-body span,
.timeline-card.is-follow .timeline-card-body small,
.timeline-card.is-follow .timeline-status-label,
.timeline-card.is-debtor .timeline-card-body strong,
.timeline-card.is-debtor .timeline-card-body span,
.timeline-card.is-debtor .timeline-card-body small,
.timeline-card.is-debtor .timeline-status-label,
.timeline-card.is-creditor .timeline-card-body strong,
.timeline-card.is-creditor .timeline-card-body span,
.timeline-card.is-creditor .timeline-card-body small,
.timeline-card.is-creditor .timeline-status-label {
  color: #1e293b;
}

.timeline-card.is-arrived .timeline-status-label,
.timeline-card.is-no-answer .timeline-status-label,
.timeline-card.is-follow .timeline-status-label,
.timeline-card.is-debtor .timeline-status-label,
.timeline-card.is-creditor .timeline-status-label {
  background: rgba(255, 255, 255, .58);
}

.timeline-card-empty span {
  width: auto;
  height: auto;
  display: grid;
  place-items: center;
  border: 0;
  border-radius: 0;
  background: transparent;
  color: #94a3b8;
  font-size: 22px;
  font-weight: 900;
  line-height: 1;
}

.timeline-card-empty strong {
  color: #94a3b8;
  font-size: 11px;
  font-weight: 900;
}

.timeline-modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 2147483645;
  display: grid;
  place-items: center;
  padding: 12px;
  background: rgba(15,23,42,.58);
  backdrop-filter: blur(5px);
}

.timeline-modal {
  width: min(1180px, 98vw);
  max-height: calc(100dvh - 24px);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 28px 80px rgba(15,23,42,.38);
  direction: rtl;
}

.timeline-modal-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  padding: 20px 22px;
  border-bottom: 1px solid #e2e8f0;
  background: #f8fafc;
}

.timeline-modal-header span {
  color: #2563eb;
  font-size: 12px;
  font-weight: 900;
}

.timeline-modal-header h3 {
  margin: 4px 0 0;
  color: #0f172a;
  font-size: 22px;
  font-weight: 1000;
}

.timeline-modal-header button {
  width: 36px;
  height: 36px;
  border: 0;
  border-radius: 50%;
  background: #e2e8f0;
  color: #475569;
  font-family: inherit;
  font-size: 24px;
  cursor: pointer;
}

.timeline-modal-body {
  min-height: 0;
  display: grid;
  gap: 14px;
  padding: 18px;
  overflow-x: hidden;
  overflow-y: scroll;
  overscroll-behavior: contain;
  scrollbar-gutter: stable;
  scrollbar-width: auto;
  scrollbar-color: #60a5fa #e8eef7;
  background: #fff;
}

.timeline-modal-body--wizard {
  align-content: start;
}

.timeline-wizard-steps {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 8px;
  padding: 4px;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: #f8fafc;
}

.timeline-wizard-step {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
  padding: 10px 12px;
  border: 1px solid transparent;
  border-radius: 11px;
  background: transparent;
  color: #64748b;
  text-align: right;
  cursor: pointer;
  font-family: inherit;
  transition: background .15s ease, border-color .15s ease, color .15s ease;
}

.timeline-wizard-step:hover {
  background: #fff;
  border-color: #dbeafe;
}

.timeline-wizard-step.active {
  background: #fff;
  border-color: #93c5fd;
  color: #0f172a;
  box-shadow: 0 4px 14px rgba(37, 99, 235, .08);
}

.timeline-wizard-step.done {
  color: #1d4ed8;
}

.timeline-wizard-step-index {
  width: 28px;
  height: 28px;
  flex: 0 0 28px;
  display: grid;
  place-items: center;
  border-radius: 999px;
  background: #e2e8f0;
  color: #475569;
  font-size: 12px;
  font-weight: 1000;
}

.timeline-wizard-step.active .timeline-wizard-step-index,
.timeline-wizard-step.done .timeline-wizard-step-index {
  background: #2563eb;
  color: #fff;
}

.timeline-wizard-step-copy {
  min-width: 0;
  display: grid;
  gap: 2px;
}

.timeline-wizard-step-copy strong {
  overflow: hidden;
  font-size: 12px;
  font-weight: 1000;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.timeline-wizard-step-copy small {
  overflow: hidden;
  color: #94a3b8;
  font-size: 10px;
  font-weight: 800;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.timeline-wizard-step.active .timeline-wizard-step-copy small {
  color: #64748b;
}

.timeline-wizard-panel {
  display: grid;
  gap: 14px;
  min-width: 0;
}

.timeline-wizard-description textarea {
  min-height: 180px;
}

.timeline-wizard-empty {
  padding: 28px 18px;
  border: 1px dashed #cbd5e1;
  border-radius: 12px;
  background: #f8fafc;
  color: #64748b;
  font-size: 13px;
  font-weight: 800;
  text-align: center;
  line-height: 1.8;
}

.timeline-sms-options--wizard {
  grid-template-columns: 1fr;
}

.timeline-sms-options--wizard > label {
  padding: 16px 18px;
}

.timeline-sms-options--wizard small {
  display: block !important;
}

.timeline-wizard-final-hint {
  margin: 0;
  color: #64748b;
  font-size: 12px;
  font-weight: 800;
  line-height: 1.8;
}

.timeline-modal-body::-webkit-scrollbar { width: 12px; }
.timeline-modal-body::-webkit-scrollbar-track { border-radius: 999px; background: #e8eef7; }
.timeline-modal-body::-webkit-scrollbar-thumb { border: 3px solid #e8eef7; border-radius: 999px; background: #60a5fa; }
.timeline-modal-body::-webkit-scrollbar-thumb:hover { background: #2563eb; }

.timeline-validation-alert {
  padding: 11px 13px;
  border: 1px solid #fecaca;
  border-radius: 10px;
  background: #fff7f7;
  color: #b91c1c;
  font-size: 12px;
  font-weight: 900;
  line-height: 1.8;
}

.timeline-form-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
}

.timeline-form-grid.compact {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.timeline-form-grid.service-grid {
  grid-template-columns: repeat(5, minmax(0, 1fr));
  padding: 14px;
  border: 1px solid #dbeafe;
  border-radius: 8px;
  background: #f8fbff;
}

.timeline-service-panel {
  min-width: 0;
  padding: 14px;
  border: 1px solid #dbeafe;
  border-radius: 8px;
  background: #f8fbff;
}

.timeline-service-panel .service-popup-header {
  margin-bottom: 12px;
}

.timeline-service-sections {
  display: grid;
  gap: 10px;
  margin-bottom: 12px;
  padding: 12px;
  border: 1px solid #dbeafe;
  border-radius: 10px;
  background: #fff;
}

.timeline-service-sections-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.timeline-service-sections-head strong { color: #1e3a8a; font-size: 13px; }
.timeline-service-sections-head small { color: #64748b; font-size: 10px; }
.timeline-service-section-options { display: flex; flex-wrap: wrap; gap: 8px; }
.timeline-service-section-options label {
  display: inline-flex;
  flex-direction: row!important;
  align-items: center;
  gap: 7px;
  min-height: 36px;
  padding: 7px 11px;
  border: 1px solid #cbd5e1;
  border-radius: 9px;
  background: #f8fafc;
  cursor: pointer;
}
.timeline-service-section-options label.active { border-color: #3b82f6; background: #eff6ff; color: #1d4ed8; }
.timeline-service-section-options input { width: 16px!important; height: 16px!important; accent-color: #2563eb; }
.timeline-service-section-options p { margin: 0; color: #64748b; font-size: 11px; }

.timeline-service-panel .referral-section {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.timeline-service-list {
  display: grid;
  gap: 10px;
  margin-bottom: 0;
}

.timeline-service-row {
  position: relative;
  display: grid;
  gap: 12px;
  padding: 14px;
  border: 1px solid #dbeafe;
  border-radius: 12px;
  background: #fff;
}

.timeline-service-row:focus-within { z-index: 20; border-color: #93c5fd; }
.timeline-service-row-new { animation: timelineServiceAdded 1.2s ease-out; }
@keyframes timelineServiceAdded {
  0% { border-color: #22c55e; background: #dcfce7; box-shadow: 0 0 0 5px rgba(34,197,94,.16); transform: translateY(5px); }
  45% { border-color: #4ade80; background: #f0fdf4; box-shadow: 0 0 0 3px rgba(34,197,94,.1); }
  100% { border-color: #dbeafe; background: #fff; box-shadow: none; transform: translateY(0); }
}
.timeline-service-row > header { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.timeline-service-row > header strong { color: #1e3a8a; font-size: 12px; }
.timeline-service-row > header button { width: 28px; height: 28px; border: 0; border-radius: 8px; background: #fee2e2; color: #dc2626; font-size: 18px; cursor: pointer; }
.timeline-service-fields { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 12px; align-items: start; }
.timeline-service-fields > label > span,
.timeline-service-tags > span { color: #475569; font-size: 10px; font-weight: 900; }
.timeline-service-fields select { height: 42px; }
.timeline-service-fields > label:has(.timeline-service-multiselect) { position: relative; z-index: 25; }
.timeline-service-multiselect { min-width: 0; min-height: 42px; color: #0f172a; font-family: inherit; font-size: 12px; direction: rtl; }
.timeline-service-multiselect .multiselect__select { right: auto; left: 1px; width: 38px; height: 40px; }
.timeline-service-multiselect .multiselect__tags { position: relative; min-height: 42px; display: flex; align-items: center; overflow: hidden; padding: 6px 10px 5px 40px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; text-align: right; }
.timeline-service-multiselect.multiselect--active .multiselect__tags { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
.timeline-modal .timeline-service-multiselect .multiselect__input,
.timeline-service-multiselect .multiselect__single,
.timeline-service-multiselect .multiselect__placeholder { width: 100%!important; min-width: 0!important; min-height: 24px!important; margin: 0!important; padding: 2px 0!important; border: 0!important; border-radius: 0!important; background: transparent!important; color: #334155!important; font-family: inherit!important; font-size: 12px!important; line-height: 20px!important; text-align: right!important; direction: rtl!important; box-shadow: none!important; }
.timeline-service-multiselect .multiselect__placeholder { color: #64748b!important; }
.timeline-service-multiselect:not(.multiselect--active) .multiselect__input { display: none!important; }
.timeline-service-multiselect.multiselect--active .multiselect__single { display: none!important; }
.timeline-service-multiselect .multiselect__single { overflow: hidden!important; text-overflow: ellipsis!important; white-space: nowrap!important; }
.timeline-service-multiselect .multiselect__content-wrapper { top: calc(100% + 6px); z-index: 120; max-height: 260px!important; overflow-x: hidden; overflow-y: auto; scrollbar-gutter: stable; scrollbar-width: auto; scrollbar-color: #60a5fa #eef2f7; border: 1px solid #bfdbfe; border-radius: 10px; background: #fff; box-shadow: 0 16px 38px rgba(15,23,42,.2); direction: rtl; text-align: right; }
.timeline-service-multiselect .multiselect__content-wrapper::-webkit-scrollbar { width: 10px; }
.timeline-service-multiselect .multiselect__content-wrapper::-webkit-scrollbar-track { background: #eef2f7; }
.timeline-service-multiselect .multiselect__content-wrapper::-webkit-scrollbar-thumb { border: 2px solid #eef2f7; border-radius: 999px; background: #60a5fa; }
.timeline-service-multiselect.multiselect--above .multiselect__content-wrapper { top: auto; bottom: calc(100% + 6px); }
.timeline-service-multiselect .multiselect__content { width: 100%; padding: 5px; }
.timeline-service-multiselect .multiselect__option { min-height: 40px; padding: 10px 12px; border-radius: 7px; color: #334155; font-size: 12px; font-weight: 800; text-align: right; }
.timeline-service-multiselect .multiselect__option--highlight,
.timeline-service-multiselect .multiselect__option--selected.multiselect__option--highlight { background: #eff6ff; color: #1d4ed8; }
.timeline-service-multiselect .multiselect__option--selected { background: #dbeafe; color: #1d4ed8; font-weight: 1000; }
.timeline-service-multiselect .multiselect__option::after { left: 10px; right: auto; background: transparent!important; color: inherit!important; font-size: 10px; }
.timeline-service-tags { display: grid; gap: 8px; padding-top: 2px; border-top: 1px dashed #e2e8f0; }
.timeline-service-tags small { color: #94a3b8; font-size: 10px; }
.timeline-tag-options { display: flex; flex-wrap: wrap; gap: 7px; }
.timeline-tag-options label { min-height: 32px; display: inline-flex; flex-direction: row!important; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid #e2e8f0; border-radius: 999px; background: #f8fafc; color: #64748b; cursor: pointer; }
.timeline-tag-options label.active { border-color: #86efac; background: #f0fdf4; color: #15803d; }
.timeline-tag-options input { width: 14px!important; height: 14px!important; min-height: 14px!important; padding: 0!important; accent-color: #16a34a; }
.timeline-service-details-toggle { width: 100%; min-height: 38px; display: flex; align-items: center; justify-content: space-between; padding: 0 12px; border: 1px solid #e2e8f0; border-radius: 9px; background: #f8fafc; color: #475569; font-family: inherit; font-weight: 900; cursor: pointer; }
.timeline-service-details-toggle.active { border-color: #bfdbfe; background: #eff6ff; color: #1d4ed8; }
.timeline-service-details { display: grid; gap: 12px; padding: 13px; border: 1px solid #dbeafe; border-radius: 10px; background: #f8fbff; }
.timeline-service-detail-grid { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 11px; align-items: end; }
.timeline-service-detail-grid label > span { color: #475569; font-size: 10px; }
.timeline-service-adjustment { display: grid; grid-template-columns: 1fr 38px; gap: 6px; }
.timeline-service-adjustment button { border: 0; border-radius: 8px; background: #dbeafe; color: #1d4ed8; font-size: 17px; cursor: pointer; }
.timeline-service-commission { grid-column: 1/-1; min-height: 36px; flex-direction: row!important; align-items: center; padding: 7px 10px; border-radius: 8px; background: #fff7ed; color: #c2410c!important; }
.timeline-service-commission input { width: 16px!important; height: 16px!important; min-height: 16px!important; padding: 0!important; accent-color: #f97316; }
.timeline-addon-box { overflow: hidden; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; }
.timeline-addon-toggle { width: 100%; min-height: 40px; display: flex; align-items: center; justify-content: space-between; padding: 0 12px; border: 0; background: #fff; color: #334155; font-family: inherit; font-weight: 900; cursor: pointer; }
.timeline-addon-toggle b { color: #64748b; font-size: 10px; }
.timeline-addon-toggle.active { background: #f0fdf4; color: #15803d; }
.timeline-addon-content { display: grid; gap: 9px; padding: 10px; border-top: 1px solid #e2e8f0; }
.timeline-addon-row { display: grid; grid-template-columns: 1.5fr .65fr .8fr 32px; gap: 8px; align-items: end; padding: 9px; border-radius: 9px; background: #f8fafc; }
.timeline-addon-row label > span { color: #64748b; font-size: 9px; }
.timeline-addon-remove { width: 32px; height: 38px; border: 0; border-radius: 8px; background: #fee2e2; color: #dc2626; font-size: 18px; cursor: pointer; }
.timeline-addon-add { min-height: 36px; border: 1px dashed #86efac; border-radius: 8px; background: #f0fdf4; color: #15803d; font-family: inherit; font-weight: 900; cursor: pointer; }

.timeline-service-list .service-item {
  padding: 10px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #fff;
}

.timeline-service-list .service-main-row,
.timeline-service-list .service-addon-row {
  flex-wrap: wrap;
}

.timeline-service-list .service-main-row .service-multiselect {
  flex: 1.25 1 210px;
  min-width: 210px;
}

.timeline-service-list .service-main-row .service-select {
  flex: 0 1 120px;
  min-width: 112px;
}

.timeline-service-list .cc-input {
  flex: 0 0 118px;
}

.timeline-service-panel .pay-score-btn {
  font-size: 10px;
  font-weight: 900;
}

@media(max-width:800px) {
  .timeline-service-fields { grid-template-columns: 1fr; }
  .timeline-service-sections-head { align-items: flex-start; flex-direction: column; }
  .timeline-service-detail-grid,.timeline-addon-row { grid-template-columns: 1fr; }
  .timeline-addon-remove { width: 100%; }
}

.timeline-modal label,
.timeline-wide-field {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 7px;
  color: #334155;
  font-size: 12px;
  font-weight: 900;
}

.timeline-modal input,
.timeline-modal select,
.timeline-modal textarea,
.timeline-modal-input {
  width: 100%;
  min-width: 0;
  min-height: 38px;
  box-sizing: border-box;
  padding: 0 12px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #fff;
  color: #0f172a;
  font-family: inherit;
  font-size: 13px;
  direction: rtl;
  text-align: right;
  outline: none;
}

.timeline-modal textarea {
  min-height: 82px;
  padding: 10px 12px;
  resize: vertical;
  text-align: right;
  line-height: 1.8;
}

.timeline-modal input:focus,
.timeline-modal select:focus,
.timeline-modal textarea:focus,
.timeline-modal-input:focus {
  border-color: #2563eb;
  box-shadow: 0 0 0 3px rgba(37,99,235,.12);
}

.timeline-field-error {
  color: #b91c1c !important;
}

.timeline-field-error input,
.timeline-field-error select,
.timeline-field-error textarea,
.timeline-field-error .timeline-modal-input,
.timeline-field-error .multiselect__tags {
  border-color: #ef4444 !important;
  background: #fff7f7 !important;
}

.timeline-error-text {
  color: #dc2626;
  font-size: 11px;
  font-weight: 900;
  line-height: 1.6;
}

.timeline-modal input:disabled {
  background: #f1f5f9;
  color: #64748b;
}

.timeline-form-grid.patient-search-open{position:relative;z-index:500}.timeline-patient-search-field{position:relative;z-index:510}.timeline-patient-results{position:absolute;z-index:520;top:calc(100% + 7px);right:0;left:0;max-height:310px;overflow:auto;padding:7px;border:1px solid #dbeafe;border-radius:14px;background:#fff;box-shadow:0 18px 45px rgba(15,23,42,.2)}.timeline-patient-result{width:100%;display:flex;align-items:center;gap:11px;padding:9px;border:0;border-radius:11px;background:#fff;color:#0f172a;font-family:inherit;text-align:right;cursor:pointer}.timeline-patient-result:hover{background:#eff6ff}.timeline-patient-result-info{min-width:0;flex:1;display:flex;flex-direction:column;gap:3px}.timeline-patient-result-info strong{overflow:hidden;font-size:13px;font-weight:1000;text-overflow:ellipsis;white-space:nowrap}.timeline-patient-result-info small{color:#64748b;font-size:10px;font-weight:800}.timeline-patient-result-info small b{padding:0 3px;color:#cbd5e1}.timeline-patient-result em{flex:0 0 auto;padding:3px 7px;border-radius:999px;background:#f1f5f9;color:#64748b;font-size:9px;font-style:normal;font-weight:1000}.timeline-patient-result em.level-problematic{background:#fee2e2;color:#dc2626}.timeline-patient-result em.level-blue{background:#dbeafe;color:#2563eb}.timeline-patient-result em.level-gold{background:#fef3c7;color:#a16207}.timeline-patient-search-state{padding:18px;color:#64748b;font-size:12px;font-weight:800;text-align:center}
.appointment-patient-name:has(.table-patient-results),.appointment-patient-phone:has(.table-patient-results){position:relative;z-index:600}.main-schedule-table tbody tr.data-row:has(.table-patient-results),.main-schedule-table tbody tr.data-row>td:has(.table-patient-results){position:relative;z-index:599;overflow:visible!important}.table-patient-results{top:calc(100% + 5px);right:0;left:auto;width:min(390px,80vw);max-height:280px;text-align:right}.table-patient-results .timeline-patient-result{min-height:54px}.table-patient-results .timeline-patient-result-info strong{font-size:12px}
.timeline-quick-team{position:relative;z-index:1;display:grid;grid-template-columns:1.35fr 1fr;gap:14px;padding:18px;border:1px solid #dbeafe;border-radius:16px;background:linear-gradient(135deg,#f8fbff,#f0fdf4)}.timeline-quick-team label{min-width:0;display:flex;flex-direction:column;gap:8px;color:#334155;font-size:12px;font-weight:1000}.timeline-quick-team select{width:100%;height:42px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;font-family:inherit}.timeline-sms-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.timeline-sms-options>label{display:flex;align-items:center;gap:11px;padding:13px 14px;border:1px solid #e2e8f0;border-radius:13px;background:#fff;cursor:pointer;transition:.18s}.timeline-sms-options>label:hover,.timeline-sms-options>label.active{border-color:#60a5fa;background:#eff6ff;box-shadow:0 5px 14px rgba(37,99,235,.08)}.timeline-sms-options input{width:18px!important;height:18px!important;flex:0 0 18px;accent-color:#2563eb}.timeline-sms-options span{display:flex;flex-direction:column;gap:3px}.timeline-sms-options b{color:#1e293b;font-size:12px}.timeline-sms-options small{color:#64748b;font-size:10px;font-weight:700}@media(max-width:700px){.timeline-quick-team,.timeline-sms-options{grid-template-columns:1fr}}
.timeline-doctor-multiselect{position:relative;z-index:80;min-height:44px;color:#1e293b;font-family:inherit;font-size:12px;direction:rtl}.timeline-doctor-multiselect .multiselect__select{right:auto;left:1px;width:38px;height:42px}.timeline-doctor-multiselect .multiselect__tags{min-height:44px;display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:6px 10px 5px 40px;border:1px solid #cbd5e1;border-radius:11px;background:#fff;text-align:right}.timeline-doctor-multiselect.multiselect--active .multiselect__tags{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.12)}.timeline-doctor-multiselect .multiselect__tag{display:inline-flex;align-items:center;gap:6px;margin:0;padding:6px 9px 6px 27px;border-radius:8px;background:#dbeafe;color:#1d4ed8;font-size:11px;font-weight:900;line-height:1.2}.timeline-doctor-multiselect .multiselect__tag-icon{right:auto;left:0;width:24px;border-radius:8px 0 0 8px}.timeline-doctor-multiselect .multiselect__tag-icon::after{color:#1d4ed8}.timeline-doctor-multiselect .multiselect__tag-icon:hover{background:#bfdbfe}.timeline-doctor-multiselect .multiselect__input,.timeline-doctor-multiselect .multiselect__placeholder{width:auto!important;min-width:150px!important;height:28px!important;min-height:28px!important;margin:0!important;padding:4px 2px!important;border:0!important;background:transparent!important;color:#64748b!important;font-family:inherit!important;font-size:11px!important;text-align:right!important;direction:rtl!important;box-shadow:none!important}.timeline-doctor-multiselect .multiselect__content-wrapper{top:calc(100% + 6px);max-height:230px!important;overflow:auto;border:1px solid #dbeafe;border-radius:11px;background:#fff;box-shadow:0 16px 38px rgba(15,23,42,.18);direction:rtl;text-align:right}.timeline-doctor-multiselect .multiselect__content{width:100%;padding:5px}.timeline-doctor-multiselect .multiselect__option{min-height:40px;padding:10px 12px;border-radius:8px;color:#334155;font-size:12px;font-weight:800;text-align:right}.timeline-doctor-multiselect .multiselect__option--highlight,.timeline-doctor-multiselect .multiselect__option--selected.multiselect__option--highlight{background:#eff6ff;color:#1d4ed8}.timeline-doctor-multiselect .multiselect__option--selected{background:#dbeafe;color:#1d4ed8;font-weight:1000}.timeline-doctor-multiselect .multiselect__option::after{left:10px;right:auto;background:transparent!important;color:inherit!important;font-size:10px}
.timeline-doctor-multiselect .multiselect__tags{min-height:46px!important;display:flex!important;align-items:center!important;gap:6px!important;flex-wrap:wrap!important;padding:6px 10px 6px 42px!important;overflow:visible!important}
.timeline-doctor-multiselect .multiselect__tags-wrap{display:flex!important;align-items:center!important;gap:6px!important;flex-wrap:wrap!important;min-width:0!important}
.timeline-doctor-multiselect .multiselect__tag{position:relative!important;max-width:calc(100% - 8px)!important;margin:0!important;padding:7px 10px 7px 28px!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important;line-height:1.2!important}
.timeline-doctor-multiselect .multiselect__input,.timeline-doctor-multiselect .multiselect__placeholder{position:static!important;width:auto!important;min-width:0!important;max-width:100%!important;height:26px!important;min-height:26px!important;margin:0!important;padding:3px 2px!important;line-height:20px!important;text-align:right!important;direction:rtl!important;box-shadow:none!important}
.timeline-doctor-multiselect .multiselect__single{position:static!important;margin:0!important;text-align:right!important}

.timeline-wide-field {
  display: flex;
}

/* تاریخ نوبت در سربرگ فرم تایم‌لاین درشت و خوانا. */
.timeline-modal-header .timeline-modal-date {
  display: inline-flex;
  align-items: center;
  min-height: 34px;
  padding: 4px 14px;
  border: 1px solid #bfdbfe;
  border-radius: 999px;
  background: #eff6ff;
  color: #1d4ed8;
  font-size: 16px;
  font-weight: 1000;
}

/* هر خدمت یک کارت جدا با شماره، نام خدمت و پزشک/مشاورش در سربرگ. */
.timeline-modal .timeline-service-list { gap: 16px; }
.timeline-modal .timeline-service-row {
  padding: 0 0 14px;
  overflow: visible;
  border: 1px solid #c7d7f2;
  border-right: 4px solid #2563eb;
  border-radius: 14px;
  box-shadow: 0 6px 18px rgba(15, 23, 42, .06);
}
.timeline-modal .timeline-service-row:nth-child(even) { border-right-color: #0d9488; }
.timeline-modal .timeline-service-row > :not(header) { width: auto; margin: 0 14px; }
.timeline-modal .timeline-service-row > header {
  justify-content: flex-start;
  padding: 10px 14px;
  border-bottom: 1px solid #e2e8f0;
  border-radius: 10px 10px 0 0;
  background: linear-gradient(135deg, #f8fbff, #f1f5f9);
}
.timeline-modal .timeline-service-row > header > button { margin-right: auto; }
.timeline-service-index {
  width: 28px;
  height: 28px;
  flex: 0 0 28px;
  display: grid;
  place-items: center;
  border-radius: 9px;
  background: #2563eb;
  color: #fff;
  font-size: 13px;
  font-weight: 1000;
}
.timeline-service-row:nth-child(even) .timeline-service-index { background: #0d9488; }
.timeline-service-heading { min-width: 0; display: grid; gap: 2px; }
.timeline-service-heading strong { overflow: hidden; color: #0f172a !important; font-size: 13px !important; text-overflow: ellipsis; white-space: nowrap; }
.timeline-service-heading small { overflow: hidden; color: #64748b; font-size: 10px; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }

.timeline-description-field textarea { min-height: 64px; resize: vertical; }

/* تیک‌های پیامک در انتهای فرم، کوچک و کنار هم. */
.timeline-waiting-slot-check {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin-top: 8px;
  padding: 6px 10px;
  border: 1px solid #fde047;
  border-radius: 10px;
  background: #fefce8;
  color: #854d0e;
  font-size: 12px;
  font-weight: 800;
  cursor: pointer;
  width: fit-content;
}
.timeline-waiting-slot-check input {
  width: 16px !important;
  height: 16px !important;
  min-height: 16px !important;
  margin: 0;
  accent-color: #eab308;
}
.timeline-sms-options > label.disabled {
  opacity: .55;
  pointer-events: none;
}

.timeline-modal .timeline-sms-options--compact { display: flex; flex-wrap: wrap; gap: 8px; }
.timeline-modal .timeline-sms-options--compact > label {
  flex-direction: row;
  align-items: center;
  gap: 7px;
  padding: 7px 11px;
  border-radius: 10px;
  box-shadow: none;
}
.timeline-modal .timeline-sms-options--compact input { width: 16px !important; height: 16px !important; min-height: 16px !important; flex: 0 0 16px; margin: 0; }
.timeline-modal .timeline-sms-options--compact span { flex-direction: row; }
.timeline-modal .timeline-sms-options--compact b { font-size: 11px; }
.timeline-modal .timeline-sms-options--compact small { display: none; }

.timeline-modal-footer {
  display: flex;
  justify-content: flex-end;
  gap: 9px;
  padding: 14px 18px;
  border-top: 1px solid #e2e8f0;
  background: #f8fafc;
}

.timeline-modal-footer--wizard {
  flex-wrap: wrap;
}

.timeline-modal-footer button {
  min-width: 110px;
  height: 40px;
  border: 0;
  border-radius: 8px;
  font-family: inherit;
  font-weight: 900;
  cursor: pointer;
}

.timeline-modal-cancel {
  background: #e2e8f0;
  color: #334155;
}

.timeline-modal-nav {
  background: #e2e8f0;
  color: #1e293b;
}

.timeline-modal-nav--primary {
  background: #0f172a;
  color: #fff;
}

.timeline-modal-skip {
  background: #fff;
  color: #475569;
  border: 1px solid #cbd5e1 !important;
}

.timeline-modal-save {
  background: #2563eb;
  color: #fff;
}

@media (max-width: 760px) {
  .appointment-view-switch {
    width: 100%;
  }

  .appointment-view-switch button {
    min-width: 0;
    flex: 1;
  }

  .timeline-wizard-steps {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .timeline-wizard-step-copy small {
    display: none;
  }

  .timeline-modal-footer--wizard {
    justify-content: stretch;
  }

  .timeline-modal-footer--wizard button {
    flex: 1 1 calc(50% - 9px);
    min-width: 0;
  }

  .timeline-day-row {
    grid-template-columns: 92px minmax(0, 1fr);
  }

  .timeline-day-label {
    padding: 14px 12px;
  }

  .timeline-card {
    flex-basis: 134px;
    width: 134px;
  }

  .timeline-form-grid,
  .timeline-form-grid.compact,
  .timeline-form-grid.service-grid {
    grid-template-columns: 1fr;
  }

  .timeline-service-panel .referral-section {
    grid-template-columns: 1fr;
  }

  .timeline-modal {
    max-height: 96vh;
    border-radius: 14px;
  }
}

/* باید بالاتر از timeline-modal-overlay (2147483645) بماند؛ وگرنه خطای ذخیره پشت مودال می‌ماند. */
.swal2-container {
  z-index: 2147483647 !important;
}
.sms-queue-overlay{position:fixed;inset:0;z-index:1000001;display:grid;place-items:center;padding:20px;background:rgba(15,23,42,.62);backdrop-filter:blur(5px)}.sms-queue-modal{width:min(590px,96vw);overflow:hidden;border-radius:23px;background:#f8fafc;box-shadow:0 28px 80px rgba(15,23,42,.42);direction:rtl}.sms-queue-modal>header{display:flex;align-items:flex-start;justify-content:space-between;padding:22px 24px;background:linear-gradient(135deg,#eff6ff,#ecfdf5);border-bottom:1px solid #dbeafe}.sms-queue-modal header span{font-size:11px;font-weight:900;color:#2563eb}.sms-queue-modal header h3{margin:4px 0;color:#0f172a;font-size:21px}.sms-queue-modal header p{margin:0;color:#64748b;font-size:12px}.sms-queue-modal header button{width:36px;height:36px;border:0;border-radius:50%;background:#fff;color:#64748b;font-size:25px;cursor:pointer}.sms-queue-confirm{display:flex;align-items:center;gap:13px;margin:20px;padding:18px;border:1px solid #bfdbfe;border-radius:16px;background:linear-gradient(135deg,#eff6ff,#f0fdfa)}.sms-queue-confirm>span{display:grid;flex:0 0 45px;width:45px;height:45px;place-items:center;border-radius:14px;background:#dbeafe;color:#2563eb;font-size:22px}.sms-queue-confirm div{display:grid;gap:5px}.sms-queue-confirm strong{color:#1e3a8a;font-size:14px}.sms-queue-confirm p{display:flex;gap:7px;margin:0}.sms-queue-confirm p b{padding:4px 8px;border-radius:99px;background:#fff;color:#2563eb;font-size:10px}.sms-queue-confirm small{color:#475569;font-size:11px;font-weight:700}.sms-queue-progress{height:7px;background:#dbeafe}.sms-queue-progress span{display:block;height:100%;border-radius:0 0 0 8px;background:linear-gradient(90deg,#2563eb,#22c55e);transition:width .35s ease}.sms-queue-list{display:grid;gap:9px;max-height:340px;overflow:auto;padding:18px}.sms-queue-item{display:flex;align-items:center;gap:11px;padding:12px;border:1px solid #e2e8f0;border-radius:13px;background:#fff}.sms-queue-state{display:grid;flex:0 0 26px;width:26px;height:26px;place-items:center;border-radius:50%;background:#e2e8f0;color:#64748b;font-weight:1000}.sms-queue-item div{display:grid;gap:2px}.sms-queue-item strong{color:#1e293b;font-size:12px}.sms-queue-item small{color:#64748b;font-size:10px}.sms-queue-item em{font-size:10px;font-style:normal;font-weight:800}.sms-queue-item.sending{border-color:#93c5fd;background:#eff6ff}.sms-queue-item.sending .sms-queue-state{background:#2563eb;color:#fff}.sms-queue-item.sent{border-color:#86efac;background:#f0fdf4}.sms-queue-item.sent .sms-queue-state{background:#16a34a;color:#fff}.sms-queue-item.sent em{color:#15803d}.sms-queue-item.failed{border-color:#fecaca;background:#fff7f7}.sms-queue-item.failed .sms-queue-state{background:#dc2626;color:#fff}.sms-queue-item.failed em{color:#b91c1c}.sms-queue-modal>footer{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px 18px;border-top:1px solid #e2e8f0;background:#fff;color:#64748b;font-size:11px;font-weight:700}.sms-queue-modal>footer div{display:flex;gap:8px}.sms-queue-modal>footer .error{color:#b45309}.sms-queue-modal>footer button{padding:10px 17px;border:0;border-radius:10px;background:#2563eb;color:#fff;font:900 11px inherit;cursor:pointer}.sms-queue-modal>footer .sms-queue-cancel{background:#e2e8f0;color:#475569}.sms-queue-modal>footer button:disabled{opacity:.55;cursor:not-allowed}
.completion-sms-overlay{position:fixed;inset:0;z-index:1000000;display:grid;place-items:center;padding:20px;background:rgba(15,23,42,.6);backdrop-filter:blur(5px)}.completion-sms-modal{width:min(680px,96vw);overflow:hidden;border-radius:24px;background:#f8fafc;box-shadow:0 28px 80px rgba(15,23,42,.4);direction:rtl}.completion-sms-modal>header{display:flex;justify-content:space-between;align-items:flex-start;padding:22px 24px;background:linear-gradient(135deg,#eff6ff,#ecfdf5);border-bottom:1px solid #dbeafe}.completion-sms-modal header span{font-size:11px;font-weight:900;color:#2563eb}.completion-sms-modal header h3{margin:4px 0;font-size:22px;color:#0f172a}.completion-sms-modal header p{margin:0;color:#64748b;font-size:13px}.completion-sms-modal header button{width:36px;height:36px;border:0;border-radius:50%;background:#fff;color:#64748b;font-size:25px;cursor:pointer}.completion-sms-list{display:grid;gap:10px;padding:18px}.completion-sms-empty{display:flex;align-items:center;gap:13px;margin:18px;padding:18px;border:1px dashed #93c5fd;border-radius:16px;background:linear-gradient(135deg,#eff6ff,#f0fdfa)}.completion-sms-empty-icon{display:grid;flex:0 0 42px;width:42px;height:42px;place-items:center;border-radius:13px;background:#dbeafe;color:#2563eb;font-size:21px}.completion-sms-empty div{display:grid;gap:3px;flex:1}.completion-sms-empty strong{color:#1e3a8a;font-size:14px}.completion-sms-empty p{margin:0;color:#64748b;font-size:11px;line-height:1.8}.completion-sms-empty button{display:flex;align-items:center;gap:7px;padding:10px 13px;border:0;border-radius:10px;background:#2563eb;color:#fff;font:900 11px inherit;cursor:pointer;box-shadow:0 5px 12px rgba(37,99,235,.2);transition:.18s}.completion-sms-empty button:hover{background:#1d4ed8;transform:translateY(-1px)}.completion-sms-card{position:relative;display:flex;align-items:center;gap:12px;padding:14px;border:2px solid #e2e8f0;border-radius:15px;background:#fff;cursor:pointer;transition:.18s}.completion-sms-card:hover{border-color:#93c5fd;transform:translateY(-1px)}.completion-sms-card.sent{border-color:#4ade80;background:#f0fdf4;cursor:default}.completion-sms-card.failed{border-color:#fca5a5;background:#fff7f7}.completion-sms-card input{width:18px;height:18px;accent-color:#2563eb}.completion-sms-card-icon{font-size:25px}.completion-sms-card-content{display:flex;flex-direction:column;gap:3px;flex:1}.completion-sms-card-content strong{color:#1e293b;font-size:14px}.completion-sms-card-content small{color:#64748b}.completion-sms-card-content em{color:#15803d;font-style:normal;font-size:11px;font-weight:900}.completion-sms-card-content em.error{color:#dc2626}.completion-sms-success{width:21px;height:21px;display:grid;place-items:center;border-radius:50%;background:#22c55e;color:#fff;font-weight:900}.completion-referral-info{margin:0 18px 15px;padding:10px 12px;border-radius:10px;background:#fef3c7;color:#92400e;font-size:12px;font-weight:800}.completion-sms-modal>footer{display:flex;justify-content:flex-end;gap:9px;padding:14px 18px;border-top:1px solid #e2e8f0;background:#fff}.completion-sms-modal footer button{padding:10px 17px;border:0;border-radius:10px;font-family:inherit;font-weight:900;cursor:pointer}.completion-sms-cancel{background:#e2e8f0;color:#475569}.completion-sms-send{background:#2563eb;color:#fff}.completion-sms-send:disabled{opacity:.55;cursor:not-allowed}
.tracking-modal-overlay{position:fixed;inset:0;z-index:1000000;display:grid;place-items:center;padding:20px;background:rgba(15,23,42,.58);backdrop-filter:blur(5px)}.tracking-modal{width:min(720px,96vw);overflow:hidden;border-radius:22px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.38);direction:rtl}.tracking-modal>header{display:flex;align-items:flex-start;justify-content:space-between;padding:22px 24px;background:#f8fafc;border-bottom:1px solid #e2e8f0}.tracking-modal header span{color:#2563eb;font-size:11px;font-weight:900}.tracking-modal header h3{margin:4px 0;color:#0f172a;font-size:21px}.tracking-modal header p{margin:0;color:#64748b;font-size:13px}.tracking-modal header button{width:34px;height:34px;border:0;border-radius:50%;background:#e2e8f0;color:#475569;font-size:24px;cursor:pointer}.tracking-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;padding:18px}.tracking-grid article{min-height:92px;display:flex;flex-direction:column;justify-content:center;gap:8px;padding:14px;border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc}.tracking-grid article small{color:#64748b;font-size:12px;font-weight:800}.tracking-grid article strong{color:#0f172a;font-size:18px}.tracking-grid article.late{border-color:#fecaca;background:#fff7f7}.tracking-grid article.late strong{color:#b91c1c}.tracking-grid article.good{border-color:#bbf7d0;background:#f0fdf4}.tracking-grid article.good strong{color:#15803d}@media(max-width:700px){.tracking-grid{grid-template-columns:1fr}.tracking-modal>header{padding:18px}}
.tracking-time-value{width:fit-content;padding:0;border:0;background:transparent;color:#0f172a;font-family:inherit;font-size:18px;font-weight:1000;line-height:1.4;cursor:pointer}.tracking-time-value:hover{color:#2563eb;text-decoration:underline;text-underline-offset:4px}.tracking-edit-panel{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin:0 18px 18px;padding:14px;border:1px solid #bfdbfe;border-radius:14px;background:#eff6ff}.tracking-edit-panel label{display:flex;flex-direction:column;gap:7px;color:#1e40af;font-size:12px;font-weight:900}.tracking-edit-panel input{width:150px;height:40px;border:1px solid #93c5fd;border-radius:10px;background:#fff;color:#0f172a;font-family:Tahoma,sans-serif;font-size:16px;font-weight:900;text-align:center;direction:ltr}.tracking-edit-panel div{display:flex;gap:8px}.tracking-edit-panel button{height:38px;padding:0 14px;border:0;border-radius:10px;font-family:inherit;font-weight:900;cursor:pointer}.tracking-edit-cancel{background:#dbeafe;color:#1e40af}.tracking-edit-save{background:#2563eb;color:#fff}.tracking-edit-save:disabled{opacity:.55;cursor:not-allowed}
.tracking-financial-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;padding:0 18px 12px}.tracking-financial-grid article{min-height:82px;display:flex;flex-direction:column;justify-content:center;gap:7px;padding:13px;border:1px solid #d1fae5;border-radius:13px;background:#f0fdf4}.tracking-financial-grid small{color:#047857;font-size:11px;font-weight:900}.tracking-financial-grid strong{color:#064e3b;font-size:15px;font-weight:1000}.tracking-financial-grid article.is-awaiting{border-style:dashed;border-color:#e2e8f0;background:#f8fafc}.tracking-financial-grid article.is-awaiting small{color:#64748b}.tracking-financial-grid article.is-awaiting strong{color:#94a3b8;font-weight:900}.tracking-referrer{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:0 18px 12px;padding:13px 14px;border:1px solid #fde68a;border-radius:13px;background:#fffbeb}.tracking-referrer-identity{display:flex;align-items:center;gap:8px;min-width:0}.tracking-referrer small{color:#92400e;font-size:11px;font-weight:900}.tracking-referrer strong{color:#78350f;font-size:14px;font-weight:1000}.tracking-referrer em{padding:2px 8px;border-radius:99px;background:#fef3c7;color:#92400e;font-size:10px;font-style:normal;font-weight:900}.tracking-referrer p{margin:0;color:#92400e;font-size:12px;font-weight:800;line-height:1.8;text-align:right}.tracking-commission-note{margin:0 18px 18px;padding:12px 14px;border:1px dashed #fcd34d;border-radius:13px;background:#fffbeb;color:#92400e;font-size:12px;font-weight:800;line-height:1.9}@media(max-width:900px){.tracking-financial-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:700px){.tracking-financial-grid{grid-template-columns:1fr}.tracking-referrer{align-items:flex-start;flex-direction:column}.tracking-referrer p{text-align:right}}
.payment-link-overlay{position:fixed;inset:0;z-index:1000000;display:grid;place-items:center;padding:20px;background:rgba(15,23,42,.58);backdrop-filter:blur(5px)}.payment-link-modal{width:min(680px,96vw);overflow:hidden;border-radius:22px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.38);direction:rtl}.payment-link-modal>header{display:flex;align-items:flex-start;justify-content:space-between;padding:22px 24px;background:#f8fafc;border-bottom:1px solid #e2e8f0}.payment-link-modal header span{color:#2563eb;font-size:11px;font-weight:900}.payment-link-modal header h3{margin:4px 0;color:#0f172a;font-size:21px}.payment-link-modal header p{margin:0;color:#64748b;font-size:13px}.payment-link-modal header button{width:34px;height:34px;border:0;border-radius:50%;background:#e2e8f0;color:#475569;font-size:24px;cursor:pointer}.payment-link-body{display:grid;gap:13px;padding:18px}.payment-link-body label{display:flex;flex-direction:column;gap:7px;color:#334155;font-size:12px;font-weight:900}.payment-link-body input{direction:ltr;text-align:left;border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc;color:#0f172a;font-family:Tahoma,sans-serif;font-size:13px}.payment-link-meta{display:flex;gap:10px;flex-wrap:wrap;color:#475569;font-size:12px}.payment-link-meta span{padding:8px 10px;border-radius:10px;background:#f1f5f9}.payment-link-modal footer{display:flex;justify-content:flex-end;gap:9px;padding:14px 18px;border-top:1px solid #e2e8f0;background:#fff}.payment-link-modal footer button{padding:10px 16px;border:0;border-radius:10px;font-family:inherit;font-weight:900;cursor:pointer}.payment-copy-btn{background:#e2e8f0;color:#334155}.payment-send-btn{background:#2563eb;color:#fff}.payment-send-btn:disabled{opacity:.55;cursor:not-allowed}

* {
  box-sizing: border-box;
}

.time-page {
  --appointment-toolbar-height: 58px;
  position: relative;
  min-height: 320px;
  direction: rtl;
  font-family: "Vazir", sans-serif;
  padding: 10px;
  padding-bottom: 80px;
  background: transparent;
  overflow: visible;
}

.time-page.table-view-active {
  --table-shell-bottom-gap: 78px;
  display: flex;
  flex-direction: column;
  box-sizing: border-box;
  /* شل #app/.page-container در حالت جدول padding/margin افقی (و عمودی) صفر است → پر کردن viewport */
  height: 100dvh;
  max-height: 100dvh;
  min-height: 320px;
  width: 100%;
  max-width: none;
  margin: 0;
  /* جدول لب‌به‌لب viewport (RTL: راست=شروع، چپ=پایان)؛ فاصلهٔ کناری فقط روی نوار ابزار بماند. */
  padding: 0 0 var(--table-shell-bottom-gap);
  overflow: hidden;
}

/* فقط وقتی نوبت‌دهی واقعاً فعال است — Time با v-show در DOM می‌ماند. */
html:has(#app.booking-page-active .time-page.table-view-active),
body:has(#app.booking-page-active .time-page.table-view-active) {
  overflow-x: hidden;
}

/* کمربند ایمنی: padding/margin شل #app فقط روی صفحهٔ فعال نوبت‌دهی صفر شود.
   Mount دیگر تودرتو نیست (#app-mount)؛ وابستگی به booking-page-active لازم است
   تا بعد از خروج از نوبت‌دهی منوی صفحات دیگر نشکند. */
#app.booking-page-active:has(.time-page.table-view-active) {
  padding: 0 !important;
}

#app.booking-page-active:has(.time-page.table-view-active) .page-container {
  margin: 0 !important;
  padding: 0 !important;
}

.appointment-patient-name {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-width: 0;
  width: 100%;
  height: 100%;
  min-height: 36px;
  box-sizing: border-box;
}

/* پیش‌نمایش ظریف عکس بیمار فقط در صفحه نوبت‌دهی */
.time-page .appointment-patient-name .patient-avatar,
.time-page .timeline-card-body .patient-avatar {
  position: relative;
  z-index: 3;
  transform-origin: center;
  transition: transform .24s cubic-bezier(.2, .8, .2, 1), box-shadow .24s ease, filter .24s ease;
  will-change: transform;
}
.time-page .appointment-patient-name .patient-avatar {
  margin-inline-end: 2px;
  margin-inline-start: 6px;
}
.time-page .main-schedule-table td:has(.appointment-patient-name) {
  padding-inline-start: 8px !important;
}

.main-schedule-table td:has(.appointment-patient-name),
.main-schedule-table .appointment-patient-name {
  overflow: visible !important;
}

.main-schedule-table tr:has(.patient-avatar:hover),
.main-schedule-table td:has(.patient-avatar:hover) {
  position: relative;
  z-index: 1000 !important;
  overflow: visible !important;
}

.main-schedule-table tbody tr.data-row:has(.patient-avatar:hover) > td {
  position: relative;
  z-index: 1;
  overflow: visible !important;
}

.main-schedule-table tbody tr.data-row:has(.patient-avatar:hover) > td:has(.patient-avatar:hover) {
  z-index: 1001 !important;
}

/* پیام خوانده‌نشده باید بالای پس‌زمینهٔ سلول‌ها و ردیف‌های کناری دیده شود. */
.main-schedule-table tbody tr.data-row:has(.doctor-note-trigger.unread-note) {
  position: relative;
  z-index: 2;
}

.main-schedule-table tbody tr.data-row > td.desc-col:has(.doctor-note-trigger.unread-note) {
  z-index: 60;
  overflow: visible !important;
}

.description-with-doctor-note:has(.doctor-note-trigger.unread-note) {
  position: relative;
  z-index: 1;
  overflow: visible;
}

.doctor-note-trigger.unread-note {
  z-index: 2;
  overflow: visible;
  isolation: isolate;
}

.doctor-note-trigger.unread-note::after {
  content: '';
  position: absolute;
  inset: -7px;
  border: 2px solid rgba(220, 38, 38, .75);
  border-radius: 13px;
  pointer-events: none;
  animation: doctorNoteRingPulse 1s ease-out infinite;
}

@keyframes doctorNoteRingPulse {
  0% { transform: scale(.9); opacity: .9; }
  80%, 100% { transform: scale(1.2); opacity: 0; }
}

.time-page .appointment-patient-name .patient-avatar:hover {
  transform: none !important;
  filter: none;
}

.time-page .timeline-card-body .patient-avatar:hover {
  transform: scale(1.08) !important;
  filter: brightness(1.03);
}

@media (prefers-reduced-motion: reduce) {
  .time-page .patient-avatar { transition: none !important; }
}

.appointment-avatar-preview {
  --avatar-preview-color: #94a3b8;
  --avatar-preview-ring: rgba(148, 163, 184, .18);
  position: fixed;
  z-index: 2147483000;
  width: 116px;
  height: 116px;
  padding: 5px;
  pointer-events: none;
  border: 1px solid var(--avatar-preview-color);
  border-radius: 50%;
  background: rgba(255, 255, 255, .98);
  box-shadow: 0 0 0 5px var(--avatar-preview-ring), 0 18px 45px rgba(15, 23, 42, .35);
  backdrop-filter: blur(8px);
}

.appointment-avatar-preview.level-problematic { --avatar-preview-color: #dc2626; --avatar-preview-ring: rgba(220, 38, 38, .18); }
.appointment-avatar-preview.level-blue { --avatar-preview-color: #3b82f6; --avatar-preview-ring: rgba(59, 130, 246, .18); }
.appointment-avatar-preview.level-gold { --avatar-preview-color: #d4a72c; --avatar-preview-ring: rgba(212, 167, 44, .2); }

.appointment-avatar-preview img {
  width: 100%;
  height: 100%;
  display: block;
  object-fit: cover;
  border-radius: 50%;
}

.avatar-preview-enter-active,
.avatar-preview-leave-active { transition: opacity .18s ease, transform .2s cubic-bezier(.2,.8,.2,1); }
.avatar-preview-enter-from,
.avatar-preview-leave-to { opacity: 0; transform: scale(.72) translateY(8px); }

.appointment-patient-name input {
  min-width: 0;
  flex: 1;
  height: 100%;
  max-height: 36px;
  font-size: 13px;
  font-weight: 800;
  line-height: 1.25;
  text-align: center;
}
.appointment-patient-name-value {
  min-width: 0;
  flex: 1;
  overflow: hidden;
  padding: 4px 2px;
  color: #111827;
  font-size: 13px;
  font-weight: 800;
  line-height: 1.25;
  text-align: center;
  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: cell;
  outline: 0;
}
/* A saved row whose name was cleared must stay easy to click and re-fill. */
.appointment-patient-name-value:empty::before {
  content: "\00a0";
}
.appointment-patient-name-value:focus-visible {
  border-radius: 5px;
  box-shadow: inset 0 0 0 2px #93c5fd;
}
.appointment-patient-name input.problematic-customer-name,
.problematic-customer-name {
  color: #dc2626 !important;
  font-weight: 1000 !important;
}
.problematic-customer-row > td {
  background-color: #fff7f7;
}
.save-failed-row {
  box-shadow: inset -4px 0 0 #d97706;
}
.save-failed-row > td {
  background-color: #fffbeb !important;
}
.row-save-retry-btn {
  flex: 0 0 auto;
  padding: 2px 7px;
  border: 1px solid #f59e0b;
  border-radius: 6px;
  background: #fef3c7;
  color: #92400e;
  font-family: inherit;
  font-size: 11px;
  font-weight: 800;
  line-height: 1.4;
  cursor: pointer;
  white-space: nowrap;
}
.row-save-retry-btn:hover {
  background: #f59e0b;
  color: #fff;
}
.insert-appointment-row-btn{width:26px;height:26px;display:inline-grid;place-items:center;vertical-align:middle;margin-left:5px;padding:0;border:1px solid #93c5fd;border-radius:8px;background:#eff6ff;color:#2563eb;font-family:inherit;font-size:18px;font-weight:900;line-height:1;cursor:pointer;transition:.16s ease}.insert-appointment-row-btn:hover{background:#2563eb;color:#fff;border-color:#2563eb;transform:scale(1.04)}
.debtor-row,.creditor-row{box-shadow:inset -4px 0 0 #dc2626}.debtor-row>td,.creditor-row>td{background-color:#fff7f7}.debtor-row .appointment-patient-name input,.creditor-row .appointment-patient-name input{color:#b91c1c!important;background:#fee2e2!important;border:1px solid #fca5a5!important;font-weight:900}.debtor-warning-icon,.creditor-warning-icon{width:20px;height:20px;flex:0 0 20px;display:grid;place-items:center;border:2px solid #fff;border-radius:50%;background:#dc2626;color:#fff;font-size:12px;font-weight:1000;line-height:1;box-shadow:0 2px 7px rgba(220,38,38,.35);cursor:help;animation:debtorPulse 1.8s ease-in-out infinite}.creditor-warning-icon{font-size:10px}.debtor-balance-input,.creditor-balance-input{color:#b91c1c!important;background:#fee2e2!important;border:1px solid #fca5a5!important;font-weight:1000!important}@keyframes debtorPulse{0%,100%{box-shadow:0 0 0 0 rgba(220,38,38,.25)}50%{box-shadow:0 0 0 5px rgba(220,38,38,0)}}

.appointment-patient-thumbnail,
.appointment-patient-thumbnail-placeholder {
  width: 24px;
  height: 24px;
  flex: 0 0 24px;
  border-radius: 50%;
}
.appointment-patient-thumbnail.level-blue, .appointment-patient-thumbnail-placeholder.level-blue { border:2px solid #3b82f6; }
.appointment-patient-thumbnail.level-silver, .appointment-patient-thumbnail-placeholder.level-silver { border:2px solid #94a3b8; }
.appointment-patient-thumbnail.level-gold, .appointment-patient-thumbnail-placeholder.level-gold { border:2px solid #d4a72c; }

.appointment-patient-thumbnail {
  object-fit: cover;
  border: 1px solid #e5e7eb;
}

.appointment-patient-thumbnail-placeholder {
  display: grid;
  place-items: center;
  background: #f1f5f9;
  color: #94a3b8;
  font-size: 12px;
}

.schedule-loading {
  position: absolute;
  inset: 0;
  z-index: 1000;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding-top: 120px;
  background: rgba(255, 255, 255, 0.82);
  backdrop-filter: blur(2px);
}

.schedule-loading-card {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px 20px;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  background: #fff;
  color: #374151;
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
  font-weight: 600;
}

.schedule-loading-spinner {
  width: 24px;
  height: 24px;
  border: 3px solid #d1d5db;
  border-top-color: #4a5664;
  border-radius: 50%;
  animation: schedule-loading-spin 0.75s linear infinite;
}

.booking-setup-overlay{position:fixed;z-index:1000002;inset:0;display:grid;place-items:center;padding:24px;background:rgba(15,23,42,.66);backdrop-filter:blur(8px);direction:rtl}.booking-setup-card{width:min(560px,100%);padding:38px 36px 34px;border:1px solid rgba(255,255,255,.75);border-radius:30px;background:radial-gradient(circle at top right,#eff6ff 0,transparent 44%),#fff;box-shadow:0 32px 90px rgba(15,23,42,.38);text-align:center}.booking-setup-icon{display:grid;place-items:center;width:76px;height:76px;margin:0 auto 17px;border:8px solid #dbeafe;border-radius:25px;background:#eff6ff;font-size:34px;box-shadow:0 12px 28px rgba(37,99,235,.14)}.booking-setup-eyebrow{display:block;color:#2563eb;font-size:11px;font-weight:1000;letter-spacing:.2px}.booking-setup-card h1{margin:8px 0 12px;color:#0f172a;font-size:23px;line-height:1.55}.booking-setup-card p{margin:0;color:#64748b;font-size:13px;line-height:2.1}.booking-setup-card button{display:inline-flex;align-items:center;justify-content:center;gap:12px;min-height:47px;margin-top:25px;padding:0 20px;border:0;border-radius:14px;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;font:900 13px inherit;box-shadow:0 12px 24px rgba(37,99,235,.25);cursor:pointer}.booking-setup-card button span{font-size:19px;line-height:1}@media(max-width:560px){.booking-setup-overlay{padding:16px}.booking-setup-card{padding:29px 22px 25px;border-radius:24px}.booking-setup-card h1{font-size:20px}}

@keyframes schedule-loading-spin {
  to {
    transform: rotate(360deg);
  }
}

.top-actions {
  position: sticky;
  top: 0;
  right: 0;
  left: 0;
  z-index: 1400;
  width: 100vw;
  max-width: none;
  min-height: var(--appointment-toolbar-height);
  padding: 10px;
  margin-right: calc(50% - 50vw);
  margin-left: calc(50% - 50vw);
  border: 0;
  background: #f4f7fb;
  box-shadow: none;
  backdrop-filter: none;
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

/* نوار ابزار و کلید ارسال پیامک هنگام پیمایش همیشه در دسترس بمانند. */
.time-page .top-actions,
.time-page .timeline-actions {
  position: sticky !important;
  top: 0 !important;
  z-index: 1400;
  isolation: isolate;
  background: #f4f7fb;
  box-shadow: 0 5px 16px rgba(15, 23, 42, .08);
}

.time-page .top-actions .sms-send-btn,
.time-page .timeline-actions .sms-send-btn {
  position: sticky;
  top: 8px;
  z-index: 1401;
}

/* سربرگ ستون‌ها داخل اسکرولر جدول می‌چسبد (اسکرول عمودی/افقی یکی است). */
.time-page.table-view-active .main-schedule-table thead {
  position: sticky;
  top: 0;
  z-index: 1300;
}

.time-page.table-view-active .main-schedule-table thead th {
  position: sticky;
  top: 0;
  z-index: 1301;
  background: #eef3f9;
  box-shadow: inset 0 -1px 0 #cbd5e1;
}

.time-page.table-view-active .sticky-header {
  top: 0;
}

.table-view-active .top-actions {
  position: relative !important;
  top: auto !important;
  flex: 0 0 auto;
  width: 100%;
  max-width: none;
  margin-right: 0;
  margin-left: 0;
  /* نوار ابزار usable بماند؛ جدول زیر آن لب‌به‌لب است. */
  padding: 10px;
  /* هم‌راستا با ابزارهای هر روز در جدول؛ نوار جدول در سمت راست فضای خالی دارد. */
  padding-right: 46px;
  margin-bottom: 0;
  box-sizing: border-box;
}

.top-actions .appointment-view-switch {
  gap: 4px;
  padding: 4px;
  border-radius: 10px;
}

.top-actions .appointment-view-switch button {
  min-width: 78px;
  height: 34px;
  padding: 0 11px;
  border-radius: 8px;
  font-size: 12px;
}

.top-actions .appointment-view-switch button,
.timeline-actions .appointment-view-switch button {
  min-width: 38px;
  width: 38px;
  height: 34px;
  padding: 0;
  display: grid;
  place-items: center;
}

.appointment-view-switch button svg,
.icon-sms-btn svg {
  width: 19px;
  height: 19px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}

/* استایل کادر جستجو */
.appointment-search-wrap {
  display: flex;
  align-items: center;
  gap: 7px;
  flex-wrap: wrap;
}

.appointment-search-cluster {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-width: 0;
}
.appointment-search-input-wrap { position:relative; display:flex; align-items:center; }
.appointment-search-input-wrap .global-search-box {
  padding-left: 34px;
  padding-right: 30px;
  width: 210px;
}
.appointment-search-scope-toggle {
  position: absolute;
  right: 8px;
  z-index: 1;
  width: 18px;
  height: 18px;
  display: grid;
  place-items: center;
  margin: 0;
  border-radius: 4px;
  cursor: pointer;
  user-select: none;
}
.appointment-search-scope-toggle input {
  width: 14px;
  height: 14px;
  margin: 0;
  accent-color: #2563eb;
  cursor: pointer;
}
.appointment-search-scope-toggle.active,
.appointment-search-scope-toggle:hover {
  background: #eff6ff;
}
.appointment-search-input-wrap.is-year-mode .global-search-box {
  border-color: #93c5fd;
}
.appointment-year-search-picker {
  height: 32px;
  display: inline-flex;
  align-items: center;
  flex: 0 0 auto;
  padding: 0 4px 0 6px;
  border: 1px solid #dbe5f1;
  border-radius: 9px;
  background: #fff;
  box-shadow: 0 3px 10px rgba(15, 23, 42, .05);
}
.appointment-year-search-picker select {
  height: 28px;
  max-width: 72px;
  border: 0;
  background: transparent;
  color: #334155;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  cursor: pointer;
  outline: none;
}
.appointment-year-search-loading {
  color: #64748b;
  font-size: 10px;
  font-weight: 800;
}
.search-result-date {
  margin-right: 4px;
  padding: 2px 7px;
  border-radius: 999px;
  background: #e2e8f0;
  color: #334155;
  font-size: 10px;
  font-weight: 900;
}
.appointment-search-clear {
  position:absolute;
  left:9px;
  width:16px;
  height:16px;
  display:grid;
  place-items:center;
  padding:0;
  border:0;
  border-radius:4px;
  background:transparent;
  color:#94a3b8;
  font-family:inherit;
  font-size:14px;
  line-height:1;
  cursor:pointer;
}
.appointment-search-clear:hover { background:#f1f5f9; color:#475569; }

.appointment-search-navigation {
  height: 36px;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 0 5px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #fff;
  white-space: nowrap;
}

.appointment-search-navigation button {
  width:24px;
  height:24px;
  display:grid;
  place-items:center;
  padding:0;
  border: 0;
  border-radius: 6px;
  background: #e2e8f0;
  color: #334155;
  font-family: inherit;
  font-size: 13px;
  font-weight: 900;
  cursor: pointer;
}

.appointment-search-navigation button:hover:not(:disabled) { background: #cbd5e1; }
.appointment-search-navigation button:disabled { opacity: .42; cursor: default; }
.appointment-search-navigation span { min-width: 42px; color: #475569; font-size: 10px; font-weight: 900; text-align: center; }

.global-search-box {
  padding: 8px 12px;
  border: 1px solid #ccc;
  border-radius: 6px;
  outline: none;
  font-family: inherit;
  width: 250px;
  transition: 0.3s;
}
.global-search-box:focus {
  border-color: #4a5664;
  box-shadow: 0 0 5px rgba(74, 86, 100, 0.3);
}

/* استایل هایلایت جستجو */
.search-highlight {
  background-color: #ff0000 !important;
  color: white !important;
  transition: background-color 0.3s;
}

.add-day-btn {
  background: #4a4a4a;
  color: white;
  border: none;
  padding: 8px 16px;
  border-radius: 6px;
  cursor: pointer;
  font-family: inherit;
  position: relative;
  padding-right: 35px;
}

.add-day-btn:disabled {
  background: #ccc;
  cursor: not-allowed;
}

.add-day-btn::before {
  content: '+';
  position: absolute;
  right: 12px;
  font-size: 16px;
  font-weight: bold;
}

.collapse-all-btn {
  background: #4a4a4a;
  border: none;
  color: white;
  cursor: pointer;
  padding: 8px 12px;
  border-radius: 6px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.arrow-all {
  font-size: 14px;
  transition: transform 0.3s;
  display: inline-block;
}

.arrow-all.collapsed {
  transform: none;
}

.table-container {
  width: calc(100% + 40px);
  position: relative;
  min-height: 0;
  margin: 0 -30px 0 -10px;
  overflow: visible;
  border: 0;
  border-radius: 0;
  background: transparent;
  box-shadow: none;
}

/* یک اسکرولر برای شبکه جدول: افقی و عمودی، با نوار ضخیم قابل‌استفاده — لب‌به‌لب عرض محتوا */
.table-view-active .table-container {
  flex: 1 1 auto;
  align-self: stretch;
  width: 100%;
  max-width: none;
  min-width: 0;
  min-height: 0;
  margin: 0;
  padding: 0;
  overflow: auto;
  overscroll-behavior: contain;
  -webkit-overflow-scrolling: touch;
  border: 0;
  border-radius: 0;
  background: transparent;
  /* LTR scrollport: classic scrollbar on the RIGHT, and abspos overflow
     (photo tooltips etc.) must not invent a phantom ~60px strip left of
     عملیات the way an RTL scrollport does. Table itself stays direction:rtl. */
  direction: ltr;
  /* Do not reintroduce scrollbar-gutter:stable — on RTL it reserved left gutter. */
  scrollbar-gutter: auto;
  scrollbar-width: auto;
  scrollbar-color: #475569 #e2e8f0;
}

.table-view-active .table-container::-webkit-scrollbar {
  width: 12px;
  height: 14px;
}

.table-view-active .table-container::-webkit-scrollbar-track {
  background: #e2e8f0;
  border-radius: 8px;
}

.table-view-active .table-container::-webkit-scrollbar-thumb {
  background: #475569;
  border: 2px solid #e2e8f0;
  border-radius: 8px;
}

.table-view-active .table-container::-webkit-scrollbar-thumb:hover {
  background: #1e293b;
}

.table-view-active .table-container::-webkit-scrollbar-corner {
  background: #e2e8f0;
}

.icon-add-day-btn {
  width: 38px;
  height: 38px;
  min-width: 38px;
  padding: 0 !important;
  display: grid;
  place-items: center;
  font-size: 23px;
  font-weight: 500;
  line-height: 1;
}

.icon-add-day-btn::before { display: none; }

.icon-sms-btn {
  width: 40px;
  height: 38px;
  min-width: 40px;
  padding: 0 !important;
  display: grid;
  place-items: center;
}

.main-schedule-table {
  /* Fill the scrollport when columns are narrower; grow past 100% when
     column mins need more width. Keep RTL column order even though the
     .table-container scrollport is LTR (see direction:ltr above). */
  direction: rtl;
  width: 100%;
  min-width: max-content;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 13px;
  table-layout: fixed;
  overflow: visible;
}

.main-schedule-table thead {
  position: sticky;
  top: var(--appointment-toolbar-height);
  z-index: 1300;
  background: #f8fafc;
}

.main-schedule-table thead tr {
  position: relative;
  z-index: 1000;
}

.sticky-header {
  position: sticky;
  top: var(--appointment-toolbar-height);
  z-index: 1301;
  height: 46px;
  background: linear-gradient(180deg, #ffffff 0%, #f1f5f9 100%);
  border: 0;
  border-left: 1px solid #dbe3ec;
  border-bottom: 2px solid #cbd5e1;
  padding: 9px 7px;
  color: #1e293b;
  font-size: 12px;
  font-weight: 900;
  white-space: nowrap;
  box-shadow: 0 4px 10px rgba(15, 23, 42, .06);
}

.main-schedule-table th.file-col,
.main-schedule-table th.phone-col {
  vertical-align: middle;
  text-align: center;
}

.main-schedule-table th.file-col {
  padding: 6px 7px;
  font-size: 11px;
  line-height: 1.3;
  white-space: normal;
}

.main-schedule-table td.file-col,
.main-schedule-table td.phone-col {
  vertical-align: middle;
  text-align: center;
}

.main-schedule-table td.file-col input,
.main-schedule-table td.phone-col input,
.main-schedule-table .phone-number-input,
.main-schedule-table .masked-phone-input {
  padding-inline: 3px;
  font-size: 13px;
  font-weight: 800;
  line-height: 1.25;
  text-align: center !important;
  direction: ltr;
  unicode-bidi: isolate;
  font-variant-numeric: tabular-nums;
}

.file-number-cell {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 3px;
  width: 100%;
  height: 100%;
  min-height: 36px;
  min-width: 0;
  box-sizing: border-box;
}

.file-number-cell input {
  width: auto;
  flex: 1 1 auto;
  min-width: 0;
  height: 100%;
  max-height: 36px;
  text-align: center !important;
  direction: ltr;
  unicode-bidi: isolate;
  font-size: 13px;
  font-weight: 800;
  line-height: 1.25;
  font-variant-numeric: tabular-nums;
}

.create-patient-file-btn {
  width: 16px;
  height: 16px;
  flex: 0 0 16px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 1px solid #93c5fd;
  border-radius: 4px;
  background: #eff6ff;
  color: #1d4ed8;
  font-family: inherit;
  font-size: 13px;
  font-weight: 900;
  line-height: 1;
  cursor: pointer;
}

.create-patient-file-btn:hover {
  background: #1d4ed8;
  color: #fff;
  border-color: #1d4ed8;
}

.sticky-header.filtered-header {
  background: #bbdefb !important;
}

.header-with-filter {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  position: relative;
}

/* Column header filters: soft gray/black dots — delicate, not funnel icons. */
.filter-btn {
  width: 7px !important;
  height: 7px !important;
  min-width: 7px !important;
  padding: 0 !important;
  border: 0 !important;
  border-radius: 50% !important;
  background: #94a3b8 !important;
  box-shadow: none !important;
  opacity: .45;
  color: transparent !important;
  cursor: pointer;
  display: inline-grid !important;
  place-items: center !important;
  transition: opacity .15s ease, background-color .15s ease, box-shadow .15s ease;
}
.filter-btn:hover {
  opacity: .75;
  background: #64748b !important;
}
.filter-btn .filter-icon,
.filter-btn .filter-icon-wrap,
.filter-btn b,
.filter-icon-wrap .filter-icon {
  display: none !important;
}
.filter-btn.active,
.filtered-header .filter-btn {
  width: 8px !important;
  height: 8px !important;
  min-width: 8px !important;
  background: #334155 !important;
  opacity: .8;
  color: transparent !important;
  box-shadow: 0 0 0 3px rgba(15, 23, 42, .08) !important;
}
.booking-filters-toggle .filter-icon {
  width: 15px;
  height: 15px;
  flex: 0 0 15px;
  display: block;
  fill: currentColor;
}

.filter-dropdown {
  position: absolute;
  top: calc(100% + 6px);
  right: 4px;
  left: auto;
  background: white;
  border: 1px solid #ddd;
  border-radius: 4px;
  padding: 6px;
  box-shadow: 0 4px 12px rgba(0,0,0,0.15);
  z-index: 99999;
  min-width: 120px;
  display: flex;
  flex-direction: column;
  gap: 4px;
  max-height: 250px;
  overflow-y: auto;
}

.filter-dropdown label {
  display: flex;
  align-items: center;
  gap: 4px;
  cursor: pointer;
  font-size: 11px;
  white-space: nowrap;
  padding: 2px 4px;
  border-radius: 3px;
  transition: background 0.2s;
}

.filter-dropdown label:hover {
  background: #f5f5f5;
}

.filter-dropdown input[type="checkbox"] {
  width: 12px;
  height: 12px;
  cursor: pointer;
}

.day-separator-row td {
  background-color: #4a4a4a;
  padding: 0;
  border: none;
  cursor: pointer;
}

.day-separator-row td:focus-visible {
  position: relative;
  z-index: 2;
  outline: 3px solid rgba(96, 165, 250, .75);
  outline-offset: -3px;
}

.day-row-content {
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
  height: 36px;
  color: white;
  font-weight: bold;
}

.day-btns-left {
  position: absolute;
  right: 40px;
  display: flex;
  gap: 10px;
  align-items: center;
}

.mini-btn {
  background: transparent;
  border: none;
  color: white;
  font-size: 20px;
  cursor: pointer;
  line-height: 1;
}
.description-with-doctor-note{display:flex;align-items:center;gap:5px;width:100%}.description-with-doctor-note input{min-width:0;flex:1}.doctor-note-trigger{position:relative;width:30px;height:30px;flex:0 0 30px;display:grid;place-items:center;padding:0;border:0;border-radius:9px;background:transparent;color:#64748b;cursor:pointer;transition:.18s ease}.doctor-note-trigger:hover{transform:translateY(-1px);border-color:#60a5fa;color:#2563eb;background:#eff6ff}.doctor-note-trigger.has-note{border-color:#22c55e;background:#dcfce7;color:#15803d;box-shadow:0 0 0 2px rgba(34,197,94,.12)}.doctor-note-icon{width:16px;height:16px;display:block;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}.doctor-note-check{position:absolute;left:-4px;top:-5px;width:14px;height:14px;display:grid;place-items:center;border:2px solid #fff;border-radius:50%;background:#16a34a;color:#fff;font-size:8px;font-weight:900}
.doctor-note-trigger.unread-note{border-color:#dc2626!important;background:#fee2e2!important;color:#b91c1c!important;box-shadow:0 0 0 3px rgba(220,38,38,.18),0 0 18px rgba(220,38,38,.3)!important;animation:doctorNoteUnreadPulse 1s ease-in-out infinite}.doctor-note-trigger.unread-note .doctor-note-check{background:#dc2626}.doctor-note-trigger.seen-note{border-color:#86efac;background:#dcfce7;color:#15803d}@keyframes doctorNoteUnreadPulse{0%,100%{transform:scale(1);box-shadow:0 0 0 2px rgba(220,38,38,.14),0 0 8px rgba(220,38,38,.18)}50%{transform:scale(1.12);box-shadow:0 0 0 6px rgba(220,38,38,.08),0 0 22px rgba(220,38,38,.48)}}
.doctor-note-alert{position:absolute;top:-6px;left:-6px;width:13px;height:13px;border:2px solid #fff;border-radius:50%;background:#dc2626;box-shadow:0 0 0 2px rgba(220,38,38,.25);animation:doctorNoteAlertBlink 1s ease-in-out infinite}@keyframes doctorNoteAlertBlink{50%{opacity:.25;transform:scale(.7)}}@media(prefers-reduced-motion:reduce){.doctor-note-trigger.unread-note,.doctor-note-alert,.doctor-note-trigger.unread-note::after{animation:none}}
.doctor-note-overlay{position:fixed;inset:0;z-index:1000000;display:grid;place-items:center;padding:24px;background:rgba(15,23,42,.58);backdrop-filter:blur(5px)}.doctor-note-modal{width:min(900px,96vw);max-height:92vh;display:flex;flex-direction:column;overflow:hidden;border:1px solid rgba(255,255,255,.7);border-radius:24px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.35);direction:rtl}.doctor-note-modal-header{display:flex;align-items:flex-start;justify-content:space-between;padding:22px 24px 17px;background:linear-gradient(135deg,#eff6ff,#f0fdf4);border-bottom:1px solid #e2e8f0}.doctor-note-modal-header h3{margin:3px 0 5px;color:#0f172a;font-size:22px}.doctor-note-modal-header p{margin:0;color:#64748b;font-size:13px}.doctor-note-eyebrow{color:#2563eb;font-size:11px;font-weight:900}.doctor-note-close{width:36px;height:36px;border:0;border-radius:50%;background:rgba(255,255,255,.8);color:#475569;font-size:25px;cursor:pointer}.doctor-note-toolbar{display:flex;gap:7px;flex-wrap:wrap;padding:12px 22px;border-bottom:1px solid #e2e8f0;background:#fff}.doctor-note-toolbar button{padding:7px 11px;border:1px solid #dbeafe;border-radius:8px;background:#f8fbff;color:#334155;font-family:inherit;font-size:12px;font-weight:800;cursor:pointer}.doctor-note-toolbar button:hover{border-color:#60a5fa;background:#eff6ff;color:#1d4ed8}.doctor-note-editor{width:auto;min-height:360px;margin:18px 22px;padding:18px;border:1px solid #cbd5e1;border-radius:15px;background:#fbfdff;color:#0f172a;font-family:inherit;font-size:15px;line-height:2.1;resize:vertical;outline:none}.doctor-note-editor:focus{border-color:#3b82f6;box-shadow:0 0 0 4px rgba(59,130,246,.12);background:#fff}.doctor-note-footer{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:15px 22px;border-top:1px solid #e2e8f0;background:#f8fafc}.doctor-note-meta{display:flex;flex-direction:column;color:#475569;font-size:12px}.doctor-note-meta small{color:#94a3b8}.doctor-note-actions{display:flex;gap:8px}.doctor-note-actions button{padding:10px 15px;border:0;border-radius:9px;font-family:inherit;font-weight:900;cursor:pointer}.doctor-note-save{background:#2563eb;color:#fff}.doctor-note-cancel{background:#e2e8f0;color:#334155}.doctor-note-clear{background:#fee2e2;color:#b91c1c}@media(max-width:700px){.doctor-note-overlay{padding:8px}.doctor-note-modal{max-height:97vh;border-radius:16px}.doctor-note-editor{min-height:280px;margin:12px}.doctor-note-footer{align-items:stretch;flex-direction:column}.doctor-note-actions{justify-content:stretch}.doctor-note-actions button{flex:1}}
.doctor-note-patient-head{display:flex;align-items:center;gap:13px}.doctor-note-chat{min-height:270px;max-height:48vh;display:flex;flex-direction:column;gap:13px;padding:18px 22px;overflow:auto;background:linear-gradient(rgba(248,250,252,.94),rgba(241,245,249,.94)),radial-gradient(circle at 20% 20%,#dbeafe 0,transparent 35%)}.doctor-note-chat-empty{min-height:220px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;color:#94a3b8}.doctor-note-chat-empty b{color:#475569}.doctor-note-message{display:flex;align-items:flex-end;gap:9px;max-width:78%;align-self:flex-start;direction:rtl}.doctor-note-author-avatar{width:36px;height:36px;flex:0 0 36px;display:grid;place-items:center;overflow:hidden;border:2px solid #fff;border-radius:50%;background:#dbeafe;color:#1d4ed8;box-shadow:0 3px 10px rgba(15,23,42,.14)}.doctor-note-author-avatar img{width:100%;height:100%;object-fit:cover}.doctor-note-bubble{min-width:170px;padding:10px 13px;border:1px solid #dbeafe;border-radius:16px 16px 5px 16px;background:#fff;box-shadow:0 5px 15px rgba(15,23,42,.07)}.doctor-note-bubble header{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:5px}.doctor-note-bubble header strong{color:#1d4ed8;font-size:11px}.doctor-note-bubble time{color:#94a3b8;font-size:9px}.doctor-note-bubble p{margin:0;color:#1e293b;font-size:13px;line-height:1.9;white-space:pre-wrap}.doctor-note-bubble audio{width:min(320px,55vw);height:38px}.doctor-note-image-link{display:grid;gap:7px;color:#1d4ed8;text-decoration:none}.doctor-note-image-link img{width:min(260px,58vw);max-height:260px;display:block;border-radius:12px;object-fit:cover;background:#e2e8f0}.doctor-note-image-link span{color:#334155;font-size:12px;font-weight:800;line-height:1.8}.doctor-note-composer{display:grid;grid-template-columns:minmax(0,1fr) auto auto auto;align-items:end;gap:9px;padding:13px 18px;border-top:1px solid #e2e8f0;background:#fff}.doctor-note-composer textarea{min-height:54px;max-height:130px;padding:10px 12px;border:1px solid #cbd5e1;border-radius:13px;font-family:inherit;resize:vertical;outline:none}.doctor-note-composer textarea:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.12)}.doctor-note-composer button,.doctor-note-image-upload{height:42px;display:inline-grid;place-items:center;padding:0 14px;border:0;border-radius:11px;font-family:inherit;font-weight:900;cursor:pointer}.doctor-note-image-upload{width:44px;padding:0;background:#eff6ff;color:#1d4ed8}.doctor-note-image-upload input{display:none}.doctor-note-image-upload svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}.doctor-note-image-upload.disabled{opacity:.5;cursor:not-allowed}.doctor-note-record{background:#f1f5f9;color:#475569}.doctor-note-record.recording{background:#fee2e2;color:#dc2626;animation:doctorVoicePulse 1.2s infinite}.doctor-note-send{background:#2563eb;color:#fff}.doctor-note-composer button:disabled{opacity:.5;cursor:not-allowed}@keyframes doctorVoicePulse{50%{box-shadow:0 0 0 6px rgba(239,68,68,.12)}}@media(max-width:700px){.doctor-note-message{max-width:92%}.doctor-note-composer{grid-template-columns:1fr auto auto}.doctor-note-composer textarea{grid-column:1/-1}.doctor-note-patient-head .patient-avatar{--avatar-size:48px!important}}
.doctor-note-message.own{align-self:flex-end}.doctor-note-message.own .doctor-note-bubble{border-color:#bfdbfe;background:#eff6ff;border-radius:16px 16px 16px 5px}.doctor-note-message-meta{display:flex;align-items:center;gap:7px}.doctor-note-delete{width:25px;height:25px;display:grid;place-items:center;padding:0!important;border:0;border-radius:7px;background:transparent;color:#94a3b8;font-size:12px;cursor:pointer}.doctor-note-delete:hover{background:#fee2e2;color:#dc2626}.doctor-note-delete:disabled{opacity:.45;cursor:wait}
.section-filter{position:relative}.section-filter-toggle{height:38px;display:flex;align-items:center;gap:8px;padding:0 13px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#334155;font-family:inherit;font-weight:800;cursor:pointer}.section-filter-toggle.active{color:#1d4ed8;border-color:#60a5fa;background:#eff6ff}.section-filter-toggle span{display:grid;place-items:center;min-width:20px;height:20px;padding:0 5px;border-radius:10px;background:#2563eb;color:#fff;font-size:11px}.section-filter-menu{position:absolute;right:0;top:44px;z-index:1000;width:250px;max-height:330px;overflow:auto;padding:10px;background:#fff;border:1px solid #dbeafe;border-radius:12px;box-shadow:0 14px 35px rgba(15,23,42,.18)}.section-filter-title{padding:4px 5px 9px;font-size:12px;font-weight:900;color:#334155;border-bottom:1px solid #eef2f7;margin-bottom:5px}.section-filter-menu label{display:flex;align-items:center;gap:8px;padding:8px 6px;border-radius:7px;cursor:pointer;font-size:13px}.section-filter-menu label:hover{background:#f8fafc}.section-filter-menu input{width:16px;height:16px;accent-color:#2563eb}.section-filter-empty{padding:14px 6px;color:#94a3b8;font-size:12px}.section-filter-clear{width:100%;margin-top:6px;padding:8px;border:0;border-radius:7px;background:#fee2e2;color:#b91c1c;font-family:inherit;font-weight:800;cursor:pointer}

.delete-all-day-btn {
  width: 24px;
  min-width: 24px;
  height: 24px;
  display: inline-grid;
  place-items: center;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  color: #fff;
  font-size: 14px;
  font-weight: 800;
  box-shadow: none;
}

.delete-all-day-btn:hover {
  background: transparent;
  color: #fff;
  opacity: .72;
}

.main-schedule-table td {
  height: 38px;
  border: 0;
  border-left: 1px solid #edf1f5;
  border-bottom: 1px solid #e5e7eb;
  padding: 0;
  text-align: center;
  position: relative;
  vertical-align: middle;
  overflow: visible;
}

/* فقط مرز گروه‌های اطلاعات هویتی؛ کمی واضح‌تر از خطوط عادی جدول. */
.main-schedule-table th.soft-column-divider,
.main-schedule-table td.soft-column-divider {
  border-left: 1px solid #cbd5e1 !important;
}

.main-schedule-table tbody tr.data-row:hover > td {
  background-color: #f0f7ff !important;
}

/* رنگ ستون انجام کار باید هنگام عبور موس نیز ثابت بماند. */
.main-schedule-table td.dn-yes,
.main-schedule-table td.dn-yes select,
.main-schedule-table tbody tr.data-row:hover > td.dn-yes,
.main-schedule-table tbody tr.data-row:hover > td.dn-yes select {
  background-color: #c8e6c9 !important;
  color: #166534 !important;
}

.main-schedule-table td.dn-no,
.main-schedule-table td.dn-no select,
.main-schedule-table tbody tr.data-row:hover > td.dn-no,
.main-schedule-table tbody tr.data-row:hover > td.dn-no select {
  background-color: #ffcdd2 !important;
  color: #991b1b !important;
}

.main-schedule-table td.dn-rep,
.main-schedule-table td.dn-rep select,
.main-schedule-table tbody tr.data-row:hover > td.dn-rep,
.main-schedule-table tbody tr.data-row:hover > td.dn-rep select {
  background-color: #e1bee7 !important;
}

.main-schedule-table td.dn-trans,
.main-schedule-table td.dn-trans select,
.main-schedule-table tbody tr.data-row:hover > td.dn-trans,
.main-schedule-table tbody tr.data-row:hover > td.dn-trans select {
  background-color: #bbdefb !important;
}

.main-schedule-table td.dn-cons,
.main-schedule-table td.dn-cons select,
.main-schedule-table tbody tr.data-row:hover > td.dn-cons,
.main-schedule-table tbody tr.data-row:hover > td.dn-cons select {
  background-color: #eeeeee !important;
}

/* تا وضعیت «آمد» نشود، انجام کار قابل انتخاب نیست. */
.main-schedule-table td.done-locked select,
select.done-locked {
  cursor: not-allowed;
  opacity: .55;
}

.main-schedule-table th,
.main-schedule-table td {
  box-sizing: border-box;
}

.main-schedule-table th,
.main-schedule-table td,
.main-schedule-table th > *,
.main-schedule-table td > * {
  text-align: center !important;
}

.main-schedule-table .appointment-patient-name,
.main-schedule-table .header-with-filter,
.main-schedule-table .money-input-wrap {
  justify-content: center;
}

.search-collapse-btn {
  width: 38px;
  height: 38px;
  flex: 0 0 38px;
  padding: 0;
  border: 1px solid #cbd5e1;
  border-radius: 9px;
  background: #f8fafc;
  color: #475569;
}

.search-collapse-btn:hover {
  border-color: #94a3b8;
  background: #eef2f7;
  color: #1e293b;
}

.main-schedule-table .service-multiselect .multiselect__tags,
.main-schedule-table .service-multiselect .multiselect__input,
.main-schedule-table .service-multiselect .multiselect__single,
.main-schedule-table .service-type-picker summary {
  text-align: center !important;
}

.main-schedule-table input,
.main-schedule-table select {
  width: 100%;
  height: 36px;
  min-width: 0;
  padding: 0 4px;
  border: none;
  outline: none;
  background: transparent;
  text-align: center;
  font-family: inherit;
  color: #494949;
  font-size: 12px;
  text-overflow: ellipsis;
}

.main-schedule-table select option {
  color: #000;
  background: #fff;
}

.main-schedule-table .auto-amount-input {
  text-align: center !important;
  direction: ltr;
}

.main-schedule-table td.time-col {
  color: #334155 !important;
  text-align: center !important;
}

.time-col input {
  color: #1e293b !important;
  font-size: 13px !important;
  font-weight: 900;
  direction: ltr;
  letter-spacing: .3px;
}

.main-schedule-table td.time-col .vpd-icon-btn {
  background-image: var(--row-service-time-gradient) !important;
}

.debt-col {
  max-width: 90px;
  min-width: 90px;
}

.no-patient-file{width:24px;height:24px;flex:0 0 24px;display:grid;place-items:center;border:1px solid #cbd5e1;border-radius:7px;background:#f8fafc;color:#94a3b8}.no-patient-file svg{width:14px;height:14px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.service-type-picker{position:relative;min-width:0}.service-type-picker summary{display:block;overflow:hidden;list-style:none;cursor:pointer;border:1px solid #cbd5e1;border-radius:7px;background:#fff;padding:7px 5px;color:#334155;font-size:12px;white-space:nowrap;text-overflow:ellipsis}.service-type-picker summary::-webkit-details-marker{display:none}.service-type-options{position:absolute;z-index:80;top:calc(100% + 5px);right:0;width:220px;max-height:240px;overflow:auto;padding:8px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;box-shadow:0 12px 30px rgba(15,23,42,.18)}.service-type-options label{display:flex;align-items:center;gap:7px;padding:6px;border-radius:6px;cursor:pointer;text-align:right}.service-type-options label:hover{background:#f1f5f9}.service-type-options input{width:16px!important;height:16px!important;accent-color:#2563eb}.service-type-options small{display:block;padding:8px;color:#64748b;line-height:1.7}

.payment-col {
  white-space: nowrap;
}

.payment-link-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-width: 72px;
  height: 30px;
  border: 1px solid #bfdbfe;
  border-radius: 9px;
  background: #eff6ff;
  color: #1d4ed8;
  font-family: inherit;
  font-weight: 900;
  cursor: pointer;
}

.payment-link-btn.sent {
  border-color: #86efac;
  background: #f0fdf4;
  color: #15803d;
}

.payment-link-btn span {
  display: grid;
  place-items: center;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 9px;
  background: currentColor;
  color: #fff;
  font-size: 10px;
}

.service-col {
  white-space: nowrap;
}

th.sms-col .header-with-filter { gap: 3px; }
th.sms-col .header-with-filter > span:first-child {
  min-width: 0;
  font-size: 10px;
  line-height: 1.35;
  white-space: normal;
}

.row-action-col {
  width: 92px;
  min-width: 92px;
  max-width: 92px;
  text-align: center !important;
}
.row-actions-trigger{width:76px;height:32px;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:0 9px;border:1px solid #cbd5e1;border-radius:10px;background:linear-gradient(180deg,#fff,#f8fafc);color:#475569;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer;box-shadow:0 3px 8px rgba(15,23,42,.07);transition:.18s ease}.row-actions-trigger svg{width:15px;height:15px;fill:currentColor}.row-actions-trigger:hover,.row-actions-trigger.active{border-color:#93c5fd;background:#eff6ff;color:#2563eb;box-shadow:0 5px 14px rgba(37,99,235,.14)}td.row-action-col.action-menu-open{position:relative;z-index:2200}.row-actions-menu{position:absolute;top:calc(100% - 3px);left:5px;z-index:2201;width:238px;overflow:hidden;border:1px solid #dbe3ed;border-radius:15px;background:#fff;box-shadow:0 18px 45px rgba(15,23,42,.24);direction:rtl;text-align:right!important;animation:row-actions-enter .16s ease}.row-actions-menu>header{display:grid;gap:2px;padding:11px 13px;border-bottom:1px solid #e2e8f0;background:linear-gradient(135deg,#eff6ff,#f8fafc);text-align:right!important}.row-actions-menu>header strong{color:#1e3a8a;font-size:11px}.row-actions-menu>header small{overflow:hidden;color:#64748b;font-size:9px;text-overflow:ellipsis;white-space:nowrap}.row-actions-menu>button{width:100%!important;height:auto!important;min-height:48px;display:grid!important;grid-template-columns:34px minmax(0,1fr);align-items:center;gap:9px;padding:7px 10px!important;border:0!important;border-bottom:1px solid #f1f5f9!important;border-radius:0!important;background:#fff!important;color:#334155!important;font-family:inherit;cursor:pointer;transition:.15s ease}.row-actions-menu>button:last-child{border-bottom:0!important}.row-actions-menu>button:hover{background:#f8fafc!important}.row-actions-menu>button>span{min-width:0;display:grid;gap:2px;text-align:right!important}.row-actions-menu>button b{color:#1e293b;font-size:11px;text-align:right!important}.row-actions-menu>button small{color:#94a3b8;font-size:8px;font-weight:700;text-align:right!important}.row-actions-menu .action-icon{width:30px;height:30px;display:grid;place-items:center;border-radius:9px;background:#e0f2fe;color:#0369a1;font-size:18px;font-style:normal;font-weight:900}.row-actions-menu .action-icon.clock{background:#fef3c7;color:#b45309}.row-actions-menu .action-icon.history{background:#e0e7ff;color:#4f46e5}.row-actions-menu>button.danger{background:#fffafa!important}.row-actions-menu>button.danger:hover{background:#fef2f2!important}.row-actions-menu>button.danger b{color:#b91c1c}.row-actions-menu .action-icon.remove{background:#fee2e2;color:#dc2626}@keyframes row-actions-enter{from{opacity:0;transform:translateY(-5px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
.photo-status-col{width:76px;min-width:76px;max-width:76px;text-align:center!important;position:relative}.photo-status-col .header-with-filter>span:first-child{font-size:10px}.appointment-photo-light{position:relative;width:34px!important;height:34px!important;min-width:34px!important;display:inline-grid!important;place-items:center!important;padding:0!important;border:0!important;border-radius:50%!important;background:transparent!important;cursor:pointer;transition:transform .18s ease,filter .18s ease}.appointment-photo-light span{display:block;width:22px;height:22px;border:3px solid rgba(255,255,255,.9);border-radius:50%;box-shadow:0 2px 7px rgba(15,23,42,.25),inset 0 0 0 1px rgba(15,23,42,.1)}.appointment-photo-light.gray span{background:#94a3b8}.appointment-photo-light.red span{background:#fca5a5;box-shadow:0 0 0 4px #fee2e2,0 2px 8px rgba(220,38,38,.3);animation:photo-status-pulse 1.8s infinite}.appointment-photo-light.green span{background:#22c55e;box-shadow:0 0 0 4px #dcfce7,0 2px 8px rgba(22,163,74,.3)}.appointment-photo-light.red:hover,.appointment-photo-light.green:hover{transform:scale(1.13);filter:saturate(1.15)}.appointment-photo-light:disabled{opacity:1;cursor:default}.appointment-photo-light::before{content:"";position:absolute;right:50%;bottom:calc(100% + 5px);z-index:1602;border:6px solid transparent;border-top-color:#0f172a;transform:translateX(50%);opacity:0;visibility:hidden;pointer-events:none;transition:.15s ease}.appointment-photo-light::after{content:attr(data-tooltip);position:absolute;right:50%;bottom:calc(100% + 16px);z-index:1601;width:max-content;max-width:260px;padding:8px 11px;border-radius:9px;background:#0f172a;color:#fff;font-family:inherit;font-size:10px;font-weight:700;line-height:1.8;white-space:normal;text-align:right!important;direction:rtl;box-shadow:0 9px 24px rgba(15,23,42,.3);transform:translateX(50%) translateY(4px);opacity:0;visibility:hidden;pointer-events:none;transition:.15s ease}.appointment-photo-light:hover::before,.appointment-photo-light:hover::after,.appointment-photo-light:focus-visible::before,.appointment-photo-light:focus-visible::after{opacity:1;visibility:visible}.appointment-photo-light:hover::after,.appointment-photo-light:focus-visible::after{transform:translateX(50%) translateY(0)}.photo-filter-dropdown{right:auto;left:4px;min-width:125px}.photo-filter-dot{width:12px;height:12px;flex:0 0 12px;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(15,23,42,.12)}.photo-filter-dot.gray{background:#94a3b8}.photo-filter-dot.red{background:#fca5a5}.photo-filter-dot.green{background:#22c55e}@keyframes photo-status-pulse{0%,100%{box-shadow:0 0 0 3px #fee2e2,0 2px 8px rgba(220,38,38,.25)}50%{box-shadow:0 0 0 6px rgba(254,226,226,.65),0 2px 10px rgba(220,38,38,.35)}}
.appointment-photo-light.not-required{cursor:not-allowed!important;opacity:.72;filter:grayscale(.15)}.appointment-photo-light.not-required:hover{transform:none!important;filter:grayscale(.15)}
.row-history-btn{width:26px;height:26px;display:inline-grid;place-items:center;flex:0 0 26px;margin:0;border:1px solid #c7d2fe;border-radius:8px;background:#eef2ff;color:#4f46e5;cursor:pointer;transition:.2s}.row-history-btn:hover{border-color:#a5b4fc;background:#e0e7ff}.row-history-btn svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.appointment-history-overlay{position:fixed;inset:0;z-index:1000020;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.55);backdrop-filter:blur(5px)}.appointment-history-modal{width:min(720px,96vw);max-height:90vh;display:flex;flex-direction:column;overflow:hidden;border:1px solid #e2e8f0;border-radius:20px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.32);direction:rtl}.appointment-history-modal>header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:18px 20px;border-bottom:1px solid #e2e8f0;background:linear-gradient(135deg,#eff6ff,#f0fdf4)}.appointment-history-modal header small{color:#2563eb;font-size:10px;font-weight:900}.appointment-history-modal h3{margin:4px 0;font-size:20px}.appointment-history-modal header p{margin:0;color:#64748b;font-size:11px}.appointment-history-modal header button{width:34px;height:34px;border:0;border-radius:9px;background:#fff;color:#64748b;font-size:22px;cursor:pointer}.appointment-history-filters{display:flex;gap:7px;flex-wrap:wrap;padding:12px 18px;border-bottom:1px solid #e2e8f0;background:#fff}.appointment-history-filters button{height:32px;padding:0 12px;border:1px solid #dbeafe;border-radius:999px;background:#f8fbff;color:#475569;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.appointment-history-filters button.active{border-color:#2563eb;background:#2563eb;color:#fff}.appointment-history-empty{min-height:220px;display:grid;place-items:center;color:#64748b;font-size:12px;font-weight:900}.appointment-history-timeline{overflow:auto;padding:18px 22px}.appointment-history-timeline article{position:relative;display:grid;grid-template-columns:18px minmax(0,1fr);gap:10px;padding-bottom:14px}.appointment-history-timeline article:not(:last-child)::before{content:"";position:absolute;right:8px;top:18px;bottom:-2px;width:2px;background:#dbeafe}.appointment-history-timeline article>i{position:relative;z-index:1;width:16px;height:16px;border:3px solid #bfdbfe;border-radius:50%;background:#2563eb;box-shadow:0 0 0 3px #fff}.appointment-history-timeline article>div{padding:11px 13px;border:1px solid #e2e8f0;border-radius:12px;background:#fff}.appointment-history-card-head{display:flex;align-items:center;justify-content:space-between;gap:10px}.appointment-history-card-head strong{color:#1e293b;font-size:13px}.appointment-history-card-head time{color:#64748b;font-size:10px;direction:ltr}.appointment-history-timeline p{margin:5px 0 0;color:#64748b;font-size:10px}.appointment-history-timeline p b{color:#1d4ed8}.appointment-history-timeline small{display:block;margin-top:7px;padding-top:7px;border-top:1px solid #f1f5f9;color:#475569;font-size:10px;line-height:1.8;word-break:break-word}

/* ستون عملیات فقط دکمهٔ سه‌نقطه دارد و ستون‌های عکس قبل/بعد مثل ستون‌های
   پیامک، تیتر دوخطی دارند تا هر سه ستون جمع‌تر باشند. */
/* products.vue یک min-width سراسری 92px با !important روی .row-action-col دارد. */
.main-schedule-table .row-action-col { width: 50px !important; min-width: 50px !important; max-width: 50px !important; }
.main-schedule-table th.row-action-col { padding-right: 2px !important; padding-left: 2px !important; font-size: 10px; }
.main-schedule-table .row-actions-trigger { width: 32px; padding: 0; gap: 0; }
.main-schedule-table .photo-status-col { width: 60px; min-width: 60px; max-width: 60px; }
.main-schedule-table th.photo-status-col .header-with-filter { gap: 3px; }
.main-schedule-table th.photo-status-col .header-with-filter > span:first-child {
  min-width: 0;
  font-size: 10px;
  line-height: 1.35;
  white-space: normal;
}

td.row-action-col {
  white-space: nowrap;
  display:flex;
  align-items:center;
  justify-content:center;
  gap:4px;
  padding:4px 6px !important;
}

.row-tracking-btn {
  width: 26px;
  height: 26px;
  display: inline-grid;
  place-items: center;
  vertical-align: middle;
  margin-left: 5px;
  border: 1px solid #cbd5e1;
  border-radius: 50%;
  background: #f8fafc;
  color: #64748b;
  cursor: pointer;
  transition: .2s;
}

.row-tracking-btn svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.row-tracking-btn:hover {
  border-color: #93c5fd;
  background: #eff6ff;
  color: #2563eb;
}

.row-delete-btn {
  width: 28px;
  height: 28px;
  display: inline-grid;
  place-items: center;
  vertical-align: middle;
  border: 0;
  border-radius: 8px;
  background: #fee2e2;
  color: #b91c1c;
  cursor: pointer;
  font-size: 18px;
  font-weight: 900;
  line-height: 1;
  font-family: inherit;
  transition: .2s;
}

.row-delete-btn:hover {
  background: #dc2626;
  color: #fff;
}

.data-row.stripe td {
  background-color: #f9f9f9;
}

/* رنگ‌بندی وضعیت */
.st-given {
  background-color: #bfdbfe !important;
  color: #1e3a8a !important;
}

.st-arrived {
  background-color: #bbf7d0 !important;
  color: #14532d !important;
}

.st-cancel {
  background-color: #d50000 !important;
  color: white !important;
}

.st-noans {
  background-color: #ffcdd2 !important;
}

.st-follow {
  background-color: #bbdefb !important;
}

.st-transferred {
  background-color: #7c3aed !important;
  color: #fff !important;
}

.st-waiting-slot {
  background-color: #facc15 !important;
  color: #713f12 !important;
}

/* رنگ‌بندی انجام کار */
.dn-yes {
  background-color: #c8e6c9 !important;
}

.dn-no {
  background-color: #ffcdd2 !important;
}

.dn-rep {
  background-color: #e1bee7 !important;
}

.dn-trans {
  background-color: #bbdefb !important;
}

.dn-cons {
  background-color: #eeeeee !important;
}

/* رنگ‌بندی پیامک */
.sms-wait {
  background-color: #ffcdd2 !important;
}

.sms-sent {
  background-color: #bbf7d0 !important;
  color: #14532d !important;
}
/* وضعیت روی TD (خیلی مهم برای درست نمایش دادن) */
.main-schedule-table td.st-given {
  background-color: #bfdbfe !important;
  color: #1e3a8a !important;
}

.main-schedule-table td.st-arrived {
  background-color: #bbf7d0 !important;
  color: #14532d !important;
}

.main-schedule-table td.st-cancel {
  background-color: #d50000 !important;
  color: white !important;
}

.main-schedule-table td.st-noans {
  background-color: #ffcdd2 !important;
}

.main-schedule-table td.st-follow {
  background-color: #bbdefb !important;
}

.main-schedule-table td.st-waiting-slot {
  background-color: #facc15 !important;
  color: #713f12 !important;
}

/* ستون خدمات */
.service-cell {
  position: relative;
  overflow: visible !important;
  min-height: 30px;
  text-align: center !important;
}

.service-multiselect {
  min-width: 165px;
  direction: rtl;
  font-size: 12px;
}

.service-multiselect .multiselect__tags {
  min-height: 34px;
  border-radius: 8px;
  border: 1px solid #ddd;
      height: 13px;
    margin-top: 3px;
}

.service-multiselect .multiselect__input,
.service-multiselect .multiselect__single {
  font-size: 12px;
  direction: rtl;
  text-align: right;
}

.service-multiselect .multiselect__content-wrapper {
  direction: rtl;
  text-align: right;
  z-index: 999999;
}

.service-mini-btn {
  width: 28px;
  min-width: 28px;
  height: 28px;
  margin: 0 auto;
  padding: 0;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #64748b;
  cursor: pointer;
  font-family: inherit;
  font-size: 14px;
  font-weight: 700;
  line-height: 1;
  display: inline-grid;
  place-items: center;
  transition: color 0.15s ease, background-color 0.15s ease;
}

.service-mini-btn:hover {
  background: rgba(15, 23, 42, 0.05);
  color: #0f172a;
  transform: none;
  box-shadow: none;
}

.service-mini-btn.service-active {
  background: transparent;
  color: #334155;
}

.service-mini-summary {
  display: none;
}

.service-mini-icon{font-size:13px;line-height:1}.add-service-line-btn:disabled{opacity:.42;cursor:not-allowed;transform:none!important}.service-prerequisite{display:flex;align-items:flex-start;gap:11px;margin:8px 0 12px;padding:12px 14px;border:1px solid #bfdbfe;border-radius:12px;background:linear-gradient(135deg,#eff6ff,#f8fbff);text-align:right;direction:rtl}.service-prerequisite>span{width:28px;height:28px;flex:0 0 28px;display:grid;place-items:center;border-radius:9px;background:#2563eb;color:#fff;font-size:13px;font-weight:1000;box-shadow:0 5px 12px rgba(37,99,235,.2)}.service-prerequisite div{display:grid;gap:4px}.service-prerequisite strong{color:#1e3a8a;font-size:12px}.service-prerequisite p{margin:0;color:#475569;font-size:11px;line-height:1.8}.service-main-row select:disabled{background:#f1f5f9!important;color:#94a3b8!important;cursor:not-allowed}.service-multiselect.multiselect--disabled{opacity:.58;background:#f8fafc}

.service-popup-overlay {
  position: fixed;
  inset: 0;
  z-index: 2147483646;
  display: grid;
  place-items: center;
  padding: 16px;
  overflow: hidden;
  overscroll-behavior: none;
  background: rgba(15, 23, 42, 0.62);
  backdrop-filter: blur(5px);
  direction: rtl;
}

.service-popup {
  position: relative;
  left: auto;
  top: auto;
  margin: 0;
  width: min(960px, 96vw);
  height: min(92dvh, calc(100dvh - 32px));
  max-height: min(92dvh, calc(100dvh - 32px));
  display: flex;
  flex-direction: column;
  gap: 0;
  background: #fff;
  border: 1px solid #dcdcdc;
  border-radius: 14px;
  box-shadow: 0 28px 80px rgba(15, 23, 42, 0.38);
  padding: 10px;
  z-index: 1;
  overflow: hidden;
  overscroll-behavior: contain;
}

/* Path options overlay the card (never in-flow). JS pins to position:fixed while open. */
.service-popup .service-path-selectors .multiselect__content-wrapper {
  position: absolute !important;
  left: 0;
  right: 0;
  top: calc(100% + 4px);
  bottom: auto;
  z-index: 1200;
  margin: 0;
  max-height: 180px; /* JS pin overrides with modal-clamped height; avoid !important */
  overflow-x: hidden;
  overflow-y: auto;
  border: 1px solid #bfdbfe;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 14px 32px rgba(15, 23, 42, 0.22);
  pointer-events: auto;
}
.service-popup .service-path-selectors .multiselect__content-wrapper.service-path-dropdown-fixed {
  position: fixed !important;
  right: auto !important;
  margin: 0 !important;
  /* Above sticky footer/header stacking inside the backdrop-filter overlay. */
  z-index: 2147483647 !important;
  /* top/left/width/max-height set inline by pin helper against modal header/footer */
}
.service-popup.is-path-dropdown-open .service-path-selectors .multiselect__content-wrapper.service-path-dropdown-fixed {
  z-index: 2147483647 !important;
}
/* Compact empty strip (#noOptions / #noResult) — hug content, sit under the trigger. */
.service-popup .service-path-selectors .multiselect__content-wrapper.service-path-dropdown-empty {
  height: auto !important;
  overflow: hidden !important;
}
.service-popup .service-path-selectors .multiselect__content-wrapper.service-path-dropdown-empty .multiselect__content,
.service-popup .service-path-selectors .multiselect__content-wrapper.service-path-dropdown-empty .multiselect__element,
.service-popup .service-path-selectors .multiselect__content-wrapper.service-path-dropdown-empty li {
  display: block;
  width: 100%;
  margin: 0;
  padding: 0;
  list-style: none;
}
.service-popup .service-path-selectors .multiselect__option {
  min-height: 38px;
  padding: 9px 12px;
  color: #0f172a;
  font-size: 12px;
  font-weight: 800;
  line-height: 1.45;
  white-space: normal;
  cursor: pointer;
}
.service-popup .service-path-selectors .multiselect__option--highlight,
.service-popup .service-path-selectors .multiselect__option--selected.multiselect__option--highlight {
  background: #dcfce7 !important;
  color: #166534 !important;
}
.service-path-empty{
  display:block;
  box-sizing:border-box;
  width:100%;
  min-height:40px;
  padding:10px 12px;
  color:#64748b;
  font-size:12px;
  font-weight:800;
  line-height:1.6;
  text-align:right;
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
}
.service-popup .service-path-selectors .multiselect__content-wrapper,
.service-popup .multiselect-enter-active,
.service-popup .multiselect-leave-active{
  transition:none !important;
  animation:none !important;
}

/* «حذف» قرمز روی گزینهٔ انتخاب‌شدهٔ vue-multiselect را نشان نده؛ پاک‌کردن با × جداست. */
.service-popup .service-multiselect .multiselect__option--selected::after,
.service-popup .service-multiselect .multiselect__option--selected.multiselect__option--highlight::after {
  content: none !important;
  display: none !important;
}
.service-popup .service-multiselect .multiselect__option--selected.multiselect__option--highlight {
  background: #dbeafe !important;
  color: #1d4ed8 !important;
}
.service-popup .service-multiselect {
  position: relative;
}
.service-popup .service-path-clear {
  position: absolute;
  top: 50%;
  left: 28px;
  z-index: 5;
  width: 22px;
  height: 22px;
  margin: 0;
  padding: 0;
  transform: translateY(-50%);
  display: grid;
  place-items: center;
  border: 0;
  border-radius: 6px;
  background: #e2e8f0;
  color: #475569;
  font: 700 15px/1 inherit;
  cursor: pointer;
}
.service-popup .service-path-clear:hover {
  background: #fee2e2;
  color: #dc2626;
}

.service-popup-header{
  position: sticky;
  top: 0;
  z-index: 6;
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:10px;
  flex: 0 0 auto;
  margin: -10px -10px 10px;
  padding: 10px;
  background: #fff;
  border-bottom: 1px solid #e2e8f0;
  border-radius: 10px 10px 0 0;
}

.service-popup-title{
  min-width: 0;
  font-weight:700;
  font-size:14px;
}

.service-popup-patient-head{
  display:flex;
  align-items:center;
  gap:10px;
  min-width:0;
}

.service-popup-primary-actions{
  display:flex;
  align-items:center;
  gap:8px;
  flex:0 0 auto;
}

.service-popup-footer{
  position: sticky;
  bottom: 0;
  z-index: 6;
  display:flex;
  align-items:center;
  justify-content:stretch;
  flex: 0 0 auto;
  margin: 8px -10px -10px;
  padding: 10px;
  background: #fff;
  border-top: 1px solid #e2e8f0;
  border-radius: 0 0 10px 10px;
  box-shadow: 0 -6px 14px rgba(15, 23, 42, 0.06);
}
/* Path Multiselect menus are position:fixed — keep meta as the only vertical scrollport
   (do not flip overflow to visible; that lets the page steal the wheel). */
.service-popup.is-path-dropdown-open .service-popup-meta{
  z-index: 30;
}
.service-popup.is-path-dropdown-open .service-popup-footer{
  z-index: 2;
}
.service-popup.is-path-dropdown-open .service-popup-header{
  z-index: 31;
}

.service-popup-add-btn{
  width:100%!important;
  min-width:0;
  height:36px;
  padding:0 12px!important;
  white-space:nowrap;
}

.service-popup-close-btn{
  width:28px;
  height:28px;
  display:grid;
  place-items:center;
  flex:0 0 28px;
  padding:0;
  border:1px solid #e2e8f0;
  border-radius:8px;
  background:#f8fafc;
  color:#64748b;
  font:700 19px/1 inherit;
  cursor:pointer;
  transition:.15s ease;
}

.service-popup-close-btn:hover{
  border-color:#fecaca;
  background:#fff1f2;
  color:#dc2626;
}

.service-item {
  position: relative;
  z-index: 1;
  display: block;
  margin-bottom: 10px;
  padding: 10px 10px 8px;
  border: 1.5px solid #93c5fd;
  border-radius: 12px;
  background: #eff6ff;
  box-shadow: inset 0 0 0 1px rgba(37, 99, 235, 0.08);
}

.service-item .service-card-remove {
  position: absolute;
  top: 8px;
  left: 8px;
  z-index: 6;
  width: 28px;
  height: 28px;
  display: grid;
  place-items: center;
  border: 0;
  border-radius: 8px;
  background: rgba(254, 226, 226, 0.95);
  color: #dc2626;
  font: 700 18px/1 inherit;
  cursor: pointer;
}

.service-item-toolbar{
  position: relative;
  z-index: 4;
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:8px;
  margin: 0 0 6px;
  padding: 0 2px;
}

.service-popup-meta .service-item .service-card-remove{
  position: absolute;
  top: 8px;
  left: 8px;
}

.service-item-toolbar strong{
  color:#1e3a8a;
  font-size:11px;
  font-weight:1000;
}

.service-item-toolbar .remove-service-btn{
  position: relative;
  z-index: 5;
  display:grid;
  place-items:center;
  width:30px;
  height:30px;
  flex:0 0 30px;
  margin:0;
  padding:0;
  border:0;
  border-radius:8px;
  background:#fee2e2;
  color:#dc2626;
  font:700 18px/1 inherit;
  cursor:pointer;
  box-shadow:0 1px 0 rgba(15,23,42,.04);
}

.service-item-toolbar .remove-service-btn:hover{
  background:#fecaca;
}
.service-item.service-item-layer-active,
.service-item:has(.multiselect--active) {
  z-index: 1300;
}
.service-item .service-multiselect {
  position: relative;
  z-index: 1;
}
.service-item .service-multiselect.multiselect--active {
  z-index: 1301;
}
.service-popup.is-path-dropdown-open .service-path-selectors:has(.multiselect--active),
.service-popup.is-path-dropdown-open .service-choice-row:has(.multiselect--active),
.service-popup.is-path-dropdown-open .service-main-row:has(.multiselect--active) {
  position: relative;
  z-index: 1302;
}
.service-main-row{display:flex;align-items:center;gap:6px;direction:rtl;width:100%;flex-wrap:wrap}.service-main-row .service-multiselect{flex:1.35 1 220px;min-width:205px;text-align:right;direction:rtl}.service-main-row .service-select{flex:0 1 118px;min-width:108px;text-align:right;direction:rtl}.service-main-row input{text-align:right;direction:rtl}.service-price-chip{flex:0 0 96px;min-width:96px;max-width:96px;height:32px;display:flex;align-items:center;justify-content:center;padding:0 6px;border:1px solid #bfdbfe;border-radius:7px;background:#eff6ff;color:#1d4ed8;font-size:9.5px;font-weight:900;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.addon-price-chip{min-width:95px;background:#f0fdf4;border-color:#bbf7d0;color:#15803d}
.service-discount-wrap{position:relative;flex:0 0 112px;height:32px}.service-discount-input{width:100%!important;height:32px!important;padding:0 7px 0 45px!important;border:1px solid #fecaca!important;border-radius:7px!important;background:#fff7f7!important;color:#b91c1c!important;font-family:inherit;font-size:10px!important;font-weight:900}.service-discount-wrap>span{position:absolute;left:20px;top:50%;transform:translateY(-50%);padding:2px 3px;border-radius:5px;background:#fee2e2;color:#b91c1c;font-size:8px;font-weight:1000;pointer-events:none}.service-discount-wrap>button{position:absolute;left:3px;top:50%;transform:translateY(-50%);width:15px;height:17px;padding:0;border:0;border-radius:4px;background:#fee2e2;color:#b91c1c;font-family:inherit;font-size:12px;line-height:1;cursor:pointer}.service-discount-wrap.surcharge .service-discount-input{border-color:#bfdbfe!important;background:#eff6ff!important;color:#1d4ed8!important}.service-discount-wrap.surcharge>span,.service-discount-wrap.surcharge>button{background:#dbeafe;color:#1d4ed8}.addon-discount-wrap{flex-basis:112px}
.surcharge-commission-toggle{display:inline-flex!important;align-items:center;gap:4px;height:28px;margin:0!important;padding:0 6px;border:1px solid #bfdbfe;border-radius:7px;background:#eff6ff;color:#1d4ed8;font-size:9px!important;font-weight:900;white-space:nowrap;cursor:pointer}.surcharge-commission-toggle input{width:13px!important;height:13px!important;margin:0!important;accent-color:#2563eb}
.service-addon-toggle{height:32px;display:flex;align-items:center;gap:4px;padding:0 8px;border:1px solid #c4b5fd;border-radius:7px;background:#f5f3ff;color:#6d28d9;font-family:inherit;font-size:10px;font-weight:900;white-space:nowrap;cursor:pointer}.service-addon-toggle:disabled{opacity:.45;cursor:not-allowed}.service-addon-toggle.active{background:#ede9fe;border-color:#8b5cf6}.service-addon-toggle span{display:grid;place-items:center;min-width:17px;height:17px;border-radius:9px;background:#7c3aed;color:#fff}.service-addons-panel{flex:0 0 100%;width:100%;margin-top:4px;padding:10px;border:1px dashed #c4b5fd;border-radius:11px;background:#faf8ff}.service-addons-title{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;color:#5b21b6;font-size:11px;font-weight:900}.service-addons-title small{color:#8b5cf6;font-weight:500}.service-addon-row{display:flex;align-items:center;gap:7px;margin-top:6px}.service-addon-multiselect{flex:1;min-width:220px}.addon-cc-input{width:95px!important}.remove-addon-btn{width:29px;height:29px;border:0;border-radius:7px;background:#fee2e2;color:#dc2626;font-size:18px;cursor:pointer}.add-another-addon-btn{margin-top:8px;padding:6px 10px;border:1px solid #ddd6fe;border-radius:7px;background:#fff;color:#6d28d9;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}
.service-addons-panel{margin-top:7px;direction:rtl;text-align:right}.service-addon-row{direction:rtl}.service-addon-multiselect,.service-addon-multiselect .multiselect__input,.service-addon-multiselect .multiselect__single,.service-addon-multiselect .multiselect__placeholder{text-align:right!important;direction:rtl}.service-addon-multiselect .multiselect__tags{padding-right:9px;padding-left:35px}
.service-section-select{flex:0 0 145px!important;max-width:145px}
.service-section-multiselect{flex:0 0 124px;max-width:124px;min-width:124px;direction:rtl;text-align:right;font-size:11px}
.service-section-multiselect .multiselect__tags{height:34px;min-height:34px;padding:7px 9px 0 32px;overflow:hidden;text-align:right;direction:rtl}
.service-section-multiselect .multiselect__placeholder,.service-section-multiselect .multiselect__single,.service-section-multiselect .multiselect__input{display:block;width:100%;max-width:84px;margin:0;padding:0;overflow:hidden;color:#64748b;font-family:inherit;font-size:10.5px!important;line-height:18px;text-align:right!important;direction:rtl;white-space:nowrap;text-overflow:ellipsis}
.service-section-multiselect .multiselect__single{color:#334155;font-weight:700}
.service-section-multiselect .multiselect__select{right:auto;left:1px;width:30px;height:32px}
.service-section-multiselect .multiselect__content-wrapper{font-family:inherit;font-size:11px;text-align:right;direction:rtl}
.service-section-multiselect .multiselect__option{min-height:34px;padding:8px 10px;text-align:right;white-space:normal}
/* Path row (esp. last/name Multiselect): keep selected label single-line inside the box. */
.service-path-selectors .service-multiselect{
  min-width:0 !important;
  max-width:100%;
}
.service-path-selectors .service-multiselect .multiselect__tags{
  height:34px !important;
  min-height:34px !important;
  max-height:34px !important;
  display:flex !important;
  align-items:center !important;
  overflow:hidden !important;
  /* left pad clears caret + path-clear; right pad for RTL label edge */
  padding:0 10px 0 56px !important;
  box-sizing:border-box;
}
.service-path-selectors .service-multiselect .multiselect__tags-wrap,
.service-path-selectors .service-multiselect .multiselect__strong{
  flex:1 1 auto;
  min-width:0;
  max-width:100%;
  overflow:hidden;
}
.service-path-selectors .service-multiselect .multiselect__single,
.service-path-selectors .service-multiselect .multiselect__placeholder,
.service-path-selectors .service-multiselect .multiselect__input{
  display:block !important;
  flex:1 1 auto;
  width:100% !important;
  max-width:100% !important;
  min-width:0 !important;
  height:20px !important;
  min-height:20px !important;
  max-height:20px !important;
  margin:0 !important;
  padding:0 !important;
  overflow:hidden !important;
  line-height:20px !important;
  white-space:nowrap !important;
  text-overflow:ellipsis !important;
  word-break:normal !important;
  overflow-wrap:normal !important;
}
.service-path-selectors .service-multiselect .multiselect__select{
  height:32px;
}

td.st-given select,
td.st-given {
  background: #bfdbfe !important;
  color: #1e3a8a !important;
}

td.st-arrived select,
td.st-arrived {
  background: #bbf7d0 !important;
  color: #14532d !important;
}

td.st-cancel select,
td.st-cancel {
  background: #d50000 !important;
  color: #fff !important;
}

td.st-noans select,
td.st-noans {
  background: #e2e3e5 !important;
}

td.st-follow select,
td.st-follow {
  background: #cff4fc !important;
}

td.st-transferred select,
td.st-transferred {
  background: #ede9fe !important;
  color: #5b21b6 !important;
  font-weight: 900;
}

td.st-waiting-slot select,
td.st-waiting-slot {
  background: #facc15 !important;
  color: #713f12 !important;
  font-weight: 900;
}

.service-select {
  flex: 1;
  border: 1px solid #ddd !important;
  border-radius: 6px;
  background: #fff !important;
  height: 32px !important;
  min-width: 105px !important;
      padding: 0px 5px;
}

.cc-input {
  width: 85px !important;
  min-width: 85px;
  border: 1px solid #ddd !important;
  border-radius: 6px;
  background: #fff !important;
  height: 32px !important;
  padding: 0 6px;
}

.add-service-line-btn,
.remove-service-btn {
  border: none;
  border-radius: 6px;
  cursor: pointer;
  font-family: inherit;
}

.add-service-line-btn {
    width: 33%;
    background: #0077ff;
    color: #fff;
    padding: 7px 10px;
}

.remove-service-btn {
  background: #c62828;
  color: #fff;
  width: 28px;
  height: 32px;
  flex: 0 0 28px;
}

/* نوار پایین */
.fixed-bottom-bar {
  position: fixed;
  bottom: 10px;
  left: 50%;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  gap: 9px;
  background: rgba(255, 255, 255, 0.95);
  padding: 7px 10px;
  border-radius: 50px;
  box-shadow: 0 4px 15px rgba(0,0,0,0.1);
  z-index: 2147482900;
  max-width: 90%;
  width: auto;
}

.schedule-year-picker {
  height: 34px;
  flex: 0 0 auto;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 0 8px;
  border: 1px solid #dbeafe;
  border-radius: 17px;
  background: #f8fbff;
  color: #2563eb;
}

.schedule-year-picker svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.schedule-year-picker select {
  width: 58px;
  padding: 0;
  border: 0;
  background: transparent;
  color: #1d4ed8;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  outline: none;
  cursor: pointer;
}

.months-scroll-area {
  display: flex;
  gap: 8px;
  min-width: 0;
  width: 100%;
  overflow-x: auto;
  overflow-y: hidden;
  overscroll-behavior-x: contain;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: thin;
  touch-action: pan-x;
}

.month-pill {
  min-width: 72px;
  min-height: 38px;
  flex: 0 0 auto;
  padding: 6px 12px;
  border: 0;
  background: #f0f0f0;
  border-radius: 20px;
  color: #334155;
  cursor: pointer;
  font-family: inherit;
  font-weight: 900;
  font-size: 13px;
  transition: 0.3s;
  white-space: nowrap;
  touch-action: manipulation;
  -webkit-tap-highlight-color: transparent;
}

.month-pill.active {
  background: #0077ff;
  color: white;
}

.month-action-btn,
.schedule-year-picker,
.schedule-year-picker select {
  touch-action: manipulation;
}

.holiday-title {
  margin-right: 10px;
  color: #881337;
  font-size: 12px;
  font-weight: bold;
}

.month-action-btn {
  background: none;
  border: none;
  font-size: 22px;
  cursor: pointer;
  color: #666;
}

.month-action-btn:disabled {
  opacity: .28;
  cursor: not-allowed;
}

.service-red {
  color: #e53935;
  font-weight: bold;
}

.time-input {
  width: 100%;
  padding: 8px 12px;
  font-size: 14px;
  font-family: inherit;
  color: #333;
  background-color: #f9fafb;
  border: 1px solid #e5e7eb;
  border-radius: 8px; /* گوشه‌های گرد و مدرن */
  box-sizing: border-box;
  transition: all 0.2s ease-in-out;
  text-align: center;
  cursor: pointer;
}

/* افکت هنگام رفتن موس روی فیلد */
.time-input:hover {
  background-color: #ffffff;
  border-color: #d1d5db;
}

/* افکت هنگام کلیک روی فیلد (فوکوس) */
.time-input:focus {
  outline: none;
  background-color: #ffffff;
  border-color: #3b82f6; /* رنگ آبی مدرن برای حاشیه */
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2); /* سایه ملایم آبی */
}

/* زیباتر کردن آیکون ساعت در مرورگرهای کروم و سافاری */
.time-input::-webkit-calendar-picker-indicator {
  cursor: pointer;
  opacity: 0.6;
  transition: opacity 0.2s;
}

.holiday-event{
  color:#fff;
  font-size:12px;
  font-weight:700;
  margin-right: 10px;
}

.time-input::-webkit-calendar-picker-indicator:hover {
  opacity: 1;
}

.day-separator-row.holiday-day td {
    background: linear-gradient(135deg, #701a36, #881337) !important;
}

.day-separator-row.holiday-day .day-row-content {
  color: #fff !important;
}
.day-separator-row.today-day td{background:linear-gradient(135deg,#2563eb,#0284c7)!important}.day-separator-row.today-day .day-row-content{color:#fff!important}.today-badge{display:inline-flex;align-items:center;margin-right:8px;padding:2px 7px;border:1px solid rgba(255,255,255,.65);border-radius:999px;background:rgba(255,255,255,.18);color:#fff;font-family:inherit;font-size:9px;font-weight:900;vertical-align:middle}
.day-capacity-full{display:inline;margin-right:8px;padding:0;border:0;border-radius:0;background:transparent;color:#dc2626;font-family:inherit;font-size:11px;font-weight:1000;letter-spacing:.01em;vertical-align:middle;white-space:nowrap}
.day-separator-row.today-day .day-capacity-full,.day-separator-row.holiday-day .day-capacity-full{color:#fecaca;text-shadow:0 1px 0 rgba(127,29,29,.35)}
.timeline-day-label .day-capacity-full{display:block;margin:4px 0 0;font-size:11px;line-height:1.3}
.timeline-day-row.today-day .timeline-day-label .day-capacity-full,.timeline-day-row.holiday-day .timeline-day-label .day-capacity-full{color:#fecaca}

.day-summary-left {
  display: flex;
  align-items: center;
  gap: 14px;
  height: 26px;
  margin-right: 2px;
  padding: 0 11px;
  border-right: 1px solid rgba(255,255,255,.28);
  border-radius: 7px;
  background: rgba(255,255,255,.08);
  font-size: 12px;
  font-weight: bold;
  color: #fff;
}

.day-summary-left span {
  white-space: nowrap;
}


.sms-send-btn{
  background: #4a4a4a;
  color: #fff;
  border: none;
  padding: 8px 18px;
  border-radius: 6px;
  cursor: pointer;
  font-family: inherit;
  transition: 0.2s;
}

.sms-send-btn:hover{
  opacity: 0.9;
  transform: translateY(-1px);
}

.best-staff-month-card{min-height:44px;display:flex;align-items:center;gap:8px;padding:5px 9px;border:1px solid #fde68a;border-radius:13px;background:linear-gradient(135deg,#fffbeb,#fff7ed);box-shadow:0 7px 18px rgba(245,158,11,.12);white-space:nowrap}.best-staff-month-card img,.best-staff-avatar{width:34px;height:34px;flex:0 0 34px;border:2px solid #fbbf24;border-radius:50%;object-fit:cover}.best-staff-avatar{display:grid;place-items:center;background:#fef3c7;color:#92400e;font-size:13px;font-weight:900}.best-staff-copy{display:grid;gap:1px}.best-staff-copy small{color:#b45309;font-size:8px;font-weight:800}.best-staff-copy strong{color:#78350f;font-size:10px}.best-staff-month-card>b{padding:4px 7px;border-radius:8px;background:#f59e0b;color:#fff;font-size:9px}

.monthly-financial-summary{
  min-height:44px;
  display:flex;
  align-items:center;
  padding:4px;
  border:1px solid #e2e8f0;
  border-radius:12px;
  background:rgba(255,255,255,.92);
  box-shadow:0 2px 8px rgba(15,23,42,.045);
  direction:rtl;
  white-space:nowrap;
  overflow:hidden;
  transition:border-color .3s ease,box-shadow .3s ease,background .3s ease;
}

.monthly-financial-summary.is-open{
  border-color:#d7e2ef;
  background:rgba(255,255,255,.98);
  box-shadow:0 9px 24px rgba(15,23,42,.08);
}

.monthly-financial-toggle{
  position:relative;
  z-index:1;
  width:34px;
  height:34px;
  flex:0 0 34px;
  display:grid;
  place-items:center;
  padding:0;
  border:0;
  border-radius:9px;
  background:transparent;
  color:#64748b;
  cursor:pointer;
  box-shadow:none;
  transition:color .2s ease,background .2s ease;
}

.monthly-financial-toggle::after{display:none}

.monthly-financial-toggle svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;transition:color .2s ease}
.monthly-financial-toggle:hover{background:rgba(15,23,42,.04);color:#0f172a;transform:none;box-shadow:none}
.monthly-financial-toggle:focus-visible{outline:2px solid rgba(15,23,42,.18);outline-offset:2px}
.monthly-financial-summary.is-open .monthly-financial-toggle{background:transparent;color:#0f172a;box-shadow:none}
.monthly-financial-summary.is-open .monthly-financial-toggle svg{transform:none}

.monthly-financial-content{
  max-width:0;
  min-width:0;
  display:flex;
  align-self:stretch;
  align-items:center;
  overflow:hidden;
  opacity:0;
  transform:translateX(10px);
  pointer-events:none;
  transition:max-width .5s cubic-bezier(.22,1,.36,1),opacity .22s ease,transform .38s cubic-bezier(.22,1,.36,1);
}

.monthly-financial-summary.is-open .monthly-financial-content{
  max-width:480px;
  opacity:1;
  transform:translateX(0);
  pointer-events:auto;
}

.monthly-financial-period{
  align-self:stretch;
  display:grid;
  place-items:center;
  min-width:66px;
  margin-right:5px;
  padding:0 10px;
  border-radius:8px;
  background:#f8fafc;
  color:#64748b;
  font-size:11px;
  font-weight:900;
}

.monthly-financial-item{
  position:relative;
  display:grid;
  grid-template-columns:auto auto;
  align-items:center;
  column-gap:7px;
  row-gap:3px;
  min-width:148px;
  padding:8px 16px 8px 12px;
  color:#0f172a;
}

.monthly-financial-item + .monthly-financial-item{border-right:1px solid #eef2f7}
.monthly-financial-item::before{content:"";position:absolute;right:6px;top:12px;width:5px;height:5px;border-radius:50%;background:#3b82f6}
.monthly-financial-item.profit::before{background:#10b981}
.monthly-financial-item small{grid-column:1/-1;color:#64748b;font-size:10px;font-weight:800;line-height:1.45}
.monthly-financial-item strong{color:#0f172a;font-size:15px;font-weight:1000;line-height:1.35;letter-spacing:.01em}
.monthly-financial-item em{color:#94a3b8;font-size:10px;font-style:normal;font-weight:700}

/* خلاصهٔ مالی ماه در حالت شب */
body.dark .monthly-financial-summary{border-color:#2c3038;background:rgba(26,28,34,.94);box-shadow:0 2px 8px rgba(0,0,0,.3)}
body.dark .monthly-financial-summary.is-open{border-color:#3a3f4a;background:#1a1c22;box-shadow:0 9px 24px rgba(0,0,0,.4)}
body.dark .monthly-financial-toggle{background:transparent;color:#9aa0a6;box-shadow:none}
body.dark .monthly-financial-toggle:hover{background:rgba(255,255,255,.04);color:#e8eaed}
body.dark .monthly-financial-toggle::after{display:none}
body.dark .monthly-financial-summary.is-open .monthly-financial-toggle{background:transparent;color:#e8eaed;box-shadow:none}
body.dark .monthly-financial-period{background:#22252d;color:#9aa0a6}
body.dark .monthly-financial-item{color:#e8eaed}
body.dark .monthly-financial-item + .monthly-financial-item{border-right-color:#2c3038}
body.dark .monthly-financial-item small{color:#9aa0a6}
body.dark .monthly-financial-item strong{color:#f1f3f4}
body.dark .monthly-financial-item em{color:#7b818b}

@media(max-width:700px){.monthly-financial-summary.is-open{max-width:100%;box-sizing:border-box}.monthly-financial-summary.is-open .monthly-financial-content{max-width:calc(100vw - 86px);overflow-x:auto}.monthly-financial-period{min-height:36px}.monthly-financial-item{flex:1;min-width:122px}}

.balance-audit-btn {
  height: 36px;
  padding: 0 14px;
  border: 1px solid #fecaca;
  border-radius: 7px;
  background: #fef2f2;
  color: #b91c1c;
  font-family: inherit;
  font-size: 12px;
  font-weight: 1000;
  cursor: pointer;
}

.balance-audit-btn:hover {
  background: #dc2626;
  color: #fff;
  border-color: #dc2626;
}

.balance-audit-overlay {
  position: fixed;
  inset: 0;
  z-index: 1000000;
  display: grid;
  place-items: center;
  padding: 20px;
  background: rgba(15, 23, 42, .58);
  backdrop-filter: blur(5px);
}

.balance-audit-modal {
  width: min(920px, 96vw);
  max-height: 86vh;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 24px 70px rgba(15, 23, 42, .25);
  direction: rtl;
}

.balance-audit-modal header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 16px 18px;
  border-bottom: 1px solid #e5e7eb;
}

.balance-audit-modal header span {
  color: #b91c1c;
  font-size: 12px;
  font-weight: 900;
}

.balance-audit-modal header h3 {
  margin: 4px 0 0;
  color: #111827;
  font-size: 18px;
}

.balance-audit-modal header button {
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 8px;
  background: #f1f5f9;
  color: #475569;
  font-size: 20px;
  cursor: pointer;
}

.balance-audit-table-wrap {
  overflow: auto;
}

.balance-audit-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 12px;
}

.balance-audit-table th,
.balance-audit-table td {
  padding: 11px 10px;
  border-bottom: 1px solid #eef2f7;
  text-align: center;
  white-space: nowrap;
}

.balance-audit-table th {
  position: sticky;
  top: 0;
  background: #f8fafc;
  color: #334155;
  font-weight: 1000;
}

.balance-audit-empty {
  padding: 34px;
  color: #64748b;
  text-align: center;
  font-weight: 900;
}

.balance-audit-danger {
  color: #b91c1c;
  font-weight: 1000;
}

.day-chart-trigger {
  position: relative;
  width: 24px !important;
  height: 24px !important;
  flex: 0 0 24px;
  display: inline-flex !important;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border: 0 !important;
  border-radius: 0;
  background: transparent !important;
  color: #fff !important;
  font-size: 0 !important;
  box-shadow: none;
  transition: opacity .18s ease, transform .18s ease;
}

.day-chart-trigger svg {
  width: 16px;
  height: 16px;
  display: block;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.9;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.day-chart-trigger:hover {
  background: transparent !important;
  border-color: transparent !important;
  box-shadow: none;
  opacity: .72;
  transform: translateY(-1px);
}

.day-chart-trigger:active {
  transform: translateY(0);
}

.timeline-report-day-btn {
  position: relative;
  width: 28px !important;
  height: 28px !important;
  flex: 0 0 28px;
  display: inline-grid !important;
  place-items: center;
  overflow: hidden;
  border: 0 !important;
  border-radius: 0 !important;
  background: transparent !important;
  color: transparent !important;
  font-size: 0 !important;
  box-shadow: none;
}

.timeline-report-day-btn::before {
  content: "";
  width: 15px;
  height: 12px;
  border-left: 1.8px solid #64748b;
  border-bottom: 1.8px solid #64748b;
  border-radius: 0 0 0 2px;
  background:
    linear-gradient(to top, #64748b 0 100%) 3px 6px / 2px 5px no-repeat,
    linear-gradient(to top, #64748b 0 100%) 7px 3px / 2px 8px no-repeat,
    linear-gradient(to top, #64748b 0 100%) 11px 1px / 2px 10px no-repeat;
}

.timeline-report-day-btn:hover {
  background: transparent !important;
  border-color: transparent !important;
  box-shadow: none;
  opacity: .72;
  transform: translateY(-1px);
}

.timeline-report-day-btn:hover::before {
  border-color: #334155;
  background:
    linear-gradient(to top, #334155 0 100%) 3px 6px / 2px 5px no-repeat,
    linear-gradient(to top, #334155 0 100%) 7px 3px / 2px 8px no-repeat,
    linear-gradient(to top, #334155 0 100%) 11px 1px / 2px 10px no-repeat;
}

.daily-report-overlay {
  position: fixed;
  inset: 0;
  z-index: 2147483646;
  display: grid;
  place-items: center;
  padding: 20px;
  background: rgba(15, 23, 42, .62);
  backdrop-filter: blur(7px);
}

.daily-report-modal {
  width: min(1080px, 97vw);
  max-height: 90vh;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid rgba(226, 232, 240, .95);
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 28px 80px rgba(15, 23, 42, .28);
  direction: rtl;
}

.daily-report-modal header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 18px 20px;
  border-bottom: 1px solid #dbeafe;
  background: linear-gradient(135deg, #f8fafc, #ecfdf5);
}

.daily-report-modal header span {
  display: inline-flex;
  width: fit-content;
  padding: 4px 9px;
  border-radius: 999px;
  background: #ccfbf1;
  color: #0f766e;
  font-size: 12px;
  font-weight: 900;
}

.daily-report-modal header h3 {
  margin: 7px 0 0;
  color: #0f172a;
  font-size: 20px;
  font-weight: 1000;
}

.daily-report-modal header button {
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 8px;
  background: #fff;
  color: #475569;
  font-size: 20px;
  cursor: pointer;
}

.daily-report-body {
  overflow: auto;
  padding: 18px;
  background: #f8fafc;
}

.daily-report-kpis {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 14px;
}

.daily-report-kpis article {
  position: relative;
  overflow: hidden;
  padding: 15px;
  border: 1px solid #d1fae5;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 8px 22px rgba(15, 23, 42, .06);
}

.daily-report-kpis article::after {
  content: "";
  position: absolute;
  inset: auto 0 0;
  height: 4px;
  background: var(--daily-kpi-bar, linear-gradient(90deg, #14b8a6, #22c55e));
}

.daily-report-kpis article.daily-kpi-scheduled,
.daily-report-kpis article.daily-kpi-canceled {
  color: #fff;
}

.daily-report-kpis article.daily-kpi-scheduled span,
.daily-report-kpis article.daily-kpi-canceled span,
.daily-report-kpis article.daily-kpi-scheduled strong,
.daily-report-kpis article.daily-kpi-canceled strong {
  color: inherit;
}

.daily-report-kpis article.daily-kpi-done span,
.daily-report-kpis article.daily-kpi-done strong {
  color: #14532d;
}

.daily-report-kpis article.daily-kpi-total {
  border-color: #cbd5e1;
  background: #f8fafc;
}

.daily-report-kpis article.daily-kpi-total::after {
  background: #64748b;
}

.daily-report-kpis span {
  display: block;
  color: #047857;
  font-size: 11px;
  font-weight: 900;
}

.daily-report-kpis strong {
  display: block;
  margin-top: 5px;
  color: #064e3b;
  font-size: 26px;
  line-height: 1;
}

.daily-report-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.daily-report-panel {
  min-width: 0;
  padding: 15px;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 8px 22px rgba(15, 23, 42, .05);
}

.daily-report-panel-wide {
  grid-column: 1 / -1;
}

.daily-report-panel h4 {
  margin: 0 0 13px;
  color: #0f172a;
  font-size: 14px;
  font-weight: 1000;
}

.daily-chart-list {
  display: grid;
  gap: 9px;
}

.daily-chart-row {
  display: grid;
  grid-template-columns: minmax(95px, 135px) minmax(0, 1fr) 42px;
  align-items: center;
  gap: 8px;
  padding: 7px;
  border-radius: 8px;
  background: #f8fafc;
}

.daily-chart-row-source {
  grid-template-columns: minmax(120px, 170px) minmax(0, 1fr) 42px;
}

.daily-chart-row span {
  overflow: hidden;
  color: #334155;
  font-size: 12px;
  font-weight: 800;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.daily-source-label {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  min-width: 0;
}

.daily-source-icon {
  flex: 0 0 auto;
  width: 22px;
  height: 22px;
  display: grid;
  place-items: center;
  border-radius: 7px;
  background: #eff6ff;
  font-style: normal;
  font-size: 13px;
  line-height: 1;
}

.daily-chart-row div {
  height: 12px;
  overflow: hidden;
  border-radius: 999px;
  background: #e2e8f0;
}

.daily-chart-row i {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: #64748b;
  box-shadow: 0 0 0 1px rgba(255,255,255,.35) inset;
}

.daily-chart-row b {
  color: #334155;
  font-size: 12px;
  text-align: left;
}

.daily-chart-empty {
  padding: 12px;
  border-radius: 8px;
  background: #f8fafc;
  color: #94a3b8;
  font-size: 12px;
  font-weight: 800;
  text-align: center;
}

.daily-report-table {
  width: 100%;
  border-collapse: collapse;
  overflow: hidden;
  border-radius: 9px;
  font-size: 12px;
}

.daily-report-table th,
.daily-report-table td {
  padding: 10px 8px;
  border-bottom: 1px solid #eef2f7;
  text-align: center;
}

.daily-report-table th {
  background: #f1f5f9;
  color: #334155;
  font-weight: 1000;
}

@media (max-width: 850px) {
  .daily-report-kpis,
  .daily-report-grid {
    grid-template-columns: 1fr;
  }

  .daily-report-panel-wide {
    grid-column: auto;
  }
}


.resizable-th{
  position: relative;
      text-align: center !important;
}

tr.data-row td {
    text-align: center !important;
}

.resize-handle{
  position: absolute;
  left: 0;
  top: 0;
  width: 6px;
  height: 100%;
  cursor: col-resize;
  background: transparent;
  z-index: 20;
}

.resize-handle:hover{
  background: rgba(0,119,255,0.25);
}

.time-picker-input {
  width: 100%;
  height: 34px;
  border: none;
  outline: none;
  background: transparent;
  text-align: center;
  font-family: inherit;
  font-size: 13px;
  color: #fff;
  cursor: pointer;
}

/* فقط پنجرهٔ بازشوی تقویم بالای همه‌چیز است؛ خود فیلد تاریخ (.vpd-main) نباید
   روی ناوبری، منوی «بیشتر» و منوی کاربری بیفتد. */
.vpd-wrapper,
.vpd-container,
.time-picker-popover {
  z-index: 2147483004 !important;
}

.vpd-wrapper .vpd-container,
.time-picker-popover .vpd-container {
  z-index: 2147483005 !important;
}

.timeline-time-picker-layer {
  position: fixed !important;
  inset: 0 !important;
  z-index: 2147483646 !important;
}

.timeline-time-picker-layer .vpd-container {
  z-index: 2147483646 !important;
}

.service-popup-meta {
    position: relative;
    display: flex;
    gap: 8px;
    flex: 1 1 auto;
    min-height: 0;
    max-height: 100%;
    margin: 0;
    padding: 2px 2px 14px;
    flex-direction: column;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
    overscroll-behavior-y: contain;
    -webkit-overflow-scrolling: touch;
    touch-action: pan-y;
    isolation: isolate;
    scrollbar-gutter: stable;
    scrollbar-width: thin;
    scrollbar-color: #93c5fd #eef2f7;
}

.service-popup-meta::-webkit-scrollbar { width: 10px; }
.service-popup-meta::-webkit-scrollbar-track { background: #eef2f7; border-radius: 999px; }
.service-popup-meta::-webkit-scrollbar-thumb { background: #93c5fd; border: 2px solid #eef2f7; border-radius: 999px; }

/* منوی نواحی و نتایج معرف داخل بدنه بمانند (نه بیرون از فوتر). */
.service-popup-meta .service-tag-menu,
.service-popup-meta .referrer-results {
  z-index: 40;
  max-height: min(220px, 36vh);
  overflow: auto;
}

.service-popup > .referral-section {
  flex: 0 0 auto;
  margin-top: 4px;
  padding-top: 8px;
}

.service-popup-field {
  flex: 1;
}

.service-popup-field .service-select {
  width: 100% !important;
}

.referral-section{
  display:grid;
  grid-template-columns: 1fr 1fr 1fr;
  gap:8px;
  padding-bottom:10px;
  margin-bottom:10px;
  border-bottom:1px solid rgba(0,0,0,0.12);
}

.referral-section.patient-services-referral-actions{grid-template-columns:minmax(170px,1.2fr) minmax(190px,1.4fr) minmax(120px,.8fr);align-items:end}.patient-services-referral-actions .add-service-line-btn{width:100%;height:32px;padding:0 8px}.patient-services-referral-actions .wallet-payment-box{grid-column:auto;justify-content:stretch}.patient-services-referral-actions .wallet-payment-box button{width:100%;height:32px;white-space:nowrap}

/* موجودی و نام معرف، روبه‌روی شمارهٔ معرف در پنل خدمات */
.patient-services-referral-actions .referrer-phone-input{text-align:right;direction:ltr;unicode-bidi:plaintext}
.referrer-wallet-info{min-width:0;min-height:32px;display:flex;flex-direction:column;justify-content:center;gap:1px;padding:3px 10px;border:1px dashed #cbd5e1;border-radius:7px;background:#f8fafc;color:#94a3b8;font-size:10px;font-weight:800;line-height:1.35;box-sizing:border-box;overflow:hidden}
.referrer-wallet-info>*{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.referrer-wallet-info b{font-size:10.5px;font-weight:1000}
.referrer-wallet-info.is-found{border-style:solid;border-color:#86efac;background:#f0fdf4;color:#166534}
.referrer-wallet-info.is-loading,.referrer-wallet-info.is-typing{border-color:#bfdbfe;background:#eff6ff;color:#2563eb}
.referrer-wallet-info.is-missing,.referrer-wallet-info.is-self,.referrer-wallet-info.is-error{border-style:solid;border-color:#fdba74;background:#fff7ed;color:#9a3412}
.dark .referrer-wallet-info{border-color:#334155;background:#1e293b;color:#94a3b8}
.dark .referrer-wallet-info.is-found{border-color:#166534;background:#052e1a;color:#86efac}
.dark .referrer-wallet-info.is-loading,.dark .referrer-wallet-info.is-typing{border-color:#1e40af;background:#172554;color:#93c5fd}
.dark .referrer-wallet-info.is-missing,.dark .referrer-wallet-info.is-self,.dark .referrer-wallet-info.is-error{border-color:#9a3412;background:#431407;color:#fdba74}
.referral-field{min-width:0;display:flex;flex-direction:column;gap:4px;margin:0}
.referral-field-caption{color:#475569;font-size:10px;font-weight:900;line-height:1.3;text-align:right}
.referral-field .service-select{flex:none!important;width:100%!important;min-width:0!important;height:36px!important;box-sizing:border-box}
.patient-services-referral-actions .referrer-wallet-info{height:36px;min-height:36px;padding:2px 10px}
.referral-section.patient-services-referral-actions .add-service-line-btn{height:36px!important}
.referrer-wallet-info b{font-size:11.5px}
.referrer-wallet-info.is-found span{font-size:9.5px;opacity:.85}
.dark .referral-field-caption{color:#cbd5e1}
@media(max-width:700px){.referral-section.patient-services-referral-actions{grid-template-columns:repeat(2,minmax(0,1fr))}.patient-services-referral-actions .add-service-line-btn{grid-column:1/-1}}
@media(max-width:420px){.referral-section.patient-services-referral-actions{grid-template-columns:1fr}}

.referral-rule-label{display:none}.wallet-payment-box{grid-column:1/-1;display:flex;align-items:center;justify-content:flex-end;gap:8px;padding:0;border:0;background:transparent;color:#166534;font-size:11px;font-weight:800}.wallet-payment-box button{min-height:30px;padding:6px 10px;border:0;border-radius:7px;background:#16a34a;color:#fff;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}.wallet-payment-box button:disabled{opacity:.45;cursor:not-allowed}

.money-input-wrap{
  position:relative;
}

.money-input{
  padding-left:72px;
}

.money-suffix{
  position:absolute;
  left:34px;
  top:50%;
  transform:translateY(-50%);
  font-size:11px;
  color:#777;
  pointer-events:none;
}

.pay-score-btn{
  position:absolute;
  left:6px;
  top:50%;
  transform:translateY(-50%);
  width:24px;
  height:24px;
  border:0;
  border-radius:7px;
  cursor:pointer;
  display:flex;
  align-items:center;
  justify-content:center;
  font-size:13px;
}

.score-disabled{
  opacity:.8;
  cursor:not-allowed;
  background:#f5f5f5;
}

.search-highlight-row {
  box-shadow: inset 0 0 0 2px #60a5fa;
}

.search-highlight-row td {
  background: #eff6ff !important;
  transition: background-color .28s ease;
}

/* رنگ نهایی وضعیت «آمد»؛ سبز روشن هم‌تراز با Timeline */
.main-schedule-table td.st-arrived,
.main-schedule-table td.st-arrived select,
td.st-arrived,
td.st-arrived select {
  background: #bbf7d0 !important;
  color: #14532d !important;
  border-color: #86efac !important;
}

/* پیامک‌های ارسال‌شده در پنجرهٔ پایان درمان */
.completion-sms-history{display:flex;flex-wrap:wrap;align-items:center;gap:7px;margin:0 18px 15px;padding:11px 12px;border:1px solid #bbf7d0;border-radius:12px;background:#f0fdf4;color:#166534}.completion-sms-history>strong{margin-left:5px;font-size:11px}.completion-sms-history>span{display:inline-flex;align-items:center;gap:5px;padding:5px 8px;border-radius:8px;background:#fff;color:#15803d;font-size:11px;font-weight:900}.completion-sms-history small{color:#64748b;font-size:9px;font-weight:700}

/* بدهکاری بیمار باید در تمام نوبت‌های او فوراً قابل تشخیص باشد. */
.main-schedule-table tr.debtor-row,
.main-schedule-table tr.creditor-row {
  box-shadow: inset -5px 0 0 #dc2626 !important;
}

.main-schedule-table tr.debtor-row > td:not([class*="st-"]):not([class*="dn-"]):not([class*="sms-"]),
.main-schedule-table tr.creditor-row > td:not([class*="st-"]):not([class*="dn-"]):not([class*="sms-"]) {
  background-color: #fff1f2 !important;
}

.debtor-row .appointment-patient-name input,
.creditor-row .appointment-patient-name input {
  color: #991b1b !important;
  background: #fee2e2 !important;
  border-color: #fca5a5 !important;
  font-weight: 1000 !important;
}

.debtor-warning-icon,
.creditor-warning-icon {
  display: grid !important;
}

.main-schedule-table .debtor-balance-input,
.main-schedule-table .creditor-balance-input {
  color: #dc2626 !important;
  background: transparent !important;
  border-color: #e5e7eb !important;
  font-weight: 1000 !important;
}

/* تنظیم نهایی تایم‌لاین: تراکم بیشتر و رنگ‌بندی دقیقاً بر اساس وضعیت جدول */
.appointment-timeline .timeline-day-row {
  grid-template-columns: 100px minmax(0, 1fr);
  min-height: 166px;
}

.appointment-timeline .timeline-day-label { padding: 14px 12px; }
.appointment-timeline .timeline-slots { gap: 8px; padding: 20px 10px 18px; }

.appointment-timeline .timeline-merge-next-btn {
  align-self: center;
  flex: 0 0 28px;
  width: 28px;
  height: 28px;
  margin-inline: -4px;
  display: grid;
  place-items: center;
  border: 1px solid #cbd5e1;
  border-radius: 50%;
  background: #e5e7eb;
  color: #64748b;
  font-size: 19px;
  font-weight: 1000;
  line-height: 1;
  cursor: pointer;
  transition: .18s ease;
}

.appointment-timeline .timeline-merge-next-btn:hover,
.appointment-timeline .timeline-merge-next-btn:focus-visible {
  border-color: #60a5fa;
  background: #2563eb;
  color: #fff;
  box-shadow: 0 5px 14px rgba(37, 99, 235, .25);
  outline: none;
  transform: scale(1.08);
}

.appointment-timeline .timeline-merge-next-btn:disabled,
.appointment-timeline .timeline-merge-next-btn.is-loading {
  cursor: wait;
  opacity: .55;
  transform: none;
}

.appointment-timeline .timeline-card,
.appointment-timeline .timeline-add-card {
  flex: 0 0 var(--timeline-card-width, 126px) !important;
  width: var(--timeline-card-width, 126px) !important;
  height: 142px;
  border-radius: 10px;
}

.appointment-timeline .timeline-card-body { padding: 16px 7px 6px; gap: 2px; }
.appointment-timeline .timeline-avatar-hitbox { width: 44px; height: 40px; flex-basis: 40px; }
.appointment-timeline .timeline-avatar-hitbox .patient-avatar { width: 40px !important; height: 40px !important; }
.appointment-timeline .timeline-card-body strong { font-size: 11px; line-height: 1.5; }
.appointment-timeline .timeline-card-body span,
.appointment-timeline .timeline-card-body small { font-size: 9px; line-height: 1.45; }
.appointment-timeline .timeline-card-body > span { min-height: 22px; }
.appointment-timeline .timeline-card-body > small { min-height: 14px; }

.appointment-timeline .timeline-card.is-empty {
  border: 1px dashed #d1d5db !important;
  background: #f8fafc !important;
  box-shadow: none !important;
}

.appointment-timeline .timeline-card.is-booked {
  border-color: #93c5fd !important;
  background: #bfdbfe !important;
  box-shadow: none !important;
}

.appointment-timeline .timeline-card.is-waiting-slot {
  border-color: #facc15 !important;
  background: linear-gradient(145deg, #fefce8, #fef08a) !important;
  box-shadow: inset -4px 0 0 #eab308, 0 5px 14px rgba(234, 179, 8, .16) !important;
}

.appointment-timeline .timeline-card.is-waiting-slot .timeline-time-chip {
  border: 1px solid #fde047;
  background: #facc15 !important;
  color: #713f12 !important;
  box-shadow: 0 5px 12px rgba(234, 179, 8, .18);
}

.appointment-timeline .timeline-card.is-waiting-slot .timeline-card-body strong,
.appointment-timeline .timeline-card.is-waiting-slot .timeline-card-body span,
.appointment-timeline .timeline-card.is-waiting-slot .timeline-card-body small {
  color: #713f12 !important;
}

.appointment-timeline .timeline-card.is-waiting-slot .timeline-status-label {
  border: 1px solid #fde047;
  background: #fef08a !important;
  color: #854d0e !important;
}

.appointment-timeline .timeline-card.is-arrived {
  border-color: #86efac !important;
  background: #bbf7d0 !important;
  box-shadow: none !important;
}

.appointment-timeline .timeline-card.is-canceled {
  border-color: #b91c1c !important;
  background: #d50000 !important;
  box-shadow: 0 5px 14px rgba(213, 0, 0, .14) !important;
}

.appointment-timeline .timeline-card.is-transferred {
  border-color: #c4b5fd !important;
  background: linear-gradient(145deg, #f5f3ff, #ede9fe) !important;
  box-shadow: inset -4px 0 0 #7c3aed, 0 5px 14px rgba(124, 58, 237, .14) !important;
}

.appointment-timeline .timeline-card.is-transferred .timeline-time-chip {
  border: 1px solid #c4b5fd;
  background: #7c3aed !important;
  color: #fff !important;
  box-shadow: 0 5px 12px rgba(124, 58, 237, .18);
}

.appointment-timeline .timeline-card.is-transferred .timeline-card-body strong,
.appointment-timeline .timeline-card.is-transferred .timeline-card-body span,
.appointment-timeline .timeline-card.is-transferred .timeline-card-body small {
  color: #4c1d95 !important;
}

.appointment-timeline .timeline-card.is-transferred .timeline-status-label {
  border: 1px solid #c4b5fd;
  background: #ddd6fe !important;
  color: #5b21b6 !important;
}

.appointment-timeline .timeline-card.is-booked .timeline-time-chip {
  border: 1px solid #93c5fd;
  background: #93c5fd !important;
  color: #1e3a8a !important;
  box-shadow: none;
}
.appointment-timeline .timeline-card.is-arrived .timeline-time-chip { background: #86efac !important; color: #14532d !important; }
.appointment-timeline .timeline-card.is-canceled .timeline-time-chip { background: #b91c1c !important; color: #fff !important; }
.appointment-timeline .timeline-card.is-empty .timeline-time-chip { background: #e5e7eb !important; color: #64748b !important; }

.appointment-timeline .timeline-card.is-arrived .timeline-card-body strong,
.appointment-timeline .timeline-card.is-arrived .timeline-card-body span,
.appointment-timeline .timeline-card.is-arrived .timeline-card-body small,
.appointment-timeline .timeline-card.is-arrived .timeline-status-label { color: #14532d !important; }

.appointment-timeline .timeline-card.is-booked .timeline-card-body strong {
  color: #1e3a8a !important;
}

.appointment-timeline .timeline-card.is-booked .timeline-card-body span,
.appointment-timeline .timeline-card.is-booked .timeline-card-body small {
  color: #1e40af !important;
}

.appointment-timeline .timeline-card.is-booked .timeline-status-label {
  border: 1px solid #93c5fd;
  background: #dbeafe !important;
  color: #1e3a8a !important;
}

.appointment-timeline .timeline-card.is-canceled .timeline-card-body strong,
.appointment-timeline .timeline-card.is-canceled .timeline-card-body span,
.appointment-timeline .timeline-card.is-canceled .timeline-card-body small,
.appointment-timeline .timeline-card.is-canceled .timeline-status-label { color: #fff !important; }

.appointment-timeline .timeline-card.is-arrived .timeline-status-label { background: #dcfce7 !important; }
.appointment-timeline .timeline-card.is-canceled .timeline-status-label { background: rgba(255, 255, 255, .2) !important; }

.appointment-timeline .timeline-delete-appointment-btn {
  color: #64748b;
  opacity: .82;
}

.appointment-timeline .timeline-delete-appointment-btn:hover {
  color: #dc2626;
  opacity: 1;
}

.appointment-timeline .timeline-delete-appointment-btn:focus-visible {
  outline: 2px solid rgba(220, 38, 38, .25);
  outline-offset: 2px;
}

.appointment-timeline .timeline-card.is-canceled .timeline-delete-appointment-btn {
  color: rgba(255, 255, 255, .82);
}

.appointment-timeline .timeline-card.is-canceled .timeline-delete-appointment-btn:hover {
  color: #fff;
}

.timeline-actions .timeline-global-search {
  width: min(290px, 34vw);
  min-width: 210px;
  margin: 0;
}

@media (max-width: 760px) {
  .appointment-timeline .timeline-card,
  .appointment-timeline .timeline-add-card { flex-basis: 118px !important; width: 118px !important; }
  .timeline-actions .timeline-global-search { width: 100%; min-width: 0; }
  .timeline-search-wrap { width: 100%; flex-wrap: wrap; }
  .booking-timeline-filters { width:100%; flex-wrap:wrap; }.booking-timeline-filters label { flex:1; }.booking-timeline-filters select { width:100%; }
}
/* Ordered and stable service-section menus */
.section-filter{z-index:1505;isolation:isolate}
.section-filter-menu{right:0;top:calc(100% + 8px);z-index:1510;width:min(310px,calc(100vw - 24px));max-height:min(420px,calc(100vh - 90px));padding:8px;overflow-x:hidden;overflow-y:auto;border:1px solid #cbd5e1;border-radius:14px;background:#fff;box-shadow:0 20px 48px rgba(15,23,42,.24);direction:rtl;text-align:right;overscroll-behavior:contain}
.section-filter-title{position:sticky;top:-8px;z-index:2;margin:-8px -8px 6px;padding:13px 14px 11px;border-bottom:1px solid #e2e8f0;background:#fff;color:#1e293b;text-align:right}
.section-filter-menu label{width:100%;min-height:40px;display:grid;grid-template-columns:20px minmax(0,1fr);align-items:center;gap:10px;margin:2px 0;padding:8px 10px;border:1px solid transparent;border-radius:10px;color:#334155;text-align:right;direction:rtl}
.section-filter-menu label:hover{border-color:#dbeafe;background:#eff6ff}
.section-filter-menu label:has(input:checked){border-color:#93c5fd;background:#eff6ff;color:#1d4ed8;font-weight:900}
.section-filter-menu label span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:right}
.section-filter-menu input{width:17px!important;height:17px!important;margin:0;justify-self:center}
.section-filter-clear{position:sticky;bottom:-8px;height:38px;margin:7px -2px -2px;width:calc(100% + 4px);border-radius:9px}
.service-type-col:has(.service-type-picker[open]){z-index:2200!important}
.service-type-col{min-width:0!important;box-sizing:border-box}.service-type-picker{z-index:1;width:100%;min-width:0;max-width:100%;box-sizing:border-box;direction:rtl;text-align:right}
.service-type-picker[open]{z-index:2200}
.service-type-picker summary{position:relative;min-width:0;max-width:100%;min-height:34px;display:flex;align-items:center;padding:7px 9px 7px 27px!important;text-align:right!important;direction:rtl}
.service-type-picker summary::after{content:'⌄';position:absolute;left:8px;top:50%;transform:translateY(-50%);color:#64748b;font-size:13px;transition:.18s}
.service-type-picker[open] summary{border-color:#60a5fa;background:#eff6ff;color:#1d4ed8;box-shadow:0 0 0 3px rgba(96,165,250,.12)}
.service-type-picker[open] summary::after{transform:translateY(-50%) rotate(180deg)}
.service-type-options{top:calc(100% + 7px);right:0;z-index:2210;width:min(280px,calc(100vw - 24px));max-height:300px;padding:8px;overflow-x:hidden;overflow-y:auto;border:1px solid #bfdbfe;border-radius:13px;background:#fff;box-shadow:0 20px 48px rgba(15,23,42,.26);direction:rtl;text-align:right;overscroll-behavior:contain}
.service-type-options label{width:100%;min-height:38px;display:grid;grid-template-columns:18px minmax(0,1fr);align-items:center;gap:9px;margin:2px 0;padding:7px 9px;border:1px solid transparent;border-radius:9px;text-align:right!important;direction:rtl}
.service-type-options label:hover{border-color:#dbeafe;background:#eff6ff}
.service-type-options label:has(input:checked){border-color:#93c5fd;background:#eff6ff;color:#1d4ed8;font-weight:900}
.service-type-options label span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:right!important}
.service-type-options input{width:16px!important;height:16px!important;margin:0!important}
@media(max-width:900px){
  .service-type-picker summary{min-height:42px!important;padding:9px 11px 9px 32px!important;touch-action:manipulation;-webkit-tap-highlight-color:transparent}
  .service-type-options{position:fixed!important;top:auto!important;right:12px!important;bottom:82px!important;left:12px!important;z-index:2147483550!important;width:auto!important;max-height:min(58vh,430px)!important;padding:10px!important;overscroll-behavior:contain!important;-webkit-overflow-scrolling:touch}
  .service-type-options label{min-height:48px!important;padding:10px 12px!important;touch-action:manipulation;-webkit-tap-highlight-color:transparent}
  .service-type-options input{width:20px!important;height:20px!important;pointer-events:auto!important}
}
@media(max-width:600px){
  .section-filter-menu{position:fixed;top:70px;right:12px;left:12px;width:auto;max-height:calc(100vh - 90px)}
  .fixed-bottom-bar{right:8px;bottom:8px;left:8px;transform:none;display:grid;grid-template-columns:auto 38px minmax(0,1fr) 38px;gap:6px;width:auto;max-width:none;padding:7px;border-radius:18px}
  .time-page.table-view-active{height:100dvh;max-height:100dvh;--table-shell-bottom-gap:84px}
  .table-view-active .table-container::-webkit-scrollbar{width:11px;height:13px}
  .schedule-year-picker{padding:0 6px}.schedule-year-picker svg{display:none}.schedule-year-picker select{width:52px;font-size:10px}
  .month-action-btn{width:38px!important;min-width:38px!important;height:38px!important;padding:0!important}
  .months-scroll-area{gap:6px;width:100%}.month-pill{min-width:68px;min-height:40px;padding:7px 10px;font-size:12px}
}
/* Service-section filter lives in the column header */
.service-section-header-filter{position:relative;overflow:visible!important}
.service-section-filter-dot{width:7px!important;height:7px!important;min-width:7px!important;flex:0 0 7px!important;display:grid!important;place-items:center!important;padding:0!important;border:0!important;border-radius:50%!important;background:#94a3b8!important;color:transparent!important;box-shadow:none!important;opacity:.45;font-size:0!important;cursor:pointer;transition:.16s ease}
.service-section-filter-dot:hover{background:#64748b!important;opacity:.75;box-shadow:none!important}
.service-section-filter-dot.active{width:8px!important;height:8px!important;min-width:8px!important;flex-basis:8px!important;background:#334155!important;opacity:.8;box-shadow:0 0 0 3px rgba(15,23,42,.08)!important;font-size:0!important}
.service-section-filter-dot>span{display:none}
.service-section-header-menu{top:calc(100% + 12px)!important;right:0!important;z-index:6000!important;width:min(310px,calc(100vw - 24px))!important;text-align:right!important}
.service-type-col:has(.service-section-header-menu){z-index:5900!important;overflow:visible!important}
@media(max-width:600px){.service-section-header-menu{position:fixed!important;top:70px!important;right:12px!important;left:12px!important;width:auto!important}}
/* Unified appointment toolbar icon actions */
.top-actions .collapse-all-btn,.top-actions .icon-sms-btn,.top-actions .icon-add-day-btn,.timeline-actions .icon-sms-btn,.timeline-actions .icon-add-day-btn{width:40px!important;height:38px!important;min-width:40px!important;display:grid!important;place-items:center!important;padding:0!important;border:1px solid #bfdbfe!important;border-radius:11px!important;background:#eff6ff!important;color:#2563eb!important;box-shadow:0 5px 13px rgba(37,99,235,.09)!important;transition:background-color .16s ease,border-color .16s ease,transform .16s ease,box-shadow .16s ease!important}
.top-actions .collapse-all-btn:hover,.top-actions .icon-sms-btn:hover,.top-actions .icon-add-day-btn:hover,.timeline-actions .icon-sms-btn:hover,.timeline-actions .icon-add-day-btn:hover{border-color:#60a5fa!important;background:#dbeafe!important;color:#1d4ed8!important;opacity:1!important;transform:translateY(-1px)!important;box-shadow:0 8px 17px rgba(37,99,235,.14)!important}
.top-actions .collapse-all-btn:focus-visible,.top-actions .icon-sms-btn:focus-visible,.top-actions .icon-add-day-btn:focus-visible,.timeline-actions .icon-sms-btn:focus-visible,.timeline-actions .icon-add-day-btn:focus-visible{outline:0;box-shadow:0 0 0 3px rgba(59,130,246,.2)!important}
.top-actions .collapse-all-btn .arrow-all{color:currentColor;font-size:13px;font-weight:1000;line-height:1}
.top-actions .collapse-all-btn:active,.top-actions .icon-sms-btn:active,.top-actions .icon-add-day-btn:active,.timeline-actions .icon-sms-btn:active,.timeline-actions .icon-add-day-btn:active{transform:translateY(0)!important;box-shadow:none!important}
.top-actions .icon-add-day-btn::before,.timeline-actions .icon-add-day-btn::before{content:none!important}
.appointment-timeline .timeline-card.is-empty,.appointment-timeline .timeline-add-card.is-empty{border-color:#cbd5e1!important;background:#e5e7eb!important;color:#64748b!important;box-shadow:none!important}
.appointment-timeline .timeline-card.is-empty .timeline-card-empty span,.appointment-timeline .timeline-add-card.is-empty .timeline-card-empty span,.appointment-timeline .timeline-card-empty span{border:0!important;border-radius:0!important;background:transparent!important;color:#64748b!important;width:auto!important;height:auto!important;box-shadow:none!important}
.filter-btn{color:transparent!important}
.time-profile-overlay{position:fixed;inset:0;z-index:1000004;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.55);backdrop-filter:blur(5px);direction:rtl}.time-profile-modal{width:min(860px,96vw);max-height:88vh;display:flex;flex-direction:column;overflow:hidden;border:1px solid rgba(255,255,255,.72);border-radius:22px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.34)}.time-profile-modal>header{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:16px 18px;border-bottom:1px solid #e2e8f0;background:#f8fafc}.time-profile-head{min-width:0;display:flex;align-items:center;gap:12px}.time-profile-head div{min-width:0}.time-profile-head small{color:#2563eb;font-size:10px;font-weight:1000}.time-profile-head h3{margin:3px 0;color:#0f172a;font-size:20px}.time-profile-head p{margin:0;color:#64748b;font-size:11px;font-weight:800}.time-profile-modal>header>button{width:36px;height:36px;border:0;border-radius:11px;background:#e2e8f0;color:#475569;font-size:22px;cursor:pointer}.time-profile-loading,.time-profile-error,.time-profile-empty{min-height:170px;display:grid;place-items:center;gap:8px;color:#64748b;font-size:13px;font-weight:900}.time-profile-error{color:#b91c1c}.time-profile-body{display:grid;gap:14px;padding:16px 18px;overflow:auto}.time-profile-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.time-profile-stats article{padding:12px;border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc}.time-profile-stats article.danger{border-color:#fecaca;background:#fff7f7}.time-profile-stats span,.time-profile-notes span{display:block;margin-bottom:5px;color:#64748b;font-size:10px;font-weight:1000}.time-profile-stats strong{color:#0f172a;font-size:16px}.time-profile-stats .danger strong{color:#dc2626}.time-profile-notes{display:grid;grid-template-columns:1fr 1fr;gap:10px}.time-profile-notes article{padding:12px;border:1px solid #e2e8f0;border-radius:14px;background:#fff}.time-profile-notes p{margin:0;color:#334155;font-size:12px;line-height:1.9;white-space:pre-wrap}.time-profile-history{display:grid;gap:10px}.time-profile-history>div:first-child{display:flex;align-items:center;justify-content:space-between}.time-profile-history h4{margin:0;color:#0f172a;font-size:15px}.time-profile-history>div:first-child span{color:#64748b;font-size:11px;font-weight:900}.time-profile-history table{width:100%;border-collapse:separate;border-spacing:0;overflow:hidden;border:1px solid #e2e8f0;border-radius:14px;font-size:11px}.time-profile-history th,.time-profile-history td{padding:9px 10px;border-bottom:1px solid #e2e8f0;text-align:center}.time-profile-history th{background:#f8fafc;color:#475569;font-weight:1000}.time-profile-history td{color:#334155}.time-profile-history tr:last-child td{border-bottom:0}.time-profile-more{height:38px;justify-self:center;padding:0 18px;border:1px solid #bfdbfe;border-radius:11px;background:#eff6ff;color:#1d4ed8;font-family:inherit;font-size:11px;font-weight:1000;cursor:pointer}.time-profile-more:disabled{opacity:.6;cursor:wait}@media(max-width:700px){.time-profile-stats,.time-profile-notes{grid-template-columns:1fr}.time-profile-history{overflow:auto}.time-profile-history table{min-width:640px}}
.time-profile-modal{width:min(1040px,96vw)}
.time-profile-section-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:9px}.time-profile-section-head h4{margin:0;color:#0f172a;font-size:15px}.time-profile-section-head span{color:#64748b;font-size:10px;font-weight:800}.time-profile-details{padding:14px;border:1px solid #e2e8f0;border-radius:15px;background:#fff}.time-profile-details-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.time-profile-details-grid article{min-width:0;padding:9px 10px;border:1px solid #edf2f7;border-radius:10px;background:#f8fafc}.time-profile-details-grid span{display:block;margin-bottom:4px;color:#64748b;font-size:9px;font-weight:900}.time-profile-details-grid strong{display:block;overflow:hidden;color:#334155;font-size:11px;font-weight:900;line-height:1.7;text-overflow:ellipsis;white-space:nowrap}.time-profile-details-grid article:has(span:first-child:last-child){display:none}.time-profile-media{padding:14px;border:1px solid #e2e8f0;border-radius:15px;background:#fff}.time-profile-photo-list{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px}.time-profile-photo-list a{display:block;aspect-ratio:1;overflow:hidden;border:1px solid #e2e8f0;border-radius:10px;background:#f1f5f9}.time-profile-photo-list img,.time-profile-photo-list .loading-image{width:100%;height:100%;object-fit:cover;transition:transform .18s ease}.time-profile-photo-list .loading-image{object-fit:unset;display:grid}.time-profile-photo-list a:hover img,.time-profile-photo-list a:hover .loading-image img{transform:scale(1.06)}@media(max-width:700px){.time-profile-details-grid{grid-template-columns:1fr 1fr}.time-profile-photo-list{grid-template-columns:repeat(3,minmax(0,1fr))}.time-profile-details-grid strong{white-space:normal}.time-profile-modal{width:min(100%,96vw)}}
.time-profile-history{overflow:auto}.time-profile-history table{min-width:960px}
.financial-debt-payment{width:100%;display:grid;gap:3px;margin:0 0 13px;padding:12px 14px;border:1px solid #86efac;border-radius:14px;background:linear-gradient(135deg,#f0fdf4,#dcfce7);color:#166534;font-family:inherit;text-align:right;font-size:13px;font-weight:1000;cursor:pointer}.financial-debt-payment small{color:#15803d;font-size:10px;font-weight:800}.financial-debt-payment:disabled{opacity:.55;cursor:wait}
.service-main-row{display:grid!important;gap:0!important;overflow:visible;padding:8px;border:1px solid #93c5fd;border-radius:10px;background:#f8fbff}.service-choice-row{position:relative;z-index:1;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.55fr);align-items:center;gap:10px;width:100%;min-width:0;padding:10px 0;border:0;border-radius:0;background:transparent}.service-choice-row:has(.multiselect--active){z-index:30}.service-details-row{position:relative;display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:10px 0;border:0;border-top:1px dashed #cbd5e1;border-radius:0;background:transparent}.service-row-caption{display:none}.service-details-row .service-row-caption{display:none}.service-choice-row .service-multiselect{min-width:0!important;width:100%!important;max-width:100%!important}.service-choice-row .service-root-multiselect{grid-column:1;grid-row:1}.service-choice-row .service-subsection-multiselect{grid-column:1;grid-row:1}.service-choice-row .service-name-multiselect{grid-column:2;grid-row:1}.service-choice-row .service-tags-multiselect{grid-column:1/-1;grid-row:2;width:min(520px,100%)!important;justify-self:start}.service-choice-row .multiselect__content-wrapper{z-index:40}.service-tags-multiselect .multiselect__tags{min-height:40px!important;padding:5px 34px 5px 8px!important;overflow:hidden!important}.service-tags-multiselect .multiselect__tag{max-width:190px!important;margin:2px!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important}.service-tags-multiselect .multiselect__tag-icon{cursor:pointer!important}.service-tags-multiselect .multiselect__option--selected{display:none!important}.service-tags-multiselect .multiselect__content-wrapper{width:100%!important;max-height:210px!important;overflow:auto!important;border:1px solid #cbd5e1!important;border-radius:9px!important;background:#fff!important;box-shadow:0 12px 28px rgba(15,23,42,.16)!important}.service-tags-multiselect .multiselect__option{min-height:36px!important;padding:8px 11px!important;color:#334155!important;font-size:11px!important;font-weight:800!important}.service-tags-multiselect .multiselect__option--highlight{background:#eff6ff!important;color:#1d4ed8!important}.service-details-row .service-select{flex:0 1 135px;min-width:112px}.service-price-chip{flex-basis:126px;min-width:126px;max-width:126px}@media(max-width:900px){.service-choice-row{grid-template-columns:1fr 1fr}.service-choice-row .service-root-multiselect,.service-choice-row .service-subsection-multiselect,.service-choice-row .service-name-multiselect{grid-row:auto;grid-column:auto}.service-choice-row .service-name-multiselect,.service-choice-row .service-tags-multiselect{grid-column:1/-1}.service-choice-row .service-tags-multiselect{grid-row:auto;width:100%!important}}

.amount-card-only.amount-debtors-only{border-color:#fecaca;background:#fff7f7;color:#b91c1c}.amount-card-only.amount-debtors-only input{accent-color:#dc2626}

/* نتیجهٔ جست‌وجو واضح باشد، بدون اینکه لایهٔ زرد روی نوشته‌ها بیفتد. */
.main-schedule-table tr.search-result-row > td {
  position:relative;
  background:#fde047!important;
  color:#111827!important;
}
.main-schedule-table .day-separator-row.day-has-search-results > td {
  box-shadow: inset 4px 0 0 #f59e0b;
}
.day-search-result-badge {
  display:inline-flex;
  align-items:center;
  min-height:22px;
  margin-inline-start:8px;
  padding:2px 8px;
  border-radius:999px;
  background:#fef3c7;
  color:#92400e;
  font-size:9px;
  font-weight:1000;
  white-space:nowrap;
}
.main-schedule-table tr.search-result-row > td::after {
  display:none!important;
}
.main-schedule-table tr.search-highlight-row { box-shadow:inset 0 0 0 3px #f59e0b!important; }
.main-schedule-table tr.search-highlight-row > td { background:#facc15!important; }
.main-schedule-table tr.search-highlight-row > td:first-child { border-left:5px solid #ea580c!important; }
.main-schedule-table tr.search-result-row input,
.main-schedule-table tr.search-result-row select,
.main-schedule-table tr.search-result-row textarea {
  opacity:1!important;
  border-color:#a16207!important;
  background:#fde047!important;
  color:#111827!important;
  -webkit-text-fill-color:#111827!important;
  font-weight:900!important;
}
.main-schedule-table tr.search-highlight-row input,
.main-schedule-table tr.search-highlight-row select,
.main-schedule-table tr.search-highlight-row textarea {
  background:#facc15!important;
}
.main-schedule-table tr.search-result-row input:disabled,
.main-schedule-table tr.search-result-row select:disabled,
.main-schedule-table tr.search-result-row textarea:disabled {
  opacity:1!important;
}
.main-schedule-table tr.search-result-row td,
.main-schedule-table tr.search-result-row td span,
.main-schedule-table tr.search-result-row td b,
.main-schedule-table tr.search-result-row td small {
  text-shadow:none!important;
}
.appointment-timeline .timeline-card.is-search-result { background:#fde047!important; border-color:#eab308!important; box-shadow:0 0 0 2px rgba(234,179,8,.28)!important; }
.appointment-timeline .timeline-card.is-search-result.is-highlighted { background:#facc15!important; border-color:#ea580c!important; box-shadow:0 0 0 4px rgba(245,158,11,.38),0 12px 22px rgba(15,23,42,.16)!important; }

.timeline-followup-pending {
  position: sticky;
  top: 0;
  z-index: 20;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 12px 16px;
  border-bottom: 1px solid #93c5fd;
  background: linear-gradient(135deg, #eff6ff, #dbeafe);
  color: #1e3a8a;
  box-shadow: 0 7px 18px rgba(37, 99, 235, .12);
}

.timeline-followup-pending div { display: grid; gap: 3px; }
.timeline-followup-pending strong { font-size: 12px; font-weight: 1000; }
.timeline-followup-pending span { font-size: 10px; font-weight: 800; }
.timeline-followup-pending button { height: 34px; padding: 0 12px; border: 1px solid #bfdbfe; border-radius: 9px; background: #fff; color: #2563eb; font-family: inherit; font-size: 10px; font-weight: 900; }

.appointment-timeline .timeline-card.is-empty.is-followup-target {
  border: 2px dashed #3b82f6 !important;
  background: #eff6ff !important;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, .12) !important;
}

/* روز جاری در تایم‌لاین، دقیقاً مانند سربرگ روز فعال در نمای جدولی */
.appointment-timeline .timeline-day-row.today-day .timeline-day-label {
  border-left-color: #1d4ed8;
  background: linear-gradient(135deg, #2563eb, #0284c7);
  color: #fff;
  box-shadow: inset -4px 0 0 #1e40af, 0 6px 18px rgba(37, 99, 235, .2);
}

.appointment-timeline .timeline-day-row.today-day .timeline-day-label strong,
.appointment-timeline .timeline-day-row.today-day .timeline-day-label span {
  color: #fff;
}

.appointment-timeline .timeline-day-row.today-day .timeline-day-label small {
  border: 1px solid rgba(255, 255, 255, .65);
  background: rgba(255, 255, 255, .18);
  color: #fff;
}
.service-tag-picker{position:relative;z-index:35;grid-column:1/-1;grid-row:2;width:min(430px,100%);justify-self:start}.service-tag-trigger{display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:7px;width:100%;height:38px;padding:0 11px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#334155;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.service-tag-trigger>b{justify-self:start;padding:3px 7px;border-radius:999px;background:#ede9fe;color:#6d28d9;font-size:9px}.service-tag-trigger em{justify-self:start;color:#94a3b8;font-size:10px;font-style:normal}.service-tag-trigger i{color:#64748b;font-size:16px;font-style:normal}.service-tag-menu{position:absolute;top:calc(100% + 5px);right:0;z-index:80;display:grid;gap:3px;width:100%;max-height:205px;overflow:auto;padding:6px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;box-shadow:0 14px 30px rgba(15,23,42,.18)}.service-tag-menu label{display:flex;align-items:center;gap:8px;min-height:34px;padding:6px 8px;border-radius:7px;color:#334155;font-size:11px;font-weight:800;cursor:pointer}.service-tag-menu label:hover{background:#eff6ff;color:#1d4ed8}.service-tag-menu input{width:15px!important;height:15px!important;margin:0!important;accent-color:#2563eb}.service-tag-menu-empty{padding:10px 8px;color:#94a3b8;font-size:10px;font-weight:800;text-align:center}.service-tag-chips{display:flex;flex-wrap:wrap;gap:5px;margin-top:6px}.service-tag-chips button{display:inline-flex;align-items:center;gap:5px;max-width:190px;padding:4px 7px;border:0;border-radius:7px;background:#dcfce7;color:#15803d;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}.service-tag-chips button b{font-size:15px;line-height:10px}.service-details-row .service-select{flex:0 1 135px;min-width:112px}.service-price-chip{flex-basis:126px;min-width:126px;max-width:126px}@media(max-width:900px){.service-choice-row{grid-template-columns:1fr 1fr}.service-choice-row .service-root-multiselect,.service-choice-row .service-subsection-multiselect,.service-choice-row .service-name-multiselect{grid-row:auto;grid-column:auto}.service-choice-row .service-name-multiselect,.service-tag-picker{grid-column:1/-1}.service-tag-picker{grid-row:auto;width:100%}}
.service-addons-panel{display:grid;gap:7px;margin-top:10px;padding:12px!important;border-style:solid!important;border-color:#ddd6fe!important;background:#fbfaff!important}.service-addons-title{margin:0!important;padding-bottom:8px;border-bottom:1px solid #ede9fe;font-size:12px!important}.service-addons-title small{padding:3px 7px;border-radius:999px;background:#ede9fe;font-size:9px!important;font-weight:900!important}.service-addon-head,.service-addon-row{display:grid!important;grid-template-columns:minmax(240px,1fr) 105px 150px 170px 32px;align-items:center;gap:9px}.service-addon-head{padding:0 8px;color:#7c3aed;font-size:9px;font-weight:1000}.service-addon-row{margin:0!important;padding:7px;border:1px solid #ede9fe;border-radius:9px;background:#fff}.service-addon-multiselect{min-width:0!important;width:100%!important}.addon-cc-input{width:100%!important}.addon-price-chip{width:100%;min-width:0!important;max-width:none!important}.addon-discount-wrap{width:100%;min-width:0;flex-basis:auto!important}.remove-addon-btn{width:32px!important;height:32px!important}.add-another-addon-btn{justify-self:start;margin:3px 0 0!important}@media(max-width:720px){.service-addon-head{display:none}.service-addon-row{grid-template-columns:1fr 90px 32px}.service-addon-row .addon-price-chip,.service-addon-row .addon-discount-wrap{grid-column:1/3}.add-another-addon-btn{justify-self:stretch}.service-addons-title{align-items:flex-start;flex-direction:column}}
.financial-deposit-lines{display:grid;gap:8px;margin-top:13px;padding:11px;border:1px solid #d7e6dd;border-radius:11px;background:#fafdfb}.financial-deposit-lines>header{display:flex;align-items:center;justify-content:space-between;gap:10px;color:#166534;font-size:12px}.financial-deposit-lines>header>div{display:grid;gap:3px}.financial-deposit-lines>header>div>small{color:#64748b;font-size:9px;font-weight:700}.financial-deposit-lines>header>b{padding:4px 8px;border-radius:7px;background:#dcfce7;color:#15803d;font-size:10px;white-space:nowrap}.financial-deposit-line{display:grid;grid-template-columns:minmax(0,1fr) 170px;gap:12px;align-items:center;padding:10px 11px;border:1px solid #dbe7df;border-radius:10px;background:#fff}.financial-deposit-identity{display:grid;gap:3px;min-width:0}.financial-deposit-identity small,.financial-deposit-amount span{color:#64748b;font-size:9px;font-weight:800}.financial-deposit-identity b{overflow:hidden;color:#172554;font-size:12px;text-overflow:ellipsis;white-space:nowrap}.financial-deposit-identity span{overflow:hidden;color:#64748b;font-size:9px;text-overflow:ellipsis;white-space:nowrap}.financial-deposit-amount{display:grid;gap:3px;min-width:0;margin:0!important;color:#166534!important;font-size:10px!important;font-weight:900}.financial-deposit-amount input{height:38px!important;min-width:0;border-color:#bbf7d0!important;background:#f0fdf4!important}.financial-deposit-empty{margin:0;padding:8px;color:#64748b;font-size:10px;font-weight:800}@media(max-width:620px){.financial-deposit-lines>header{align-items:flex-start;flex-direction:column}.financial-deposit-line{grid-template-columns:1fr}.financial-deposit-amount{grid-column:1/-1}}
.financial-deposit-history{display:grid;gap:6px;margin-top:10px;padding-top:10px;border-top:1px solid #e2e8f0}.financial-deposit-history>header{display:flex;align-items:center;justify-content:space-between;color:#334155;font-size:11px}.financial-deposit-history>header small,.financial-deposit-history>p{margin:0;color:#94a3b8;font-size:9px}.financial-deposit-history article{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;padding:9px 10px;border:1px solid #e2e8f0;border-radius:8px;background:#fff}.financial-deposit-history article>div,.financial-deposit-audit{display:grid;gap:4px;min-width:0;flex:1}.financial-deposit-history article b{color:#15803d;font-size:11px}.financial-deposit-audit>small{display:grid;grid-template-columns:96px minmax(0,1fr);gap:6px;align-items:start;color:#334155;font-size:10px;line-height:1.55;white-space:normal}.financial-deposit-audit>small>span{color:#64748b;font-size:9px;font-weight:800}.financial-deposit-history button{height:28px;padding:0 9px;border:1px solid #fecaca;border-radius:7px;background:#fff5f5;color:#dc2626;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer;flex:0 0 auto}.financial-deposit-history button:disabled{opacity:.55;cursor:wait}
.sms-settings-link{display:inline-block;margin-right:5px;color:#2563eb;font-size:9px;font-style:normal;font-weight:1000;text-decoration:underline;text-underline-offset:2px;cursor:pointer}.sms-settings-link:hover{color:#1d4ed8}

.service-filter-overlay{position:fixed;inset:0;z-index:2147483644;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.58);backdrop-filter:blur(5px);direction:rtl}.service-filter-modal{width:min(920px,96vw);max-height:90vh;display:flex;flex-direction:column;overflow:hidden;border-radius:22px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.38)}.service-filter-modal>header{display:flex;align-items:flex-start;justify-content:space-between;padding:19px 22px;border-bottom:1px solid #e2e8f0;background:linear-gradient(135deg,#eff6ff,#f8fafc)}.service-filter-modal header small{color:#2563eb;font-size:10px;font-weight:900}.service-filter-modal h3{margin:4px 0 0;color:#0f172a;font-size:19px}.service-filter-modal header button{width:35px;height:35px;border:0;border-radius:10px;background:#fff;color:#64748b;font-size:24px;cursor:pointer}.service-filter-groups{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;min-height:300px;padding:18px;overflow:auto}.service-filter-groups fieldset{min-width:0;max-height:430px;overflow:auto;margin:0;padding:12px;border:1px solid #dbeafe;border-radius:14px;background:#f8fbff}.service-filter-groups legend{padding:0 7px;color:#1d4ed8;font-size:13px;font-weight:1000}.service-filter-groups label{display:flex;align-items:center;gap:8px;min-height:37px;padding:7px 8px;border-radius:8px;color:#334155;font-size:11px;font-weight:800;cursor:pointer}.service-filter-groups label:hover{background:#eaf3ff}.service-filter-groups input{width:16px;height:16px;accent-color:#2563eb}.service-filter-groups p{color:#94a3b8;font-size:11px}.service-filter-modal>footer{display:flex;justify-content:flex-end;gap:9px;padding:13px 18px;border-top:1px solid #e2e8f0;background:#f8fafc}.service-filter-modal footer button{height:39px;padding:0 15px;border:0;border-radius:10px;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.service-filter-clear-action{background:#fee2e2;color:#b91c1c}.service-filter-clear-action:disabled{opacity:.45}.service-filter-apply{background:#2563eb;color:#fff}@media(max-width:700px){.service-filter-groups{grid-template-columns:1fr}.service-filter-modal{max-height:96vh}}

/* وضعیت فیلتر فعال باید کاملاً از حالت عادی قابل تشخیص باشد. */
.time-page .main-schedule-table thead th.filtered-header{
  background:#dcfce7!important;
  color:#166534!important;
  border-bottom:3px solid #16a34a!important;
  box-shadow:inset 0 0 0 1px #86efac,0 4px 12px rgba(22,163,74,.16)!important;
}
.time-page .main-schedule-table thead th.filtered-header .header-with-filter>span:first-child{color:#166534!important;font-weight:1000!important}
.time-page .main-schedule-table thead th.filtered-header .filter-btn{width:8px!important;height:8px!important;min-width:8px!important;display:inline-grid!important;place-items:center!important;padding:0!important;border:0!important;border-radius:50%!important;background:#334155!important;color:transparent!important;opacity:.8;box-shadow:0 0 0 3px rgba(15,23,42,.08)!important}
.time-page .main-schedule-table thead th.filtered-header .service-section-filter-dot{border-radius:50%!important;background:#334155!important;opacity:.8}
.amount-filter-modal{width:min(560px,94vw);overflow:hidden;border-radius:20px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.38);direction:rtl}.amount-filter-modal>header{display:flex;align-items:flex-start;justify-content:space-between;padding:19px 22px;border-bottom:1px solid #e2e8f0;background:linear-gradient(135deg,#ecfdf5,#f8fafc)}.amount-filter-modal header small{color:#15803d;font-size:10px;font-weight:900}.amount-filter-modal h3{margin:4px 0 0;color:#0f172a;font-size:19px}.amount-filter-modal header button{width:35px;height:35px;border:0;border-radius:10px;background:#fff;color:#64748b;font-size:24px;cursor:pointer}.amount-filter-body{display:grid;grid-template-columns:1fr 1fr;gap:12px;padding:20px}.amount-filter-body>label:not(.amount-card-only){display:grid;gap:7px;color:#334155;font-size:11px;font-weight:900}.amount-filter-body input[type=text]{height:43px;padding:0 11px;border:1px solid #cbd5e1;border-radius:10px;font-family:inherit;text-align:right}.amount-card-only{grid-column:1/-1;display:flex;align-items:center;gap:9px;padding:11px;border:1px solid #bbf7d0;border-radius:11px;background:#f0fdf4;color:#166534;font-size:11px;font-weight:900}.amount-card-only input{width:17px;height:17px;accent-color:#16a34a}.amount-filter-body p{grid-column:1/-1;margin:0;color:#64748b;font-size:10px}.amount-filter-modal>footer{display:flex;justify-content:flex-end;gap:9px;padding:13px 18px;border-top:1px solid #e2e8f0;background:#f8fafc}.amount-filter-modal footer button{height:39px;padding:0 15px;border:0;border-radius:10px;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}@media(max-width:520px){.amount-filter-body{grid-template-columns:1fr}.amount-card-only,.amount-filter-body p{grid-column:auto}}
.amount-filter-input{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;overflow:hidden;border:1px solid #cbd5e1;border-radius:10px;background:#fff}.amount-filter-body .amount-filter-input input[type=text]{min-width:0;border:0;border-radius:0;outline:0;direction:ltr;text-align:left}.amount-filter-input b{align-self:stretch;display:grid;place-items:center;padding:0 11px;border-right:1px solid #e2e8f0;background:#f8fafc;color:#64748b;font-size:10px;white-space:nowrap}
.time-empty-filter-head>span{display:grid;gap:1px}.time-empty-filter-head small{color:#94a3b8;font-size:7px;font-weight:700;line-height:1.2}.filtered-header .time-empty-filter-head small{color:#15803d!important}.time-filter-body input[type=time]{height:43px;padding:0 10px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;font-family:Tahoma,sans-serif;direction:ltr}.time-filter-body p{grid-column:1/-1;line-height:1.9}

/* مسیر خدمت در حالت معمول سه کنترل دارد؛ هر سه در یک ردیف بمانند. */
.service-choice-row {
  grid-template-columns: minmax(170px, .9fr) minmax(250px, 1.45fr) minmax(190px, .85fr) !important;
  align-items: start !important;
}
.service-choice-row .service-subsection-multiselect {
  grid-column: 1 !important;
  grid-row: 1 !important;
}
.service-choice-row .service-name-multiselect {
  grid-column: 2 !important;
  grid-row: 1 !important;
}
.service-choice-row .service-tag-picker {
  grid-column: 3 !important;
  grid-row: 1 !important;
  width: 100% !important;
  align-self: start;
}
.service-choice-row .service-tag-chips {
  display: flex !important;
  flex-wrap: wrap !important;
  gap: 5px;
  width: 100%;
  max-width: 100%;
  overflow: visible;
}
.service-choice-row .service-tag-chips button {
  flex: 0 1 auto;
  white-space: nowrap;
}
@media (max-width: 900px) {
  .service-choice-row { grid-template-columns: 1fr 1fr !important; }
  .service-choice-row .service-subsection-multiselect { grid-column: 1 !important; }
  .service-choice-row .service-name-multiselect { grid-column: 2 !important; }
  .service-choice-row .service-tag-picker { grid-column: 1 / -1 !important; grid-row: 2 !important; }
}
.financial-invoice-card,.financial-accordion-section{margin-top:12px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;overflow:hidden}.financial-accordion-head{width:100%;display:flex;align-items:center;justify-content:space-between;padding:13px 14px;border:0;background:#f8fafc;color:#172554;font-family:inherit;font-size:12px;font-weight:1000;cursor:pointer}.financial-accordion-head b{color:#2563eb;font-size:11px}.financial-invoice-table-wrap{padding:10px}.financial-invoice-table-wrap table{width:100%;border-collapse:collapse;font-size:10px}.financial-invoice-table-wrap th,.financial-invoice-table-wrap td{padding:9px 7px;border-bottom:1px solid #eef2f7;text-align:right}.financial-invoice-table-wrap th{color:#64748b;background:#f8fafc;font-size:9px}.financial-invoice-table-wrap td small{display:block;color:#94a3b8;font-size:8px;margin-top:3px}.financial-payable-total{display:flex;justify-content:space-between;padding:12px 6px 3px;color:#475569;font-size:11px;font-weight:900}.financial-payable-total strong{color:#2563eb;font-size:15px}.financial-previous-debts{display:grid;gap:7px;margin-top:11px}.financial-previous-debts article{display:grid;grid-template-columns:1fr auto auto;align-items:center;gap:8px;padding:9px;border:1px solid #fecaca;border-radius:10px;background:#fff7f7;color:#7f1d1d;font-size:10px}.financial-previous-debts button{height:29px;padding:0 9px;border:0;border-radius:8px;background:#16a34a;color:#fff;font-family:inherit;font-size:9px;font-weight:900;cursor:pointer}.payment-open>.financial-accordion-head{background:#eff6ff;color:#1d4ed8}
.financial-method-choices{display:flex;flex-wrap:wrap;gap:7px;padding:12px 12px 2px}.financial-method-choices button{height:34px;display:flex;align-items:center;gap:6px;padding:0 11px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#475569;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}.financial-method-choices button span{width:17px;height:17px;display:grid;place-items:center;border-radius:5px;background:#e2e8f0}.financial-method-choices button.active{border-color:#60a5fa;background:#eff6ff;color:#1d4ed8}.financial-method-choices button.active span{background:#2563eb;color:#fff}
.financial-panel-overlay{z-index:2147483600!important;padding:clamp(76px,9vh,110px) 16px 18px!important;place-items:start center!important;overflow:auto}.financial-panel{width:min(760px,96vw)!important;max-height:calc(100vh - 94px)!important;padding:0!important;border-radius:24px!important;overflow:auto!important}.financial-panel>header{position:sticky;top:0;z-index:5;margin:0!important;padding:19px 23px 16px!important;background:linear-gradient(135deg,#eff6ff,#fff 55%,#ecfdf5);border-bottom:1px solid #e2e8f0}.financial-panel>.financial-summary,.financial-panel>.financial-invoice-card,.financial-panel>.financial-accordion-section,.financial-panel>.financial-wallet-settle,.financial-panel>.financial-debt-payment,.financial-panel>footer,.financial-panel>.financial-patient-warning{margin-left:22px;margin-right:22px}.financial-panel>.financial-summary{margin-top:18px}.financial-panel>footer{padding-bottom:20px}

/* Financial workspace: spacious, predictable cards instead of compressed inline controls. */
.financial-panel{width:min(860px,96vw)!important;background:#f8fafc!important;color:#0f172a}.financial-panel>header{align-items:center!important;padding:22px 28px!important;background:linear-gradient(135deg,#eff6ff 0%,#fff 58%,#ecfdf5 100%)!important}.financial-panel>header h3{margin:6px 0 0!important;font-size:21px}.financial-panel>header button{display:grid;place-items:center;cursor:pointer;transition:.18s ease}.financial-panel>header button:hover{background:#e2e8f0;color:#0f172a;transform:rotate(4deg)}
.financial-panel>.financial-summary,.financial-panel>.financial-invoice-card,.financial-panel>.financial-accordion-section,.financial-panel>.financial-wallet-settle,.financial-panel>.financial-debt-payment,.financial-panel>footer,.financial-panel>.financial-patient-warning{margin-left:28px!important;margin-right:28px!important}.financial-summary{grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:12px!important;margin-top:24px!important;margin-bottom:20px!important}.financial-summary article{min-height:92px;padding:15px 16px!important;border-radius:16px!important;align-content:center}.financial-summary article.deposit:last-child{grid-column:auto!important}.financial-summary span{font-size:10px!important}.financial-summary strong{font-size:19px!important;line-height:1.4}.financial-summary small{font-size:9px!important}
.financial-invoice-card,.financial-accordion-section{margin-top:16px!important;border-color:#dbe3ee!important;border-radius:17px!important;box-shadow:0 4px 14px rgba(15,23,42,.035)}.financial-accordion-head{min-height:54px;padding:0 18px!important;background:#fff!important;font-size:13px!important;border-bottom:0!important}.financial-accordion-head b{display:grid;place-items:center;min-width:27px;height:27px;padding:0 7px;border-radius:9px;background:#eff6ff;color:#2563eb!important}.financial-accordion-body{padding:20px;border-top:1px solid #e7edf5;background:#fff}.financial-invoice-table-wrap{padding:4px 18px 16px!important;background:#fff}.financial-invoice-table-wrap table{font-size:11px!important}.financial-invoice-table-wrap th,.financial-invoice-table-wrap td{padding:12px 10px!important}.financial-payable-total{align-items:center;padding:16px 8px 4px!important;border-top:1px solid #e2e8f0}.financial-payable-total strong{font-size:17px!important}
.financial-debt-body{display:grid;grid-template-columns:minmax(220px,.8fr) minmax(320px,1.2fr);align-items:start;gap:18px}.financial-field{display:grid!important;gap:9px!important;margin:0!important;color:#334155!important;font-size:11px!important;font-weight:900!important}.financial-field>span{display:block}.financial-debt-amount-field input{height:48px!important;border-color:#fecaca!important;background:#fffafa!important;color:#b91c1c;font-size:15px;font-weight:1000}.financial-debt-description textarea{width:100%;min-height:112px!important;padding:12px 14px!important;border-radius:12px!important;font-size:11px}.financial-debt-preview{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px;padding:10px 11px;border-radius:10px;background:#fff7ed;color:#9a3412!important;font-size:9px!important;line-height:1.7}.financial-debt-preview b{font-size:10px}.financial-previous-debts{grid-column:1/-1;gap:9px!important;margin-top:2px!important;padding-top:16px;border-top:1px dashed #fecaca}.financial-previous-debts h4{margin:0 0 2px;color:#991b1b;font-size:11px}.financial-previous-debts article{grid-template-columns:minmax(0,1fr) auto 64px!important;gap:14px!important;min-height:52px;padding:10px 12px!important}.financial-previous-debts article>span{display:grid;gap:4px;font-weight:900}.financial-previous-debts article>span small{color:#9f6b6b;font-size:9px}.financial-previous-debts article>b{white-space:nowrap;font-size:11px}.financial-previous-debts button{height:34px!important;border-radius:9px!important;font-size:10px!important}
.financial-debt-lines{grid-column:1/-1;display:grid;gap:10px;padding:16px;border:1px solid #fecaca;border-radius:14px;background:#fffafa}.financial-debt-lines>header{display:flex;align-items:center;justify-content:space-between;gap:10px;color:#991b1b}.financial-debt-lines>header>div{display:grid;gap:3px}.financial-debt-lines>header small{color:#64748b;font-size:9px}.financial-debt-lines>header>b{font-size:10px;white-space:nowrap}.financial-debt-line{display:grid;grid-template-columns:minmax(150px,1fr) 170px minmax(220px,1.3fr);gap:12px;align-items:center;padding:12px;border:1px solid #fee2e2;border-radius:12px;background:#fff}.financial-debt-line label{display:grid;gap:4px;margin:0!important}.financial-debt-line label>span{color:#64748b;font-size:9px;font-weight:800}.financial-debt-line input{height:43px!important;border-color:#fecaca!important;background:#fffafa!important}.financial-debt-line textarea{min-height:43px!important;padding:9px 11px!important;border:1px solid #fecaca!important;border-radius:10px!important;background:#fffafa!important;font-family:inherit;resize:vertical}.financial-debt-lines>.financial-debt-preview{margin-top:2px}
.financial-deposit-body{padding:18px!important;display:grid;gap:12px}.financial-deposit-meta{display:grid;gap:10px;padding:16px;border:1px solid #d7e6dd;border-radius:14px;background:#fafdfb}.financial-deposit-meta>header{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;color:#166534;font-size:12px}.financial-deposit-meta>header>div{display:grid;gap:3px}.financial-deposit-meta>header small{color:#64748b;font-size:9px;font-weight:700}.financial-deposit-meta>header>b{padding:4px 8px;border-radius:7px;background:#dcfce7;color:#15803d;font-size:10px;white-space:nowrap}.financial-deposit-meta-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.financial-deposit-meta-grid label{display:grid;gap:6px;color:#64748b;font-size:10px;font-weight:800}.financial-deposit-meta-grid input,.financial-deposit-meta-grid select,.financial-deposit-meta-grid .financial-date-input{height:43px;width:100%;box-sizing:border-box;padding:0 11px;border:1px solid #dbe7df;border-radius:10px;background:#fff;color:#0f172a;font-family:inherit;font-size:12px;font-weight:800}.financial-deposit-recorder{grid-column:1/-1}.financial-deposit-lines{margin:0!important;padding:16px!important;border-radius:14px!important}.financial-deposit-lines>header{margin-bottom:5px}.financial-deposit-line{grid-template-columns:minmax(0,1fr) 190px!important;padding:13px 14px!important;border-radius:12px!important}.financial-deposit-amount input{height:43px!important}.financial-deposit-history{margin-top:4px!important;padding-top:16px!important;gap:9px!important}.financial-deposit-history article{min-height:45px;padding:9px 12px!important}.financial-deposit-history article small{white-space:normal!important}
.payment-open>.financial-accordion-head{background:#f7fbff!important}.financial-payment-body{padding-top:16px}.financial-method-choices{gap:9px!important;padding:0 0 17px!important}.financial-method-choices button{height:40px!important;padding:0 14px!important;border-radius:11px!important;font-size:10px!important}.financial-payment-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:14px!important;margin:0!important;padding:16px;border:1px solid #dbeafe;border-radius:14px;background:#f8fbff}.financial-payment-grid label,.financial-check-grid label{gap:8px!important;margin:0!important}.financial-payment-grid input,.financial-payment-grid select,.financial-check-grid input{height:46px!important;background:#fff!important}.financial-advanced-toggle{margin-top:14px!important}.financial-check-grid{gap:14px!important;margin-top:12px!important;padding:16px!important}
.financial-configured-payment{grid-column:1/-1;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;padding-bottom:14px;border-bottom:1px dashed #bfdbfe}.financial-configured-payment:last-child{padding-bottom:0;border-bottom:0}.financial-configured-payment label{display:grid}.financial-configured-payment label:nth-child(n+3){grid-column:auto}
.financial-balance-actions{display:flex;flex-wrap:wrap;gap:10px;margin:-8px 28px 4px}.financial-balance-actions button{flex:1;min-width:220px;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border:1px solid;border-radius:12px;background:#fff;font-family:inherit;font-weight:900;cursor:pointer}.financial-balance-actions .debt-action{border-color:#fecaca;color:#b91c1c}.financial-balance-actions .deposit-action{border-color:#bbf7d0;color:#15803d}.financial-balance-actions b{font-size:10px}.swal-financial-details{display:grid;gap:9px;max-height:340px;overflow:auto;text-align:right}.swal-financial-details article{display:grid;gap:6px;padding:11px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc}.swal-financial-details article>b{color:#15803d;font-size:12px}.swal-financial-details article small{color:#475569;font-size:10px;line-height:2}.swal-deposit-audit{display:grid;gap:5px}.swal-deposit-audit>div{display:grid;grid-template-columns:110px minmax(0,1fr);gap:8px;align-items:start}.swal-deposit-audit span{color:#64748b;font-size:10px;font-weight:800}.swal-deposit-audit b{color:#0f172a;font-size:11px;font-weight:800;line-height:1.6;white-space:normal}
.financial-transaction-history{display:grid;gap:8px;margin-bottom:18px;padding:14px;border:1px solid #dbeafe;border-radius:14px;background:#f8fbff}.financial-transaction-history>header{display:flex;align-items:center;justify-content:space-between;margin-bottom:2px;color:#172554;font-size:11px}.financial-transaction-history>header small{padding:4px 8px;border-radius:999px;background:#dbeafe;color:#1d4ed8;font-size:9px}.financial-transaction-history article{display:grid;grid-template-columns:72px minmax(0,1fr) auto auto;align-items:center;gap:12px;padding:11px 12px;border:1px solid #e2e8f0;border-radius:11px;background:#fff}.financial-transaction-type{display:grid;place-items:center;min-height:28px;padding:0 7px;border-radius:8px;background:#dcfce7;color:#15803d;font-size:9px;font-weight:1000}.financial-transaction-type.type-debt{background:#fee2e2;color:#b91c1c}.financial-transaction-type.type-deposit{background:#ede9fe;color:#6d28d9}.financial-transaction-type.type-debt_settlement{background:#fef3c7;color:#92400e}.financial-transaction-history article>div{display:grid;gap:4px}.financial-transaction-history article>div>b{color:#0f172a;font-size:12px}.financial-transaction-history article>div>small{color:#64748b;font-size:9px}.financial-transaction-audit{text-align:left}.financial-transaction-audit span{color:#334155;font-size:9px;font-weight:900}.financial-transaction-audit time{color:#94a3b8;font-size:8px;direction:ltr}.financial-transaction-delete{height:30px;padding:0 9px;border:1px solid #fecaca;border-radius:8px;background:#fff1f2;color:#be123c;font-family:inherit;font-size:9px;font-weight:900;cursor:pointer}.financial-transaction-delete:disabled{cursor:wait;opacity:.55}
.financial-debt-payment,.financial-wallet-settle{box-sizing:border-box!important;width:auto!important;margin-top:16px!important;margin-bottom:0!important;padding:15px 17px!important}.financial-debt-payment{grid-template-columns:40px minmax(0,1fr) 32px!important;align-items:center;gap:12px!important;min-height:76px;border:1px solid #86efac!important;border-radius:16px!important;background:linear-gradient(135deg,#ecfdf5,#dcfce7)!important;box-shadow:0 5px 16px rgba(22,163,74,.12);transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease}.financial-debt-payment:hover{border-color:#22c55e!important;box-shadow:0 9px 24px rgba(22,163,74,.2);transform:translateY(-1px)}.financial-debt-payment:active{transform:translateY(0)}.financial-debt-payment-icon{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:#16a34a;color:#fff;font-size:23px;font-weight:700;box-shadow:0 4px 10px rgba(22,163,74,.22)}.financial-debt-payment-copy{display:grid;gap:5px;text-align:right}.financial-debt-payment-copy b{color:#166534;font-size:13px}.financial-debt-payment-copy small{color:#15803d!important;font-size:10px!important}.financial-debt-payment-arrow{display:grid;place-items:center;width:30px;height:30px;border-radius:9px;background:rgba(255,255,255,.7);color:#15803d;font-size:17px}.financial-panel>footer{position:sticky;bottom:0;z-index:4;box-sizing:border-box;width:100%;justify-content:flex-start!important;margin:22px 0 0!important;padding:16px 28px 22px!important;border-top:1px solid #dbe3ee;background:rgba(248,250,252,.96);backdrop-filter:blur(8px)}.financial-panel>footer button{min-width:128px;height:44px!important;font-size:11px!important}.financial-save{min-width:180px!important}.financial-cancel{background:#fff!important}
@media(max-width:760px){.financial-panel-overlay{padding:10px!important}.financial-panel{width:100%!important;max-height:calc(100vh - 20px)!important;border-radius:18px!important}.financial-panel>header{padding:18px 20px!important}.financial-panel>.financial-summary,.financial-panel>.financial-invoice-card,.financial-panel>.financial-accordion-section,.financial-panel>.financial-wallet-settle,.financial-panel>.financial-debt-payment,.financial-panel>.financial-patient-warning{margin-left:14px!important;margin-right:14px!important}.financial-summary{grid-template-columns:1fr 1fr!important}.financial-summary article.deposit:last-child{grid-column:1/-1!important}.financial-debt-body{grid-template-columns:1fr}.financial-debt-line{grid-template-columns:1fr!important}.financial-debt-lines>header{align-items:flex-start;flex-direction:column}.financial-previous-debts{grid-column:1}.financial-payment-grid,.financial-check-grid{grid-template-columns:1fr!important}.financial-deposit-line{grid-template-columns:1fr!important}.financial-panel>footer{padding:14px!important}.financial-panel>footer button{flex:1;min-width:0}.financial-save{min-width:0!important}}
@media(max-width:480px){.financial-summary{grid-template-columns:1fr!important}.financial-summary article.deposit:last-child{grid-column:auto!important}.financial-accordion-body{padding:14px}.financial-previous-debts article{grid-template-columns:1fr auto!important}.financial-previous-debts button{grid-column:1/-1;width:100%}.financial-method-choices button{flex:1;justify-content:center}.financial-invoice-table-wrap{overflow-x:auto}.financial-invoice-table-wrap table{min-width:560px}.financial-transaction-history article{grid-template-columns:64px 1fr}.financial-transaction-audit{grid-column:1/-1;display:flex!important;justify-content:space-between;text-align:right}}
.financial-transaction-type.type-payment_void{background:#fee2e2;color:#b91c1c}
.financial-previous-debts-panel{margin:14px 28px 0;padding:15px;border:1px solid #fecaca;border-radius:15px;background:#fff7f7}.financial-previous-debts-panel article>span{display:grid;gap:4px}.financial-previous-debts-panel article>span>b{color:#7f1d1d}.financial-previous-debts-panel article>span>small{white-space:normal;line-height:1.8}.financial-previous-debts-panel article>em{padding:6px 9px;border-radius:8px;background:#dcfce7;color:#15803d;font-size:9px;font-style:normal;font-weight:900}.financial-previous-debts-panel .previous-debt-settled{padding-top:5px;border-top:1px dashed #86efac;color:#15803d}@media(max-width:760px){.financial-previous-debts-panel{margin-left:14px;margin-right:14px}.financial-previous-debts-panel article{grid-template-columns:1fr!important}.financial-previous-debts-panel article>button,.financial-previous-debts-panel article>em{width:100%;box-sizing:border-box;text-align:center}}
.financial-debt-line{column-gap:22px!important;row-gap:14px!important}.financial-debt-line-reason{margin-right:6px!important}.financial-payment-allocation{padding:3px 6px;border-radius:6px;background:#f1f5f9;color:#334155!important;font-weight:800}

.appointment-timeline .timeline-card.is-debtor,
.appointment-timeline .timeline-card.is-creditor {
  border-color: #fca5a5 !important;
  background: #fff1f2 !important;
  box-shadow: inset -4px 0 0 #dc2626, 0 5px 14px rgba(220, 38, 38, .14) !important;
}
.appointment-timeline .timeline-card.is-debtor .timeline-time-chip,
.appointment-timeline .timeline-card.is-creditor .timeline-time-chip {
  border-color: #fca5a5 !important;
  background: #dc2626 !important;
  color: #fff !important;
}
/* Dynamic service path: section → every nested subsection → service → tags. */
.service-choice-row{grid-template-columns:minmax(0,1fr)!important}
.service-path-selectors{grid-column:1/-1;display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));align-items:start;gap:10px;min-width:0;overflow:visible}
.service-path-selectors:has(.multiselect--active){position:relative;z-index:40}
.service-choice-row:has(.multiselect--active),
.service-main-row:has(.multiselect--active){overflow:visible}
.service-choice-row .service-path-selectors .service-root-multiselect,
.service-choice-row .service-path-selectors .service-subsection-multiselect,
.service-choice-row .service-path-selectors .service-name-multiselect{grid-column:auto!important;grid-row:auto!important;min-width:0!important}
.service-choice-row .service-tag-picker{grid-column:1/-1!important;grid-row:auto!important}
.service-filter-groups{grid-template-columns:repeat(2,minmax(0,1fr))!important}
@media(max-width:900px){
  .service-path-selectors{grid-template-columns:repeat(2,minmax(0,1fr))}
  .service-choice-row .service-path-selectors .service-name-multiselect{grid-column:1/-1!important}
}
@media(max-width:700px){.service-path-selectors,.service-filter-groups{grid-template-columns:1fr!important}.service-choice-row .service-path-selectors .service-name-multiselect{grid-column:auto!important}}
.automatic-sms-count{width:100%;margin-top:4px;padding:3px 5px!important;border:1px solid #cbd5e1!important;border-radius:7px!important;background:#f8fafc!important;color:#64748b!important;font-family:inherit;font-size:8px!important;font-weight:900;cursor:pointer}.automatic-sms-count span{margin-right:2px;font-size:10px}.automatic-sms-count.active{border-color:#86efac!important;background:#dcfce7!important;color:#15803d!important}.automatic-sms-count.failed{border-color:#fecaca!important;background:#fee2e2!important;color:#b91c1c!important}.row-actions-trigger.automatic-sms-alert{border-color:#f59e0b;background:#fffbeb;color:#b45309;animation:automaticSmsActionPulse 1.15s ease-in-out infinite}.automatic-sms-menu-action{background:linear-gradient(135deg,#f0fdf4,#fff)!important}.automatic-sms-menu-action .action-icon.sms{background:#dcfce7;color:#15803d}@keyframes automaticSmsActionPulse{0%,100%{box-shadow:0 0 0 0 rgba(245,158,11,.22)}50%{box-shadow:0 0 0 6px rgba(245,158,11,0)}}@media(prefers-reduced-motion:reduce){.row-actions-trigger.automatic-sms-alert{animation:none}}
.automatic-sms-modal-overlay{position:fixed;inset:0;z-index:2147483600;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.55);backdrop-filter:blur(5px)}.automatic-sms-modal{width:min(650px,96vw);max-height:min(760px,92vh);display:flex;flex-direction:column;overflow:hidden;border:1px solid rgba(255,255,255,.7);border-radius:24px;background:#f8fafc;box-shadow:0 28px 80px rgba(15,23,42,.32);direction:rtl}.automatic-sms-modal>header{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;padding:22px 24px 18px;border-bottom:1px solid #dcfce7;background:linear-gradient(135deg,#ecfdf5,#fff 62%,#f0f9ff)}.automatic-sms-modal-heading{display:flex;align-items:center;gap:13px}.automatic-sms-modal-icon{width:44px;height:44px;display:grid;place-items:center;flex:0 0 auto;border-radius:14px;background:#16a34a;color:#fff;font-size:21px;box-shadow:0 8px 20px rgba(22,163,74,.22)}.automatic-sms-modal-heading div{display:grid;gap:3px}.automatic-sms-modal-heading small{color:#16a34a;font-size:9px;font-weight:900}.automatic-sms-modal-heading h3{margin:0;color:#0f172a;font-size:19px}.automatic-sms-modal-heading p{margin:0;color:#64748b;font-size:10px}.automatic-sms-modal-close{width:34px;height:34px;display:grid;place-items:center;border:0;border-radius:10px;background:#e2e8f0;color:#475569;font:700 21px/1 inherit;cursor:pointer}.automatic-sms-modal-summary{display:grid;grid-template-columns:repeat(3,1fr);gap:9px;padding:16px 24px 4px}.automatic-sms-modal-summary article{display:flex;align-items:center;justify-content:center;gap:7px;min-height:48px;border:1px solid #e2e8f0;border-radius:13px;background:#fff;color:#64748b}.automatic-sms-modal-summary article strong{font-size:19px;color:#334155}.automatic-sms-modal-summary article span{font-size:9px;font-weight:900}.automatic-sms-modal-summary article.active{border-color:#bbf7d0;background:#f0fdf4;color:#15803d}.automatic-sms-modal-summary article.active strong{color:#15803d}.automatic-sms-modal-summary article.failed{border-color:#fecaca;background:#fff1f2;color:#b91c1c}.automatic-sms-modal-summary article.failed strong{color:#b91c1c}.automatic-sms-modal-list{display:grid;gap:9px;min-height:120px;padding:14px 24px 22px;overflow:auto}.automatic-sms-modal-list>article{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:13px 14px;border:1px solid #dbe4ee;border-radius:15px;background:#fff;box-shadow:0 3px 12px rgba(15,23,42,.035);transition:.18s ease}.automatic-sms-modal-list>article:hover{border-color:#86efac;transform:translateY(-1px)}.automatic-sms-modal-list>article.disabled{background:#f8fafc;opacity:.7}.automatic-sms-modal-list>article.saving{cursor:wait;opacity:.55}.automatic-sms-item-copy{min-width:0;display:flex;align-items:center;gap:10px}.automatic-sms-item-dot{width:9px;height:9px;flex:0 0 auto;border-radius:50%;background:#22c55e;box-shadow:0 0 0 5px #dcfce7}.automatic-sms-modal-list>article.disabled .automatic-sms-item-dot{background:#94a3b8;box-shadow:0 0 0 5px #e2e8f0}.automatic-sms-item-copy>div{min-width:0;display:grid;gap:5px}.automatic-sms-item-copy strong{overflow:hidden;color:#0f172a;font-size:11px;text-overflow:ellipsis;white-space:nowrap}.automatic-sms-item-copy small{color:#64748b;font-size:9px}.automatic-sms-item-side{display:flex;align-items:center;gap:11px;flex:0 0 auto}.automatic-sms-item-side>i{padding:5px 8px;border-radius:8px;background:#f1f5f9;color:#475569;font-size:8px;font-style:normal;font-weight:900;white-space:nowrap}.sms-sent .automatic-sms-item-side>i{background:#dcfce7;color:#15803d}.sms-failed .automatic-sms-item-side>i{background:#fee2e2;color:#b91c1c}.automatic-sms-switch{display:grid;grid-template-columns:34px;justify-items:center;gap:4px;cursor:pointer}.automatic-sms-switch input{position:absolute;opacity:0;pointer-events:none}.automatic-sms-switch span{position:relative;width:34px;height:19px;border-radius:999px;background:#cbd5e1;transition:.18s ease}.automatic-sms-switch span:after{content:'';position:absolute;top:3px;right:3px;width:13px;height:13px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(15,23,42,.25);transition:.18s ease}.automatic-sms-switch input:checked+span{background:#16a34a}.automatic-sms-switch input:checked+span:after{transform:translateX(-15px)}.automatic-sms-switch input:disabled+span{cursor:not-allowed;opacity:.55}.automatic-sms-switch b{color:#64748b;font-size:7px}.automatic-sms-modal-empty{padding:35px;text-align:center;color:#64748b;font-size:11px}.automatic-sms-modal>footer{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:14px 24px;border-top:1px solid #e2e8f0;background:#fff}.automatic-sms-modal>footer p{margin:0;color:#64748b;font-size:9px}.automatic-sms-modal>footer button{min-width:90px;height:36px;border:0;border-radius:10px;background:#0f172a;color:#fff;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}@media(max-width:600px){.automatic-sms-modal-overlay{padding:8px}.automatic-sms-modal{max-height:calc(100vh - 16px);border-radius:18px}.automatic-sms-modal>header,.automatic-sms-modal-summary,.automatic-sms-modal-list,.automatic-sms-modal>footer{padding-left:14px;padding-right:14px}.automatic-sms-modal-list>article{align-items:flex-start;flex-direction:column}.automatic-sms-item-side{width:100%;justify-content:space-between}.automatic-sms-modal>footer{align-items:stretch;flex-direction:column}.automatic-sms-modal>footer button{width:100%}}
.completion-automatic-sms-button{display:flex;align-items:center;gap:10px;width:calc(100% - 36px);margin:0 18px 18px;padding:12px 14px;border:1px solid #86efac;border-radius:14px;background:#f0fdf4;color:#166534;font-family:inherit;text-align:right;cursor:pointer}
.completion-automatic-sms-button:hover{background:#dcfce7}
.completion-automatic-sms-button>span{display:grid;place-items:center;width:30px;height:30px;flex:none;border-radius:9px;background:#dcfce7;color:#15803d;font-size:17px}
.completion-automatic-sms-button strong{font-size:12px}
.completion-automatic-sms-button small{color:#15803d;font-size:10px;font-weight:800}
.completion-automatic-sms-button b{margin-right:auto;font-size:17px}
.row-actions-trigger.automatic-sms-alert{border-color:#4ade80;background:#dcfce7;color:#14532d;animation:automaticSmsActionBlink 1.8s ease-in-out infinite}
@keyframes automaticSmsActionBlink{0%,100%{background:#dcfce7;border-color:#4ade80;box-shadow:0 2px 8px rgba(22,163,74,.12)}50%{background:#86efac;border-color:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.22)}}
@media(prefers-reduced-motion:reduce){.row-actions-trigger.automatic-sms-alert{animation:none}}

/* معرف نوبت: مشتری / پزشک / پرسنل */
.referral-section.patient-services-referral-actions{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))!important;align-items:start}

@media (max-width: 700px) {
  .service-popup-overlay {
    padding: 8px;
  }
  .service-popup {
    width: auto;
    max-width: calc(100vw - 16px);
    height: min(96dvh, calc(100dvh - 16px));
    max-height: min(96dvh, calc(100dvh - 16px));
    margin: 0;
    border-radius: 12px;
  }
  .service-popup-header {
    flex-wrap: wrap;
  }
  .service-popup-footer {
    margin-top: 6px;
    padding: 8px 10px 10px;
  }
  .service-popup-add-btn {
    height: 40px;
  }
}
.referrer-search{position:relative}
.referrer-search-input{width:100%;box-sizing:border-box}
.referrer-chip{display:flex;align-items:center;justify-content:space-between;gap:6px;min-height:32px;padding:3px 8px;border:1px solid #bfdbfe;border-radius:7px;background:#eff6ff;box-sizing:border-box}
.referrer-chip span{display:grid;min-width:0}.referrer-chip b{overflow:hidden;color:#1e3a8a;font-size:11px;text-overflow:ellipsis;white-space:nowrap}.referrer-chip small{color:#64748b;font-size:9px;direction:ltr;text-align:right}
.referrer-chip button{flex:0 0 22px;width:22px;height:22px;border:0;border-radius:6px;background:#dbeafe;color:#1d4ed8;font-size:15px;line-height:1;cursor:pointer}
.referrer-results{position:absolute;inset-inline:0;top:calc(100% + 4px);z-index:30;display:grid;max-height:240px;overflow:auto;padding:4px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;box-shadow:0 14px 30px rgba(15,23,42,.16)}
.referrer-result{display:grid;gap:2px;padding:7px 9px;border:0;border-radius:7px;background:transparent;font-family:inherit;text-align:right;cursor:pointer}.referrer-result:hover{background:#eff6ff}
.referrer-result b{color:#0f172a;font-size:11px}.referrer-result small{color:#64748b;font-size:9.5px}
.referrer-results-state{padding:8px;color:#64748b;font-size:10px;text-align:center}
.timeline-referrer-section{margin:10px 0}
.referrer-resource-hint{display:block;margin-top:3px;color:#64748b;font-size:9.5px;line-height:1.5}

/* منبع تخفیف */
/* هم‌خانوادهٔ خانهٔ «تخفیف»: همان ارتفاع، گوشه و رنگ قرمز ملایم با فلش سفارشی */
.discount-source-select{flex:0 0 104px;width:104px;height:32px!important;min-width:0!important;padding:0 9px 0 22px!important;border:1px solid #fecaca!important;border-radius:7px!important;background:#fff7f7 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath d='M1 1l4 4 4-4' fill='none' stroke='%23b91c1c' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") no-repeat left 8px center!important;color:#b91c1c!important;font-family:inherit;font-size:10px!important;font-weight:900;text-align:right;direction:rtl;appearance:none;-webkit-appearance:none;cursor:pointer;box-shadow:none;transition:border-color .15s,box-shadow .15s}
.discount-source-select:hover{border-color:#fca5a5!important}
.discount-source-select:focus{outline:0;border-color:#f87171!important;box-shadow:0 0 0 3px rgba(248,113,113,.15)}
.discount-source-select:disabled,.discount-source-select.is-discount-source-disabled{opacity:.45;cursor:not-allowed;color:#94a3b8!important;border-color:#e2e8f0!important;background-color:#f8fafc!important}
.discount-source-select option{background:#fff;color:#0f172a;font-weight:700}
.addon-adjustment-cell{display:grid;gap:4px;min-width:0}.addon-adjustment-cell .discount-source-select{width:100%;height:28px!important}
.timeline-discount-source{display:grid;gap:4px}.timeline-discount-source select{height:38px;padding:0 10px 0 26px;border:1px solid #fecaca;border-radius:9px;background:#fff7f7 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath d='M1 1l4 4 4-4' fill='none' stroke='%23b91c1c' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") no-repeat left 10px center;color:#b91c1c;font-family:inherit;font-weight:900;appearance:none;-webkit-appearance:none}

/* ثبت نهایی خدمت */
.service-lock-scope{display:contents}
.service-lock-scope.readonly-locked .multiselect{pointer-events:none;opacity:.8}
.service-item.service-item-finalized,.timeline-service-row.service-item-finalized{border-color:#86efac!important;background:#f0fdf4!important}
.service-item.service-item-finalized .service-main-row,.timeline-service-row.service-item-finalized .timeline-service-details{background:#ecfdf3!important;border-color:#bbf7d0!important}
.service-finalize-bar{flex:0 0 100%;display:flex;align-items:center;justify-content:flex-end;gap:8px;margin-top:6px;padding-top:6px;border-top:1px dashed #e2e8f0;color:#64748b;font-size:10px}
.service-finalize-bar small{margin-inline-end:auto}
.service-finalize-bar.finalized{border-top-color:#86efac}
.service-finalized-badge{padding:3px 8px;border-radius:999px;background:#dcfce7;color:#15803d;font-weight:900;white-space:nowrap}
.service-finalize-btn,.service-unlock-btn{height:28px;padding:0 12px;border:0;border-radius:7px;font-family:inherit;font-size:10.5px;font-weight:900;cursor:pointer;white-space:nowrap}
.service-finalize-btn{background:#16a34a;color:#fff}.service-finalize-btn:disabled{background:#cbd5e1;cursor:not-allowed}
.service-unlock-btn{background:#fef3c7;color:#b45309}

/* نوبت‌های روزهای گذشته در حالت فقط مشاهده */
.readonly-locked .multiselect{pointer-events:none}
.past-readonly-row td{background-image:linear-gradient(0deg,rgba(148,163,184,.08),rgba(148,163,184,.08))}
.past-readonly-notice{margin-bottom:10px;padding:9px 12px;border:1px solid #fde68a;border-radius:10px;background:#fffbeb;color:#92400e;font-size:11px;font-weight:800}

/* کارت خدمت در پنجرهٔ تایم‌لاین: خدمت تمام‌عرض، پزشک و مشاور کنار هم، نوار ثبت نهایی مرتب */
.timeline-modal .timeline-service-fields { gap: 10px 12px; }
.timeline-modal .timeline-service-fields > label { display: grid; gap: 5px; min-width: 0; }
.timeline-modal .timeline-service-fields > label:has(.timeline-service-multiselect) { grid-column: 1 / -1; }
.timeline-modal .timeline-service-fields select { height: 40px; border-radius: 10px; }
.timeline-modal .timeline-service-row > header > button { display: grid; place-items: center; width: 28px; height: 28px; padding: 0; line-height: 1; font-size: 16px; transition: background .15s; }
.timeline-modal .timeline-service-row > header > button:hover { background: #fecaca; }
.timeline-finalize-bar { margin-top: 2px !important; padding: 9px 12px !important; border: 1px dashed #cbd5e1 !important; border-radius: 10px; background: #f8fafc; }
.timeline-finalize-bar.finalized { border: 1px solid #bbf7d0 !important; background: #f0fdf4; }
.timeline-discount-source span, .timeline-service-detail-grid label > span { color: #475569; font-size: 10px; font-weight: 900; }

/* ===== Dark mode: نوبت‌دهی جدولی + پوستهٔ صفحه ===== */
body.dark .time-page,
#app.dark .time-page { color: #e2e8f0; }
body.dark .time-page .top-actions,
body.dark .time-page .timeline-actions,
#app.dark .time-page .top-actions,
#app.dark .time-page .timeline-actions {
  background: #0f172a !important;
  box-shadow: 0 5px 16px rgba(0, 0, 0, .35);
  border-color: #1e293b;
}
body.dark .appointment-view-switch,
#app.dark .appointment-view-switch {
  background: #1e293b;
  border-color: #334155;
  box-shadow: inset 0 1px 0 rgba(255,255,255,.04);
}
body.dark .appointment-view-switch button,
#app.dark .appointment-view-switch button { color: #94a3b8; }
body.dark .appointment-view-switch button:hover,
#app.dark .appointment-view-switch button:hover { color: #93c5fd; }
body.dark .appointment-view-switch button.active,
#app.dark .appointment-view-switch button.active {
  background: #0f172a;
  color: #60a5fa;
  box-shadow: 0 8px 20px rgba(0,0,0,.35);
}
body.dark .global-search-box,
body.dark .appointment-search-navigation,
body.dark .section-filter-toggle,
body.dark .search-collapse-btn,
#app.dark .global-search-box,
#app.dark .appointment-search-navigation,
#app.dark .section-filter-toggle,
#app.dark .search-collapse-btn {
  background: #1e293b !important;
  border-color: #334155 !important;
  color: #e2e8f0 !important;
}
body.dark .global-search-box:focus,
#app.dark .global-search-box:focus {
  border-color: #3b82f6 !important;
  box-shadow: 0 0 0 3px rgba(59,130,246,.25) !important;
}
body.dark .section-filter-menu,
body.dark .filter-dropdown,
body.dark .row-actions-menu,
body.dark .service-type-options,
body.dark .table-patient-results,
body.dark .timeline-patient-results,
#app.dark .section-filter-menu,
#app.dark .filter-dropdown,
#app.dark .row-actions-menu,
#app.dark .service-type-options,
#app.dark .table-patient-results,
#app.dark .timeline-patient-results {
  background: #1e293b !important;
  border-color: #334155 !important;
  color: #e2e8f0 !important;
  box-shadow: 0 18px 45px rgba(0,0,0,.45) !important;
}
body.dark .row-actions-trigger,
#app.dark .row-actions-trigger {
  background: linear-gradient(180deg,#1e293b,#0f172a);
  border-color: #334155;
  color: #cbd5e1;
  box-shadow: 0 3px 8px rgba(0,0,0,.3);
}
body.dark .row-actions-trigger:hover,
body.dark .row-actions-trigger.active,
#app.dark .row-actions-trigger:hover,
#app.dark .row-actions-trigger.active {
  border-color: #3b82f6;
  background: #172554;
  color: #93c5fd;
}
body.dark .service-type-picker summary,
#app.dark .service-type-picker summary {
  background: #1e293b !important;
  border-color: #334155 !important;
  color: #e2e8f0 !important;
}
body.dark .service-type-options label:hover,
body.dark .filter-dropdown label:hover,
#app.dark .service-type-options label:hover,
#app.dark .filter-dropdown label:hover { background: #334155 !important; }

/* جدول */
body.dark .main-schedule-table thead,
body.dark .time-page.table-view-active .main-schedule-table thead th,
#app.dark .main-schedule-table thead,
#app.dark .time-page.table-view-active .main-schedule-table thead th {
  background: #1e293b !important;
  box-shadow: inset 0 -1px 0 #334155;
}
body.dark .sticky-header,
#app.dark .sticky-header {
  background: linear-gradient(180deg, #1e293b 0%, #172033 100%) !important;
  border-left-color: #334155 !important;
  border-bottom-color: #475569 !important;
  color: #f1f5f9 !important;
  box-shadow: 0 4px 10px rgba(0,0,0,.35);
}
body.dark .sticky-header.filtered-header,
#app.dark .sticky-header.filtered-header {
  background: #1e3a5f !important;
  color: #dbeafe !important;
}
body.dark .main-schedule-table td,
#app.dark .main-schedule-table td {
  background-color: #172033 !important;
  border-left-color: #243046 !important;
  border-bottom-color: #1e293b !important;
  color: #e2e8f0 !important;
}
body.dark .main-schedule-table th.soft-column-divider,
body.dark .main-schedule-table td.soft-column-divider,
#app.dark .main-schedule-table th.soft-column-divider,
#app.dark .main-schedule-table td.soft-column-divider {
  border-left-color: #475569 !important;
}
body.dark .data-row.stripe td,
#app.dark .data-row.stripe td {
  background-color: #1a2438 !important;
}
body.dark .main-schedule-table tbody tr.data-row:hover > td,
#app.dark .main-schedule-table tbody tr.data-row:hover > td {
  background-color: #1e3a5f !important;
}
body.dark .main-schedule-table input,
body.dark .main-schedule-table select,
body.dark .main-schedule-table td.time-col,
body.dark .time-col input,
#app.dark .main-schedule-table input,
#app.dark .main-schedule-table select,
#app.dark .main-schedule-table td.time-col,
#app.dark .time-col input {
  color: #e2e8f0 !important;
  background: transparent !important;
}
body.dark .main-schedule-table select option,
#app.dark .main-schedule-table select option {
  background: #1e293b;
  color: #e2e8f0;
}
body.dark .filter-btn,
#app.dark .filter-btn { color: #94a3b8; }
body.dark .no-patient-file,
#app.dark .no-patient-file {
  background: #1e293b;
  border-color: #334155;
  color: #64748b;
}
body.dark .create-patient-file-btn,
#app.dark .create-patient-file-btn {
  background: #172554;
  border-color: #1e40af;
  color: #93c5fd;
}
body.dark .payment-link-btn,
#app.dark .payment-link-btn {
  background: #172554;
  border-color: #1e40af;
  color: #93c5fd;
}
body.dark .payment-link-btn.sent,
#app.dark .payment-link-btn.sent {
  background: #052e16;
  border-color: #166534;
  color: #86efac;
}
body.dark .schedule-loading,
#app.dark .schedule-loading { background: rgba(15, 23, 42, .82); }
body.dark .schedule-loading-card,
#app.dark .schedule-loading-card {
  background: #1e293b;
  border-color: #334155;
  color: #e2e8f0;
}
body.dark .past-readonly-notice,
#app.dark .past-readonly-notice {
  background: #422006;
  border-color: #854d0e;
  color: #fde68a;
}
body.dark .past-readonly-row td,
#app.dark .past-readonly-row td {
  background-image: linear-gradient(0deg, rgba(51,65,85,.35), rgba(51,65,85,.35));
}

/* انجام کار — تیره ولی خوانا */
body.dark .main-schedule-table td.dn-yes,
body.dark .main-schedule-table td.dn-yes select,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-yes,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-yes select,
body.dark .dn-yes,
#app.dark .main-schedule-table td.dn-yes,
#app.dark .main-schedule-table td.dn-yes select,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-yes,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-yes select,
#app.dark .dn-yes { background-color: #14532d !important; color: #bbf7d0 !important; }
body.dark .main-schedule-table td.dn-no,
body.dark .main-schedule-table td.dn-no select,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-no,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-no select,
body.dark .dn-no,
#app.dark .main-schedule-table td.dn-no,
#app.dark .main-schedule-table td.dn-no select,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-no,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-no select,
#app.dark .dn-no { background-color: #7f1d1d !important; color: #fecaca !important; }
body.dark .main-schedule-table td.dn-rep,
body.dark .main-schedule-table td.dn-rep select,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-rep,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-rep select,
body.dark .dn-rep,
#app.dark .main-schedule-table td.dn-rep,
#app.dark .main-schedule-table td.dn-rep select,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-rep,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-rep select,
#app.dark .dn-rep { background-color: #581c87 !important; color: #e9d5ff !important; }
body.dark .main-schedule-table td.dn-trans,
body.dark .main-schedule-table td.dn-trans select,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-trans,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-trans select,
body.dark .dn-trans,
#app.dark .main-schedule-table td.dn-trans,
#app.dark .main-schedule-table td.dn-trans select,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-trans,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-trans select,
#app.dark .dn-trans { background-color: #1e3a5f !important; color: #bfdbfe !important; }
body.dark .main-schedule-table td.dn-cons,
body.dark .main-schedule-table td.dn-cons select,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-cons,
body.dark .main-schedule-table tbody tr.data-row:hover > td.dn-cons select,
body.dark .dn-cons,
#app.dark .main-schedule-table td.dn-cons,
#app.dark .main-schedule-table td.dn-cons select,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-cons,
#app.dark .main-schedule-table tbody tr.data-row:hover > td.dn-cons select,
#app.dark .dn-cons { background-color: #334155 !important; color: #e2e8f0 !important; }

/* وضعیت نوبت */
body.dark .main-schedule-table td.st-given,
body.dark .st-given,
#app.dark .main-schedule-table td.st-given,
#app.dark .st-given { background-color: #1e3a5f !important; color: #bfdbfe !important; }
body.dark .main-schedule-table td.st-arrived,
body.dark .st-arrived,
body.dark select.st-arrived,
#app.dark .main-schedule-table td.st-arrived,
#app.dark .st-arrived,
#app.dark select.st-arrived,
body.dark .sms-sent,
#app.dark .sms-sent { background-color: #14532d !important; color: #86efac !important; }
body.dark .main-schedule-table td.st-noans,
body.dark .st-noans,
body.dark .sms-wait,
#app.dark .main-schedule-table td.st-noans,
#app.dark .st-noans,
#app.dark .sms-wait { background-color: #7f1d1d !important; color: #fecaca !important; }
body.dark .main-schedule-table td.st-follow,
body.dark .st-follow,
#app.dark .main-schedule-table td.st-follow,
#app.dark .st-follow { background-color: #1e3a5f !important; color: #bfdbfe !important; }

/* مودال‌ها و پنل‌های پرتکرار */
body.dark .financial-panel,
body.dark .booking-setup-card,
body.dark .tracking-modal,
body.dark .tracking-referrer,
body.dark .tracking-commission-note,
body.dark .sms-queue-modal,
body.dark .completion-sms-modal,
#app.dark .financial-panel,
#app.dark .booking-setup-card,
#app.dark .tracking-modal,
#app.dark .tracking-referrer,
#app.dark .tracking-commission-note,
#app.dark .sms-queue-modal,
#app.dark .completion-sms-modal {
  background: #172033 !important;
  border-color: #334155 !important;
  color: #e2e8f0 !important;
}
body.dark .tracking-referrer,
body.dark .tracking-commission-note,
#app.dark .tracking-referrer,
#app.dark .tracking-commission-note {
  background: #2a2114 !important;
  border-color: #92400e !important;
  color: #fde68a !important;
}
body.dark .tracking-referrer small,
body.dark .tracking-referrer strong,
body.dark .tracking-referrer p,
body.dark .tracking-referrer em,
#app.dark .tracking-referrer small,
#app.dark .tracking-referrer strong,
#app.dark .tracking-referrer p,
#app.dark .tracking-referrer em {
  color: #fde68a !important;
  background: transparent;
}
body.dark .tracking-referrer em,
#app.dark .tracking-referrer em { background: #3f2e12 !important; }
body.dark .financial-panel h3,
body.dark .booking-setup-card h1,
body.dark .tracking-modal header h3,
body.dark .sms-queue-modal header h3,
body.dark .completion-sms-modal header h3,
#app.dark .financial-panel h3,
#app.dark .booking-setup-card h1,
#app.dark .tracking-modal header h3,
#app.dark .sms-queue-modal header h3,
#app.dark .completion-sms-modal header h3 { color: #f8fafc !important; }
body.dark .financial-summary article,
body.dark .financial-check-grid,
body.dark .financial-advanced-toggle,
body.dark .tracking-modal > header,
body.dark .sms-queue-modal > header,
body.dark .completion-sms-modal > header,
#app.dark .financial-summary article,
#app.dark .financial-check-grid,
#app.dark .financial-advanced-toggle,
#app.dark .tracking-modal > header,
#app.dark .sms-queue-modal > header,
#app.dark .completion-sms-modal > header {
  background: #1e293b !important;
  border-color: #334155 !important;
  color: #e2e8f0 !important;
}
body.dark .financial-panel input,
body.dark .financial-panel select,
body.dark .financial-cancel,
body.dark .tracking-modal header button,
body.dark .sms-queue-modal header button,
body.dark .completion-sms-modal header button,
#app.dark .financial-panel input,
#app.dark .financial-panel select,
#app.dark .financial-cancel,
#app.dark .tracking-modal header button,
#app.dark .sms-queue-modal header button,
#app.dark .completion-sms-modal header button {
  background: #0f172a !important;
  border-color: #334155 !important;
  color: #e2e8f0 !important;
}
body.dark .booking-timeline-filters,
body.dark .booking-filters-toggle,
body.dark .timeline-addon-box,
body.dark .timeline-addon-toggle,
body.dark .timeline-sms-options > label,
#app.dark .booking-timeline-filters,
#app.dark .booking-filters-toggle,
#app.dark .timeline-addon-box,
#app.dark .timeline-addon-toggle,
#app.dark .timeline-sms-options > label {
  background: #1e293b !important;
  border-color: #334155 !important;
  color: #e2e8f0 !important;
}
body.dark .timeline-service-multiselect .multiselect__tags,
body.dark .timeline-doctor-multiselect .multiselect__tags,
body.dark .timeline-service-multiselect .multiselect__content-wrapper,
body.dark .service-multiselect .multiselect__tags,
body.dark .service-multiselect .multiselect__content-wrapper,
#app.dark .timeline-service-multiselect .multiselect__tags,
#app.dark .timeline-doctor-multiselect .multiselect__tags,
#app.dark .timeline-service-multiselect .multiselect__content-wrapper,
#app.dark .service-multiselect .multiselect__tags,
#app.dark .service-multiselect .multiselect__content-wrapper {
  background: #1e293b !important;
  border-color: #334155 !important;
  color: #e2e8f0 !important;
}
body.dark .timeline-add-card,
#app.dark .timeline-add-card {
  background: #1e293b !important;
  border-color: #475569 !important;
}
body.dark .dark-toggle,
#app.dark .dark-toggle {
  background: #1e293b;
  color: #e2e8f0;
}
</style>

<style>
/* ===== Dark charcoal: timeline + all Time.vue modals ===== */
html body.dark .time-page,
html #app.dark .time-page {
  color: #e8eaed !important;
}
html body.dark .time-page .top-actions,
html body.dark .time-page .timeline-actions,
html #app.dark .time-page .top-actions,
html #app.dark .time-page .timeline-actions {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  box-shadow: 0 8px 22px rgba(0, 0, 0, .35) !important;
}
html body.dark .appointment-view-switch,
html #app.dark .appointment-view-switch {
  background: #22252d !important;
  border-color: #3a3f4a !important;
}
html body.dark .appointment-view-switch button.active,
html #app.dark .appointment-view-switch button.active {
  background: #121417 !important;
  color: #4f8cff !important;
}
html body.dark .booking-timeline-filters,
html body.dark .booking-filters-toggle,
html body.dark .booking-slot-filter,
html #app.dark .booking-timeline-filters,
html #app.dark .booking-filters-toggle,
html #app.dark .booking-slot-filter {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .booking-filters-toggle:hover,
html body.dark .booking-filters-toggle.active,
html #app.dark .booking-filters-toggle:hover,
html #app.dark .booking-filters-toggle.active {
  background: #2a2f3a !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .booking-slot-filter button,
html #app.dark .booking-slot-filter button { color: #9aa0a6 !important; }
html body.dark .booking-slot-filter button.active,
html #app.dark .booking-slot-filter button.active {
  background: #4f8cff !important;
  color: #fff !important;
}
html body.dark .booking-timeline-filters select,
html #app.dark .booking-timeline-filters select {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .booking-filter-clear,
html #app.dark .booking-filter-clear {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .appointment-timeline,
html #app.dark .appointment-timeline {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
}
html body.dark .timeline-schedule-loading,
html #app.dark .timeline-schedule-loading {
  background: rgba(18, 20, 23, .88) !important;
  color: #e8eaed !important;
}
html body.dark .timeline-schedule-loading small,
html #app.dark .timeline-schedule-loading small { color: #9aa0a6 !important; }
html body.dark .timeline-empty-state,
html #app.dark .timeline-empty-state {
  background: #1a1c22 !important;
  color: #9aa0a6 !important;
}
html body.dark .timeline-day-row,
html body.dark .timeline-day-label,
html body.dark .timeline-slots,
html #app.dark .timeline-day-row,
html #app.dark .timeline-day-label,
html #app.dark .timeline-slots {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .timeline-day-label strong,
html #app.dark .timeline-day-label strong { color: #f1f3f4 !important; }
html body.dark .timeline-day-label span,
html #app.dark .timeline-day-label span { color: #9aa0a6 !important; }
html body.dark .day-capacity-full,
html #app.dark .day-capacity-full { color: #f87171 !important; }
html body.dark .timeline-day-label small,
html #app.dark .timeline-day-label small {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .timeline-day-row.today-day .timeline-day-label,
html #app.dark .timeline-day-row.today-day .timeline-day-label {
  background: #22252d !important;
  box-shadow: inset -3px 0 0 #4f8cff;
}
html body.dark .timeline-day-row.holiday-day .timeline-day-label,
html #app.dark .timeline-day-row.holiday-day .timeline-day-label {
  background: #2a1f1f !important;
  color: #fecaca !important;
}
html body.dark .timeline-day-actions button,
html #app.dark .timeline-day-actions button {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #93c5fd !important;
}
html body.dark .timeline-day-actions .timeline-add-next-day-btn,
html #app.dark .timeline-day-actions .timeline-add-next-day-btn {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .timeline-day-actions .timeline-delete-day-btn,
html #app.dark .timeline-day-actions .timeline-delete-day-btn {
  background: #3a1d1d !important;
  border-color: #7f1d1d !important;
  color: #fecaca !important;
}
html body.dark .timeline-slots::-webkit-scrollbar-track,
html #app.dark .timeline-slots::-webkit-scrollbar-track { background: #121417 !important; }
html body.dark .timeline-slots::-webkit-scrollbar-thumb,
html #app.dark .timeline-slots::-webkit-scrollbar-thumb { background: #3a3f4a !important; }
html body.dark .timeline-card,
html #app.dark .timeline-card {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
  box-shadow: 0 8px 18px rgba(0, 0, 0, .28) !important;
}
html body.dark .timeline-card.is-empty,
html #app.dark .timeline-card.is-empty {
  background: #1a1c22 !important;
  border-color: #3a3f4a !important;
  color: #9aa0a6 !important;
}
html body.dark .timeline-card.is-arrived,
html #app.dark .timeline-card.is-arrived {
  background: #14532d !important;
  border-color: #22c55e !important;
  color: #bbf7d0 !important;
}
html body.dark .timeline-card.is-follow,
html #app.dark .timeline-card.is-follow {
  background: #1e3a5f !important;
  border-color: #3b82f6 !important;
  color: #bfdbfe !important;
}
html body.dark .timeline-card.is-canceled,
html #app.dark .timeline-card.is-canceled {
  background: #7f1d1d !important;
  border-color: #ef4444 !important;
  color: #fecaca !important;
}
html body.dark .timeline-card.is-no-answer,
html #app.dark .timeline-card.is-no-answer {
  background: #4c1d1d !important;
  border-color: #f87171 !important;
  color: #fecaca !important;
}
html body.dark .timeline-card.is-debtor,
html #app.dark .timeline-card.is-debtor {
  background: #3a2e14 !important;
  border-color: #f59e0b !important;
  color: #fde68a !important;
}
html body.dark .timeline-card.is-creditor,
html #app.dark .timeline-card.is-creditor {
  background: #3a1d1d !important;
  border-color: #f87171 !important;
  color: #fecaca !important;
}
html body.dark .timeline-card.is-highlighted,
html #app.dark .timeline-card.is-highlighted {
  border-color: #f59e0b !important;
  box-shadow: 0 0 0 3px rgba(245, 158, 11, .28), 0 12px 22px rgba(0, 0, 0, .35) !important;
}
html body.dark .timeline-time-chip,
html #app.dark .timeline-time-chip {
  background: #16a34a !important;
  color: #fff !important;
}
html body.dark .timeline-card.is-empty .timeline-time-chip,
html #app.dark .timeline-card.is-empty .timeline-time-chip {
  background: #3a3f4a !important;
  color: #9aa0a6 !important;
}
html body.dark .timeline-card.is-arrived .timeline-time-chip,
html #app.dark .timeline-card.is-arrived .timeline-time-chip {
  background: #86efac !important;
  color: #14532d !important;
}
html body.dark .timeline-card.is-canceled .timeline-time-chip,
html #app.dark .timeline-card.is-canceled .timeline-time-chip {
  background: #b91c1c !important;
  color: #fff !important;
}
html body.dark .timeline-card.is-no-answer .timeline-time-chip,
html #app.dark .timeline-card.is-no-answer .timeline-time-chip {
  background: #7f1d1d !important;
  color: #fecaca !important;
}
html body.dark .timeline-card.is-follow .timeline-time-chip,
html #app.dark .timeline-card.is-follow .timeline-time-chip {
  background: #1e40af !important;
  color: #dbeafe !important;
}
html body.dark .timeline-add-card,
html #app.dark .timeline-add-card {
  background: #121417 !important;
  border-color: #3a3f4a !important;
}
html body.dark .timeline-add-card:hover,
html #app.dark .timeline-add-card:hover {
  background: #22252d !important;
  border-color: #5b6472 !important;
}
html body.dark .timeline-add-card .timeline-time-chip,
html #app.dark .timeline-add-card .timeline-time-chip {
  background: #3a3f4a !important;
  color: #9aa0a6 !important;
}
html body.dark .timeline-add-card .timeline-card-empty span,
html #app.dark .timeline-add-card .timeline-card-empty span {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .timeline-patient-results,
html #app.dark .timeline-patient-results {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .main-schedule-table thead,
html body.dark .sticky-header,
html #app.dark .main-schedule-table thead,
html #app.dark .sticky-header {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #f1f3f4 !important;
}
html body.dark .main-schedule-table td,
html #app.dark .main-schedule-table td {
  background-color: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .data-row.stripe td,
html #app.dark .data-row.stripe td { background-color: #1f2229 !important; }
html body.dark .main-schedule-table tbody tr.data-row:hover > td,
html #app.dark .main-schedule-table tbody tr.data-row:hover > td {
  background-color: #2a2f3a !important;
}
html body.dark .main-schedule-table td.dn-yes,
html body.dark .dn-yes,
html #app.dark .main-schedule-table td.dn-yes,
html #app.dark .dn-yes { background-color: #14532d !important; color: #bbf7d0 !important; }
html body.dark .main-schedule-table td.dn-no,
html body.dark .dn-no,
html #app.dark .main-schedule-table td.dn-no,
html #app.dark .dn-no { background-color: #7f1d1d !important; color: #fecaca !important; }
html body.dark .main-schedule-table td.dn-rep,
html body.dark .dn-rep,
html #app.dark .main-schedule-table td.dn-rep,
html #app.dark .dn-rep { background-color: #581c87 !important; color: #e9d5ff !important; }
html body.dark .main-schedule-table td.dn-trans,
html body.dark .dn-trans,
html #app.dark .main-schedule-table td.dn-trans,
html #app.dark .dn-trans { background-color: #1e3a5f !important; color: #bfdbfe !important; }
html body.dark .main-schedule-table td.dn-cons,
html body.dark .dn-cons,
html #app.dark .main-schedule-table td.dn-cons,
html #app.dark .dn-cons { background-color: #3a3f4a !important; color: #e8eaed !important; }
html body.dark .main-schedule-table td.st-given,
html body.dark .st-given,
html #app.dark .main-schedule-table td.st-given,
html #app.dark .st-given { background-color: #1e3a5f !important; color: #bfdbfe !important; }
html body.dark .main-schedule-table td.st-arrived,
html body.dark .st-arrived,
html body.dark select.st-arrived,
html #app.dark .main-schedule-table td.st-arrived,
html #app.dark .st-arrived,
html #app.dark select.st-arrived,
html body.dark .sms-sent,
html #app.dark .sms-sent { background-color: #14532d !important; color: #86efac !important; }
html body.dark .main-schedule-table td.st-noans,
html body.dark .st-noans,
html body.dark .sms-wait,
html #app.dark .main-schedule-table td.st-noans,
html #app.dark .st-noans,
html #app.dark .sms-wait { background-color: #7f1d1d !important; color: #fecaca !important; }
html body.dark .main-schedule-table td.st-follow,
html body.dark .st-follow,
html #app.dark .main-schedule-table td.st-follow,
html #app.dark .st-follow { background-color: #1e3a5f !important; color: #bfdbfe !important; }
html body.dark .debt-amount-input,
html #app.dark .debt-amount-input {
  background: #3a1d1d !important;
  border-color: #7f1d1d !important;
  color: #fecaca !important;
  -webkit-text-fill-color: #fecaca !important;
}
html body.dark .paid-amount-input,
html #app.dark .paid-amount-input {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
  -webkit-text-fill-color: #86efac !important;
}
html body.dark .timeline-modal,
html body.dark .tracking-modal,
html body.dark .sms-queue-modal,
html body.dark .completion-sms-modal,
html body.dark .automatic-sms-modal,
html body.dark .appointment-history-modal,
html body.dark .service-filter-modal,
html body.dark .amount-filter-modal,
html body.dark .payment-link-modal,
html body.dark .doctor-note-modal,
html body.dark .daily-report-modal,
html body.dark .balance-audit-modal,
html body.dark .time-profile-modal,
html body.dark .financial-panel,
html body.dark .booking-setup-card,
html #app.dark .timeline-modal,
html #app.dark .tracking-modal,
html #app.dark .sms-queue-modal,
html #app.dark .completion-sms-modal,
html #app.dark .automatic-sms-modal,
html #app.dark .appointment-history-modal,
html #app.dark .service-filter-modal,
html #app.dark .amount-filter-modal,
html #app.dark .payment-link-modal,
html #app.dark .doctor-note-modal,
html #app.dark .daily-report-modal,
html #app.dark .balance-audit-modal,
html #app.dark .time-profile-modal,
html #app.dark .financial-panel,
html #app.dark .booking-setup-card {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 28px 80px rgba(0, 0, 0, .55) !important;
}
html body.dark .timeline-modal-header,
html body.dark .tracking-modal > header,
html body.dark .sms-queue-modal > header,
html body.dark .completion-sms-modal > header,
html body.dark .automatic-sms-modal > header,
html body.dark .appointment-history-modal > header,
html body.dark .amount-filter-modal > header,
html body.dark .daily-report-modal header,
html body.dark .balance-audit-modal header,
html body.dark .time-profile-modal > header,
html body.dark .doctor-note-modal-header,
html #app.dark .timeline-modal-header,
html #app.dark .tracking-modal > header,
html #app.dark .sms-queue-modal > header,
html #app.dark .completion-sms-modal > header,
html #app.dark .automatic-sms-modal > header,
html #app.dark .appointment-history-modal > header,
html #app.dark .amount-filter-modal > header,
html #app.dark .daily-report-modal header,
html #app.dark .balance-audit-modal header,
html #app.dark .time-profile-modal > header,
html #app.dark .doctor-note-modal-header {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .timeline-modal-header h3,
html body.dark .tracking-modal header h3,
html body.dark .sms-queue-modal header h3,
html body.dark .completion-sms-modal header h3,
html body.dark .automatic-sms-modal h2,
html body.dark .appointment-history-modal h3,
html body.dark .amount-filter-modal h3,
html body.dark .daily-report-modal header h3,
html body.dark .balance-audit-modal header h3,
html body.dark .time-profile-head h3,
html body.dark .financial-panel h3,
html #app.dark .timeline-modal-header h3,
html #app.dark .tracking-modal header h3,
html #app.dark .sms-queue-modal header h3,
html #app.dark .completion-sms-modal header h3,
html #app.dark .automatic-sms-modal h2,
html #app.dark .appointment-history-modal h3,
html #app.dark .amount-filter-modal h3,
html #app.dark .daily-report-modal header h3,
html #app.dark .balance-audit-modal header h3,
html #app.dark .time-profile-head h3,
html #app.dark .financial-panel h3 {
  color: #f1f3f4 !important;
}
html body.dark .timeline-modal-header span,
html body.dark .timeline-modal-header p,
html body.dark .tracking-modal header span,
html body.dark .tracking-modal header p,
html body.dark .sms-queue-modal header span,
html body.dark .sms-queue-modal header p,
html body.dark .completion-sms-modal header span,
html body.dark .completion-sms-modal header p,
html body.dark .automatic-sms-modal-heading small,
html body.dark .appointment-history-modal header p,
html body.dark .time-profile-head p,
html body.dark .time-profile-head small,
html #app.dark .timeline-modal-header span,
html #app.dark .timeline-modal-header p,
html #app.dark .tracking-modal header span,
html #app.dark .tracking-modal header p,
html #app.dark .sms-queue-modal header span,
html #app.dark .sms-queue-modal header p,
html #app.dark .completion-sms-modal header span,
html #app.dark .completion-sms-modal header p,
html #app.dark .automatic-sms-modal-heading small,
html #app.dark .appointment-history-modal header p,
html #app.dark .time-profile-head p,
html #app.dark .time-profile-head small {
  color: #9aa0a6 !important;
}
html body.dark .timeline-modal-header button,
html body.dark .tracking-modal header button,
html body.dark .sms-queue-modal header button,
html body.dark .completion-sms-modal header button,
html body.dark .automatic-sms-modal-close,
html body.dark .appointment-history-modal header button,
html body.dark .amount-filter-modal header button,
html body.dark .daily-report-modal header button,
html body.dark .balance-audit-modal header button,
html body.dark .time-profile-modal > header > button,
html body.dark .financial-panel header button,
html body.dark .timeline-modal-cancel,
html #app.dark .timeline-modal-header button,
html #app.dark .tracking-modal header button,
html #app.dark .sms-queue-modal header button,
html #app.dark .completion-sms-modal header button,
html #app.dark .automatic-sms-modal-close,
html #app.dark .appointment-history-modal header button,
html #app.dark .amount-filter-modal header button,
html #app.dark .daily-report-modal header button,
html #app.dark .balance-audit-modal header button,
html #app.dark .time-profile-modal > header > button,
html #app.dark .financial-panel header button,
html #app.dark .timeline-modal-cancel {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .timeline-modal-body,
html body.dark .timeline-modal-footer,
html body.dark .automatic-sms-modal-summary,
html body.dark .automatic-sms-modal-list,
html body.dark .financial-summary article,
html body.dark .financial-check-grid,
html body.dark .tracking-grid article,
html body.dark .time-profile-details,
html body.dark .time-profile-details-grid article,
html body.dark .time-profile-media,
html body.dark .amount-filter-body,
html body.dark .amount-filter-input,
html body.dark .amount-filter-input b,
html body.dark .balance-audit-table th,
html body.dark .completion-sms-history,
html #app.dark .timeline-modal-body,
html #app.dark .timeline-modal-footer,
html #app.dark .automatic-sms-modal-summary,
html #app.dark .automatic-sms-modal-list,
html #app.dark .financial-summary article,
html #app.dark .financial-check-grid,
html #app.dark .tracking-grid article,
html #app.dark .time-profile-details,
html #app.dark .time-profile-details-grid article,
html #app.dark .time-profile-media,
html #app.dark .amount-filter-body,
html #app.dark .amount-filter-input,
html #app.dark .amount-filter-input b,
html #app.dark .balance-audit-table th,
html #app.dark .completion-sms-history {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .timeline-modal input,
html body.dark .timeline-modal select,
html body.dark .timeline-modal textarea,
html body.dark .timeline-modal-input,
html body.dark .financial-panel input,
html body.dark .financial-panel select,
html body.dark .financial-panel textarea,
html body.dark .amount-filter-modal input,
html body.dark .doctor-note-modal textarea,
html body.dark .payment-link-modal input,
html body.dark .time-profile-modal input,
html body.dark .time-profile-modal select,
html body.dark .time-profile-modal textarea,
html #app.dark .timeline-modal input,
html #app.dark .timeline-modal select,
html #app.dark .timeline-modal textarea,
html #app.dark .timeline-modal-input,
html #app.dark .financial-panel input,
html #app.dark .financial-panel select,
html #app.dark .financial-panel textarea,
html #app.dark .amount-filter-modal input,
html #app.dark .doctor-note-modal textarea,
html #app.dark .payment-link-modal input,
html #app.dark .time-profile-modal input,
html #app.dark .time-profile-modal select,
html #app.dark .time-profile-modal textarea {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  -webkit-text-fill-color: #f1f3f4 !important;
}
html body.dark .timeline-modal label,
html body.dark .amount-filter-body > label,
html body.dark .time-profile-details-grid span,
html body.dark .time-profile-section-head span,
html #app.dark .timeline-modal label,
html #app.dark .amount-filter-body > label,
html #app.dark .time-profile-details-grid span,
html #app.dark .time-profile-section-head span {
  color: #c5cad3 !important;
}
html body.dark .timeline-modal .timeline-service-row,
html body.dark .timeline-addon-box,
html body.dark .timeline-addon-toggle,
html body.dark .timeline-sms-options > label,
html body.dark .timeline-sms-options--compact > label,
html #app.dark .timeline-modal .timeline-service-row,
html #app.dark .timeline-addon-box,
html #app.dark .timeline-addon-toggle,
html #app.dark .timeline-sms-options > label,
html #app.dark .timeline-sms-options--compact > label {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .timeline-service-section-options label,
html #app.dark .timeline-service-section-options label {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .timeline-service-section-options label.active,
html #app.dark .timeline-service-section-options label.active {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .timeline-modal-save,
html #app.dark .timeline-modal-save {
  background: #4f8cff !important;
  border-color: #4f8cff !important;
  color: #fff !important;
}
html body.dark .balance-audit-table td,
html body.dark .time-profile-history table td,
html body.dark .appointment-history-modal table td,
html #app.dark .balance-audit-table td,
html #app.dark .time-profile-history table td,
html #app.dark .appointment-history-modal table td {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .balance-audit-empty,
html body.dark .automatic-sms-modal-empty,
html body.dark .completion-sms-empty,
html #app.dark .balance-audit-empty,
html #app.dark .automatic-sms-modal-empty,
html #app.dark .completion-sms-empty {
  background: #22252d !important;
  color: #9aa0a6 !important;
}
html body.dark .finance-chat-trigger,
html #app.dark .finance-chat-trigger {
  background: #1e3a5f !important;
  border-color: #1e40af !important;
  color: #93c5fd !important;
}
html body.dark .finance-chat-trigger.danger,
html #app.dark .finance-chat-trigger.danger {
  background: #3a1d1d !important;
  border-color: #7f1d1d !important;
  color: #fecaca !important;
}
html body.dark .financial-wallet-settle,
html #app.dark .financial-wallet-settle {
  background: linear-gradient(135deg, #14352a, #14532d) !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .dark-toggle,
html #app.dark .dark-toggle {
  background: #22252d !important;
  color: #e8eaed !important;
}
</style>

<style>
/* Dark fix: timeline font contrast — beat .appointment-timeline !important light text */
html body.dark .appointment-timeline,
html #app.dark .appointment-timeline {
  color: #e8eaed !important;
}
html body.dark .appointment-timeline .timeline-day-label,
html body.dark .appointment-timeline .timeline-day-label strong,
html #app.dark .appointment-timeline .timeline-day-label,
html #app.dark .appointment-timeline .timeline-day-label strong {
  color: #f1f3f4 !important;
}
html body.dark .appointment-timeline .timeline-day-label span,
html #app.dark .appointment-timeline .timeline-day-label span {
  color: #c5cad3 !important;
}
html body.dark .appointment-timeline .timeline-card,
html body.dark .appointment-timeline .timeline-card .timeline-card-body,
html body.dark .appointment-timeline .timeline-card .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card,
html #app.dark .appointment-timeline .timeline-card .timeline-card-body,
html #app.dark .appointment-timeline .timeline-card .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card .timeline-status-label {
  color: #f1f3f4 !important;
}
html body.dark .appointment-timeline .timeline-card.is-booked,
html #app.dark .appointment-timeline .timeline-card.is-booked {
  background: #1e3a5f !important;
  border-color: #3b82f6 !important;
  box-shadow: none !important;
}
html body.dark .appointment-timeline .timeline-card.is-booked .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card.is-booked .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card.is-booked .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card.is-booked .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-booked .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card.is-booked .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card.is-booked .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card.is-booked .timeline-status-label {
  color: #bfdbfe !important;
}
html body.dark .appointment-timeline .timeline-card.is-booked .timeline-time-chip,
html #app.dark .appointment-timeline .timeline-card.is-booked .timeline-time-chip {
  background: #3b82f6 !important;
  border-color: #60a5fa !important;
  color: #eff6ff !important;
}
html body.dark .appointment-timeline .timeline-card.is-booked .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-booked .timeline-status-label {
  background: rgba(59, 130, 246, .28) !important;
  border-color: #3b82f6 !important;
}
html body.dark .appointment-timeline .timeline-card.is-arrived,
html #app.dark .appointment-timeline .timeline-card.is-arrived {
  background: #14532d !important;
  border-color: #22c55e !important;
}
html body.dark .appointment-timeline .timeline-card.is-arrived .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card.is-arrived .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card.is-arrived .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card.is-arrived .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-arrived .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card.is-arrived .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card.is-arrived .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card.is-arrived .timeline-status-label {
  color: #bbf7d0 !important;
}
html body.dark .appointment-timeline .timeline-card.is-arrived .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-arrived .timeline-status-label {
  background: rgba(34, 197, 94, .22) !important;
}
html body.dark .appointment-timeline .timeline-card.is-arrived .timeline-time-chip,
html #app.dark .appointment-timeline .timeline-card.is-arrived .timeline-time-chip {
  background: #86efac !important;
  color: #14532d !important;
}
html body.dark .appointment-timeline .timeline-card.is-follow,
html body.dark .appointment-timeline .timeline-card.is-no-answer,
html body.dark .appointment-timeline .timeline-card.is-debtor,
html body.dark .appointment-timeline .timeline-card.is-creditor,
html #app.dark .appointment-timeline .timeline-card.is-follow,
html #app.dark .appointment-timeline .timeline-card.is-no-answer,
html #app.dark .appointment-timeline .timeline-card.is-debtor,
html #app.dark .appointment-timeline .timeline-card.is-creditor {
  color: #f1f3f4 !important;
}
html body.dark .appointment-timeline .timeline-card.is-follow .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card.is-follow .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card.is-follow .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card.is-follow .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-follow .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card.is-follow .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card.is-follow .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card.is-follow .timeline-status-label {
  color: #bfdbfe !important;
}
html body.dark .appointment-timeline .timeline-card.is-no-answer .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card.is-no-answer .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card.is-no-answer .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card.is-no-answer .timeline-status-label,
html body.dark .appointment-timeline .timeline-card.is-creditor .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card.is-creditor .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card.is-creditor .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card.is-creditor .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-no-answer .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card.is-no-answer .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card.is-no-answer .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card.is-no-answer .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-creditor .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card.is-creditor .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card.is-creditor .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card.is-creditor .timeline-status-label {
  color: #fecaca !important;
}
html body.dark .appointment-timeline .timeline-card.is-debtor .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card.is-debtor .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card.is-debtor .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card.is-debtor .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-debtor .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card.is-debtor .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card.is-debtor .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card.is-debtor .timeline-status-label {
  color: #fde68a !important;
}
html body.dark .appointment-timeline .timeline-card.is-transferred,
html #app.dark .appointment-timeline .timeline-card.is-transferred {
  background: #2e1065 !important;
  border-color: #a78bfa !important;
  box-shadow: inset -4px 0 0 #8b5cf6, 0 5px 14px rgba(0,0,0,.35) !important;
}
html body.dark .appointment-timeline .timeline-card.is-transferred .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card.is-transferred .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card.is-transferred .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card.is-transferred .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-transferred .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card.is-transferred .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card.is-transferred .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card.is-transferred .timeline-status-label {
  color: #e9d5ff !important;
}
html body.dark .appointment-timeline .timeline-card.is-transferred .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-transferred .timeline-status-label {
  background: rgba(139, 92, 246, .28) !important;
  border-color: #a78bfa !important;
}
html body.dark .appointment-timeline .timeline-card.is-canceled .timeline-card-body strong,
html body.dark .appointment-timeline .timeline-card.is-canceled .timeline-card-body span,
html body.dark .appointment-timeline .timeline-card.is-canceled .timeline-card-body small,
html body.dark .appointment-timeline .timeline-card.is-canceled .timeline-status-label,
html #app.dark .appointment-timeline .timeline-card.is-canceled .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card.is-canceled .timeline-card-body span,
html #app.dark .appointment-timeline .timeline-card.is-canceled .timeline-card-body small,
html #app.dark .appointment-timeline .timeline-card.is-canceled .timeline-status-label {
  color: #fff !important;
}
html body.dark .appointment-timeline .timeline-card.is-empty .timeline-card-empty,
html body.dark .appointment-timeline .timeline-card.is-empty .timeline-card-empty strong,
html body.dark .appointment-timeline .timeline-card.is-empty .timeline-card-empty span,
html body.dark .appointment-timeline .timeline-add-card .timeline-card-empty strong,
html body.dark .appointment-timeline .timeline-add-card .timeline-card-empty span,
html #app.dark .appointment-timeline .timeline-card.is-empty .timeline-card-empty,
html #app.dark .appointment-timeline .timeline-card.is-empty .timeline-card-empty strong,
html #app.dark .appointment-timeline .timeline-card.is-empty .timeline-card-empty span,
html #app.dark .appointment-timeline .timeline-add-card .timeline-card-empty strong,
html #app.dark .appointment-timeline .timeline-add-card .timeline-card-empty span {
  color: #c5cad3 !important;
}
html body.dark .appointment-timeline .timeline-delete-appointment-btn,
html #app.dark .appointment-timeline .timeline-delete-appointment-btn {
  color: #c5cad3 !important;
}
html body.dark .appointment-timeline .timeline-card.is-canceled .timeline-delete-appointment-btn,
html #app.dark .appointment-timeline .timeline-card.is-canceled .timeline-delete-appointment-btn {
  color: rgba(255,255,255,.9) !important;
}
html body.dark .appointment-timeline .timeline-card:has(.patient-avatar.level-problematic) .timeline-card-body strong,
html #app.dark .appointment-timeline .timeline-card:has(.patient-avatar.level-problematic) .timeline-card-body strong {
  color: #fca5a5 !important;
}
</style>

<style>
/* Dark fix: service popup (table+timeline) + month bar + muted badges */
html body.dark .service-popup-overlay,
html #app.dark .service-popup-overlay {
  background: rgba(2, 6, 23, 0.72) !important;
}
html body.dark .service-popup,
html #app.dark .service-popup,
html body.dark .timeline-service-panel,
html #app.dark .timeline-service-panel {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 18px 48px rgba(0,0,0,.55) !important;
}
html body.dark .service-popup-title,
html body.dark .timeline-service-panel .service-popup-title,
html body.dark .service-prerequisite strong,
html body.dark .service-row-caption,
html #app.dark .service-popup-title,
html #app.dark .timeline-service-panel .service-popup-title,
html #app.dark .service-prerequisite strong,
html #app.dark .service-row-caption {
  color: #f1f3f4 !important;
}
html body.dark .service-details-row .service-row-caption,
html body.dark .service-prerequisite p,
html body.dark .service-popup-meta,
html #app.dark .service-details-row .service-row-caption,
html #app.dark .service-prerequisite p,
html #app.dark .service-popup-meta {
  color: #9aa0a6 !important;
}
html body.dark .service-popup-close-btn,
html #app.dark .service-popup-close-btn {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .service-popup-close-btn:hover,
html #app.dark .service-popup-close-btn:hover {
  background: #3a2426 !important;
  border-color: #6b3a3a !important;
  color: #f5a8a0 !important;
}
html body.dark .service-popup-footer,
html #app.dark .service-popup-footer {
  background: #1a1c22 !important;
  border-top-color: #2c3038 !important;
  box-shadow: 0 -6px 14px rgba(0, 0, 0, 0.35) !important;
}
html body.dark .service-popup-meta .service-item-toolbar,
html #app.dark .service-popup-meta .service-item-toolbar {
  background: #1a1c22 !important;
}
html body.dark .service-popup-meta .service-item.service-item-finalized .service-item-toolbar,
html #app.dark .service-popup-meta .service-item.service-item-finalized .service-item-toolbar {
  background: #052e1a !important;
}
html body.dark .service-main-row,
html body.dark .service-prerequisite,
html body.dark .timeline-service-details,
html body.dark .timeline-addon-box,
html body.dark .service-choice-row,
html body.dark .referral-section,
html #app.dark .service-main-row,
html #app.dark .service-prerequisite,
html #app.dark .timeline-service-details,
html #app.dark .timeline-addon-box,
html #app.dark .referral-section {
  background: #121417 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .service-details-row,
html #app.dark .service-details-row {
  border-top-color: #3a3f4a !important;
}
html body.dark .service-popup input,
html body.dark .service-popup select,
html body.dark .service-popup textarea,
html body.dark .service-select,
html body.dark .service-popup .service-select,
html body.dark .timeline-service-panel input,
html body.dark .timeline-service-panel select,
html body.dark .timeline-service-panel textarea,
html body.dark .service-discount-input,
html body.dark .multiselect__tags,
html body.dark .timeline-service-multiselect .multiselect__tags,
html body.dark .service-tag-trigger,
html body.dark .service-tag-menu,
html body.dark .multiselect__content-wrapper,
html body.dark .timeline-service-multiselect .multiselect__content-wrapper,
html body.dark .service-tags-multiselect .multiselect__content-wrapper,
html #app.dark .service-popup input,
html #app.dark .service-popup select,
html #app.dark .service-popup textarea,
html #app.dark .service-select,
html #app.dark .timeline-service-panel input,
html #app.dark .timeline-service-panel select,
html #app.dark .timeline-service-panel textarea,
html #app.dark .service-discount-input,
html #app.dark .multiselect__tags,
html #app.dark .timeline-service-multiselect .multiselect__tags,
html #app.dark .service-tag-trigger,
html #app.dark .service-tag-menu,
html #app.dark .multiselect__content-wrapper {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  -webkit-text-fill-color: #f1f3f4 !important;
  box-shadow: none !important;
}
html body.dark .multiselect__option,
html body.dark .service-tags-multiselect .multiselect__option,
html #app.dark .multiselect__option,
html #app.dark .service-tags-multiselect .multiselect__option {
  color: #e8eaed !important;
  background: transparent !important;
}
html body.dark .multiselect__option--highlight,
html body.dark .multiselect__option--selected,
html body.dark .multiselect__option--selected.multiselect__option--highlight,
html body.dark .service-tags-multiselect .multiselect__option--highlight,
html #app.dark .multiselect__option--highlight,
html #app.dark .multiselect__option--selected {
  background: #2a3a52 !important;
  color: #93c5fd !important;
}
html body.dark .multiselect__tag,
html body.dark .timeline-doctor-multiselect .multiselect__tag,
html #app.dark .multiselect__tag {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .service-price-chip,
html #app.dark .service-price-chip {
  background: #1e3a5f !important;
  border-color: #3b82f6 !important;
  color: #93c5fd !important;
}
html body.dark .addon-price-chip,
html #app.dark .addon-price-chip {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .service-discount-wrap .service-discount-input,
html body.dark .service-discount-wrap > span,
html body.dark .service-discount-wrap > button,
html #app.dark .service-discount-wrap .service-discount-input,
html #app.dark .service-discount-wrap > span,
html #app.dark .service-discount-wrap > button {
  background: #3a2426 !important;
  border-color: #6b3a3a !important;
  color: #f5a8a0 !important;
}
html body.dark .service-discount-wrap.surcharge .service-discount-input,
html body.dark .service-discount-wrap.surcharge > span,
html body.dark .service-discount-wrap.surcharge > button,
html body.dark .surcharge-commission-toggle,
html #app.dark .service-discount-wrap.surcharge .service-discount-input,
html #app.dark .surcharge-commission-toggle {
  background: #1e3a5f !important;
  border-color: #3b82f6 !important;
  color: #93c5fd !important;
}
html body.dark .add-service-line-btn,
html #app.dark .add-service-line-btn {
  background: #2a3a52 !important;
  color: #93c5fd !important;
  border: 1px solid #4f8cff !important;
}
html body.dark .timeline-addon-add,
html body.dark .timeline-addon-toggle,
html body.dark .timeline-service-details-toggle,
html #app.dark .timeline-addon-add,
html #app.dark .timeline-addon-toggle,
html #app.dark .timeline-service-details-toggle {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .timeline-addon-toggle.active,
html body.dark .timeline-service-details-toggle.active,
html body.dark .timeline-service-section-options label.active,
html #app.dark .timeline-addon-toggle.active,
html #app.dark .timeline-service-details-toggle.active,
html #app.dark .timeline-service-section-options label.active {
  background: #2a3a52 !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .service-mini-btn,
html #app.dark .service-mini-btn {
  background: transparent !important;
  border: 0 !important;
  color: #9aa0a6 !important;
  box-shadow: none !important;
}
html body.dark .service-mini-btn:hover,
html #app.dark .service-mini-btn:hover {
  background: rgba(255,255,255,.05) !important;
  color: #e8eaed !important;
}
html body.dark .service-mini-btn.service-active,
html #app.dark .service-mini-btn.service-active {
  background: transparent !important;
  border: 0 !important;
  color: #e8eaed !important;
}
html body.dark .service-mini-summary,
html #app.dark .service-mini-summary {
  display: none !important;
}

/* month bar / table scroller */
html body.dark .table-view-active .table-container,
html #app.dark .table-view-active .table-container {
  scrollbar-color: #94a3b8 #1a1c22;
}
html body.dark .table-view-active .table-container::-webkit-scrollbar-track,
html #app.dark .table-view-active .table-container::-webkit-scrollbar-track,
html body.dark .table-view-active .table-container::-webkit-scrollbar-corner,
html #app.dark .table-view-active .table-container::-webkit-scrollbar-corner {
  background: #1a1c22 !important;
}
html body.dark .table-view-active .table-container::-webkit-scrollbar-thumb,
html #app.dark .table-view-active .table-container::-webkit-scrollbar-thumb {
  background: #94a3b8 !important;
  border-color: #1a1c22 !important;
}
html body.dark .fixed-bottom-bar,
html #app.dark .fixed-bottom-bar {
  background: rgba(26,28,34,.96) !important;
  border: 1px solid #2c3038 !important;
  box-shadow: 0 10px 28px rgba(0,0,0,.45) !important;
}
html body.dark .month-pill,
html #app.dark .month-pill {
  background: #22252d !important;
  color: #c5cad3 !important;
}
html body.dark .month-pill.active,
html #app.dark .month-pill.active {
  background: #2a3a52 !important;
  color: #93c5fd !important;
}
html body.dark .month-action-btn,
html #app.dark .month-action-btn {
  color: #e8eaed !important;
}
html body.dark .schedule-year-picker,
html #app.dark .schedule-year-picker {
  background: #1a1c22 !important;
  border-color: #3a3f4a !important;
  color: #93c5fd !important;
}
html body.dark .schedule-year-picker select,
html #app.dark .schedule-year-picker select {
  background: transparent !important;
  color: #e8eaed !important;
  border: 0 !important;
}

/* mute day separators + status/done cells further */
html body.dark .day-separator-row.holiday-day td,
html #app.dark .day-separator-row.holiday-day td {
  background: linear-gradient(135deg,#3a1d28,#2a141c) !important;
}
html body.dark .day-separator-row.today-day td,
html #app.dark .day-separator-row.today-day td {
  background: linear-gradient(135deg,#1e3a5f,#16324f) !important;
}
html body.dark .main-schedule-table td.st-given,
html body.dark .main-schedule-table td.st-given select,
html body.dark td.st-given,
html body.dark td.st-given select,
html body.dark .st-given,
html body.dark select.st-given,
html #app.dark .main-schedule-table td.st-given,
html #app.dark .main-schedule-table td.st-given select,
html #app.dark td.st-given,
html #app.dark td.st-given select,
html #app.dark .st-given,
html #app.dark select.st-given {
  background-color: #1e3a5f !important;
  color: #bfdbfe !important;
}
html body.dark .main-schedule-table td.st-arrived,
html body.dark .main-schedule-table td.st-arrived select,
html body.dark td.st-arrived,
html body.dark td.st-arrived select,
html body.dark .st-arrived,
html body.dark select.st-arrived,
html #app.dark .main-schedule-table td.st-arrived,
html #app.dark .main-schedule-table td.st-arrived select,
html #app.dark td.st-arrived,
html #app.dark td.st-arrived select,
html #app.dark .st-arrived,
html #app.dark select.st-arrived,
html body.dark .sms-sent,
html #app.dark .sms-sent {
  background-color: #14532d !important;
  color: #86efac !important;
}
html body.dark .main-schedule-table td.dn-yes,
html body.dark .main-schedule-table td.dn-yes select,
html body.dark td.dn-yes,
html body.dark td.dn-yes select,
html body.dark .dn-yes,
html body.dark select.dn-yes,
html #app.dark .main-schedule-table td.dn-yes,
html #app.dark .main-schedule-table td.dn-yes select,
html #app.dark td.dn-yes,
html #app.dark td.dn-yes select,
html #app.dark .dn-yes,
html #app.dark select.dn-yes {
  background-color: #14532d !important;
  color: #bbf7d0 !important;
}
html body.dark .paid-amount-input,
html #app.dark .paid-amount-input {
  background: #14352a !important;
  border-color: #3d6b5f !important;
  color: #86efac !important;
  -webkit-text-fill-color: #86efac !important;
}
html body.dark .debt-amount-input,
html #app.dark .debt-amount-input {
  background: #3a2426 !important;
  border-color: #6b3a3a !important;
  color: #f5a8a0 !important;
  -webkit-text-fill-color: #f5a8a0 !important;
}
html body.dark .service-main-row select:disabled,
html body.dark .service-multiselect.multiselect--disabled,
html #app.dark .service-main-row select:disabled,
html #app.dark .service-multiselect.multiselect--disabled {
  background: #1a1c22 !important;
  color: #6b7280 !important;
}
</style>

<style>
/* Dark fix: timeline ثبت نوبت modal — بخش box + date pill */
html body.dark .timeline-service-sections,
html #app.dark .timeline-service-sections {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .timeline-service-sections-head strong,
html #app.dark .timeline-service-sections-head strong {
  color: #93c5fd !important;
}
html body.dark .timeline-service-sections-head small,
html body.dark .timeline-service-section-options p,
html #app.dark .timeline-service-sections-head small,
html #app.dark .timeline-service-section-options p {
  color: #9aa0a6 !important;
}
html body.dark .timeline-service-section-options label,
html #app.dark .timeline-service-section-options label {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .timeline-service-section-options label.active,
html #app.dark .timeline-service-section-options label.active {
  background: #2a3a52 !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .timeline-modal-date,
html #app.dark .timeline-modal-date {
  background: #1e3a5f !important;
  border-color: #3b82f6 !important;
  color: #93c5fd !important;
}
html body.dark .timeline-wizard-steps,
html #app.dark .timeline-wizard-steps {
  background: #121417 !important;
  border-color: #2c3038 !important;
}
html body.dark .timeline-wizard-step,
html #app.dark .timeline-wizard-step {
  color: #9aa0a6 !important;
}
html body.dark .timeline-wizard-step:hover,
html body.dark .timeline-wizard-step.active,
html #app.dark .timeline-wizard-step:hover,
html #app.dark .timeline-wizard-step.active {
  background: #1a1c22 !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .timeline-wizard-step-index,
html #app.dark .timeline-wizard-step-index {
  background: #2c3038 !important;
  color: #cbd5e1 !important;
}
html body.dark .timeline-wizard-step.active .timeline-wizard-step-index,
html body.dark .timeline-wizard-step.done .timeline-wizard-step-index,
html #app.dark .timeline-wizard-step.active .timeline-wizard-step-index,
html #app.dark .timeline-wizard-step.done .timeline-wizard-step-index {
  background: #2563eb !important;
  color: #fff !important;
}
html body.dark .timeline-wizard-empty,
html #app.dark .timeline-wizard-empty {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #9aa0a6 !important;
}
html body.dark .timeline-modal-nav,
html #app.dark .timeline-modal-nav {
  background: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .timeline-modal-nav--primary,
html #app.dark .timeline-modal-nav--primary {
  background: #4f8cff !important;
  color: #0b1220 !important;
}
html body.dark .timeline-modal-skip,
html #app.dark .timeline-modal-skip {
  background: #1a1c22 !important;
  border-color: #3a3f4a !important;
  color: #cbd5e1 !important;
}
html body.dark .timeline-modal,
html #app.dark .timeline-modal {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .timeline-modal-body,
html #app.dark .timeline-modal-body {
  background: transparent !important;
  color: #e8eaed !important;
  scrollbar-color: #3a3f4a #121417;
}
html body.dark .timeline-modal-body::-webkit-scrollbar,
html #app.dark .timeline-modal-body::-webkit-scrollbar {
  width: 10px;
}
html body.dark .timeline-modal-body::-webkit-scrollbar-track,
html #app.dark .timeline-modal-body::-webkit-scrollbar-track {
  background: #121417 !important;
}
html body.dark .timeline-modal-body::-webkit-scrollbar-thumb,
html #app.dark .timeline-modal-body::-webkit-scrollbar-thumb {
  background: #3a3f4a !important;
  border-radius: 999px;
}
html body.dark .timeline-modal input,
html body.dark .timeline-modal select,
html body.dark .timeline-modal textarea,
html body.dark .timeline-modal .timeline-modal-input,
html body.dark input.timeline-modal-input,
html #app.dark .timeline-modal input,
html #app.dark .timeline-modal select,
html #app.dark .timeline-modal textarea,
html #app.dark .timeline-modal .timeline-modal-input,
html #app.dark input.timeline-modal-input {
  background: #121417 !important;
  border: 1px solid #3a3f4a !important;
  color: #f1f3f4 !important;
  -webkit-text-fill-color: #f1f3f4 !important;
  box-shadow: none !important;
}
html body.dark .timeline-modal label,
html body.dark .timeline-form-grid label,
html #app.dark .timeline-modal label,
html #app.dark .timeline-form-grid label {
  color: #c5cad3 !important;
}
html body.dark .timeline-patient-results,
html body.dark .timeline-patient-result,
html #app.dark .timeline-patient-results,
html #app.dark .timeline-patient-result {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .timeline-patient-result:hover,
html #app.dark .timeline-patient-result:hover {
  background: #2a2f3a !important;
}
html body.dark .timeline-modal-cancel,
html #app.dark .timeline-modal-cancel {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .timeline-modal-save,
html #app.dark .timeline-modal-save {
  background: #2a3a52 !important;
  border: 1px solid #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .service-prerequisite,
html #app.dark .service-prerequisite {
  background: linear-gradient(135deg,#1a2230,#1a1c22) !important;
  border-color: #2f4668 !important;
}
html body.dark .service-prerequisite strong,
html #app.dark .service-prerequisite strong {
  color: #93c5fd !important;
}
html body.dark .service-prerequisite p,
html #app.dark .service-prerequisite p {
  color: #9aa0a6 !important;
}
html body.dark .service-prerequisite > span,
html #app.dark .service-prerequisite > span {
  background: #2a3a52 !important;
  color: #93c5fd !important;
  box-shadow: none !important;
}
html body.dark .timeline-service-row,
html body.dark .timeline-service-row header,
html body.dark .timeline-quick-team,
html body.dark .timeline-sms-options > label,
html #app.dark .timeline-service-row,
html #app.dark .timeline-service-row header,
html #app.dark .timeline-quick-team,
html #app.dark .timeline-sms-options > label {
  background: #121417 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
</style>

<style>
/* Dark fix: timeline title + sms keys */
html body.dark .timeline-modal-header,
html #app.dark .timeline-modal-header {
  background: #1a1c22 !important;
  border-bottom-color: #2c3038 !important;
}
html body.dark .timeline-modal-header h3,
html body.dark .timeline-modal-header #timeline-modal-title,
html #app.dark .timeline-modal-header h3,
html #app.dark .timeline-modal-header #timeline-modal-title {
  color: #f1f3f4 !important;
  background: transparent !important;
}
html body.dark .timeline-modal-header .timeline-modal-date,
html #app.dark .timeline-modal-header .timeline-modal-date {
  background: #22252d !important;
  border: 1px solid #3a3f4a !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark .timeline-modal-header button,
html #app.dark .timeline-modal-header button {
  background: #22252d !important;
  color: #e8eaed !important;
}
html body.dark .timeline-modal .timeline-sms-options > label,
html body.dark .timeline-modal .timeline-sms-options--compact > label,
html body.dark .timeline-sms-options > label,
html #app.dark .timeline-modal .timeline-sms-options > label,
html #app.dark .timeline-modal .timeline-sms-options--compact > label,
html #app.dark .timeline-sms-options > label {
  background: #22252d !important;
  border: 1px solid #3a3f4a !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark .timeline-modal .timeline-sms-options > label b,
html body.dark .timeline-modal .timeline-sms-options > label small,
html body.dark .timeline-modal .timeline-sms-options > label span,
html body.dark .timeline-sms-options b,
html body.dark .timeline-sms-options small,
html #app.dark .timeline-modal .timeline-sms-options > label b,
html #app.dark .timeline-modal .timeline-sms-options > label small,
html #app.dark .timeline-modal .timeline-sms-options > label span,
html #app.dark .timeline-sms-options b,
html #app.dark .timeline-sms-options small {
  color: #e8eaed !important;
}
html body.dark .timeline-modal .timeline-sms-options > label.active,
html body.dark .timeline-modal .timeline-sms-options > label:hover,
html body.dark .timeline-sms-options > label.active,
html #app.dark .timeline-modal .timeline-sms-options > label.active,
html #app.dark .timeline-modal .timeline-sms-options > label:hover,
html #app.dark .timeline-sms-options > label.active {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
  color: #dbeafe !important;
}
html body.dark .timeline-modal .timeline-sms-options > label.active b,
html body.dark .timeline-modal .timeline-sms-options > label.active span,
html #app.dark .timeline-modal .timeline-sms-options > label.active b,
html #app.dark .timeline-modal .timeline-sms-options > label.active span {
  color: #dbeafe !important;
}
html body.dark .time-page .top-actions .icon-sms-btn,
html body.dark .time-page .timeline-actions .icon-sms-btn,
html body.dark .top-actions .icon-sms-btn,
html body.dark .timeline-actions .icon-sms-btn,
html #app.dark .time-page .top-actions .icon-sms-btn,
html #app.dark .time-page .timeline-actions .icon-sms-btn,
html #app.dark .top-actions .icon-sms-btn,
html #app.dark .timeline-actions .icon-sms-btn {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark .time-page .top-actions .icon-sms-btn:hover,
html body.dark .time-page .timeline-actions .icon-sms-btn:hover,
html #app.dark .time-page .top-actions .icon-sms-btn:hover,
html #app.dark .time-page .timeline-actions .icon-sms-btn:hover {
  background: #2a2f3a !important;
  border-color: #5b6472 !important;
  color: #f1f3f4 !important;
}
html body.dark .monthly-financial-summary,
html body.dark .monthly-financial-summary.is-open,
html #app.dark .monthly-financial-summary,
html #app.dark .monthly-financial-summary.is-open {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  box-shadow: none !important;
  color: #e8eaed !important;
}
html body.dark .monthly-financial-period,
html #app.dark .monthly-financial-period {
  background: #1a1c22 !important;
  color: #9aa0a6 !important;
}
html body.dark .monthly-financial-item,
html body.dark .monthly-financial-item strong,
html #app.dark .monthly-financial-item,
html #app.dark .monthly-financial-item strong {
  color: #f1f3f4 !important;
}
html body.dark .monthly-financial-item small,
html body.dark .monthly-financial-item em,
html #app.dark .monthly-financial-item small,
html #app.dark .monthly-financial-item em {
  color: #9aa0a6 !important;
}
html body.dark .monthly-financial-item + .monthly-financial-item,
html #app.dark .monthly-financial-item + .monthly-financial-item {
  border-right-color: #3a3f4a !important;
}
html body.dark .monthly-financial-toggle,
html #app.dark .monthly-financial-toggle {
  background: transparent !important;
  color: #9aa0a6 !important;
  box-shadow: none !important;
}
html body.dark .monthly-financial-summary.is-open .monthly-financial-toggle,
html #app.dark .monthly-financial-summary.is-open .monthly-financial-toggle {
  background: transparent !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
</style>

<style>
html body.dark .appointment-patient-name-value,
html #app.dark .appointment-patient-name-value {
  color: #f1f3f4 !important;
}
html body.dark .appointment-patient-name-value.problematic-customer-name,
html body.dark .appointment-patient-name input.problematic-customer-name,
html #app.dark .appointment-patient-name-value.problematic-customer-name,
html #app.dark .appointment-patient-name input.problematic-customer-name {
  color: #fca5a5 !important;
  -webkit-text-fill-color: #fca5a5 !important;
}
html body.dark .financial-panel > header,
html body.dark .financial-panel > footer,
html body.dark .financial-invoice-card,
html body.dark .financial-accordion-section,
html body.dark .financial-accordion-head,
html body.dark .financial-accordion-body,
html body.dark .financial-invoice-table-wrap,
html body.dark .financial-invoice-table-wrap th,
html #app.dark .financial-panel > header,
html #app.dark .financial-panel > footer,
html #app.dark .financial-invoice-card,
html #app.dark .financial-accordion-section,
html #app.dark .financial-accordion-head,
html #app.dark .financial-accordion-body,
html #app.dark .financial-invoice-table-wrap,
html #app.dark .financial-invoice-table-wrap th {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .financial-accordion-head,
html body.dark .financial-payable-total,
html body.dark .financial-payable-total strong,
html body.dark .financial-invoice-table-wrap td,
html #app.dark .financial-accordion-head,
html #app.dark .financial-payable-total,
html #app.dark .financial-payable-total strong,
html #app.dark .financial-invoice-table-wrap td { color: #f1f3f4 !important; }
html body.dark .financial-accordion-head b,
html body.dark .financial-panel > header small,
html body.dark .financial-invoice-table-wrap th,
html body.dark .financial-invoice-table-wrap td small,
html #app.dark .financial-accordion-head b,
html #app.dark .financial-panel > header small,
html #app.dark .financial-invoice-table-wrap th,
html #app.dark .financial-invoice-table-wrap td small { color: #9aa0a6 !important; background: transparent !important; }
html body.dark .financial-method-choices button,
html body.dark .financial-cancel,
html #app.dark .financial-method-choices button,
html #app.dark .financial-cancel {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .financial-method-choices button.active,
html #app.dark .financial-method-choices button.active {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
  color: #dbeafe !important;
}
html body.dark .financial-save,
html #app.dark .financial-save { background: #4f8cff !important; border-color: #4f8cff !important; color: #fff !important; }
html body.dark .financial-patient-warning,
html #app.dark .financial-patient-warning { background: #3a3420 !important; border-color: #6b5a2e !important; color: #fcd34d !important; }
html body.dark .financial-debt-line,
html body.dark .financial-deposit-line,
html body.dark .financial-previous-debts article,
html #app.dark .financial-debt-line,
html #app.dark .financial-deposit-line,
html #app.dark .financial-previous-debts article {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .completion-sms-card,
html body.dark .completion-sms-empty,
html body.dark .completion-sms-modal > footer,
html body.dark .completion-referral-info,
html body.dark .completion-automatic-sms-button,
html body.dark .sms-queue-confirm,
html body.dark .sms-queue-item,
html body.dark .sms-queue-modal > footer,
html body.dark .tracking-edit-panel,
html body.dark .row-actions-menu,
html body.dark .row-actions-menu > header,
html body.dark .doctor-note-chat,
html body.dark .doctor-note-bubble,
html body.dark .doctor-note-composer,
html body.dark .doctor-note-toolbar,
html body.dark .automatic-sms-modal > footer,
html body.dark .automatic-sms-modal-list > article,
html body.dark .service-filter-modal > footer,
html body.dark .amount-filter-modal > footer,
html #app.dark .completion-sms-card,
html #app.dark .completion-sms-empty,
html #app.dark .completion-sms-modal > footer,
html #app.dark .completion-referral-info,
html #app.dark .completion-automatic-sms-button,
html #app.dark .sms-queue-confirm,
html #app.dark .sms-queue-item,
html #app.dark .sms-queue-modal > footer,
html #app.dark .tracking-edit-panel,
html #app.dark .row-actions-menu,
html #app.dark .row-actions-menu > header,
html #app.dark .doctor-note-chat,
html #app.dark .doctor-note-bubble,
html #app.dark .doctor-note-composer,
html #app.dark .doctor-note-toolbar,
html #app.dark .automatic-sms-modal > footer,
html #app.dark .automatic-sms-modal-list > article,
html #app.dark .service-filter-modal > footer,
html #app.dark .amount-filter-modal > footer {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .completion-sms-card strong,
html body.dark .completion-sms-empty strong,
html body.dark .sms-queue-item strong,
html body.dark .row-actions-menu strong,
html #app.dark .completion-sms-card strong,
html #app.dark .completion-sms-empty strong,
html #app.dark .sms-queue-item strong,
html #app.dark .row-actions-menu strong { color: #f1f3f4 !important; }
html body.dark .completion-sms-card small,
html body.dark .completion-sms-empty p,
html body.dark .completion-sms-modal header span,
html body.dark .sms-queue-item small,
html body.dark .row-actions-menu small,
html #app.dark .completion-sms-card small,
html #app.dark .completion-sms-empty p,
html #app.dark .completion-sms-modal header span,
html #app.dark .sms-queue-item small,
html #app.dark .row-actions-menu small { color: #9aa0a6 !important; }
html body.dark .completion-sms-cancel,
html body.dark .row-actions-menu > button,
html body.dark .row-actions-trigger,
html #app.dark .completion-sms-cancel,
html #app.dark .row-actions-menu > button,
html #app.dark .row-actions-trigger {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .completion-sms-send,
html body.dark .completion-sms-empty button,
html #app.dark .completion-sms-send,
html #app.dark .completion-sms-empty button { background: #4f8cff !important; color: #fff !important; }
html body.dark .completion-sms-card.sent,
html #app.dark .completion-sms-card.sent { background: #14352a !important; border-color: #166534 !important; }
html body.dark .completion-sms-card.failed,
html #app.dark .completion-sms-card.failed { background: #3a2426 !important; border-color: #7f1d1d !important; }
html body.dark .row-actions-menu > button:hover,
html #app.dark .row-actions-menu > button:hover { background: #323846 !important; color: #f1f3f4 !important; }
html body.dark .financial-transaction-history,
html #app.dark .financial-transaction-history {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .financial-transaction-history > header,
html #app.dark .financial-transaction-history > header { color: #f1f3f4 !important; }
html body.dark .financial-transaction-history > header small,
html #app.dark .financial-transaction-history > header small { background: #1e3a5f !important; color: #93c5fd !important; }
html body.dark .financial-transaction-history article,
html #app.dark .financial-transaction-history article {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .financial-transaction-history article > div > b,
html #app.dark .financial-transaction-history article > div > b { color: #f1f3f4 !important; }
html body.dark .financial-transaction-history article > div > small,
html body.dark .financial-transaction-audit time,
html #app.dark .financial-transaction-history article > div > small,
html #app.dark .financial-transaction-audit time { color: #9aa0a6 !important; }
html body.dark .financial-transaction-audit span,
html #app.dark .financial-transaction-audit span { color: #c5cad3 !important; }
html body.dark .financial-payment-allocation,
html #app.dark .financial-payment-allocation { background: #2a2f3a !important; color: #c5cad3 !important; }
html body.dark .financial-transaction-type,
html #app.dark .financial-transaction-type { background: #14352a !important; color: #86efac !important; }
html body.dark .financial-transaction-type.type-debt,
html body.dark .financial-transaction-type.type-payment_void,
html #app.dark .financial-transaction-type.type-debt,
html #app.dark .financial-transaction-type.type-payment_void { background: #3a2426 !important; color: #fca5a5 !important; }
html body.dark .financial-transaction-type.type-deposit,
html #app.dark .financial-transaction-type.type-deposit { background: #2e2440 !important; color: #c4b5fd !important; }
html body.dark .financial-transaction-type.type-debt_settlement,
html #app.dark .financial-transaction-type.type-debt_settlement { background: #3a3420 !important; color: #fcd34d !important; }
html body.dark .financial-transaction-delete,
html #app.dark .financial-transaction-delete {
  background: #3a2426 !important;
  border-color: #7f1d1d !important;
  color: #fca5a5 !important;
}
</style>
