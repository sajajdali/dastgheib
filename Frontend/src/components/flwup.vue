<template>
  <div class="flwup-root" @click="closeAllFilters">
    <div class="page-shell">
<!-- Header -->
      <nav class="followup-views" aria-label="بخش‌های پیگیری">
        <button
          v-for="view in availableViews"
          :key="view.key"
          type="button"
          class="followup-view"
          :class="{ active: mainView === view.key }"
          :style="{ '--fv': view.color, '--fv-soft': view.soft }"
          :aria-pressed="String(mainView === view.key)"
          @click.stop="setMainView(view.key)"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="view.path"/></svg>
          <span>{{ view.label }}</span>
          <b v-if="boardBadges[view.key]" :title="viewBadgeTitle(view.key)">{{ boardBadges[view.key].toLocaleString('fa-IR') }}</b>
        </button>
      </nav>
      <p v-if="!availableViews.length" class="followup-no-access">نقش شما به هیچ‌کدام از بخش‌های پیگیری دسترسی ندارد.</p>

      <div v-if="showCampaignsPanel" class="campaign-subactions" role="toolbar" aria-label="عملیات کمپین‌ها">
        <button
          v-if="visibleCampaigns.length"
          type="button"
          class="campaigns-collapse-all-btn"
          :class="{ collapsed: allCampaignCardsCollapsed }"
          :title="allCampaignCardsCollapsed ? 'باز کردن همه کمپین‌ها' : 'جمع کردن همه کمپین‌ها'"
          :aria-label="allCampaignCardsCollapsed ? 'باز کردن همه کمپین‌ها' : 'جمع کردن همه کمپین‌ها'"
          :aria-expanded="String(!allCampaignCardsCollapsed)"
          @click.stop="toggleAllCampaignCards"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 14l6-6 6 6"/></svg>
        </button>
        <button v-if="can('followups.campaigns')" type="button" class="followup-action create-action" @click.stop="openCreateCampaignModal"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span>ایجاد کمپین</span></button>
        <button v-if="can('followups.filters')" type="button" class="followup-action filter-action" @click.stop="showDateReportModal = true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg><span>فیلتر</span></button>
        <button v-if="can('followups.archive.view')" type="button" class="followup-action archive-action" :class="{ active: showArchived }" @click.stop="toggleArchivedView"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16v13H4zM3 4h18v3H3zM9 11h6"/></svg><span>آرشیو</span><b v-if="archivedCampaigns.length">{{ archivedCampaigns.length }}</b></button>
      </div>
      <!-- Today Alerts — فقط داخل تب کمپین‌ها -->
      <div v-if="showCampaignsPanel && !showArchived && todayFollowups.length" class="today-alert-box">
        <div class="today-alert-header">
          <div class="today-alert-title">هشدار پیگیری امروز</div>
          <div class="today-alert-badge">{{ todayFollowups.length }} مورد</div>
        </div>

        <div class="today-alert-desc">
          این افراد امروز باید پیگیری شوند. بهتره در اولویت تماس قرار بگیرند.
        </div>

        <div class="today-followup-list">
          <div
            v-for="item in todayFollowups"
            :key="item._localId + '-' + item.campaignId"
            class="today-followup-item"
          >
            <div class="today-followup-main">
              <div class="person-name">{{ item.fullName || 'بدون نام' }}</div>
              <div class="person-meta">
                <span>{{ displayPatientPhone(item.phone, item) || 'بدون شماره' }}</span>
                <span>•</span>
                <span>{{ item.consultant || 'بدون مشاور' }}</span>
                <span>•</span>
                <span>{{ item.campaignTitle }}</span>
              </div>
            </div>

            <button class="quick-open-btn" @click.stop="openCampaign(item.campaignId, item._localId)">
              باز کردن
            </button>
          </div>
        </div>
      </div>

      <template v-if="showCampaignsPanel">
      <section v-if="showArchived" class="archive-view-banner" aria-live="polite">
        <div class="archive-view-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16v13H4zM3 4h18v3H3zM9 11h6"/></svg></div>
        <div><small>نمای فعلی</small><strong>کمپین‌های آرشیوشده</strong><span>{{ archivedCampaigns.length.toLocaleString('fa-IR') }} کمپین در آرشیو</span></div>
        <button type="button" @click.stop="toggleArchivedView">بازگشت به کمپین‌های فعال</button>
      </section>

      <div v-if="showArchived && !visibleCampaigns.length" class="archive-empty-state">
        <span>آرشیو خالی است</span>
        <small>هنوز هیچ کمپینی به آرشیو منتقل نشده است.</small>
        <button type="button" @click.stop="toggleArchivedView">بازگشت</button>
      </div>
      <!-- Empty State -->
      <div v-if="!showArchived && !regularCampaigns.length" class="empty-campaigns">
        <div class="empty-icon">📣</div>
        <div class="empty-title">هنوز هیچ تبلیغی ثبت نشده</div>
        <div class="empty-text">
          برای شروع، یک کمپین تبلیغاتی بساز و تماس‌های مربوط به آن را ثبت کن.
        </div>
      </div>

      <!-- Campaign Grid — فقط تب کمپین‌ها -->
      <div class="campaign-grid">
          <div
            v-for="campaign in visibleCampaigns"
            :key="campaign.id"
            class="campaign-card"
            :class="{ danger: !showArchived && hasTodayFollowups(campaign), archived: isCampaignArchived(campaign), 'is-collapsed': isCampaignCardCollapsed(campaign) }"
          >

            <div class="campaign-card-top">

              <div class="campaign-main-info">

                <div class="campaign-title-row">
                  <h3 class="campaign-title">
                    کمپین {{ campaignNumber(campaign) }} ـ {{ campaign.title || 'بدون عنوان' }}
                  </h3>
                  <button
                    type="button"
                    class="campaign-pin-btn"
                    :class="{ pinned: campaign.pinned }"
                    :title="campaign.pinned ? 'برداشتن از پین' : 'پین کردن کمپین'"
                    :aria-label="campaign.pinned ? 'برداشتن از پین' : 'پین کردن کمپین'"
                    @click.stop="toggleCampaignPin(campaign)"
                  >📌</button>
                  <span
                    v-if="campaignBanners(campaign).length"
                    class="campaign-banner-indicator"
                    :title="`${campaignBanners(campaign).length.toLocaleString('fa-IR')} بنر ثبت شده`"
                    aria-label="این کمپین بنر دارد"
                  >
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10" r="1.5"/><path d="m5 17 4.5-4 3.2 2.7 2.5-2.2L19 17"/></svg>
                  </span>

                  <span
                    v-if="hasTodayFollowups(campaign)"
                    class="urgent-pill"
                  >
                    پیگیری امروز
                  </span>

                </div>

                <div class="campaign-meta">

                  <div class="meta-chip">
                    <span class="meta-label">تاریخ</span>
                    <span class="meta-value">
                      {{ formatDateFa(campaign.date) }}
                    </span>
                  </div>
                  <div v-if="canViewCampaignCost" class="meta-chip"><span class="meta-label">CPL</span><span class="meta-value">{{ formatMoney(campaignCpl(campaign)) }}</span></div>

                  <div v-if="canViewCampaignCost" class="meta-chip">
                    <span class="meta-label">هزینه</span>
                    <span class="meta-value">
                      {{ formatMoney(campaign.cost) }}
                    </span>
                  </div>

                  <div v-if="canViewCampaignStats" class="meta-chip">
                    <span class="meta-label">تعداد لید</span>
                    <span class="meta-value">
                      {{ getLeadCount(campaign) }}
                    </span>
                  </div>

                </div>

              </div>

              <div
                v-if="canViewCampaignStats"
                class="score-box"
                :class="scoreClass(calculateCampaignScore(campaign))"
              >

                <div class="score-label">
                  کیفیت تبلیغ
                </div>

                <div class="score-value">
                  {{ calculateCampaignScore(campaign) }}
                </div>

                <div class="score-from">
                  از 100
                </div>

              </div>

            </div>

            <div class="campaign-card-body">
            <div v-if="canViewCampaignStats" class="stats-grid">

              <div class="stat-card answered">
                <div class="stat-title">پاسخ دادند</div>
                <div class="stat-value">
                  {{ getAnsweredCount(campaign) }}
                </div>
              </div>

              <div class="stat-card noanswer">
                <div class="stat-title">پاسخ ندادند</div>
                <div class="stat-value">
                  {{ getNoAnswerCount(campaign) }}
                </div>
              </div>

              <div class="stat-card pending">
                <div class="stat-title">هنوز تماس نگرفته</div>
                <div class="stat-value">
                  {{ getUncalledCount(campaign) }}
                </div>
              </div>

              <div class="stat-card oktime">
                <div class="stat-title">وقت داده شد</div>
                <div class="stat-value">
                  {{ getAppointmentCount(campaign) }}
                </div>
              </div>

              <div class="stat-card workdone">
                <div class="stat-title">کار انجام شد</div>
                <div class="stat-value">
                  {{ getWorkDoneCount(campaign) }}
                </div>
              </div>

            </div>

            <div v-if="canViewCampaignStats" class="chart-card">

              <div class="chart-title">
                گزارش عملکرد تبلیغ
              </div>

              <div class="bar-chart">

                <div class="bar-item">
                  <div class="bar-label">کم</div>
                  <div class="bar-track">
                    <div
                      class="bar-fill level-1"
                      :style="{ width: percent(getInterestCount(campaign, '1'), getLeadCount(campaign)) + '%' }"
                    ></div>
                  </div>
                  <div class="bar-num">
                    {{ getInterestCount(campaign, '1') }}
                  </div>
                </div>

                <div class="bar-item">
                  <div class="bar-label">متوسط</div>
                  <div class="bar-track">
                    <div
                      class="bar-fill level-2"
                      :style="{ width: percent(getInterestCount(campaign, '2'), getLeadCount(campaign)) + '%' }"
                    ></div>
                  </div>
                  <div class="bar-num">
                    {{ getInterestCount(campaign, '2') }}
                  </div>
                </div>

                <div class="bar-item">
                  <div class="bar-label">زیاد</div>
                  <div class="bar-track">
                    <div
                      class="bar-fill level-3"
                      :style="{ width: percent(getInterestCount(campaign, '3'), getLeadCount(campaign)) + '%' }"
                    ></div>
                  </div>
                  <div class="bar-num">
                    {{ getInterestCount(campaign, '3') }}
                  </div>
                </div>

              </div>

            </div>

            <div class="campaign-footer">

              <button
                v-if="can('followups.table.view')"
                class="open-btn"
                style="text-align:center !important;"
                @click.stop="openCampaign(campaign.id)"
              >
                مشاهده جزئیات و جدول
              </button>

              <button v-if="can('followups.campaigns.edit')" type="button" class="campaign-edit-btn" @click.stop="openEditCampaignModal(campaign)">
                ویرایش
              </button>

              <button v-if="can('followups.campaigns.archive')" class="archive-btn" @click.stop="toggleCampaignArchive(campaign)">
                {{ campaign.campaignStatus === 'archived' ? 'خروج از آرشیو' : 'آرشیو' }}
              </button>

              <button
                v-if="can('followups.campaigns.delete')"
                class="delete-btn"
                @click.stop="removeCampaign(campaign.id)"
              >
                حذف
              </button>

            </div>
            </div>

          </div>
      </div>
      </template>
    </div>

    <!-- Create Campaign Modal -->
    <div
      v-if="showCampaignModal"
      class="modal-overlay campaign-form-overlay"
      @click.self="closeCampaignForm"
    >
      <div class="campaign-modal">
        <div class="modal-title">{{ editingCampaignId !== null ? 'ویرایش کمپین' : 'اطلاعات کمپین' }}</div>
        <div class="modal-subtitle">
      
        </div>

        <div class="form-grid">
          <div class="field">
            <label>موضوع تبلیغات</label>
            <input
              v-model="newCampaign.title"
              type="text"
            />
          </div>

          <div class="field">
            <label>نحوه آشنایی</label>
            <select v-model="newCampaign.source" :disabled="channelsLoading">
              <option value="">
                {{ channelsLoading ? 'در حال بارگذاری نحوه آشنایی...' : 'انتخاب نحوه آشنایی' }}
              </option>
              <option v-if="newCampaign.source && !channelOptions.some(channel => channel.name === newCampaign.source)" :value="newCampaign.source">{{ newCampaign.source }}</option>
              <option
                v-for="channel in channelOptions"
                :key="channel.id"
                :value="channel.name"
              >
                {{ channel.name }}
              </option>
            </select>
            <small v-if="channelsLoadError" class="field-error">
              {{ channelsLoadError }}
              <button type="button" @click="loadChannels">تلاش مجدد</button>
            </small>
            <small v-else-if="!channelsLoading && !channelOptions.length" class="field-hint">
              هنوز کانال تبلیغاتی در بخش منابع ثبت نشده است.
            </small>
          </div>

          <div class="field">
            <label>نام منبع</label>
            <input v-model="newCampaign.sourceName" type="text" placeholder="نام صفحه، معرف یا مجموعه" />
          </div>

          <div class="field">
            <label>بنرهای کمپین</label>
            <input type="file" accept="image/*" multiple @change="handleCampaignAttachment" />
            <small v-if="bannerUploadError" class="banner-upload-error" role="alert">{{ bannerUploadError }}</small>
            <small v-if="newCampaign.banners.length" class="field-hint">{{ newCampaign.banners.length.toLocaleString('fa-IR') }} بنر انتخاب شده</small>
            <div v-if="newCampaign.banners.length" class="campaign-form-banners">
              <div v-for="(banner, index) in newCampaign.banners" :key="banner.id || index">
                <span :title="banner.name">{{ banner.name || `بنر ${index + 1}` }}</span>
                <button type="button" :aria-label="`حذف بنر ${banner.name || index + 1}`" @click="removeCampaignFormBanner(index)">×</button>
              </div>
            </div>
          </div>

          <div class="field" :class="{ 'field-invalid': campaignDateError }">
            <label>تاریخ <b class="required-mark">*</b></label>
            <date-picker
            v-model="newCampaign.date"
            format="YYYY-MM-DD"
            display-format="jYYYY/jMM/jDD"
           :input-class="campaignDateError ? 'date-input date-input-invalid' : 'date-input'"
           placeholder="تاریخ را انتخاب کنید"
           auto-submit
           @input="setNewCampaignDate"
           @change="setNewCampaignDate"
          />
            <small v-if="campaignDateError" class="field-error" role="alert">{{ campaignDateError }}</small>
          </div>

          <div class="field">
            <label>هزینه</label>
            <div class="money-input-wrap">
              <input
                :value="formatMoneyInput(newCampaign.cost)"
                type="text"
                inputmode="numeric"
                placeholder="هزینه"
                @input="updateNewCampaignCost"
              />
              <span>تومان</span>
            </div>
          </div>

          <div class="field campaign-description-field">
            <label>توضیحات</label>
            <textarea
              v-model.trim="newCampaign.description"
              rows="4"
              maxlength="2000"
              placeholder="توضیحات مربوط به کمپین را وارد کنید..."
            ></textarea>
          </div>
        </div>

        <div v-if="campaignFormError" class="campaign-form-error" role="alert">
          {{ campaignFormError }}
        </div>

        <div class="modal-actions">
          <button data-keep-enabled type="button" class="secondary-btn" :disabled="campaignFormSaving" @click="closeCampaignForm">
            انصراف
          </button>
          <button type="button" class="primary-btn" :disabled="campaignFormSaving || bannerUploadLoading" @click.stop="saveCampaignForm">
            {{ campaignFormSaving ? 'در حال ذخیره...' : editingCampaignId !== null ? 'ذخیره تغییرات' : 'ایجاد کمپین' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Date Report Modal -->
    <div
      v-if="showDateReportModal"
      class="modal-overlay large"
      @click.self="showDateReportModal = false"
    >
      <div class="campaign-table-modal">
        <div class="campaign-modal-header">
          <div class="campaign-modal-info">
            <div class="campaign-modal-title-row">
              <div class="campaign-modal-title">فیلتر هوشمند پیگیری‌ها</div>
            </div>
            <div class="campaign-modal-meta" style="margin-top: 10px;">
              <div style="display: flex; gap: 15px; align-items: center;">
                <div class="field" style="margin:0; width: 200px;">
                  <label style="display:inline-block; margin-left: 5px;">از تاریخ:</label>
                  <date-picker
  v-model="reportDateFrom"
  format="YYYY-MM-DD"
  display-format="jYYYY/jMM/jDD"
  input-class="date-input"
/>
                </div>
                <div class="field" style="margin:0; width: 200px;">
                  <label style="display:inline-block; margin-left: 5px;">تا تاریخ:</label>
                  <date-picker
  v-model="reportDateTo"
  format="YYYY-MM-DD"
  display-format="jYYYY/jMM/jDD"
  input-class="date-input"
/>
                </div>
              </div>
            </div>
          </div>

          <button class="close-btn" style="    text-align: center !important;" @click="showDateReportModal = false">×</button>
        </div>

        <div class="report-filter-tabs">
          <button :class="{ active: reportFilterTab === 'campaigns' }" @click="reportFilterTab = 'campaigns'">فیلتر کمپین</button>
          <button :class="{ active: reportFilterTab === 'customers' }" @click="reportFilterTab = 'customers'">فیلتر مشتری‌ها</button>
          <span>{{ reportFilteredCount.toLocaleString('fa-IR') }} نتیجه</span>
        </div>

        <section v-if="reportFilterTab === 'campaigns'" class="report-filter-panel">
          <div class="report-filter-group wide"><b>جست‌وجوی کمپین</b><input v-model="reportSearchDraft" placeholder="نام کمپین یا منبع تبلیغ..." @input="onReportSearchInput" /></div>
          <div class="report-filter-group"><b>منبع کمپین</b><div class="report-filter-chips"><label v-for="source in reportCampaignSourceOptions" :key="source" :class="{ selected: reportCampaignSources.includes(source) }"><input v-model="reportCampaignSources" type="checkbox" :value="source">{{ source }}</label><small v-if="!reportCampaignSourceOptions.length">منبعی ثبت نشده است</small></div></div>
          <div class="report-filter-group"><b>کیفیت تبلیغ</b><div class="report-filter-chips"><label v-for="quality in campaignQualityOptions" :key="quality" :class="{ selected: reportCampaignQualities.includes(quality) }"><input v-model="reportCampaignQualities" type="checkbox" :value="quality">{{ quality }}</label></div></div>
          <div class="report-filter-group report-cost-range"><b>بازه هزینه <small class="toman-unit">(تومان)</small></b><div><input v-model.number="reportCostMin" type="number" min="0" placeholder="از مبلغ (تومان)"><input v-model.number="reportCostMax" type="number" min="0" placeholder="تا مبلغ (تومان)"></div></div>
          <div class="report-filter-actions"><button type="button" @click="resetAdvancedReportFilters">پاک کردن همه فیلترها</button></div>
        </section>

        <section v-if="reportFilterTab === 'campaigns'" class="filtered-campaign-results">
          <article v-for="campaign in filteredReportCampaigns" :key="campaign.id" @click="showDateReportModal=false; openCampaign(campaign.id)">
            <header><strong>{{ campaign.title || 'کمپین بدون عنوان' }}</strong><span :class="campaignStatusClass(campaign.campaignStatus)">{{ campaignStatusLabel(campaign.campaignStatus) }}</span></header>
            <div><span>تاریخ <b>{{ formatDateFa(campaign.date) }}</b></span><span>کیفیت <b>{{ campaignQualityLabel(campaign) }}</b></span><span>هزینه <b>{{ formatMoney(campaign.cost) }}</b></span><span>لید <b>{{ getLeadCount(campaign) }}</b></span></div>
          </article>
          <div v-if="!filteredReportCampaigns.length" class="empty-state">کمپینی مطابق فیلترها پیدا نشد.</div>
        </section>

        <div v-if="reportFilterTab === 'customers'" class="modal-content-grid">
          <div class="table-panel">
            <div class="toolbar">
              <input
                v-model="reportSearchDraft"
                type="text"
                class="toolbar-input"
                placeholder="جستجو در نام، شماره، مشاور، توضیحات..."
                @click.stop
                @input="onReportSearchInput"
              />
              <span v-if="reportCustomersLoading" class="report-customers-status">در حال فیلتر...</span>
              <span v-else-if="reportCustomersError" class="report-customers-status error">{{ reportCustomersError }}</span>
            </div>

            <div class="table-scroll" @scroll="closeAllFilters">
              <table class="contacts-table report-customers-table" :style="{ tableLayout: 'fixed', minWidth: (1340 + rowNumberColWidth) + 'px' }">
                <thead>
                  <tr>
                    <th class="center row-number-head" :style="{ width: rowNumberColWidth + 'px' }"><div class="th-content">ردیف</div></th>
                    <th class="center resizable" :style="{ width: colWidths.campaignTitle + 'px' }">
                      <div class="th-content">نام کمپین</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'campaignTitle')" @dblclick.stop="autoFitFollowupColumn('campaignTitle')"></div>
                    </th>
                    <th v-if="colVisible('full_name')" class="center resizable" :style="{ width: colWidths.fullName + 'px' }">
                      <div class="th-content">نام کامل</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'fullName')" @dblclick.stop="autoFitFollowupColumn('fullName')"></div>
                    </th>
                    <th v-if="colVisible('phone')" class="center resizable" :style="{ width: colWidths.phone + 'px' }">
                      <div class="th-content">شماره تماس</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'phone')" @dblclick.stop="autoFitFollowupColumn('phone')"></div>
                    </th>
                    <th v-if="colVisible('history')" class="center resizable" :style="{ width: colWidths.history + 'px' }">
                      <div class="th-content">سابقه</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'history')" @dblclick.stop="autoFitFollowupColumn('history')"></div>
                    </th>
                    <th v-if="colVisible('contact_date')" class="center resizable" :style="{ width: colWidths.contactDate + 'px' }">
                      <div class="th-content">تاریخ و ساعت تماس</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'contactDate')" @dblclick.stop="autoFitFollowupColumn('contactDate')"></div>
                    </th>
                    <th v-if="colVisible('follow_up_date')" class="center resizable" :style="{ width: colWidths.followUpDate + 'px' }">
                      <div class="th-content">تاریخ پیگیری</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'followUpDate')" @dblclick.stop="autoFitFollowupColumn('followUpDate')"></div>
                    </th>
                    <th v-if="colVisible('gender')" class="filterable resizable" :class="{ 'filtered-cell': isReportFiltered('gender') }" :style="{ width: colWidths.gender + 'px' }">
                      <div class="th-content">جنسیت <button class="filter-btn" @click.stop="toggleReportFilterMenu('gender', $event)">⚙</button></div>
                      <div v-if="activeReportFilter === 'gender'" class="filter-dropdown" :style="reportFilterMenuStyle" @click.stop>
                        <label v-for="val in getReportUniqueValues('gender')" :key="val" class="filter-option">
                          <input type="checkbox" :checked="selectedReportFilters.gender.includes(val)" @change="toggleReportValue('gender', val)" />
                          <span>{{ val }}</span>
                        </label>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'gender')" @dblclick.stop="autoFitFollowupColumn('gender')"></div>
                    </th>
                    <th v-if="colVisible('consultant')" class="filterable resizable" :class="{ 'filtered-cell': isReportFiltered('consultant') }" :style="{ width: colWidths.consultant + 'px' }">
                      <div class="th-content">مشاور <button class="filter-btn" @click.stop="toggleReportFilterMenu('consultant', $event)">⚙</button></div>
                      <div v-if="activeReportFilter === 'consultant'" class="filter-dropdown" :style="reportFilterMenuStyle" @click.stop>
                        <label v-for="val in getReportUniqueValues('consultant')" :key="val" class="filter-option">
                          <input type="checkbox" :checked="selectedReportFilters.consultant.includes(val)" @change="toggleReportValue('consultant', val)" />
                          <span>{{ val }}</span>
                        </label>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'consultant')" @dblclick.stop="autoFitFollowupColumn('consultant')"></div>
                    </th>
                    <th v-if="colVisible('source')" class="filterable resizable" :class="{ 'filtered-cell': isReportFiltered('source') }" :style="{ width: colWidths.source + 'px' }">
                      <div class="th-content">نحوه آشنایی <button class="filter-btn" @click.stop="toggleReportFilterMenu('source', $event)">⚙</button></div>
                      <div v-if="activeReportFilter === 'source'" class="filter-dropdown" :style="reportFilterMenuStyle" @click.stop>
                        <label v-for="val in getReportUniqueValues('source')" :key="val" class="filter-option">
                          <input type="checkbox" :checked="selectedReportFilters.source.includes(val)" @change="toggleReportValue('source', val)" />
                          <span>{{ val }}</span>
                        </label>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'source')" @dblclick.stop="autoFitFollowupColumn('source')"></div>
                    </th>
                    <th v-if="colVisible('status')" class="filterable resizable" :class="{ 'filtered-cell': isReportFiltered('status') }" :style="{ width: colWidths.status + 'px' }">
                      <div class="th-content">وضعیت <button class="filter-btn" @click.stop="toggleReportFilterMenu('status', $event)">⚙</button></div>
                      <div v-if="activeReportFilter === 'status'" class="filter-dropdown" :style="reportFilterMenuStyle" @click.stop>
                        <label v-for="val in statusFilterOptions()" :key="val.value" class="filter-option">
                          <input type="checkbox" :checked="selectedReportFilters.status.includes(val.value)" @change="toggleReportValue('status', val.value)" />
                          <span>{{ val.label }}</span>
                        </label>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'status')" @dblclick.stop="autoFitFollowupColumn('status')"></div>
                    </th>
                    <th v-if="colVisible('description')" class="desc-col resizable" :style="{ width: colWidths.description + 'px' }">
                      <div class="th-content">توضیحات</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'description')" @dblclick.stop="autoFitFollowupColumn('description')"></div>
                    </th>
                    <th v-if="colVisible('reason')" class="center filterable resizable" :class="{ 'filtered-cell': isReportFiltered('reason') }" :style="{ width: colWidths.reason + 'px' }">
                      <div class="th-content">علت <button class="filter-btn" @click.stop="toggleReportFilterMenu('reason', $event)">⚙</button></div>
                      <div v-if="activeReportFilter === 'reason'" class="filter-dropdown" :style="reportFilterMenuStyle" @click.stop>
                        <label v-for="val in reasonFilterOptions()" :key="val" class="filter-option">
                          <input type="checkbox" :checked="selectedReportFilters.reason.includes(val)" @change="toggleReportValue('reason', val)" />
                          <span>{{ val }}</span>
                        </label>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'reason')" @dblclick.stop="autoFitFollowupColumn('reason')"></div>
                    </th>
                    <th v-if="colVisible('landing_sms')" class="resizable" :style="{ width: colWidths.landingSms + 'px' }">
                      <div class="th-content">لندینگ</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'landingSms')" @dblclick.stop="autoFitFollowupColumn('landingSms')"></div>
                    </th>
                    <th v-if="colVisible('interest')" class="filterable resizable" :class="{ 'filtered-cell': isReportFiltered('interest') }" :style="{ width: colWidths.interest + 'px' }">
                      <div class="th-content">تمایل <button class="filter-btn" @click.stop="toggleReportFilterMenu('interest', $event)">⚙</button></div>
                      <div v-if="activeReportFilter === 'interest'" class="filter-dropdown" :style="reportFilterMenuStyle" @click.stop>
                        <label v-for="val in interestFilterOptions()" :key="val.value" class="filter-option">
                          <input type="checkbox" :checked="selectedReportFilters.interest.includes(val.value)" @change="toggleReportValue('interest', val.value)" />
                          <span>{{ val.label }}</span>
                        </label>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'interest')" @dblclick.stop="autoFitFollowupColumn('interest')"></div>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="(row, rowIndex) in reportFilteredRows"
                    :key="row._localId || `${row._reportCampaignId}-${rowIndex}`"
                    :class="{ 'followup-row-selected': selectedReportRowKey === reportRowKey(row) }"
                    @click.capture="selectReportRow(row)"
                  >
                    <td class="row-number-cell" :title="`ردیف ${formatRowNumber(reportCustomerRowOffset + rowIndex)}`">{{ formatRowNumber(reportCustomerRowOffset + rowIndex) }}</td>
                    <td class="center report-readonly-cell">{{ row.campaignTitle || '—' }}</td>
                    <td v-if="colVisible('full_name')" class="report-readonly-cell">{{ row.fullName || '—' }}</td>
                    <td v-if="colVisible('phone')" class="report-readonly-cell">{{ displayPatientPhone(row.phone, row) || '—' }}</td>
                    <td v-if="colVisible('history')" class="history-cell">
                      <button
                        type="button"
                        class="history-light-btn"
                        :class="{ active: followupHistoryCount(row) > 1 }"
                        :disabled="followupHistoryCount(row) <= 1"
                        :title="followupHistoryCount(row) > 1 ? 'مشاهده سابقه صحبت‌ها' : 'سابقه قبلی ندارد'"
                        @click.stop="openFollowupHistory(row)"
                      >
                        <span></span>
                        <b>{{ Math.max(0, followupHistoryCount(row) - 1) }}</b>
                      </button>
                    </td>
                    <td v-if="colVisible('contact_date')" class="report-readonly-cell">{{ formatDateFa(row.contactDate) || '—' }}{{ row.contactTime ? ` ${row.contactTime}` : '' }}</td>
                    <td v-if="colVisible('follow_up_date')" class="report-readonly-cell">{{ formatDateFa(row.followUpDate) || '—' }}</td>
                    <td v-if="colVisible('gender')" :class="['report-readonly-cell', { 'filtered-cell': isReportFiltered('gender') }, genderClass(row.gender)]">{{ row.gender || '—' }}</td>
                    <td v-if="colVisible('consultant')" :class="['report-readonly-cell', { 'filtered-cell': isReportFiltered('consultant') }]">{{ row.consultant || '—' }}</td>
                    <td v-if="colVisible('source')" :class="['report-readonly-cell', { 'filtered-cell': isReportFiltered('source') }]">{{ row.source || '—' }}</td>
                    <td v-if="colVisible('status')" :class="['report-readonly-cell', { 'filtered-cell': isReportFiltered('status') }, statusClass(row.status)]">{{ row.status || '—' }}</td>
                    <td v-if="colVisible('description')" class="desc-col">
                      <button type="button" class="description-preview" :class="{ empty: !latestFollowupDescription(row) }" :title="latestFollowupDescription(row) || 'بدون توضیح'" @click.stop="openDescriptionModal(row, true)">
                        <span class="description-preview-text">{{ truncateFollowupDescription(row) || 'بدون توضیح' }}</span>
                        <b v-if="followupNotesCount(row) > 1" class="description-notes-count" :title="`${followupNotesCount(row).toLocaleString('fa-IR')} یادداشت`">{{ followupNotesCount(row).toLocaleString('fa-IR') }}</b>
                      </button>
                    </td>
                    <td v-if="colVisible('reason')" class="report-readonly-cell">{{ row.reason || '—' }}</td>
                    <td v-if="colVisible('landing_sms')" class="report-readonly-cell">{{ landingSmsText(row.landingSms) || '—' }}</td>
                    <td v-if="colVisible('interest')" :class="['report-readonly-cell', { 'filtered-cell': isReportFiltered('interest') }, interestClass(row.interest)]">{{ reportInterestLabel(row.interest) }}</td>
                  </tr>
                  <tr v-if="!reportCustomersLoading && !reportFilteredRows.length">
                    <td colspan="15" class="empty-state">موردی در این بازه تاریخی یافت نشد.</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div v-if="reportCustomerMeta" class="leads-pagination report-customers-pagination" @click.stop>
              <span>
                صفحه {{ (reportCustomerMeta.current_page || 1).toLocaleString('fa-IR') }}
                از {{ (reportCustomerMeta.last_page || 1).toLocaleString('fa-IR') }}
                · {{ (reportCustomerMeta.total || 0).toLocaleString('fa-IR') }} نفر
              </span>
              <button type="button" class="leads-page-btn" :disabled="reportCustomersLoading || (reportCustomerMeta.current_page || 1) <= 1" @click="loadReportCustomersPage((reportCustomerMeta.current_page || 1) - 1)">قبلی</button>
              <button type="button" class="leads-page-btn" :disabled="reportCustomersLoading || !reportCustomerMeta.has_more" @click="loadReportCustomersPage((reportCustomerMeta.current_page || 1) + 1)">بعدی</button>
            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- Campaign Details Modal -->
    <div
      v-if="activeCampaign"
      :class="activeBoard ? 'followup-board-wrap' : 'modal-overlay large'"
      @click.self="activeBoard ? null : closeCampaignModal()"
    >
      <div class="campaign-table-modal active-campaign-modal" :class="{ danger: !activeBoard && hasTodayFollowups(activeCampaign), 'followup-board': activeBoard }">
        <!-- در نماهای «مراکز» و «عدم پیگیری» سربرگ نمایش داده نمی‌شود تا فضا به جدول برسد؛ ابزارها در نوار کنار جدول هستند. -->
        <div v-if="!activeBoard" class="campaign-modal-header">
          <div class="campaign-modal-info">
            <div class="campaign-modal-title-row">
              <div class="campaign-modal-title">{{ activeCampaign.title }}</div>
              <span
                v-if="hasTodayFollowups(activeCampaign)"
                class="urgent-pill"
              >
                نیازمند پیگیری امروز
              </span>
            </div>

            <div v-if="isGeneralFollowupCampaign(activeCampaign)" class="campaign-modal-meta">
              <span>ثبت مستقیم پیگیری بدون نیاز به ساخت کمپین</span>
            </div>
            <div v-else class="campaign-modal-meta">
              <span>تاریخ: {{ formatDateFa(activeCampaign.date) }}</span>
              <span>•</span>
              <span v-if="activeCampaign.source">نحوه آشنایی: {{ activeCampaign.source }}</span>
              <span v-if="activeCampaign.source">•</span>
              <span v-if="activeCampaign.sourceName">نام منبع: {{ activeCampaign.sourceName }}</span>
              <span v-if="activeCampaign.sourceName">•</span>
              <template v-if="canViewCampaignCost"><span>هزینه: {{ formatMoney(activeCampaign.cost) }}</span><span>•</span><span>CPL: {{ formatMoney(campaignCpl(activeCampaign)) }}</span></template>
              <span>کیفیت: {{ calculateCampaignScore(activeCampaign) }}/100</span>
            </div>
            <p v-if="activeCampaign.description" class="campaign-description-view">{{ activeCampaign.description }}</p>
          </div>

          <div class="campaign-header-actions">
            <button v-if="!activeBoard && can('followups.export')" type="button" class="campaign-icon-action campaign-excel-action" title="خروجی اکسل از ردیف‌های نمایش‌داده‌شده" aria-label="خروجی اکسل" @click.stop="exportCampaignExcel">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H6v18h12V7z"/><path d="M14 3v4h4M9 11l5 6M14 11l-5 6"/></svg>
            </button>
            <button v-if="!isGeneralFollowupCampaign(activeCampaign) && can('followups.campaigns.edit')" type="button" class="campaign-icon-action" title="ویرایش اطلاعات کمپین" aria-label="ویرایش اطلاعات کمپین" @click.stop="openEditCampaignModal(activeCampaign)">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 20 4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z"/><path d="m14 7 3 3"/></svg>
            </button>
            <button
              v-if="!activeBoard"
              type="button"
              class="campaign-icon-action banner-gallery-trigger"
              title="گالری بنرهای کمپین"
              aria-label="گالری بنرهای کمپین"
              @click.stop="openBannerGallery(activeCampaign)"
            >
              <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10" r="1.5"/><path d="m5 17 4.5-4 3.2 2.7 2.5-2.2L19 17"/></svg>
              <span v-if="campaignBanners(activeCampaign).length">{{ campaignBanners(activeCampaign).length.toLocaleString('fa-IR') }}</span>
            </button>
            <button v-if="!activeBoard" data-keep-enabled class="close-btn" title="بستن" aria-label="بستن" @click="closeCampaignModal">×</button>
          </div>
        </div>

        <div class="modal-content-grid">
          <!-- Right / Table -->
          <div class="table-panel">
            <div class="toolbar" :class="{ 'followup-board-toolbar': activeBoard }">
              <button v-if="activeBoard === 'centers' && canAddBoardRow" type="button" class="followup-board-add" title="افزودن پیگیری کلی" aria-label="افزودن پیگیری کلی" @click.stop="addBoardRow">+</button>
              <input
                v-model="campaignSearchDraft"
                type="text"
                class="toolbar-input"
                placeholder="جستجو در نام، شماره، مشاور، توضیحات..."
                @click.stop
                @input="onCampaignSearchInput"
              />

              <div v-if="can('followups.auto_assign')" class="auto-assign-control" @click.stop>
                <button
                  type="button"
                  class="auto-assign-toggle"
                  :class="{ active: autoAssign.enabled }"
                  role="switch"
                  :aria-checked="autoAssign.enabled"
                  :disabled="autoAssignSaving"
                  :title="autoAssign.enabled ? 'تقسیم خودکار روشن است؛ شماره‌های paste‌شده به‌ترتیب بین مشاوران تقسیم می‌شوند.' : 'با روشن‌کردن، شماره‌های paste‌شده به‌ترتیب بین مشاوران تقسیم می‌شوند.'"
                  @click="toggleAutoAssign"
                >
                  <span class="auto-assign-switch" aria-hidden="true"><i></i></span>
                  <span class="auto-assign-copy">
                    <b>تقسیم خودکار</b>
                    <small>{{ autoAssign.enabled ? `بین ${autoAssignParticipants.length.toLocaleString('fa-IR')} مشاور` : 'خاموش' }}</small>
                  </span>
                </button>
                <button type="button" class="auto-assign-people" title="انتخاب مشاوران تقسیم خودکار" aria-label="انتخاب مشاوران تقسیم خودکار" @click="openAutoAssignPanel">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.2"/><path d="M3.5 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5"/><circle cx="17" cy="9" r="2.4"/><path d="M15.8 14.2c2.3.2 4 1.8 4.7 4.8"/></svg>
                </button>
                <div v-if="autoAssignPanelOpen" class="auto-assign-panel" role="dialog" aria-label="مشاوران تقسیم خودکار">
                  <header>
                    <strong>مشاوران تقسیم خودکار</strong>
                    <small>شماره‌هایی که paste می‌کنید به‌ترتیب و مساوی بین این افراد تقسیم می‌شود و ترتیب از آخرین مشاورِ کمپین قبلی ادامه پیدا می‌کند.</small>
                  </header>
                  <div class="auto-assign-list">
                    <label v-for="staff in staffOptions" :key="staff.id">
                      <input type="checkbox" :checked="autoAssignDraft.includes(staff.id)" @change="toggleAutoAssignDraft(staff.id)" />
                      <span>{{ staff.name }}</span>
                    </label>
                    <p v-if="!staffOptions.length" class="auto-assign-empty">هنوز پرسنلی تعریف نشده است.</p>
                  </div>
                  <button v-if="activeBoard" type="button" class="auto-assign-distribute" :disabled="autoAssignSaving || !autoAssign.staff_ids.length" @click="distributeBoardRows">تقسیم ردیف‌های بدون مشاور همین فهرست</button>
                  <p v-else-if="autoAssign.enabled && nextAutoAssignConsultant" class="auto-assign-next">نفر بعدی در این کمپین: <b>{{ nextAutoAssignConsultant }}</b></p>
                  <p v-if="autoAssignError" class="auto-assign-error">{{ autoAssignError }}</p>
                  <footer>
                    <button type="button" class="ghost" @click="autoAssignPanelOpen = false">انصراف</button>
                    <button type="button" class="primary" :disabled="autoAssignSaving || !autoAssignDraft.length" @click="saveAutoAssignPanel">
                      {{ autoAssignSaving ? 'در حال ذخیره...' : autoAssign.enabled ? 'ذخیره مشاوران' : 'ذخیره و روشن‌کردن' }}
                    </button>
                  </footer>
                </div>
              </div>
              <button v-if="activeBoard && can('followups.export')" type="button" class="campaign-icon-action campaign-excel-action" title="خروجی اکسل از ردیف‌های نمایش‌داده‌شده" aria-label="خروجی اکسل" @click.stop="exportCampaignExcel">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H6v18h12V7z"/><path d="M14 3v4h4M9 11l5 6M14 11l-5 6"/></svg>
              </button>
              <span v-if="activeBoard === 'missed'" class="followup-board-hint">موعد این افراد گذشته؛ با ثبت تاریخ جدید به بخش خودشان برمی‌گردند.</span>
              <div v-if="activeBoard" class="followup-board-filters" role="toolbar" aria-label="فیلتر نوع پیگیری">
                <button v-if="activeBoard === 'centers'" type="button" class="followup-today-btn" :class="{ on: boardDueToday }" :aria-pressed="String(boardDueToday)" @click.stop="toggleBoardDueToday">
                  پیگیری امروز <b>{{ (activeBoardInfo.dueToday || 0).toLocaleString('fa-IR') }}</b>
                </button>
                <button type="button" class="fchip" :class="{ on: boardType === 'all' }" style="--fc:#334155" @click.stop="setBoardType('all')">همه <b>{{ (activeBoardInfo.counts.all || 0).toLocaleString('fa-IR') }}</b></button>
                <button v-for="type in activeBoardInfo.types" :key="type" type="button" class="fchip" :class="{ on: boardType === type }" :style="{ '--fc': followupType(type).color }" :aria-pressed="String(boardType === type)" @click.stop="setBoardType(type)">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="followupType(type).path"/></svg>{{ followupType(type).label }} <b>{{ (activeBoardInfo.counts[type] || 0).toLocaleString('fa-IR') }}</b>
                </button>
              </div>
            </div>
            <div
              v-if="isGeneralFollowupCampaign(activeCampaign) && subsectionFilterChips.length"
              class="section-filter-chips"
              @click.stop
            >
              <button
                v-for="chip in subsectionFilterChips"
                :key="chip.value"
                type="button"
                class="section-filter-chip"
                :title="chip.label"
                @click="removeSubsectionFilter(chip.value)"
              >
                <span>{{ chip.label }}</span>
                <b aria-hidden="true">×</b>
              </button>
              <button type="button" class="section-filter-clear-all" @click="clearSubsectionFilters">پاک کردن همه</button>
            </div>

            <div class="table-scroll" @scroll="onFilterAnchorSync">
              <table class="contacts-table" :style="{ tableLayout: 'fixed', width: followupTableWidth + 'px', minWidth: '100%' }" @input.capture="markCampaignInputActive">
                <thead>
                  <tr>
                    <th class="center row-number-head" :style="{ width: rowNumberColWidth + 'px' }"><div class="th-content">ردیف</div></th>
                    <th v-if="activeBoard" class="center resizable" :style="{ width: colWidths.centerType + 'px' }">
                      <div class="th-content">نوع پیگیری</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'centerType')" @dblclick.stop="autoFitFollowupColumn('centerType')"></div>
                    </th>
                    <!-- نام -->
                    <th v-if="colVisible('full_name')" class="center resizable" :style="{ width: colWidths.fullName + 'px' }">
                      <div class="th-content">نام کامل</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'fullName')" @dblclick.stop="autoFitFollowupColumn('fullName')"></div>
                    </th>

                    <!-- شماره -->
                    <th v-if="colVisible('phone')" class="center resizable" :style="{ width: colWidths.phone + 'px' }">
                      <div class="th-content">شماره تماس</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'phone')" @dblclick.stop="autoFitFollowupColumn('phone')"></div>
                    </th>

                    <th v-if="colVisible('history')" class="center resizable" :style="{ width: colWidths.history + 'px' }">
                      <div class="th-content">سابقه</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'history')" @dblclick.stop="autoFitFollowupColumn('history')"></div>
                    </th>

                    <!-- تاریخ و ساعت تماس -->
                    <th v-if="colVisible('contact_date')"
                      class="center resizable"
                      :class="{
                        filterable: isGeneralFollowupCampaign(activeCampaign),
                        'filtered-cell': isFiltered('contactDate'),
                        'sort-active-col': generalDateSort.key === 'contactDate',
                      }"
                      :style="{ width: colWidths.contactDate + 'px' }"
                    >
                      <div class="th-content">
                        <span class="th-label">تاریخ و ساعت تماس</span>
                        <button
                          v-if="isGeneralFollowupCampaign(activeCampaign)"
                          type="button"
                          class="sort-btn"
                          :class="{ 'is-active': generalDateSort.key === 'contactDate' }"
                          :title="generalDateSortTitle('contactDate')"
                          :aria-label="generalDateSortTitle('contactDate')"
                          @click.stop="cycleGeneralDateSort('contactDate')"
                        >{{ generalDateSortIcon('contactDate') }}</button>
                        <button
                          v-if="isGeneralFollowupCampaign(activeCampaign)"
                          type="button"
                          class="filter-btn"
                          :class="{ 'is-active': isFiltered('contactDate') }"
                          title="فیلتر تاریخ تماس"
                          aria-label="فیلتر تاریخ تماس"
                          @click.stop="toggleFilterMenu('contactDate', $event)"
                        ><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'contactDate')" @dblclick.stop="autoFitFollowupColumn('contactDate')"></div>
                    </th>

                    <!-- تاریخ پیگیری بعدی -->
                    <th v-if="colVisible('follow_up_date')"
                      class="center resizable"
                      :class="{
                        filterable: isGeneralFollowupCampaign(activeCampaign),
                        'filtered-cell': isFiltered('followUpDate'),
                        'sort-active-col': generalDateSort.key === 'followUpDate',
                      }"
                      :style="{ width: colWidths.followUpDate + 'px' }"
                    >
                      <div class="th-content">
                        <span class="th-label">تاریخ پیگیری بعدی</span>
                        <button
                          v-if="isGeneralFollowupCampaign(activeCampaign)"
                          type="button"
                          class="sort-btn"
                          :class="{ 'is-active': generalDateSort.key === 'followUpDate' }"
                          :title="generalDateSortTitle('followUpDate')"
                          :aria-label="generalDateSortTitle('followUpDate')"
                          @click.stop="cycleGeneralDateSort('followUpDate')"
                        >{{ generalDateSortIcon('followUpDate') }}</button>
                        <button
                          v-if="isGeneralFollowupCampaign(activeCampaign)"
                          type="button"
                          class="filter-btn"
                          :class="{ 'is-active': isFiltered('followUpDate') }"
                          title="فیلتر تاریخ پیگیری"
                          aria-label="فیلتر تاریخ پیگیری"
                          @click.stop="toggleFilterMenu('followUpDate', $event)"
                        ><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'followUpDate')" @dblclick.stop="autoFitFollowupColumn('followUpDate')"></div>
                    </th>

                    <!-- جنسیت -->
                    <th v-if="colVisible('gender')"
                      class="filterable resizable"
                      :class="{ 'filtered-cell': isFiltered('gender') }"
                      :style="{ width: colWidths.gender + 'px' }"
                    >
                      <div class="th-content">
                        <span class="th-label">جنسیت</span>
                        <button type="button" class="filter-btn" :class="{ 'is-active': isFiltered('gender') }" title="فیلتر جنسیت" aria-label="فیلتر جنسیت" @click.stop="toggleFilterMenu('gender', $event)"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>


                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'gender')" @dblclick.stop="autoFitFollowupColumn('gender')"></div>
                    </th>

                    <!-- مشاور -->
                    <th v-if="colVisible('consultant')"
                      class="filterable resizable"
                      :class="{ 'filtered-cell': isFiltered('consultant') }"
                      :style="{ width: colWidths.consultant + 'px' }"
                    >
                      <div class="th-content">
                        <span class="th-label">مشاور</span>
                        <button type="button" class="filter-btn" :class="{ 'is-active': isFiltered('consultant') }" title="فیلتر مشاور" aria-label="فیلتر مشاور" @click.stop="toggleFilterMenu('consultant', $event)"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>


                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'consultant')" @dblclick.stop="autoFitFollowupColumn('consultant')"></div>
                    </th>
                    <th v-if="(isGeneralFollowupCampaign(activeCampaign)) && colVisible('source')"
                      
                      class="filterable resizable"
                      :class="{ 'filtered-cell': isFiltered('source') }"
                      :style="{ width: colWidths.source + 'px' }"
                    >
                      <div class="th-content">
                        <span class="th-label">نحوه آشنایی</span>
                        <button type="button" class="filter-btn" :class="{ 'is-active': isFiltered('source') }" title="فیلتر نحوه آشنایی" aria-label="فیلتر نحوه آشنایی" @click.stop="toggleFilterMenu('source', $event)"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'source')" @dblclick.stop="autoFitFollowupColumn('source')"></div>
                    </th>
                    <!-- بخش (فقط زیربخش آخر) -->
                    <th v-if="(isGeneralFollowupCampaign(activeCampaign)) && colVisible('subsection')"
                      
                      class="filterable resizable"
                      :class="{ 'filtered-cell': isFiltered('subsection') }"
                      :style="{ width: colWidths.subsection + 'px' }"
                    >
                      <div class="th-content">
                        <span class="th-label">بخش</span>
                        <button type="button" class="filter-btn" :class="{ 'is-active': isFiltered('subsection') }" title="فیلتر بخش" aria-label="فیلتر بخش" @click.stop="toggleFilterMenu('subsection', $event)"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'subsection')" @dblclick.stop="autoFitFollowupColumn('subsection')"></div>
                    </th>
                    <!-- وضعیت -->
                    <th v-if="colVisible('status')"
                      class="filterable resizable"
                      :class="{ 'filtered-cell': isFiltered('status') }"
                      :style="{ width: colWidths.status + 'px' }"
                    >
                      <div class="th-content">
                        <span class="th-label">وضعیت</span>
                        <button type="button" class="filter-btn" :class="{ 'is-active': isFiltered('status') }" title="فیلتر وضعیت" aria-label="فیلتر وضعیت" @click.stop="toggleFilterMenu('status', $event)"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>


                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'status')" @dblclick.stop="autoFitFollowupColumn('status')"></div>
                    </th>

                    <!-- توضیحات -->
                    <th v-if="colVisible('description')" class="desc-col resizable" :style="{ width: colWidths.description + 'px' }">
                      <div class="th-content">توضیحات</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'description')" @dblclick.stop="autoFitFollowupColumn('description')"></div>
                    </th>

                    <th v-if="colVisible('reason')" class="center filterable resizable" :class="{ 'filtered-cell': isFiltered('reason') }" :style="{ width: colWidths.reason + 'px' }">
                      <div class="th-content">
                        <span class="th-label">علت</span>
                        <button type="button" class="filter-btn" :class="{ 'is-active': isFiltered('reason') }" title="فیلتر علت" aria-label="فیلتر علت" @click.stop="toggleFilterMenu('reason', $event)"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'reason')" @dblclick.stop="autoFitFollowupColumn('reason')"></div>
                    </th>

                    <!-- لندینگ: انتخاب صفحه + ارسال پیامک از آیکن بالای ستون -->
                    <th v-if="colVisible('landing_sms')" class="center resizable landing-sms-head" :style="{ width: colWidths.landingSms + 'px' }">
                      <div class="th-content">
                        <span>لندینگ</span>
                        <button
                          type="button"
                          class="landing-sms-icon-btn"
                          title="ارسال پیامک لینک لندینگ برای ردیف‌های انتخاب‌شده"
                          aria-label="ارسال پیامک لندینگ"
                          :disabled="landingSmsSending || !pendingLandingSmsRows.length"
                          @click.stop="sendPendingLandingSms"
                        >
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6.5 12 12l8-5.5V18a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18V6.5Z"/><path d="m4 7 8 5.5L20 7"/></svg>
                        </button>
                      </div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'landingSms')" @dblclick.stop="autoFitFollowupColumn('landingSms')"></div>
                    </th>

                    <!-- پیامک اتوماتیک: سناریوهای فعال پروژهٔ مدیر -->
                    <th v-if="colVisible('automatic_sms')" class="center resizable" :style="{ width: colWidths.automaticSms + 'px' }">
                      <div class="th-content">پیامک اتوماتیک</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'automaticSms')" @dblclick.stop="autoFitFollowupColumn('automaticSms')"></div>
                    </th>

                    <th v-if="(canOpenAppointments) && colVisible('appointment')" class="center resizable" :style="{ width: colWidths.appointment + 'px' }">
                      <div class="th-content">نوبت‌دهی</div>
                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'appointment')" @dblclick.stop="autoFitFollowupColumn('appointment')"></div>
                    </th>

                    <!-- تمایل -->
                    <th v-if="colVisible('interest')"
                      class="filterable resizable"
                      :class="{ 'filtered-cell': isFiltered('interest') }"
                      :style="{ width: colWidths.interest + 'px' }"
                    >
                      <div class="th-content">
                        <span class="th-label">تمایل</span>
                        <button type="button" class="filter-btn" :class="{ 'is-active': isFiltered('interest') }" title="فیلتر تمایل" aria-label="فیلتر تمایل" @click.stop="toggleFilterMenu('interest', $event)"><svg class="filter-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5h15l-5.8 7.2v4.3L9.3 18v-5.8L4.5 5z"/></svg></button>
                      </div>


                      <div class="resizer" @mousedown.stop.prevent="initResize($event, 'interest')" @dblclick.stop="autoFitFollowupColumn('interest')"></div>
                    </th>
                    <th v-if="showRecordingsColumn" class="center" style="width: 76px"><div class="th-content">مکالمات</div></th>
                    <th v-if="canDeleteFollowupRows" class="center followup-delete-head" :style="{ width: deleteColWidth + 'px' }">حذف</th>
                  </tr>
                </thead>

                <tbody>
                  <tr
                    v-for="(row, rowIndex) in activeFilteredRows"
                    :key="row._localId"
                    :class="{ 'duplicate-phone-row': isDuplicatePhoneInCampaign(row), 'followup-highlight-row': highlightedFollowupRowId === String(row._localId), 'followup-row-selected': selectedFollowupRowId === String(row._localId), 'followup-row-today': activeBoard === 'centers' && isDueForFollowupToday(row), 'followup-row-moved': activeBoard && !rowBelongsToBoard(activeBoard, row) }"
                    :style="activeBoard ? { '--ft': followupType(row.centerType).color } : null"
                    :data-followup-row-id="String(row._localId)"
                    @click.capture="selectFollowupRow(row)"
                    @focusin="selectFollowupRow(row)"
                  >
                    <td class="row-number-cell" :title="`ردیف ${formatRowNumber(rowIndex)}`">{{ formatRowNumber(rowIndex) }}</td>
                    <td v-if="activeBoard" class="followup-type-cell">
                      <component
                        :is="row.centerType === 'campaign' ? 'button' : 'span'"
                        :type="row.centerType === 'campaign' ? 'button' : null"
                        class="followup-type-tag"
                        :style="{ background: followupType(row.centerType).soft, color: followupType(row.centerType).color }"
                        :title="row.centerType === 'campaign' ? `باز کردن کمپین «${row.campaignTitle || 'بدون عنوان'}»` : followupType(row.centerType).label"
                        @click="openRowCampaign(row)"
                      ><svg viewBox="0 0 24 24" aria-hidden="true"><path :d="followupType(row.centerType).path"/></svg><span>{{ row.centerType === 'campaign' ? (row.campaignTitle || 'کمپین') : followupType(row.centerType).tag }}</span></component>
                    </td>
                    <td v-lock-controls="!colEditable('full_name', row)" v-if="colVisible('full_name')">
                      <div class="campaign-patient-cell" :class="{ 'patient-search-open': followupPatientSearchRowId === row._localId }">
                        <img
                          v-if="patientAvatar(row)"
                          :src="patientAvatar(row)"
                          :class="['campaign-patient-avatar', patientAvatarClass(row)]"
                          alt=""
                          :title="followupRowHasPatient(row) ? 'باز کردن پرونده در صفحه جدید' : 'برای این مخاطب پرونده‌ای ثبت نشده است'"
                          @mouseenter="showAvatarPreview($event, patientPreviewUrl(row), row.customer_level || row.customerLevel)"
                          @mouseleave="hideAvatarPreview"
                          @click.stop="openFollowupPatientProfile(row)"
                        />
                        <span v-else :class="['campaign-patient-avatar', 'fallback', patientAvatarClass(row)]" :title="followupRowHasPatient(row) ? 'باز کردن پرونده در صفحه جدید' : 'برای این مخاطب پرونده‌ای ثبت نشده است'" @click.stop="openFollowupPatientProfile(row)">{{ patientInitial(row) }}</span>
                        <input
                          v-model="row.fullName"
                          type="text"
                          autocomplete="off"
                          placeholder="نام، پرونده یا موبایل..."
                          @click.stop
                          @focus="searchFollowupPatients(row)"
                          @input="onFollowupNameInput(row)"
                          @blur="onFollowupNameBlur(row)"
                        />
                        <div
                          v-if="followupPatientSearchRowId === row._localId"
                          class="followup-patient-results"
                          @mousedown.prevent
                        >
                          <div v-if="followupPatientSearchLoading" class="followup-patient-search-state">در حال جست‌وجو...</div>
                          <button
                            v-for="patient in followupPatientSearchResults"
                            v-else
                            :key="patient.id || patient.file_number"
                            type="button"
                            class="followup-patient-result"
                            @click="selectFollowupPatient(row, patient)"
                          >
                            <img v-if="patientAvatar(patient)" :src="patientAvatar(patient)" alt="" />
                            <span v-else class="followup-patient-result-avatar">{{ patientInitial(patient) }}</span>
                            <span class="followup-patient-result-info">
                              <strong>{{ followupPatientName(patient) }}</strong>
                              <small>پرونده {{ patient.file_number || '—' }} <b>•</b> {{ displayPatientPhone(patient.phone, row) || 'بدون موبایل' }}</small>
                            </span>
                            <em :class="followupPatientLevelClass(patient)">{{ followupPatientLevelLabel(patient) }}</em>
                          </button>
                          <div v-if="!followupPatientSearchLoading && !followupPatientSearchResults.length" class="followup-patient-search-state">پرونده‌ای با این مشخصات پیدا نشد.</div>
                        </div>
                      </div>
                    </td>
                    <td v-lock-controls="!colEditable('phone', row)" v-if="colVisible('phone')">
                      <div
                        class="phone-input-wrap"
                        :class="{ duplicate: isDuplicatePhoneInCampaign(row) }"
                        :title="isDuplicatePhoneInCampaign(row) ? duplicatePhoneTitle(row) : ''"
                      >
                        <input
                          v-if="canViewCampaignPhone(row) && !isMaskedPhone(row.phone)"
                          class="followup-phone-input"
                          v-model="row.phone"
                          title="برای ورود گروهی، فهرست شماره‌ها را یکجا اینجا جای‌گذاری کنید"
                          @input="onFollowupPhoneInput(row)"
                          @blur="onFollowupPhoneBlur(row)"
                          @paste="handleBulkPhonePaste($event, row)"
                        />
                        <input
                          v-else
                          class="followup-phone-input"
                          :value="displayPatientPhone(row.phone, row)"
                          readonly
                          :title="canViewCampaignPhone(row) ? 'شمارهٔ این ردیف فقط برای مشاور همین ردیف نمایش داده می‌شود' : 'نمایش شماره تماس برای این نقش غیرفعال است'"
                        />
                        <span v-if="isDuplicatePhoneInCampaign(row)" class="duplicate-phone-badge">تکراری</span>
                      </div>
                    </td>
                    <td v-if="colVisible('history')" class="history-cell">
                      <button
                        type="button"
                        class="history-light-btn"
                        :class="{ active: followupHistoryCount(row) > 1 }"
                        :disabled="followupHistoryCount(row) <= 1"
                        :title="followupHistoryCount(row) > 1 ? 'مشاهده سابقه صحبت‌ها' : 'سابقه قبلی ندارد'"
                        @click.stop="openFollowupHistory(row)"
                      >
                        <span></span>
                        <b>{{ Math.max(0, followupHistoryCount(row) - 1) }}</b>
                      </button>
                    </td>
                    <td v-lock-controls="!colEditable('contact_date', row)" v-if="colVisible('contact_date')">
                      <div v-if="isFollowupRowEditorsActive(row)" class="contact-date-time">
                        <DatePicker :key="`${row._localId}-contact`" v-model="row.contactDate" format="YYYY-MM-DD" display-format="jYYYY/jMM/jDD" input-class="table-date-input" placeholder="تاریخ تماس" append-to="body" @open="raiseFollowupTableDatePicker" />
                        <input v-model="row.contactTime" class="contact-time-input" type="time" aria-label="ساعت تماس" @change="ensureContactDateTime(row)" />
                      </div>
                      <button v-else type="button" class="followup-readonly-cell" @click="selectFollowupRow(row)">
                        {{ formatDateFa(row.contactDate) || '—' }}{{ row.contactTime ? ` ${row.contactTime}` : '' }}
                      </button>
                    </td>
                    <td v-lock-controls="!colEditable('follow_up_date', row)" v-if="colVisible('follow_up_date')">
                      <DatePicker
                        v-if="isFollowupRowEditorsActive(row)"
                        v-model="row.followUpDate"
                        format="YYYY-MM-DD"
                        display-format="jYYYY/jMM/jDD"
                        input-class="table-date-input"
                        placeholder="تاریخ"
                        clearable
                        append-to="body"
                        @open="raiseFollowupTableDatePicker"
                      />
                      <button v-else type="button" class="followup-readonly-cell" @click="selectFollowupRow(row)">
                        {{ formatDateFa(row.followUpDate) || '—' }}
                      </button>
                    </td>

                    <td v-lock-controls="!colEditable('gender', row)" v-if="colVisible('gender')"
                      :class="[
                        { 'filtered-cell': isFiltered('gender') },
                        genderClass(row.gender)
                      ]"
                    >
                      <select v-if="isFollowupRowEditorsActive(row)" v-model="row.gender">
                        <option value=""></option>
                        <option value="زن">زن</option>
                        <option value="مرد">مرد</option>
                      </select>
                      <button v-else type="button" class="followup-readonly-cell" :class="genderClass(row.gender)" @click="selectFollowupRow(row)">{{ row.gender || '—' }}</button>
                    </td>

                    <td v-lock-controls="!colEditable('consultant', row)" v-if="colVisible('consultant')" :class="{ 'filtered-cell': isFiltered('consultant') }">
                      <div class="resource-select-with-avatar">
                        <img v-if="consultantAvatar(row.consultant)" :src="consultantAvatar(row.consultant)" alt="" />
                        <span v-else>{{ consultantInitial(row.consultant) }}</span>
                      <select v-if="isFollowupRowEditorsActive(row)" v-model="row.consultant" @change="row.consultantAutoSource = 'manual'">
                        <option value=""></option>
                        <option
                          v-for="staff in staffOptions"
                          :key="staff.id"
                          :value="staff.name"
                        >
                          {{ staff.name }}
                        </option>
                      </select>
                      <button v-else type="button" class="followup-readonly-cell" @click="selectFollowupRow(row)">{{ row.consultant || '—' }}</button>
                      </div>
                    </td>

                    <td v-lock-controls="!colEditable('source', row)" v-if="(isGeneralFollowupCampaign(activeCampaign)) && colVisible('source')" :class="{ 'filtered-cell': isFiltered('source') }">
                      <select v-if="isFollowupRowEditorsActive(row)" v-model="row.source" :title="channelsLoadError || 'انتخاب نحوه آشنایی'">
                        <option value="">{{ channelsLoading ? 'در حال بارگذاری نحوه آشنایی...' : 'انتخاب نحوه آشنایی' }}</option>
                        <option v-if="row.source && !channelOptions.some(channel => channel.name === row.source)" :value="row.source">{{ row.source }}</option>
                        <option v-for="channel in channelOptions" :key="channel.id" :value="channel.name">{{ channel.name }}</option>
                      </select>
                      <button v-else type="button" class="followup-readonly-cell" @click="selectFollowupRow(row)">{{ row.source || '—' }}</button>
                    </td>

                    <td v-lock-controls="!colEditable('subsection', row)" v-if="(isGeneralFollowupCampaign(activeCampaign)) && colVisible('subsection')" class="subsection-cell" :class="{ 'filtered-cell': isFiltered('subsection') }" @click.stop>
                      <button
                        type="button"
                        class="subsection-trigger"
                        :class="{ active: followupSubsectionLabel(row) }"
                        :title="followupSubsectionLabel(row) || 'انتخاب بخش'"
                        @click="toggleSubsectionMenu(row, $event)"
                      >
                        <span>{{ followupSubsectionLabel(row) || 'انتخاب بخش' }}</span>
                        <b>⌄</b>
                      </button>
                      <teleport to="body">
                        <div
                          v-if="activeSubsectionRowId === row._localId"
                          class="subsection-menu-floating hierarchical"
                          :style="subsectionMenuStyle"
                          @click.stop
                        >
                          <input
                            v-model="subsectionSearch"
                            class="filter-search-input subsection-search-input"
                            type="search"
                            placeholder="جست‌وجوی بخش یا خدمت..."
                            @keydown.esc.prevent="closeSubsectionMenu"
                            @keydown.enter.prevent="selectFirstSubsection(row)"
                          />
                          <div v-if="!subsectionSearch.trim()" class="section-picker-crumb">
                            <button type="button" class="section-crumb" :class="{ active: !pickerTrail.length }" @click="pickerTrail = []">ریشه</button>
                            <button
                              v-for="(crumb, crumbIndex) in pickerTrail"
                              :key="'p-' + crumb.id"
                              type="button"
                              class="section-crumb"
                              :class="{ active: crumbIndex === pickerTrail.length - 1 }"
                              @click="pickerTrail = pickerTrail.slice(0, crumbIndex + 1)"
                            >{{ crumb.name }}</button>
                          </div>
                          <div class="subsection-options">
                            <div v-if="subsectionsLoading" class="filter-empty">در حال دریافت بخش‌ها...</div>
                            <div v-else-if="subsectionsLoadError" class="filter-empty">{{ subsectionsLoadError }} <button type="button" class="subsection-retry" @click="loadSubsections">تلاش مجدد</button></div>
                            <template v-else>
                              <button v-if="followupSubsectionLabel(row)" type="button" class="subsection-option clear" @click="setRowSubsection(row, null)">بدون بخش</button>
                              <template v-if="subsectionSearch.trim()">
                                <button
                                  v-for="option in filteredSubsectionOptions"
                                  :key="option.value"
                                  type="button"
                                  class="subsection-option path-option"
                                  :class="{ selected: isRowSectionOptionSelected(row, option) }"
                                  @click="applySectionOptionToRow(row, option)"
                                >
                                  <span>
                                    <small>{{ option.type === 'service' ? 'خدمت' : 'بخش' }}</small>
                                    {{ option.label }}
                                  </span>
                                  <i v-if="isRowSectionOptionSelected(row, option)">✓</i>
                                </button>
                              </template>
                              <template v-else>
                                <button
                                  v-if="pickerCurrentSection"
                                  type="button"
                                  class="subsection-option select-level"
                                  @click="selectPickerSectionLevel(row)"
                                >انتخاب «{{ pickerCurrentSection.name }}»</button>
                                <button
                                  v-for="child in pickerChildSections"
                                  :key="'c-' + child.id"
                                  type="button"
                                  class="subsection-option"
                                  :class="{ selected: String(row.subsectionId || '') === String(child.id) && !row.serviceId }"
                                  @click="drillOrSelectSection(row, child)"
                                >
                                  <span>{{ child.name }}</span>
                                  <b v-if="(child.children || []).length || (child.services || []).length">‹</b>
                                  <i v-else-if="String(row.subsectionId || '') === String(child.id) && !row.serviceId">✓</i>
                                </button>
                                <button
                                  v-for="service in pickerCurrentServices"
                                  :key="'s-' + service.id"
                                  type="button"
                                  class="subsection-option service-option"
                                  :class="{ selected: String(row.serviceId || '') === String(service.id) }"
                                  @click="selectPickerService(row, service)"
                                >
                                  <span><small>خدمت</small> {{ service.name }}</span>
                                  <i v-if="String(row.serviceId || '') === String(service.id)">✓</i>
                                </button>
                              </template>
                              <div v-if="!filteredSubsectionOptions.length && subsectionSearch.trim()" class="filter-empty">بخشی با این نام پیدا نشد.</div>
                              <div v-else-if="!subsectionSearch.trim() && !pickerChildSections.length && !pickerCurrentServices.length && !pickerCurrentSection" class="filter-empty">هنوز بخشی در بخش خدمات تعریف نشده است.</div>
                            </template>
                          </div>
                        </div>
                      </teleport>
                    </td>

                    <td v-lock-controls="!colEditable('status', row)" v-if="colVisible('status')"
                      :class="[
                        { 'filtered-cell': isFiltered('status') },
                        statusClass(row.status)
                      ]"
                    >
                      <select v-if="isFollowupRowEditorsActive(row)" v-model="row.status">
                        <option value=""></option>
                        <option value="پاسخ داد">پاسخ داد</option>
                        <option value="پاسخ نداد">پاسخ نداد</option>
                        <option value="اشتباه">اشتباه</option>
                        <option value="پیگیری">پیگیری</option>
                      </select>
                      <button v-else type="button" class="followup-readonly-cell" :class="statusClass(row.status)" @click="selectFollowupRow(row)">{{ row.status || '—' }}</button>
                    </td>

                    <td v-lock-controls="!colEditable('description', row)" v-if="colVisible('description')" class="desc-col">
                      <button type="button" data-keep-enabled class="description-preview" :class="{ empty: !latestFollowupDescription(row) }" :title="latestFollowupDescription(row) || 'ثبت توضیحات'" @click.stop="openDescriptionModal(row)">
                        <span v-if="row.centerSummary" class="description-preview-text center-summary" :title="row.centerSummary">{{ row.centerSummary }}</span>
                        <span v-if="!row.centerSummary || latestFollowupDescription(row)" class="description-preview-text">{{ truncateFollowupDescription(row) || 'ثبت توضیحات' }}</span>
                        <b v-if="followupNotesCount(row) > 1" class="description-notes-count" :title="`${followupNotesCount(row).toLocaleString('fa-IR')} یادداشت`">{{ followupNotesCount(row).toLocaleString('fa-IR') }}</b>
                      </button>
                      <button v-if="row.centerPhotos?.length" type="button" data-keep-enabled class="center-photos-btn" :title="`نمایش ${row.centerPhotos.length.toLocaleString('fa-IR')} عکس ارسالی`" aria-label="نمایش عکس‌های ارسالی" @click.stop="photosRow = row">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10" r="1.5"/><path d="m5 17 4.5-4 3.2 2.7 2.5-2.2L19 17"/></svg>{{ row.centerPhotos.length.toLocaleString('fa-IR') }}
                      </button>
                    </td>

                    <td v-lock-controls="!colEditable('reason', row)" v-if="colVisible('reason')">
                      <select v-if="isFollowupRowEditorsActive(row)" v-model="row.reason">
                        <option value=""></option><option v-for="reason in reasonOptions" :key="reason" :value="reason">{{ reason }}</option>
                      </select>
                      <button v-else type="button" class="followup-readonly-cell" @click="selectFollowupRow(row)">{{ row.reason || '—' }}</button>
                    </td>

                    <td
                      v-lock-controls="!colEditable('landing_sms', row)"
                      v-if="colVisible('landing_sms')"
                      class="landing-multi-cell"
                      :class="landingSmsStatusClass(row)"
                      @click.stop
                    >
                      <button
                        type="button"
                        class="landing-multi-trigger"
                        :class="{ active: landingSmsValues(row).length, pending: landingSmsStatusClass(row) === 'landing-sms-pending', sent: landingSmsStatusClass(row) === 'landing-sms-sent' }"
                        :title="landingSmsRowTitle(row)"
                        @click.stop="toggleLandingMenu(row, $event)"
                      >
                        <span>{{ landingSmsTriggerLabel(row) }}</span>
                        <b>⌄</b>
                      </button>
                      <teleport to="body">
                        <div
                          v-if="String(activeLandingRowId || '') === String(row._localId || '')"
                          class="landing-multi-menu landing-multi-menu-floating"
                          :style="landingMenuStyle"
                          @click.stop
                          @mousedown.stop
                        >
                          <div class="landing-multi-head">
                            <div v-if="!landingSmsSearchOpen" class="landing-multi-title">صفحات لندینگ فعال</div>
                            <label v-else class="landing-multi-search">
                              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
                              <input
                                ref="landingSmsSearchInput"
                                v-model="landingSmsQuery"
                                type="text"
                                autocomplete="off"
                                placeholder="جست‌وجوی لندینگ..."
                                aria-label="جست‌وجوی لندینگ"
                                @keydown.esc.stop.prevent="closeLandingSmsSearch"
                              >
                            </label>
                            <button
                              type="button"
                              class="landing-multi-search-btn"
                              :class="{ active: landingSmsSearchOpen }"
                              :title="landingSmsSearchOpen ? 'بستن جست‌وجو' : 'جست‌وجوی لندینگ'"
                              :aria-label="landingSmsSearchOpen ? 'بستن جست‌وجو' : 'جست‌وجوی لندینگ'"
                              @click.stop="landingSmsSearchOpen ? closeLandingSmsSearch() : openLandingSmsSearch()"
                            >
                              <svg v-if="!landingSmsSearchOpen" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
                              <svg v-else viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                          </div>
                          <div v-if="landingSmsLoading" class="landing-multi-empty">در حال دریافت لندینگ‌ها...</div>
                          <div v-else-if="landingSmsLoadError" class="landing-multi-empty">{{ landingSmsLoadError }}</div>
                          <template v-else>
                            <label
                              v-for="page in filteredLandingSmsOptions"
                              :key="landingPageKey(page)"
                              :class="{
                                selected: landingSmsValues(row).includes(landingPageKey(page)),
                                sent: landingSmsWasSent(row, landingPageKey(page)) || landingSmsProgressStatus(landingPageKey(page)) === 'sent',
                                sending: landingSmsProgressStatus(landingPageKey(page)) === 'sending',
                                failed: landingSmsProgressStatus(landingPageKey(page)) === 'failed',
                              }"
                            >
                              <input
                                type="checkbox"
                                :checked="landingSmsValues(row).includes(landingPageKey(page))"
                                :disabled="landingSmsSending"
                                @change="toggleLandingSms(row, landingPageKey(page))"
                              >
                              <span>
                                <b>{{ landingPageTitle(page) }}</b>
                                <small v-if="landingSmsProgressLabel(row, landingPageKey(page))">{{ landingSmsProgressLabel(row, landingPageKey(page)) }}</small>
                              </span>
                              <i v-if="landingSmsProgressStatus(landingPageKey(page)) === 'sending'">…</i>
                              <i v-else-if="landingSmsProgressStatus(landingPageKey(page)) === 'failed'">!</i>
                              <i v-else-if="landingSmsValues(row).includes(landingPageKey(page)) && (landingSmsWasSent(row, landingPageKey(page)) || landingSmsProgressStatus(landingPageKey(page)) === 'sent')">✓</i>
                            </label>
                          </template>
                          <div v-if="!landingSmsLoading && !landingSmsLoadError && !landingSmsOptions.length" class="landing-multi-empty">هنوز لندینگ فعالی در ماژول لندینگ‌ساز نیست.</div>
                          <div v-else-if="!landingSmsLoading && !landingSmsLoadError && !filteredLandingSmsOptions.length" class="landing-multi-empty">لندینگی با «{{ landingSmsQuery.trim() }}» پیدا نشد.</div>
                          <p v-if="landingSmsSendError && String(activeLandingRowId || '') === String(row._localId || '')" class="landing-sms-inline-error">
                            {{ landingSmsSendError }}
                            <button
                              v-if="isLandingSmsSettingsError(landingSmsSendError)"
                              type="button"
                              class="landing-sms-settings-link"
                              @click.stop="$emit('open-sms-settings')"
                            >تنظیمات پیامک</button>
                          </p>
                          <div v-if="landingSmsValues(row).length" class="landing-multi-actions">
                            <button type="button" class="landing-clear-btn" @click="clearLandingSms(row)">پاک کردن</button>
                            <button
                              type="button"
                              class="landing-send-row-btn"
                              :disabled="landingSmsSending || !landingSmsPendingSlugs(row).length || !String(row?.phone || '').trim()"
                              :title="!String(row?.phone || '').trim() ? 'شماره تماس این ردیف وارد نشده است' : (landingSmsPendingSlugs(row).length ? 'ارسال لینک لندینگ‌های انتخاب‌شده برای همین مخاطب' : 'همهٔ لندینگ‌های انتخاب‌شده قبلاً ارسال شده‌اند')"
                              @click="sendLandingSmsForRow(row)"
                            >{{ landingSmsSending && String(activeLandingSmsRow?._localId || '') === String(row._localId || '') ? 'در حال ارسال...' : 'ارسال پیامک' }}</button>
                          </div>
                        </div>
                      </teleport>
                    </td>

                    <td v-lock-controls="!colEditable('automatic_sms', row)" v-if="colVisible('automatic_sms')" class="landing-multi-cell automatic-sms-cell" @click.stop>
                      <button type="button" class="landing-multi-trigger" :class="{ active: activeAutomaticSms(row).length }" :title="automaticSmsRowTitle(row)" @click="openFollowupAutomaticSms(row)">
                        <span>{{ activeAutomaticSms(row).length ? `${activeAutomaticSms(row).length.toLocaleString('fa-IR')} سناریو فعال` : 'انتخاب سناریو' }}</span>
                        <b>✦</b>
                      </button>
                    </td>

                    <td v-lock-controls="!colEditable('appointment', row)" v-if="(canOpenAppointments) && colVisible('appointment')" class="appointment-cell">
                      <button
                        type="button"
                        class="row-appointment-btn"
                        :class="{ registered: row.appointmentRegistered, done: isFollowupAppointmentDone(row) }"
                        :title="followupAppointmentTitle(row)"
                        @click.stop="openRowAppointmentTimeline(row)"
                      >
                        <span>{{ row.appointmentRegistered ? 'نوبت ثبت شده' : 'ثبت نوبت' }}</span>
                        <small v-if="row.appointmentRegistered">{{ appointmentSummary(row) }}</small>
                        <em v-if="isFollowupAppointmentDone(row)" class="row-appointment-done">
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5 10 17 19 7.5"/></svg>
                          انجام شد
                        </em>
                      </button>
                    </td>

                    <td v-lock-controls="!colEditable('interest', row)" v-if="colVisible('interest')"
                      :class="[
                        { 'filtered-cell': isFiltered('interest') },
                        interestClass(row.interest)
                      ]"
                    >
                      <select v-if="isFollowupRowEditorsActive(row)" v-model="row.interest">
                        <option value=""></option>
                        <option value="1">کم</option><option value="2">متوسط</option>
                        <option value="3">زیاد</option><option value="ok">وقت داده شد (در نوبت‌دهی)</option>
                      </select>
                      <button v-else type="button" class="followup-readonly-cell" :class="interestClass(row.interest)" @click="selectFollowupRow(row)">{{ reportInterestLabel(row.interest) }}</button>
                    </td>
                    <td v-if="showRecordingsColumn" class="followup-recordings-cell">
                      <button type="button" class="followup-recordings-btn" :disabled="!row._campaignId || !String(row.phone || '').trim()" :title="String(row.phone || '').trim() ? 'مکالمات ضبط‌شده' : 'شماره تماس ثبت نشده است'" aria-label="مکالمات ضبط‌شده" @click.stop="recordingsRow = row"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></button>
                    </td>
                    <td v-if="canDeleteFollowupRows" class="followup-delete-cell">
                      <button
                        type="button"
                        class="followup-row-delete-btn"
                        :title="`حذف پیگیری ${row.fullName || 'این ردیف'}`"
                        aria-label="حذف این ردیف پیگیری"
                        @click.stop="deleteFollowupRow(row)"
                      >
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13M10 11v5M14 11v5"/></svg>
                      </button>
                    </td>
                  </tr>

                  <tr v-if="!activeFilteredRows.length">
                    <td :colspan="(canOpenAppointments ? 16 : 15) + (isGeneralFollowupCampaign(activeCampaign) ? 1 : -1) + (activeBoard ? 2 : 0)" class="empty-state">
                      {{ activeBoard && leadsPageLoading ? 'در حال دریافت فهرست…' : 'موردی یافت نشد.' }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div
              v-if="canAddFollowupRows || canDeleteFollowupRows || activeCampaign?._rowsMode === 'paged'"
              class="table-footer-bar"
              @click.stop
            >
              <div v-if="!activeBoard && (canAddFollowupRows || canDeleteFollowupRows)" class="row-controls">
                <button v-if="canAddFollowupRows" class="btn plus" style="text-align: center !important;" @click="addMultipleRowsToActive">+</button>
                <input
                  type="number"
                  min="1"
                  v-model.number="rowCount"
                  class="row-input"
                />
                <button v-if="canDeleteFollowupRows" class="btn minus" style="text-align: center !important;" title="حذف ردیف‌های خالی از انتهای جدول" @click="removeRowsFromActive">-</button>
              </div>
              <div v-if="activeCampaign?._rowsMode === 'paged'" class="leads-pagination">
                <div class="leads-pagination-meta">
                  <span v-if="leadsPageLoading">در حال بارگذاری سرنخ‌ها…</span>
                  <span v-else-if="leadsPageError" class="leads-pagination-error">{{ leadsPageError }}</span>
                  <span v-else>
                    صفحه <strong>{{ (activeLeadsMeta?.current_page || 1).toLocaleString('fa-IR') }}</strong>
                    از <strong>{{ (activeLeadsMeta?.last_page || 1).toLocaleString('fa-IR') }}</strong>
                    · {{ (activeLeadsMeta?.total || 0).toLocaleString('fa-IR') }} {{ activeBoard ? 'پیگیری' : 'سرنخ' }}
                  </span>
                  <label v-if="activeBoard" class="followup-per-page">در هر صفحه
                    <select v-model.number="leadsPerPage" @change="loadCampaignLeadsPage(activeCampaign, 1)"><option v-for="size in [25, 50, 100]" :key="size" :value="size">{{ size.toLocaleString('fa-IR') }}</option></select>
                  </label>
                </div>
                <div class="leads-pagination-actions">
                  <button
                    type="button"
                    class="leads-page-btn"
                    :disabled="leadsPageLoading || (activeLeadsMeta?.current_page || 1) <= 1"
                    @click="loadCampaignLeadsPage(activeCampaign, (activeLeadsMeta?.current_page || 1) - 1)"
                  >قبلی</button>
                  <template v-for="(item, idx) in activeLeadsPageButtons" :key="`pg-${idx}-${item}`">
                    <span v-if="item === '…'" class="leads-page-ellipsis" aria-hidden="true">…</span>
                    <button
                      v-else
                      type="button"
                      class="leads-page-btn leads-page-num"
                      :class="{ active: item === (activeLeadsMeta?.current_page || 1) }"
                      :aria-current="item === (activeLeadsMeta?.current_page || 1) ? 'page' : null"
                      :disabled="leadsPageLoading || item === (activeLeadsMeta?.current_page || 1)"
                      @click="loadCampaignLeadsPage(activeCampaign, item)"
                    >{{ item.toLocaleString('fa-IR') }}</button>
                  </template>
                  <button
                    type="button"
                    class="leads-page-btn"
                    :disabled="leadsPageLoading || !(activeLeadsMeta?.has_more)"
                    @click="loadCampaignLeadsPage(activeCampaign, (activeLeadsMeta?.current_page || 1) + 1)"
                  >بعدی</button>
                </div>
              </div>
            </div>
            <div v-if="bulkPhonePasteNotice" class="bulk-phone-paste-notice" role="status">
              {{ bulkPhonePasteNotice }}
            </div>
          </div>


        </div>

      </div>
    </div>


    <!-- FOLLOWUP_FILTER_TELEPORT -->
    <Teleport to="body">
      <div
        v-if="activeFilter"
        class="followup-filter-popover"
        :class="{ 'is-date': activeFilter === 'contactDate' || activeFilter === 'followUpDate' }"
        :style="filterMenuStyle"
        @click.stop
      >
        <template v-if="activeFilter === 'contactDate'">
          <div class="date-filter-title">فیلتر تاریخ تماس</div>
          <div class="date-filter-field"><span>از</span><DatePicker :model-value="dateFilterModel('contactDate', 'from')" format="YYYY-MM-DD" display-format="jYYYY/jMM/jDD" input-class="table-date-input" placeholder="از تاریخ" clearable append-to="body" @open="raiseFollowupTableDatePicker" @update:model-value="setDateFilterBound('contactDate', 'from', $event)" /></div>
          <div class="date-filter-field"><span>تا</span><DatePicker :model-value="dateFilterModel('contactDate', 'to')" format="YYYY-MM-DD" display-format="jYYYY/jMM/jDD" input-class="table-date-input" placeholder="تا تاریخ" clearable append-to="body" @open="raiseFollowupTableDatePicker" @update:model-value="setDateFilterBound('contactDate', 'to', $event)" /></div>
          <div class="date-filter-actions">
            <button type="button" @click="setDateFilterToday('contactDate')">امروز</button>
            <button v-if="isFiltered('contactDate')" type="button" class="danger" @click="clearDateFilter('contactDate')">پاک کردن</button>
          </div>
        </template>
        <template v-else-if="activeFilter === 'followUpDate'">
          <div class="date-filter-title">فیلتر تاریخ پیگیری</div>
          <div class="date-filter-field"><span>از</span><DatePicker :model-value="dateFilterModel('followUpDate', 'from')" format="YYYY-MM-DD" display-format="jYYYY/jMM/jDD" input-class="table-date-input" placeholder="از تاریخ" clearable append-to="body" @open="raiseFollowupTableDatePicker" @update:model-value="setDateFilterBound('followUpDate', 'from', $event)" /></div>
          <div class="date-filter-field"><span>تا</span><DatePicker :model-value="dateFilterModel('followUpDate', 'to')" format="YYYY-MM-DD" display-format="jYYYY/jMM/jDD" input-class="table-date-input" placeholder="تا تاریخ" clearable append-to="body" @open="raiseFollowupTableDatePicker" @update:model-value="setDateFilterBound('followUpDate', 'to', $event)" /></div>
          <div class="date-filter-actions">
            <button type="button" @click="setDateFilterToday('followUpDate')">امروز</button>
            <button v-if="isFiltered('followUpDate')" type="button" class="danger" @click="clearDateFilter('followUpDate')">پاک کردن</button>
          </div>
        </template>
        <template v-else-if="activeFilter === 'subsection'">
          <input v-model="subsectionFilterSearch" class="filter-search-input" type="search" placeholder="جست‌وجوی بخش یا خدمت..." @keydown.stop />
          <div v-if="!subsectionFilterSearch.trim()" class="section-picker-crumb filter-crumb">
            <button type="button" class="section-crumb" :class="{ active: !filterTrail.length }" @click="filterTrail = []">ریشه</button>
            <button
              v-for="(crumb, crumbIndex) in filterTrail"
              :key="'f-' + crumb.id"
              type="button"
              class="section-crumb"
              :class="{ active: crumbIndex === filterTrail.length - 1 }"
              @click="filterTrail = filterTrail.slice(0, crumbIndex + 1)"
            >{{ crumb.name }}</button>
          </div>
          <div class="followup-filter-options">
            <label class="filter-option">
              <input type="checkbox" :checked="selectedFilters.subsection.includes('__none__')" @change="toggleValue('subsection', '__none__')" />
              <span>بدون بخش</span>
            </label>
            <template v-if="subsectionFilterSearch.trim()">
              <label v-for="option in subsectionFilterOptions" :key="option.value" class="filter-option path-option">
                <input type="checkbox" :checked="selectedFilters.subsection.includes(option.value)" @change="toggleValue('subsection', option.value)" />
                <span><small>{{ option.type === 'service' ? 'خدمت' : 'بخش' }}</small> {{ option.label }}</span>
              </label>
            </template>
            <template v-else>
              <label v-if="filterCurrentSection" class="filter-option">
                <input type="checkbox" :checked="selectedFilters.subsection.includes(sectionToken(filterCurrentSection.id))" @change="toggleValue('subsection', sectionToken(filterCurrentSection.id))" />
                <span>همین سطح: {{ filterCurrentSection.path || filterCurrentSection.name }}</span>
              </label>
              <div
                v-for="child in filterChildSections"
                :key="'fc-' + child.id"
                class="filter-tree-row"
              >
                <label class="filter-option">
                  <input type="checkbox" :checked="selectedFilters.subsection.includes(sectionToken(child.id))" @change="toggleValue('subsection', sectionToken(child.id))" />
                  <span>{{ child.name }}</span>
                </label>
                <button
                  v-if="(child.children || []).length || (child.services || []).length"
                  type="button"
                  class="filter-drill-btn"
                  title="باز کردن زیرشاخه"
                  @click="filterTrail = [...filterTrail, child]"
                >‹</button>
              </div>
              <label v-for="service in filterCurrentServices" :key="'fs-' + service.id" class="filter-option path-option">
                <input type="checkbox" :checked="selectedFilters.subsection.includes(serviceToken(service.id))" @change="toggleValue('subsection', serviceToken(service.id))" />
                <span><small>خدمت</small> {{ service.name }}</span>
              </label>
            </template>
            <div v-if="subsectionFilterSearch.trim() && !subsectionFilterOptions.length" class="filter-empty">بخشی پیدا نشد.</div>
            <div v-else-if="!subsectionFilterSearch.trim() && !filterChildSections.length && !filterCurrentServices.length && !filterCurrentSection && sectionTreeIndex.sections.length === 0" class="filter-empty">هنوز بخشی تعریف نشده است.</div>
          </div>
          <button v-if="isFiltered('subsection')" type="button" class="filter-clear-btn" @click="clearSubsectionFilters">پاک کردن همه</button>
        </template>
        <template v-else-if="activeFilter === 'status'">
          <div class="followup-filter-options">
            <label v-for="val in statusFilterOptions()" :key="val.value" class="filter-option">
              <input type="checkbox" :checked="selectedFilters.status.includes(val.value)" @change="toggleValue('status', val.value)" />
              <span>{{ val.label }}</span>
            </label>
          </div>
        </template>
        <template v-else-if="activeFilter === 'interest'">
          <div class="followup-filter-options">
            <label v-for="val in interestFilterOptions()" :key="val.value" class="filter-option">
              <input type="checkbox" :checked="selectedFilters.interest.includes(val.value)" @change="toggleValue('interest', val.value)" />
              <span>{{ val.label }}</span>
            </label>
          </div>
        </template>
        <template v-else-if="activeFilter === 'reason'">
          <div class="followup-filter-options">
            <label v-for="val in reasonFilterOptions(activeCampaign?.rows)" :key="val" class="filter-option">
              <input type="checkbox" :checked="selectedFilters.reason.includes(val)" @change="toggleValue('reason', val)" />
              <span>{{ val }}</span>
            </label>
          </div>
        </template>
        <template v-else>
          <div class="followup-filter-options">
            <label v-for="val in getUniqueValues(activeFilter)" :key="val" class="filter-option">
              <input type="checkbox" :checked="selectedFilters[activeFilter]?.includes(val)" @change="toggleValue(activeFilter, val)" />
              <span>{{ val }}</span>
            </label>
          </div>
        </template>
      </div>
    </Teleport>

    <div v-if="automaticSmsModalRow" class="landing-sms-modal-overlay" @click.self="automaticSmsModalRow = null">
      <section class="landing-sms-modal" role="dialog" aria-modal="true">
        <header><div><small>پیامک اتوماتیک</small><h3>{{ automaticSmsModalRow.fullName || 'مخاطب' }}</h3><p>{{ displayPatientPhone(automaticSmsModalRow.phone, automaticSmsModalRow) || 'شماره تماس وارد نشده' }}</p></div><button type="button" @click="automaticSmsModalRow = null">×</button></header>
        <div class="landing-sms-list">
          <label v-for="scenario in automaticSmsScenarios" :key="scenario.id" :class="{ selected: automaticSmsDraft.includes(scenario.id), sent: automaticSmsEnrollment(automaticSmsModalRow, scenario.id)?.status === 'completed' }">
            <input type="checkbox" :value="scenario.id" v-model="automaticSmsDraft">
            <span><b>{{ scenario.name }}</b><small>{{ automaticSmsScenarioCaption(scenario) }}</small><small v-if="automaticSmsEnrollment(automaticSmsModalRow, scenario.id)">{{ automaticSmsEnrollmentCaption(automaticSmsEnrollment(automaticSmsModalRow, scenario.id)) }}</small></span>
          </label>
          <p v-if="automaticSmsLoading" class="landing-sms-empty">در حال دریافت سناریوها...</p>
          <p v-else-if="!automaticSmsScenarios.length" class="landing-sms-empty">سناریوی فعالی وجود ندارد. مدیر باید در «سناریوی پیامک خودکار» یک پروژه و سناریو را فعال کند.</p>
        </div>
        <p class="automatic-sms-hint">پیامک‌ها از امروز شمرده می‌شوند. با برداشتن تیک، پیامک‌های ارسال‌نشدهٔ آن سناریو لغو می‌شود.</p>
        <div v-if="followupOfferPages.length" class="landing-sms-list followup-offer-list">
          <small class="followup-offer-title">ارسال فرم و لندینگ</small>
          <label v-for="page in followupOfferPages" :key="page.id" :class="{ sent: followupOfferSent[offerKey(page)] }" @click.prevent>
            <i class="followup-offer-icon">{{ page.kind === 'form' ? '📝' : '🌐' }}</i>
            <span><b>{{ page.title }}</b><small v-if="followupOfferErrors[page.id]" class="followup-offer-error">{{ followupOfferErrors[page.id] }}</small><small v-else-if="followupOfferSent[offerKey(page)]">ارسال شد</small><small v-else>ارسال لینک {{ page.kind === 'form' ? 'فرم' : 'لندینگ' }} با پیامک</small></span>
            <button type="button" class="followup-offer-send" :disabled="followupOfferSending === page.id" @click.stop="sendFollowupOffer(page)">{{ followupOfferSending === page.id ? '…' : (followupOfferSent[offerKey(page)] ? 'ارسال مجدد' : 'ارسال') }}</button>
          </label>
        </div>
        <p v-if="automaticSmsError" class="landing-sms-error">{{ automaticSmsError }}</p>
        <footer><button type="button" class="landing-sms-cancel" @click="automaticSmsModalRow = null">بستن</button><button type="button" class="landing-sms-send" :disabled="automaticSmsSaving" @click="saveFollowupAutomaticSms">{{ automaticSmsSaving ? 'در حال ثبت...' : 'ثبت' }}</button></footer>
      </section>
    </div>

    <div v-if="bookedAutomaticSms" class="landing-sms-modal-overlay" @click.self="bookedAutomaticSms = null">
      <section class="landing-sms-modal" role="dialog" aria-modal="true">
        <header><div><small>نوبت ثبت شد</small><h3>پیامک‌های اتوماتیک فعال برای این مراجع</h3><p>اگر دیگر نیازی به یادآوری نیست، سناریو را خاموش کنید.</p></div><button type="button" @click="bookedAutomaticSms = null">×</button></header>
        <div class="landing-sms-list">
          <label v-for="item in bookedAutomaticSms.items" :key="item.enrollment_key" :class="{ selected: item.status === 'active' }">
            <input type="checkbox" :checked="item.status === 'active'" :disabled="automaticSmsSaving" @change="toggleFollowupAutomaticSms(item, $event.target.checked)">
            <span><b>سناریوی {{ item.scenario_name }} برای این مراجع {{ item.status === 'active' ? 'فعال است' : 'خاموش شد' }}</b><small>{{ automaticSmsEnrollmentCaption(item) }}</small></span>
          </label>
        </div>
        <footer><button type="button" class="landing-sms-cancel" @click="bookedAutomaticSms = null">بستن</button></footer>
      </section>
    </div>

    <div v-if="landingSmsBulkProgress" class="landing-sms-modal-overlay landing-sms-bulk-overlay">
      <section class="landing-sms-modal landing-sms-bulk-modal" role="dialog" aria-modal="true" aria-live="polite">
        <header>
          <div>
            <small>ارسال ترتیبی لینک لندینگ</small>
            <h3>در حال ارسال پیامک</h3>
            <p>{{ Number(landingSmsBulkProgress.completed || 0).toLocaleString('fa-IR') }} از {{ Number(landingSmsBulkProgress.total || 0).toLocaleString('fa-IR') }} لینک</p>
          </div>
        </header>
        <div class="landing-sms-bulk-bar"><span :style="{ width: landingSmsBulkProgress.total ? `${(landingSmsBulkProgress.completed / landingSmsBulkProgress.total) * 100}%` : '0%' }"></span></div>
        <div class="landing-sms-bulk-list">
          <article
            v-for="item in landingSmsBulkProgress.items"
            :key="item.id"
            :class="['landing-sms-bulk-item', item.status]"
          >
            <span>{{ item.status === 'sending' ? '…' : item.status === 'sent' ? '✓' : item.status === 'failed' ? '!' : '○' }}</span>
            <div>
              <strong>{{ item.label }}</strong>
              <small>{{ item.row.fullName || item.row.phone || 'مخاطب' }}</small>
              <em v-if="item.status === 'failed'">{{ item.message }}</em>
              <em v-else-if="item.status === 'sent'">ارسال شد</em>
              <em v-else-if="item.status === 'sending'">در حال ارسال...</em>
              <em v-else>در صف</em>
            </div>
          </article>
        </div>
      </section>
    </div>

    <div v-if="appointmentModalOpen" class="followup-appointment-overlay" @click.self="closeFollowupAppointmentModal">
      <section class="followup-appointment-modal" role="dialog" aria-modal="true" aria-labelledby="followup-appointment-title">
        <header>
          <div><small>ثبت نوبت از پیگیری</small><h3 id="followup-appointment-title">{{ appointmentForm.lastname || 'مراجعه‌کننده' }}</h3><p>{{ displayPatientPhone(appointmentForm.phone) || 'شماره تماس وارد نشده' }}</p></div>
          <button data-keep-enabled type="button" aria-label="بستن" @click="closeFollowupAppointmentModal">×</button>
        </header>
        <div class="followup-appointment-form">
          <label><span>تاریخ نوبت</span><jalali-date-input v-model="appointmentForm.date" format="YYYY-MM-DD" display-format="jYYYY/jMM/jDD" input-class="date-input" placeholder="تاریخ را انتخاب کنید" auto-submit append-to="body" @open="raiseFollowupAppointmentDatePicker" /></label>
          <label><span>ساعت</span><input v-model="appointmentForm.time" type="time"></label>
          <label><span>پزشک</span><select v-model="appointmentForm.doctor"><option value="">انتخاب پزشک</option><option v-for="doctor in doctorOptions" :key="doctor.id" :value="doctor.name">{{ doctor.name }}</option></select></label>
          <label><span>مشاور</span><select v-model="appointmentForm.consultant"><option value="">انتخاب مشاور</option><option v-for="staff in staffOptions" :key="staff.id" :value="staff.name">{{ staff.name }}</option></select></label>
          <label class="full"><span>توضیحات نوبت</span><textarea v-model.trim="appointmentForm.description" placeholder="توضیحات یا درخواست مراجعه‌کننده"></textarea></label>
        </div>
        <p v-if="appointmentModalError" class="followup-appointment-error">{{ appointmentModalError }}</p>
        <footer><button data-keep-enabled type="button" class="followup-appointment-cancel" @click="closeFollowupAppointmentModal">انصراف</button><button type="button" class="followup-appointment-save" :disabled="appointmentModalSaving" @click="saveFollowupAppointment">{{ appointmentModalSaving ? 'در حال ثبت...' : 'ثبت نوبت' }}</button></footer>
      </section>
    </div>

    <div v-if="historyModalOpen" class="history-modal-overlay" @click.self="closeFollowupHistory">
      <section class="history-modal" role="dialog" aria-modal="true">
        <header>
          <div>
            <small>سابقه پیگیری</small>
            <h3>{{ historySubjectName }}</h3>
            <p>{{ displayPatientPhone(historySubjectPhone) || 'بدون شماره' }} · {{ followupHistory.length }} رکورد</p>
          </div>
          <button data-keep-enabled type="button" title="بستن" @click="closeFollowupHistory">×</button>
        </header>

        <div v-if="historyLatestNotePreview" class="history-latest-banner">
          <small>آخرین یادداشت</small>
          <strong>{{ historyLatestNotePreview.text }}</strong>
          <span>{{ formatDateTimeFa(historyLatestNotePreview.created_at) }}<template v-if="historyLatestNotePreview.author"> · {{ historyLatestNotePreview.author }}</template><template v-if="historyLatestNotePreview.campaignTitle"> · {{ historyLatestNotePreview.campaignTitle }}</template></span>
        </div>

        <div class="history-table-wrap">
          <table class="history-table">
            <thead><tr><th>کمپین</th><th>تاریخ تماس</th><th>پیگیری بعدی</th><th>مشاور</th><th>نحوه آشنایی</th><th>وضعیت</th><th>تمایل</th><th>علت</th><th>توضیحات ثبت‌شده</th></tr></thead>
            <tbody>
              <tr v-for="item in followupHistory" :key="`${item.campaignId}-${item.rowId}`" :class="{ current: item.isCurrent }">
                <td><strong>{{ item.campaignTitle || (item.centerType ? followupType(item.centerType).label : 'کمپین بدون عنوان') }}</strong><small v-if="item.isCurrent">ردیف فعلی</small></td>
                <td>{{ formatDateFa(item.contactDate) || '-' }}</td>
                <td>{{ formatDateFa(item.followUpDate) || '-' }}</td>
                <td>{{ item.consultant || '-' }}</td><td>{{ item.source || '-' }}</td><td>{{ item.status || '-' }}</td><td>{{ item.interest || '-' }}</td><td>{{ item.reason || '-' }}</td>
                <td class="history-note">
                  <div v-if="followupNotesForRow(item).length" class="history-notes-thread">
                    <p class="history-notes-latest"><b>آخرین:</b> {{ latestFollowupDescription(item) }}</p>
                    <div
                      v-for="(note, noteIndex) in followupNotesForRow(item)"
                      :key="note.id"
                      class="history-note-bubble"
                      :class="{ latest: noteIndex === followupNotesForRow(item).length - 1 }"
                    >
                      <header><time>{{ formatDateTimeFa(note.created_at) }}</time><span v-if="note.author">{{ note.author }}</span></header>
                      <p>{{ note.text }}</p>
                    </div>
                  </div>
                  <template v-else>توضیحی ثبت نشده است.</template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <FollowupPhotos v-if="photosRow" :photos="photosRow.centerPhotos" :name="photosRow.fullName || 'مشتری'" @close="photosRow = null" />
    <FollowupRecordings v-if="recordingsRow" :row-id="String(recordingsRow._localId)" :name="recordingsRow.fullName || ''" :phone="displayPatientPhone(recordingsRow.phone, recordingsRow)" @close="recordingsRow = null" />

    <div v-if="descriptionModalOpen" class="description-modal-overlay" @click.self="closeDescriptionModal">
      <section class="description-modal description-notes-modal" role="dialog" aria-modal="true" aria-labelledby="followup-description-title">
        <header>
          <div>
            <small>{{ descriptionModalReadonly ? 'مشاهده یادداشت‌های پیگیری' : 'یادداشت‌های پیگیری' }}</small>
            <h3 id="followup-description-title">{{ activeDescriptionRow?.fullName || 'مخاطب' }}</h3>
            <p v-if="descriptionNotesDraft.length">{{ descriptionNotesDraft.length.toLocaleString('fa-IR') }} یادداشت</p>
          </div>
          <button data-keep-enabled type="button" aria-label="بستن" @click="closeDescriptionModal">×</button>
        </header>

        <dl v-if="activeDescriptionRow?.centerDetails?.length" class="center-details">
          <div v-for="item in activeDescriptionRow.centerDetails" :key="item.label"><dt>{{ item.label }}</dt><dd>{{ item.value }}</dd></div>
        </dl>

        <div class="description-notes-thread" ref="descriptionNotesThread">
          <p v-if="!descriptionNotesDraft.length" class="description-notes-empty">{{ descriptionModalReadonly ? 'توضیحی ثبت نشده است.' : 'هنوز یادداشتی نیست؛ اولین یادداشت را پایین بنویسید.' }}</p>
          <article
            v-for="note in descriptionNotesDraft"
            :key="note.id"
            class="description-note-bubble"
            :class="{ editing: descriptionEditingNoteId === note.id }"
          >
            <header>
              <time>{{ formatDateTimeFa(note.updated_at || note.created_at) }}</time>
              <span v-if="note.author">{{ note.author }}</span>
              <button
                v-if="!descriptionModalReadonly && descriptionEditingNoteId !== note.id"
                type="button"
                class="description-note-edit"
                @click="startEditDescriptionNote(note)"
              >ویرایش</button>
            </header>
            <textarea
              v-if="descriptionEditingNoteId === note.id"
              v-model="descriptionEditText"
              rows="3"
              placeholder="متن یادداشت..."
            ></textarea>
            <p v-else>{{ note.text }}</p>
            <footer v-if="descriptionEditingNoteId === note.id">
              <button type="button" class="description-cancel" @click="cancelEditDescriptionNote">انصراف</button>
              <button type="button" class="description-save" @click="applyEditDescriptionNote(note)">ذخیره یادداشت</button>
            </footer>
          </article>
        </div>

        <div v-if="!descriptionModalReadonly" class="description-notes-composer">
          <label>
            <span>یادداشت جدید</span>
            <textarea
              v-model="descriptionNewNoteText"
              rows="3"
              placeholder="یادداشت بعدی را بنویسید..."
              @keydown.meta.enter.prevent="addDescriptionNote"
              @keydown.ctrl.enter.prevent="addDescriptionNote"
            ></textarea>
          </label>
          <button type="button" class="description-add-note" :disabled="!descriptionNewNoteText.trim()" @click="addDescriptionNote">افزودن یادداشت</button>
        </div>

        <footer>
          <button data-keep-enabled type="button" class="description-cancel" @click="closeDescriptionModal">بستن</button>
        </footer>
      </section>
    </div>

    <div v-if="followupProfileModalOpen" class="followup-profile-overlay" @click.self="closeFollowupPatientProfile">
      <section class="followup-profile-modal" role="dialog" aria-modal="true" aria-labelledby="followup-profile-title">
        <header>
          <div class="followup-profile-head">
            <img v-if="patientAvatar(followupProfile)" :src="patientAvatar(followupProfile)" :class="['followup-profile-avatar', patientAvatarClass(followupProfile)]" alt="">
            <span v-else :class="['followup-profile-avatar', 'fallback', patientAvatarClass(followupProfile)]">{{ patientInitial(followupProfile) }}</span>
            <div>
              <small>پرونده مراجعه‌کننده</small>
              <h3 id="followup-profile-title">{{ followupProfileName }}</h3>
              <p>پرونده {{ followupProfile?.file_number || '-' }} · {{ displayPatientPhone(followupProfile?.phone) || '-' }}</p>
            </div>
          </div>
          <button data-keep-enabled type="button" title="بستن" aria-label="بستن" @click="closeFollowupPatientProfile">×</button>
        </header>
        <div v-if="followupProfileLoading" class="followup-profile-loading">در حال دریافت پرونده...</div>
        <div v-else-if="followupProfileError" class="followup-profile-error">{{ followupProfileError }}</div>
        <div v-else class="followup-profile-body">
          <div class="followup-profile-stats">
            <article><span>جنسیت</span><strong>{{ followupProfile?.gender || '-' }}</strong></article>
            <article><span>اعتبار</span><strong>{{ formatMoney(followupProfile?.wallet_balance || 0) }}</strong></article>
            <article :class="{ danger: Number(followupProfile?.outstanding_debt || 0) > 0 }"><span>بدهکاری</span><strong>{{ formatMoney(followupProfile?.outstanding_debt || 0) }}</strong></article>
          </div>
          <div class="followup-profile-details">
            <article><span>شماره پرونده</span><strong>{{ followupProfile?.file_number || '-' }}</strong></article>
            <article><span>نام و نام خانوادگی</span><strong>{{ followupProfileName }}</strong></article>
            <article><span>شماره تماس</span><strong>{{ displayPatientPhone(followupProfile?.phone) || '-' }}</strong></article>
          </div>
          <p class="followup-profile-hint">برای دیدن و ویرایش جزئیات کامل، به بخش پرونده‌ها بروید.</p>
        </div>
      </section>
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

    <div v-if="bannerGalleryCampaign" class="banner-gallery-page" @click.self="closeBannerGallery">
      <section class="banner-gallery-shell">
        <header>
          <div>
            <small>گالری کمپین</small>
            <h2>{{ bannerGalleryCampaign.title || 'کمپین بدون عنوان' }}</h2>
            <p>{{ campaignBanners(bannerGalleryCampaign).length.toLocaleString('fa-IR') }} بنر ذخیره شده</p>
            <p v-if="bannerUploadError" class="banner-upload-error" role="alert">{{ bannerUploadError }}</p>
          </div>
          <div class="banner-gallery-actions">
            <label class="campaign-icon-action banner-upload-action" title="افزودن بنر" aria-label="افزودن بنر">
              <input type="file" accept="image/*" multiple @change="handleGalleryBannerUpload">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            </label>
            <button data-keep-enabled type="button" class="campaign-icon-action" title="بستن گالری" aria-label="بستن گالری" @click="closeBannerGallery">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
          </div>
        </header>

        <div v-if="campaignBanners(bannerGalleryCampaign).length" class="banner-gallery-grid">
          <article v-for="(banner, index) in campaignBanners(bannerGalleryCampaign)" :key="banner.id || `${banner.name}-${index}`">
            <a :href="banner.data" target="_blank" rel="noopener" :title="banner.name || `بنر ${index + 1}`">
              <img :src="banner.data" :alt="banner.name || `بنر ${index + 1}`">
            </a>
            <footer>
              <span>{{ banner.name || `بنر ${index + 1}` }}</span>
              <button type="button" title="حذف بنر" aria-label="حذف بنر" @click="removeCampaignBanner(index)">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 15h10l1-15M10 11v6M14 11v6"/></svg>
              </button>
            </footer>
          </article>
        </div>
        <div v-else class="banner-gallery-empty">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m5 17 5-5 4 4 2-2 3 3"/></svg>
          <strong>هنوز بنری ثبت نشده است</strong>
          <small>از دکمه افزودن بالای صفحه استفاده کنید.</small>
        </div>
      </section>
    </div>

    <div v-if="bannerUploadLoading" class="banner-upload-loading-overlay" role="status" aria-live="polite">
      <div class="banner-upload-loading-card">
        <span class="banner-upload-spinner" aria-hidden="true"></span>
        <strong>در حال بارگذاری بنر…</strong>
        <small>لطفاً چند لحظه صبر کنید.</small>
      </div>
    </div>
  </div>
</template>

<script>
import axios from "axios";
import moment from "moment-jalaali";
import Swal from "sweetalert2";
import DatePicker from 'vue3-persian-datetime-picker'
import JalaliDateInput from './JalaliDateInput.vue'
import FollowupPhotos from "./followups/FollowupPhotos.vue";
import FollowupRecordings from "./followups/FollowupRecordings.vue";
import { FOLLOWUP_VIEWS, followupType } from "./followups/followupTypes.js";
import { avatarInitial, avatarUrl, findResourceByName } from '@/utils/avatar';
import { sectionLeafLabel, dateInInclusiveRange } from '@/utils/sectionLeafLabel';
import { columnAccess, FOLLOWUP_COLUMNS } from '@/utils/access';
import { lockControls } from '@/utils/lockControls';
import {
  indexSectionTree,
  normalizeSectionSearch,
  parseSectionFilterToken,
  rowMatchesSectionFilters,
  searchSectionOptions,
  sectionToken,
  serviceToken,
  selectionFieldsFromSection,
} from '@/utils/followupSectionTree';
import {
  createFollowupNote,
  followupLatestDescription,
  followupNotesSearchText,
  followupRowHasDescription,
  latestFollowupNoteText,
  normalizeFollowupRowNotes,
  truncateFollowupNote,
} from '@/utils/followupNotes';

const PENDING_DRAFTS_STORAGE_KEY = "campaigns_flwup_pending_drafts_v1";

function debounce(fn, delay = 800) {
  let timer = null;
  const wrapped = function (...args) {
    clearTimeout(timer);
    timer = setTimeout(() => {
      timer = null;
      fn.apply(this, args);
    }, delay);
  };
  wrapped.cancel = () => {
    if (timer) {
      clearTimeout(timer);
      timer = null;
    }
  };
  wrapped.pending = () => timer !== null;
  return wrapped;
}

function normalizeStatus(val) {
  const text = String(val || "").trim();
  if (text === "پاسخ داد") return "پاسخ داد";
  if (text === "پاسخ نداد") return "پاسخ نداد";
  if (text === "اشتباه") return "اشتباه";
  if (text === "پیگیری") return "پیگیری";
  return "";
}

function normalizeInterest(val) {
  const text = String(val || "").trim();
  if (["1", "کم", "low"].includes(text)) return "1";
  if (["2", "متوسط", "medium"].includes(text)) return "2";
  if (["3", "زیاد", "high"].includes(text)) return "3";
  if (["ok", "وقت داده شد", "وقت داده‌شد", "نوبت داده شد"].includes(text)) return "ok";
  return "";
}

// مقایسهٔ ردیف‌ها مثل سرور: ""/null، فاصلهٔ اضافه، عدد/رشته و ترتیب کلیدها مهم نیست.
function normalizeMergeValue(value) {
  if (value === undefined || value === null) return null;
  if (Array.isArray(value)) return value.length ? value.map(normalizeMergeValue) : null;
  if (typeof value === "object") {
    const keys = Object.keys(value).sort();
    if (!keys.length) return null;
    return keys.reduce((result, key) => ({ ...result, [key]: normalizeMergeValue(value[key]) }), {});
  }
  if (typeof value === "string") return value.trim() === "" ? null : value.trim();
  if (typeof value === "number") return String(value);
  return value;
}

function sameMergeValue(left, right) {
  return JSON.stringify(normalizeMergeValue(left)) === JSON.stringify(normalizeMergeValue(right));
}

function cloneRows(rows) {
  return JSON.parse(JSON.stringify(Array.isArray(rows) ? rows : []));
}

/**
 * ادغام سه‌طرفهٔ ردیف‌ها (همان قواعد CampaignRowMerger سرور). ردیف‌های mine درجا به‌روز
 * می‌شوند تا ورودی‌ای که کاربر در حال تایپ آن است عوض نشود. در تداخل یک فیلد، prefer تعیین می‌کند
 * کدام نسخه بماند.
 */
function mergeRowLists(base, theirs, mine, prefer = "mine") {
  const byId = rows => new Map((rows || []).filter(row => row?._localId).map(row => [String(row._localId), row]));
  const baseById = byId(base);
  const theirsById = byId(theirs);
  const mineById = byId(mine);
  const result = [];
  const conflicts = [];

  (mine || []).forEach(row => {
    const id = String(row?._localId || "");
    const baseRow = baseById.get(id);
    const theirRow = theirsById.get(id);
    if (!id || !theirRow) {
      if (id && baseRow && sameMergeValue(row, baseRow)) return;
      result.push(row);
      return;
    }
    const reference = baseRow || theirRow;
    const keys = new Set([...Object.keys(reference), ...Object.keys(theirRow), ...Object.keys(row)]);
    keys.forEach(key => {
      const baseValue = reference[key];
      const theirValue = theirRow[key];
      const myValue = row[key];
      let value;
      if (sameMergeValue(myValue, baseValue)) value = theirValue;
      else if (sameMergeValue(theirValue, baseValue) || sameMergeValue(myValue, theirValue)) value = myValue;
      else {
        conflicts.push({ rowId: id, field: key });
        value = prefer === "theirs" ? theirValue : myValue;
      }
      if (!sameMergeValue(value, myValue) || (value !== undefined && !(key in row))) {
        row[key] = value === undefined ? null : JSON.parse(JSON.stringify(value));
      }
    });
    result.push(row);
  });

  let previousId = null;
  (theirs || []).forEach(row => {
    const id = String(row?._localId || "");
    if (!id) return;
    if (mineById.has(id)) {
      previousId = id;
      return;
    }
    const baseRow = baseById.get(id);
    if (baseRow && sameMergeValue(row, baseRow)) return;
    const index = previousId === null ? 0 : result.findIndex(item => String(item?._localId) === previousId) + 1;
    result.splice(index > 0 ? index : (previousId === null ? 0 : result.length), 0, JSON.parse(JSON.stringify(row)));
    previousId = id;
  });

  return { rows: result, conflicts };
}

// «مراکز» و «عدم پیگیری» همان جدول کمپین را دارند، ولی ردیف‌هایشان از چند منبع می‌آید و کمپین واقعی نیستند.
function createBoard(view, title) {
  return {
    id: `board-${view}`, title, _board: view, isGeneralFollowup: true, rows: [],
    _rowsMode: 'paged', _rowsHydrated: false, _leadsMeta: null, _deletedLocalIds: [], _serverPersisted: true,
  };
}

export default {
  directives: { lockControls },
  name: "FlwUpCampaigns",

  props: {
    permissions: { type: Array, default: () => [] },
    currentUser: { type: Object, default: () => ({}) },
    appointmentResult: { type: Object, default: null },
    openFollowupRequest: { type: Object, default: null },
    openServiceFollowupsRequest: { type: Object, default: null },
    enabledFeatures: { type: Array, default: null },
    voipEnabled: { type: Boolean, default: false },
  },

  components: {
  DatePicker,
  JalaliDateInput,
  FollowupPhotos,
  FollowupRecordings,
},

  data() {
    return {
      campaigns: [],
      campaignsLoadingFromServer: false,
      // هشدار شماره تکراری فقط داخل همان کمپین فعال (ویرایش را مسدود نمی‌کند).
      duplicatePhoneWarningsEnabled: true,
      // مرتب‌سازی تاریخ در پیگیری کلی: newest→oldest → oldest→newest → پیش‌فرض
      generalDateSort: { key: null, direction: null },
      showCampaignModal: false,
      editingCampaignId: null,
      campaignFormSaving: false,
      activeCampaignId: null,
      appointmentTimelineDate: "",
      appointmentModalOpen: false,
      appointmentModalSaving: false,
      appointmentModalError: '',
      activeAppointmentRow: null,
      appointmentForm: { date: '', time: '', lastname: '', phone: '', gender: '', doctor: '', consultant: '', source: '', description: '' },

      newCampaign: {
        title: "",
        source: "",
        sourceName: "",
        date: "",
        cost: "",
        description: "",
        attachmentName: "",
        attachmentData: "",
        banners: [],
      },
      showArchived: false,
      mainView: 'campaigns',
      boards: { centers: createBoard('centers', 'مراکز'), missed: createBoard('missed', 'عدم پیگیری') },
      boardInfo: { centers: { types: [], counts: {}, dueToday: 0 }, missed: { types: [], counts: {}, dueToday: 0 } },
      boardBadges: { campaigns: 0, centers: 0, missed: 0 },
      boardType: 'all',
      boardDueToday: false,
      boardHistoryRows: null,
      photosRow: null,
      recordingsRow: null,
      collapsedCampaignIds: {},
      patientLookupTimers: {},
      followupPatientSearchRowId: null,
      followupPatientSearchResults: [],
      followupPatientSearchLoading: false,
      avatarPreview: null,
      followupPatientSearchTimer: null,
      followupPatientSearchRequest: 0,
      reasonOptions: ["هزینه", "کمبود وقت", "تصمیم‌گیری", "ترس", "مسیر", "تردید", "غیره"],

      showDateReportModal: false,
      reportFilterTab: "campaigns",
      reportDateFrom: "",
      reportDateTo: "",
      // draft برای تایپ فوری؛ reportSearch بعد از debounce اعمال می‌شود تا رندر سنگین قفل نشود.
      reportSearchDraft: "",
      reportSearch: "",
      reportCampaignSources: [],
      reportCampaignQualities: [],
      reportCostMin: "",
      reportCostMax: "",
      campaignQualityOptions: ["عالی", "خوب", "متوسط", "ضعیف"],
      activeReportFilter: null,
      reportFilterMenuStyle: {},
      selectedReportFilters: {
        gender: [],
        consultant: [],
        source: [],
        status: [],
        interest: [],
        reason: [],
      },
      // فیلتر مشتری‌ها از API صفحه‌بندی‌شده؛ نه از flatten کل کمپین‌ها در حافظه.
      reportCustomerRows: [],
      reportCustomerMeta: null,
      reportCustomersLoading: false,
      reportCustomersError: "",
      reportCustomersRequestId: 0,
      reportCustomersPage: 1,
      reportCustomersPerPage: 50,

      rowCount: 1,
      bulkPhonePasteNotice: "",
      // تقسیم خودکار شماره‌های paste‌شده بین مشاوران (تنظیم مشترک روی سرور).
      autoAssign: { enabled: false, staff_ids: [] },
      autoAssignDraft: [],
      autoAssignPanelOpen: false,
      autoAssignSaving: false,
      autoAssignError: "",
      bulkPhonePasteNoticeTimer: null,
      // draft برای ورودی جست‌وجو؛ campaignSearch فقط بعد از debounce فیلتر/API را می‌زند.
      campaignSearchDraft: "",
      campaignSearch: "",
      highlightedFollowupRowId: "",
      // ردیفی که کاربر برای گم‌نکردن جایش انتخاب کرده (بر اساس _localId پایدار، نه index).
      selectedFollowupRowId: "",
      selectedReportRowKey: "",
      rowNumberColWidth: 42,
      activeFilter: null,
      filterMenuStyle: {},
      filterAnchorEl: null,
      demoFilterExtras: {
        source: [],
        consultant: [],
        gender: [],
        reason: [],
        subsection: [],
      },
      activeLandingRowId: null,
      landingMenuStyle: {},
      landingSmsModalOpen: false,
      automaticSmsScenarios: [],
      automaticSmsByRow: {},
      // وضعیت «انجام کار» نوبت‌هایی که از ستون «ثبت نوبت» گرفته شده‌اند (کلید: _localId ردیف).
      followupAppointmentStatuses: {},
      followupAppointmentStatusRequestId: 0,
      automaticSmsLoading: false,
      automaticSmsModalRow: null,
      followupOffers: null,
      followupOfferSending: null,
      followupOfferErrors: {},
      followupOfferSent: {},
      automaticSmsDraft: [],
      automaticSmsSaving: false,
      automaticSmsError: '',
      bookedAutomaticSms: null,
      activeLandingSmsRow: null,
      landingSmsDraft: [],
      landingSmsSending: false,
      landingSmsSendError: '',
      /** وضعیت ارسال ترتیبی هر لندینگ: waiting | sending | sent | failed */
      landingSmsSendProgress: {},
      landingSmsBulkProgress: null,
      historyModalOpen: false,
      activeHistoryRow: null,
      followupProfileModalOpen: false,
      followupProfileLoading: false,
      followupProfileError: '',
      followupProfile: null,
      descriptionModalOpen: false,
      descriptionModalReadonly: false,
      activeDescriptionRow: null,
      descriptionNotesDraft: [],
      descriptionEditingNoteId: null,
      descriptionEditText: '',
      descriptionNewNoteText: '',

      staffOptions: [],
      doctorOptions: [],
      channelOptions: [],
      channelsLoading: false,
      channelsLoadError: "",
      campaignFormError: "",
      campaignDateError: "",
      bannerGalleryCampaignId: null,
      bannerUploadLoading: false,
      bannerUploadError: "",
      landingSmsOptions: [],
      landingSmsQuery: '',
      landingSmsSearchOpen: false,
      landingSmsLoading: false,
      landingSmsLoadError: "",

      selectedFilters: {
        gender: [],
        consultant: [],
        source: [],
        subsection: [],
        status: [],
        interest: [],
        reason: [],
      },
      dateFilters: {
        contactDate: { from: "", to: "" },
        followUpDate: { from: "", to: "" },
      },
      subsectionOptions: [],
      sectionTree: [],
      sectionTreeIndex: indexSectionTree(),
      subsectionsLoading: false,
      subsectionsLoadError: "",
      subsectionFilterSearch: "",
      activeSubsectionRowId: null,
      subsectionMenuStyle: {},
      subsectionSearch: "",
      pickerTrail: [],
      filterTrail: [],
      sectionTreeHost: "",

      colWidths: {
        campaignTitle: 128,
        centerType: 116,
        fullName: 140,
        phone: 104,
        history: 66,
        contactDate: 150,
        followUpDate: 132,
        gender: 64,
        consultant: 104,
        source: 92,
        subsection: 168,
        status: 90,
        description: 132,
        interest: 76,
        reason: 82,
        landingSms: 116,
        automaticSms: 120,
        appointment: 112,
      },

      debouncedSaveLocal: null,
      // هنگام تایپ، ذخیرهٔ عمیق کمپین را عقب می‌اندازیم تا هر حرف کل درخت را درگیر نکند.
      campaignInputActive: false,
      endCampaignInputTimer: null,
      // شمارش سابقه بدون پیمایش همه‌کمپین در هر رندر/کلید.
      followupHistoryCountCache: Object.create(null),
      campaignPersistedFingerprints: {},
      campaignMetaPersistedFingerprints: {},
      // آخرین ردیف‌هایی که از سرور تأیید شده‌اند؛ پایهٔ ادغام سه‌طرفه هنگام ذخیره.
      campaignServerRows: {},
      followupAlerts: { today: [], missed: [] },
      leadsPageLoading: false,
      leadsPageError: "",
      leadsPerPage: 50,
      pendingAppointmentResult: null,
      campaignSaveInProgress: false,
      campaignSaveQueued: false,
      autosaveSuspendedDepth: 0,
      suppressLeadsReloadDepth: 0,
      _campaignSavePromise: null,
      _pendingFocusLocalId: "",
      _skipNextActiveCampaignLoadId: null,
      followupConsultantPhoneRestricted: false,
    };
  },

  computed: {
    followupOfferPages() {
      return (this.followupOffers || []).filter(page => page.offer?.followup);
    },
    // جست‌وجوی منوی لندینگ روی عنوان و نامک؛ ی/ک عربی و فارسی یکسان حساب می‌شوند.
    filteredLandingSmsOptions() {
      const normalize = (value) => String(value || '')
        .replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/\u200c/g, ' ')
        .replace(/\s+/g, ' ').trim().toLowerCase();
      const query = normalize(this.landingSmsQuery);
      const options = this.landingSmsOptions || [];
      if (!query) return options;
      return options.filter((page) => normalize(`${this.landingPageTitle(page)} ${this.landingPageKey(page)}`).includes(query));
    },
    pendingLandingSmsRows() {
      const rows = Array.isArray(this.activeFilteredRows) ? this.activeFilteredRows : [];
      return rows.filter((row) => this.landingSmsPendingSlugs(row).length > 0 && String(row?.phone || '').trim());
    },
    availableViews() { return FOLLOWUP_VIEWS.filter(view => this.can(view.permission)); },
    activeBoard() { return this.activeCampaign?._board || ''; },
    activeBoardInfo() { return this.boardInfo[this.activeBoard] || { types: [], counts: {}, dueToday: 0 }; },
    showRecordingsColumn() { return this.voipEnabled && Boolean(this.activeBoard) && this.can('followups.recordings'); },
    deleteColWidth() { return 56; },
    // عرض جدول برابر مجموع ستون‌های دیده‌شده است؛ قبلاً یک حداقل‌عرض ثابت (۱۴۰۰+ پیکسل) فضای اضافه را
    // بین ستون‌ها (به‌ویژه «توضیحات» و «نوع پیگیری») پخش می‌کرد و اسکرول افقی بی‌دلیل زیاد می‌شد.
    followupTableWidth() {
      const campaign = this.activeCampaign;
      if (!campaign) return 0;
      const w = this.colWidths;
      const general = this.isGeneralFollowupCampaign(campaign);
      const columns = [
        [Boolean(this.activeBoard), 'centerType'],
        [this.colVisible('full_name'), 'fullName'],
        [this.colVisible('phone'), 'phone'],
        [this.colVisible('history'), 'history'],
        [this.colVisible('contact_date'), 'contactDate'],
        [this.colVisible('follow_up_date'), 'followUpDate'],
        [this.colVisible('gender'), 'gender'],
        [this.colVisible('consultant'), 'consultant'],
        [general && this.colVisible('source'), 'source'],
        [general && this.colVisible('subsection'), 'subsection'],
        [this.colVisible('status'), 'status'],
        [this.colVisible('description'), 'description'],
        [this.colVisible('reason'), 'reason'],
        [this.colVisible('landing_sms'), 'landingSms'],
        [this.colVisible('automatic_sms'), 'automaticSms'],
        [this.canOpenAppointments && this.colVisible('appointment'), 'appointment'],
        [this.colVisible('interest'), 'interest'],
      ];
      let total = this.rowNumberColWidth;
      for (const [visible, key] of columns) if (visible) total += Number(w[key]) || 0;
      if (this.showRecordingsColumn) total += 76;
      if (this.canDeleteFollowupRows) total += this.deleteColWidth;
      return Math.ceil(total);
    },
    canAddBoardRow() { return this.canAddFollowupRows && this.can('followups.centers.general'); },
    canViewCampaignCost() { return this.permissions.includes('followups.campaign_cost'); },
    canViewCampaignStats() { return this.permissions.includes('followups.campaigns.stats'); },
    canDeleteFollowupRows() { return this.permissions.includes('followups.rows.delete'); },
    canAddFollowupRows() { return this.permissions.includes('followups.create'); },
    // سطح هر ستون جدول کمپین: none / view / edit
    followupColumnLevels() { return columnAccess(this.permissions, 'followups.columns', FOLLOWUP_COLUMNS); },
    // مشاوران تقسیم خودکار به ترتیب فهرست پرسنل.
    autoAssignParticipants() {
      const ids = new Set((this.autoAssign.staff_ids || []).map(Number));
      return this.staffOptions.filter(staff => ids.has(Number(staff.id))).map(staff => String(staff.name || '').trim()).filter(Boolean);
    },
    nextAutoAssignConsultant() {
      if (!this.activeCampaign) return "";
      const names = this.autoAssignParticipants;
      if (!names.length) return "";
      return names[this.nextAutoAssignIndex(this.activeCampaign, new Set())] || "";
    },
    canViewPatientPhone() { return this.permissions.includes('patients.view_phone') && this.followupColumnLevels.phone !== 'none'; },
    followupProfileName() {
      const patient = this.followupProfile || {};
      return [patient.first_name, patient.last_name].filter(Boolean).join(' ').trim() || patient.full_name || 'مراجعه‌کننده';
    },
    generalFollowupCampaign() {
      return this.campaigns.find(campaign => this.isGeneralFollowupCampaign(campaign)) || null;
    },
    regularCampaigns() {
      return this.dedupeCampaignsByName(this.campaigns).filter(campaign => !this.isGeneralFollowupCampaign(campaign));
    },
    archivedCampaigns() { return this.regularCampaigns.filter(c => this.isCampaignArchived(c)); },
    showCampaignsPanel() {
      return this.mainView === 'campaigns' && this.can('followups.sections.campaigns');
    },
    visibleCampaigns() {
      return this.regularCampaigns
        .filter(c => this.showArchived ? this.isCampaignArchived(c) : !this.isCampaignArchived(c))
        .slice()
        .sort((a, b) => Number(Boolean(b.pinned)) - Number(Boolean(a.pinned)));
    },
    allCampaignCardsCollapsed() {
      const list = this.visibleCampaigns || [];
      if (!list.length) return false;
      return list.every((campaign) => this.isCampaignCardCollapsed(campaign));
    },
    activeCampaign() {
      if (this.activeCampaignId == null || this.activeCampaignId === "") return null;
      return this.findCampaign(this.activeCampaignId);
    },

    bannerGalleryCampaign() {
      return this.campaigns.find(c => c.id === this.bannerGalleryCampaignId) || null;
    },

    canOpenAppointments() {
      return this.permissions.includes("appointments.view");
    },

    appointmentTimelineDay() {
      if (!this.appointmentTimelineDate) return "";
      const date = new Date(`${this.appointmentTimelineDate}T12:00:00`);
      if (Number.isNaN(date.getTime())) return "";
      return new Intl.DateTimeFormat("fa-IR", { weekday: "long" }).format(date);
    },

    activeFilteredRows() {
      if (!this.activeCampaign) return [];
      const rows = Array.isArray(this.activeCampaign.rows) ? this.activeCampaign.rows : [];
      // در حالت صفحه‌بندی سروری، فیلتر روی API اعمال شده؛ فقط ردیف‌های همین صفحه نشان داده می‌شود.
      let filtered;
      if (this.activeCampaign._rowsMode === "paged") {
        filtered = rows;
      } else {
        const term = this.campaignSearch.trim().toLowerCase();

        filtered = rows.filter((r) => {
          const inSearch =
            !term ||
            [r.fullName, r.phone, r.consultant, followupNotesSearchText(r), this.followupSubsectionLabel(r)]
              .filter(Boolean)
              .some((f) => String(f).toLowerCase().includes(term));

          const keys = ["gender", "consultant", "source", "status", "interest", "reason"];

          const colMatch = keys.every((key) => {
            const selected = this.selectedFilters[key];
            if (!selected.length) return true;
            const value = this.normalizedFollowupFilterValue(key, r[key]);
            return selected.includes(value);
          });

          if (!inSearch || !colMatch) return false;
          if (!this.isGeneralFollowupCampaign(this.activeCampaign)) return true;

          const subsectionMatch = rowMatchesSectionFilters(
            r,
            this.selectedFilters.subsection,
            this.sectionTreeIndex,
          );
          return subsectionMatch
            && this.rowMatchesDateFilter(r, "contactDate")
            && this.rowMatchesDateFilter(r, "followUpDate");
        });
      }

      return this.applyGeneralDateSort(filtered);
    },

    // شماره‌های تکراری داخل کمپین فعال (پس از نرمال‌سازی)؛ برای هایلایت هشدار. در مراکز فقط داخل همان نوع.
    activeCampaignDuplicatePhoneKeys() {
      const counts = new Map();
      for (const row of this.activeCampaign?.rows || []) {
        const key = this.duplicatePhoneKey(row);
        if (!key) continue;
        counts.set(key, (counts.get(key) || 0) + 1);
      }
      const duplicates = new Set();
      counts.forEach((count, key) => {
        if (count > 1) duplicates.add(key);
      });
      return duplicates;
    },

    filteredSubsectionOptions() {
      return searchSectionOptions(this.sectionTreeIndex, this.subsectionSearch);
    },

    subsectionFilterOptions() {
      return searchSectionOptions(this.sectionTreeIndex, this.subsectionFilterSearch);
    },

    subsectionFilterChips() {
      return (this.selectedFilters.subsection || []).map((value) => ({
        value,
        label: this.subsectionFilterLabel(value),
      }));
    },

    pickerCurrentSection() {
      if (!this.pickerTrail.length) return null;
      return this.pickerTrail[this.pickerTrail.length - 1];
    },

    pickerChildSections() {
      if (!this.pickerTrail.length) return this.sectionTree || [];
      return this.pickerCurrentSection?.children || [];
    },

    pickerCurrentServices() {
      return this.pickerCurrentSection?.services || [];
    },

    filterCurrentSection() {
      if (!this.filterTrail.length) return null;
      return this.filterTrail[this.filterTrail.length - 1];
    },

    filterChildSections() {
      if (!this.filterTrail.length) return this.sectionTree || [];
      return this.filterCurrentSection?.children || [];
    },

    filterCurrentServices() {
      return this.filterCurrentSection?.services || [];
    },

    // فقط برای fallback محلی؛ کپی عمیق روی هر کلید انجام نمی‌شود.
    reportAllFilteredRows() {
      if (this.showDateReportModal && this.reportFilterTab === 'customers' && this.reportCustomerRows.length) {
        return this.reportCustomerRows;
      }
      const allRows = [];
      const from = this.reportDateFrom || '';
      const to = this.reportDateTo || '';
      for (const camp of this.campaigns) {
        const rows = Array.isArray(camp.rows) ? camp.rows : [];
        for (const r of rows) {
          const rowDate = r.contactDate || r.followUpDate || camp.date || '';
          if (from && rowDate < from) continue;
          if (to && rowDate > to) continue;
          r.campaignTitle = r.campaignTitle || camp.title;
          r._reportCampaignId = camp.id;
          allRows.push(r);
        }
      }
      return allRows;
    },

    reportFilteredRows() {
      if (this.showDateReportModal && this.reportFilterTab === 'customers') {
        return this.reportCustomerRows;
      }

      const term = this.reportSearch.trim().toLowerCase();
      const rows = this.reportAllFilteredRows;

      return rows.filter((r) => {
        const inSearch =
          !term ||
          [r.fullName, r.phone, r.consultant, followupNotesSearchText(r), r.campaignTitle]
            .filter(Boolean)
            .some((f) => String(f).toLowerCase().includes(term));

        const keys = ["gender", "consultant", "source", "status", "interest", "reason"];

        const colMatch = keys.every((key) => {
          const selected = this.selectedReportFilters[key];
          if (!selected.length) return true;
          const value = this.normalizedFollowupFilterValue(key, r[key]);
          return selected.includes(value);
        });

        return inSearch && colMatch;
      });
    },

    reportFilteredCount() {
      if (this.reportFilterTab === 'customers') {
        return this.reportCustomerMeta?.total ?? this.reportCustomerRows.length;
      }
      return this.filteredReportCampaigns.length;
    },

    reportCustomerRowOffset() {
      const page = Number(this.reportCustomerMeta?.current_page || this.reportCustomersPage || 1);
      const perPage = Number(this.reportCustomerMeta?.per_page || this.reportCustomersPerPage || 50);
      return Math.max(0, (page - 1) * perPage);
    },

    filteredReportCampaigns() {
      const term = this.reportSearch.trim().toLowerCase();
      return this.regularCampaigns.filter(campaign => {
        const searchMatch = !term || [campaign.title, campaign.sourceName, campaign.source]
          .filter(Boolean).some(value => String(value).toLowerCase().includes(term));
        const sourceMatch = !this.reportCampaignSources.length || this.reportCampaignSources.includes(campaign.source || campaign.sourceName || '');
        const qualityMatch = !this.reportCampaignQualities.length || this.reportCampaignQualities.includes(this.campaignQualityLabel(campaign));
        const cost = this.moneyToNumber(campaign.cost);
        const costMatch = (this.reportCostMin === '' || cost >= Number(this.reportCostMin)) && (this.reportCostMax === '' || cost <= Number(this.reportCostMax));
        const date = campaign.date || '';
        const dateMatch = (!this.reportDateFrom || date >= this.reportDateFrom) && (!this.reportDateTo || date <= this.reportDateTo);
        return searchMatch && sourceMatch && qualityMatch && costMatch && dateMatch;
      });
    },

    reportCampaignSourceOptions() {
      return [...new Set([
        ...this.channelOptions.map(item => item.name),
        ...this.campaigns.map(item => item.source || item.sourceName)
      ].filter(Boolean))].sort((a, b) => String(a).localeCompare(String(b), 'fa'));
    },

    todayFollowups() {
      if (Array.isArray(this.followupAlerts?.today) && this.followupAlerts.today.length) {
        return this.followupAlerts.today;
      }
      return this.campaigns
        .filter((campaign) => this.isActiveFollowupCampaign(campaign) && Array.isArray(campaign.rows) && campaign.rows.length)
        .flatMap((campaign) =>
          campaign.rows
          .filter((r) => this.isDueForFollowupToday(r))
          .map((r) => ({
            ...r,
            campaignId: campaign.id,
            campaignTitle: campaign.title,
          }))
        );
    },

    activeLeadsMeta() {
      return this.activeCampaign?._leadsMeta || null;
    },

    activeLeadsPageButtons() {
      const meta = this.activeLeadsMeta;
      const last = Math.max(1, Number(meta?.last_page) || 1);
      const current = Math.min(last, Math.max(1, Number(meta?.current_page) || 1));
      if (last <= 5) {
        return Array.from({ length: last }, (_, idx) => idx + 1);
      }
      const pages = [1];
      const start = Math.max(2, current - 1);
      const end = Math.min(last - 1, current + 1);
      if (start > 2) pages.push('…');
      for (let p = start; p <= end; p++) pages.push(p);
      if (end < last - 1) pages.push('…');
      pages.push(last);
      return pages;
    },

    activeTodayRows() {
      if (!this.activeCampaign) return [];
      if (!this.isActiveFollowupCampaign(this.activeCampaign)) return [];
      return this.activeCampaign.rows.filter((r) => this.isDueForFollowupToday(r));
    },
    followupHistory() {
      if (this.boardHistoryRows) return this.boardHistoryRows;
      return this.activeHistoryRow ? this.followupHistoryRows(this.activeHistoryRow) : [];
    },
    historySubjectName() {
      return this.activeHistoryRow?.fullName || "بدون نام";
    },
    historySubjectPhone() {
      return this.activeHistoryRow?.phone || "";
    },
    historyLatestNotePreview() {
      let latest = null;
      for (const item of this.followupHistory) {
        for (const note of this.followupNotesForRow(item)) {
          if (!latest || String(note.created_at) >= String(latest.created_at)) {
            latest = { ...note, campaignTitle: item.campaignTitle || '' };
          }
        }
      }
      return latest;
    },
  },

  created() {
    this.debouncedSaveLocal = debounce(() => {
      this.saveCampaignsToLocal();
      this.saveCampaignsToServer();
    }, 900);
    this.applyDebouncedCampaignSearch = debounce(() => {
      const next = String(this.campaignSearchDraft || '');
      if (next === this.campaignSearch) return;
      this.campaignSearch = next;
    }, 320);
    this.applyDebouncedReportSearch = debounce(() => {
      const next = String(this.reportSearchDraft || '');
      if (next === this.reportSearch) {
        if (this.reportFilterTab === 'customers') this.queueReportCustomersReload();
        return;
      }
      this.reportSearch = next;
      this.reportCustomersPage = 1;
      if (this.reportFilterTab === 'customers') this.queueReportCustomersReload();
    }, 320);
  },

  mounted() {
    this.restoreMainView();
    this.loadFollowupPhoneVisibilitySetting();
    this.loadAutoAssignSettings();
    this.loadStaff();
    this.loadDoctors();
    this.loadChannels();
    this.ensureSectionTreeLoaded(true);
    this.loadLandingSmsTags();
    this.loadCampaignsFromServer();
    this.loadBoardCounts();
    this.applyAppointmentResult(this.appointmentResult);
    if (this.openFollowupRequest) this.openRequestedFollowups(this.openFollowupRequest);
    if (this.openServiceFollowupsRequest) this.openRequestedServiceFollowups(this.openServiceFollowupsRequest);
    window.addEventListener("beforeunload", this.handleBeforeUnload);
    window.addEventListener("scroll", this.onFilterAnchorSync, true);
    window.addEventListener("resize", this.onFilterAnchorSync);
    window.addEventListener("focus", this.loadFollowupAppointmentStatuses);
    window.addEventListener("focus", this.loadBoardCounts);
    // با گذشتن نیمه‌شب یا ثبت همکار، شمارنده‌ها بدون بارگذاری دوباره عوض می‌شوند.
    this._boardCountsTimer = setInterval(() => { if (!document.hidden) this.loadBoardCounts(); }, 60000);
    document.addEventListener("click", this.closeAutoAssignPanel);
  },

  beforeUnmount() {
    clearTimeout(this.bulkPhonePasteNoticeTimer);
    clearTimeout(this.followupPatientSearchTimer);
    clearTimeout(this.endCampaignInputTimer);
    clearTimeout(this._leadsReloadTimer);
    clearTimeout(this._reportCustomersReloadTimer);
    Object.values(this.patientLookupTimers).forEach(timer => clearTimeout(timer));
    window.removeEventListener("beforeunload", this.handleBeforeUnload);
    window.removeEventListener("scroll", this.onFilterAnchorSync, true);
    window.removeEventListener("resize", this.onFilterAnchorSync);
    window.removeEventListener("focus", this.loadFollowupAppointmentStatuses);
    window.removeEventListener("focus", this.loadBoardCounts);
    clearInterval(this._boardCountsTimer);
    document.removeEventListener("click", this.closeAutoAssignPanel);
  },

  watch: {
    activeCampaignId(id) {
      this.loadFollowupAutomaticSms();
      this.loadFollowupAppointmentStatuses();
      if (id) {
        if (this._skipNextActiveCampaignLoadId != null && String(this._skipNextActiveCampaignLoadId) === String(id)) {
          this._skipNextActiveCampaignLoadId = null;
          return;
        }
        this._skipNextActiveCampaignLoadId = null;
        const campaign = this.findCampaign(id);
        const focusLocalId = this._pendingFocusLocalId || this.highlightedFollowupRowId || "";
        this._pendingFocusLocalId = "";
        if (campaign) this.ensureCampaignLeadsLoaded(campaign, { focusLocalId });
      }
    },
    campaignSearch() {
      this.queueActiveLeadsReload();
    },
    campaignSearchDraft() {
      if (this.suppressLeadsReloadDepth > 0) return;
      this.applyDebouncedCampaignSearch?.();
    },
    reportSearchDraft() {
      this.applyDebouncedReportSearch?.();
    },
    reportFilterTab(tab) {
      if (tab === 'customers' && this.showDateReportModal) {
        this.reportCustomersPage = 1;
        this.queueReportCustomersReload();
      }
    },
    reportDateFrom() {
      if (this.reportFilterTab === 'customers') {
        this.reportCustomersPage = 1;
        this.queueReportCustomersReload();
      }
    },
    reportDateTo() {
      if (this.reportFilterTab === 'customers') {
        this.reportCustomersPage = 1;
        this.queueReportCustomersReload();
      }
    },
    selectedFilters: {
      deep: true,
      handler() {
        this.queueActiveLeadsReload();
      },
    },
    selectedReportFilters: {
      deep: true,
      handler() {
        if (this.reportFilterTab !== 'customers' || !this.showDateReportModal) return;
        this.reportCustomersPage = 1;
        this.queueReportCustomersReload();
      },
    },
    dateFilters: {
      deep: true,
      handler() {
        this.queueActiveLeadsReload();
      },
    },
    campaigns: {
      handler() {
        if (this.campaignsLoadingFromServer || this.campaignInputActive || this.autosaveSuspendedDepth > 0) return;
        this.debouncedSaveLocal();
      },
      deep: true,
    },
    boards: {
      handler() {
        if (this.campaignInputActive || this.autosaveSuspendedDepth > 0) return;
        this.debouncedSaveLocal();
      },
      deep: true,
    },
    selectedFollowupRowId() { this.pruneBoardRows(); },
    showDateReportModal(val) {
      if (val) {
        this.reportDateFrom = "";
        this.reportDateTo = "";
        this.reportSearch = "";
        this.reportSearchDraft = "";
        this.activeReportFilter = null;
        this.selectedReportFilters = {
          gender: [],
          consultant: [],
          source: [],
          status: [],
          interest: [],
          reason: [],
        };
        this.reportFilterTab = "campaigns";
        this.reportCampaignSources = [];
        this.reportCampaignQualities = [];
        this.reportCostMin = "";
        this.reportCostMax = "";
        this.reportCustomerRows = [];
        this.reportCustomerMeta = null;
        this.reportCustomersError = "";
        this.reportCustomersPage = 1;
      } else {
        clearTimeout(this._reportCustomersReloadTimer);
      }
    },
    appointmentResult: {
      immediate: true,
      deep: true,
      handler(result) {
        this.applyAppointmentResult(result);
      },
    },
    openFollowupRequest: {
      immediate: true,
      deep: true,
      handler(request) {
        if (request) this.openRequestedFollowups(request);
      },
    },
    openServiceFollowupsRequest: {
      immediate: true,
      deep: true,
      handler(request) {
        if (request) this.openRequestedServiceFollowups(request);
      },
    },
  },

  methods: {
    followupType,

    // ---- سه بخش اصلی: کمپین‌ها، مراکز، عدم پیگیری ----
    findCampaign(id) {
      const key = String(id ?? '');
      return [...this.campaigns, ...Object.values(this.boards)].find(item => String(item.id) === key) || null;
    },
    allFollowupLists() { return [...this.campaigns, ...Object.values(this.boards)]; },
    viewBadgeTitle(key) {
      return { campaigns: 'پیگیری امروز کمپین‌ها', centers: 'پیگیری امروز مراکز', missed: 'پیگیری‌هایی که موعدشان گذشته است' }[key];
    },
    restoreMainView() {
      const first = this.availableViews[0]?.key;
      if (!first) return;
      const saved = sessionStorage.getItem('followups_view');
      this.setMainView(this.availableViews.some(view => view.key === saved) ? saved : first);
    },
    async setMainView(view, { type = 'all' } = {}) {
      if (!this.availableViews.some(item => item.key === view)) return;
      if (this.activeCampaign) await this.flushPendingCampaignSave(this.activeCampaign);
      const same = this.mainView === view;
      this.mainView = view;
      sessionStorage.setItem('followups_view', view);
      this.boardType = type;
      this.boardDueToday = false;
      this.loadBoardCounts();
      if (view === 'campaigns') { this.activeCampaignId = null; return; }
      this.loadChannels();
      this.ensureSectionTreeLoaded(true);
      if (same && this.activeBoard === view) { this.loadCampaignLeadsPage(this.boards[view], 1); return; }
      this.openCampaign(this.boards[view].id);
    },
    // وقتی پنجرهٔ یک کمپین روی مراکز باز و بسته می‌شود، کاربر به همان جدول برمی‌گردد.
    baseCampaignId() { return this.boards[this.mainView]?.id ?? null; },
    async loadBoardCounts() {
      if (!this.can('followups.view')) return;
      try {
        const { data } = await axios.get('/api/followups/board/counts');
        this.applyBoardBadges(data?.badges);
      } catch (error) {
        console.warn('شمارنده‌های پیگیری دریافت نشد.', error);
      }
    },
    applyBoardBadges(badges) {
      if (!badges) return;
      const changed = JSON.stringify(badges) !== JSON.stringify(this.boardBadges);
      this.boardBadges = badges;
      if (changed) window.dispatchEvent(new CustomEvent('app:followup-badges', { detail: badges }));
    },
    applyBoardInfo(view, data) {
      const info = this.boardInfo[view];
      if (data.types) info.types = data.types;
      if (data.type_counts) info.counts = data.type_counts;
      if (data.due_today !== undefined) info.dueToday = Number(data.due_today) || 0;
      this.applyBoardBadges(data.badges);
    },
    setBoardType(type) {
      this.boardType = type;
      this.loadCampaignLeadsPage(this.activeCampaign, 1);
    },
    toggleBoardDueToday() {
      this.boardDueToday = !this.boardDueToday;
      this.loadCampaignLeadsPage(this.activeCampaign, 1);
    },
    // همان قاعدهٔ سرور: تاریخ گذشته و بدون نوبت ⇒ عدم پیگیری، بقیه ⇒ مراکز.
    rowBelongsToBoard(view, row) {
      const due = this.normalizeDateValue(row?.followUpDate);
      const overdue = Boolean(due && due < this.getTodayString() && !row.appointmentRegistered);
      return view === 'missed' ? overdue : !overdue;
    },
    /** ردیفی که جایش عوض شده بعد از ذخیره از جدول می‌رود، ولی نه تا وقتی کاربر هنوز روی همان ردیف است. */
    pruneBoardRows() {
      const board = this.boards[this.activeBoard];
      if (!board) return;
      const key = this.campaignStorageKey(board);
      const dirty = new Set(this.getDirtyLeadsForCampaign(board).upserts.map(row => String(row._localId)));
      const server = new Set((this.campaignServerRows[key] || []).map(row => String(row._localId)));
      const gone = new Set(board.rows
        .filter(row => server.has(String(row._localId)) && !dirty.has(String(row._localId))
          && String(row._localId) !== this.selectedFollowupRowId && !this.rowBelongsToBoard(board._board, row))
        .map(row => String(row._localId)));
      if (!gone.size) return;
      this.runWithAutosaveSuspended(() => {
        board.rows = board.rows.filter(row => !gone.has(String(row._localId)));
        this.campaignServerRows[key] = this.campaignServerRows[key].filter(row => !gone.has(String(row._localId)));
        if (board._leadsMeta) board._leadsMeta = { ...board._leadsMeta, total: Math.max(0, Number(board._leadsMeta.total || 0) - gone.size) };
        this.markCampaignPersisted(board);
      });
    },
    // شناسهٔ واقعی ردیف در کمپین خودش (در مراکز، ردیف‌های چند کمپین کنار هم هستند).
    rowRef(row) {
      if (!this.activeBoard) return { campaignId: this.activeCampaign?.id, rowId: String(row?._localId ?? '') };
      return { campaignId: row?._campaignId || null, rowId: String(row?._localId ?? '').replace(/^\d+~/, '') };
    },
    openRowCampaign(row) {
      if (row.centerType !== 'campaign') return;
      const { campaignId, rowId } = this.rowRef(row);
      if (this.findCampaign(campaignId)) this.openCampaign(campaignId, rowId);
    },
    addBoardRow() {
      this.rowCount = 1;
      this.addMultipleRowsToActive();
    },
    async distributeBoardRows() {
      const board = this.activeCampaign;
      if (!board?._board) return;
      this.autoAssignSaving = true;
      this.autoAssignError = '';
      try {
        await this.flushPendingCampaignSave(board);
        const { data } = await axios.post(`/api/followups/board/${board._board}/distribute`, this.activeLeadsQueryParams(1));
        this.autoAssignPanelOpen = false;
        this.notify(data.assigned ? `${Number(data.assigned).toLocaleString('fa-IR')} ردیف بین مشاوران تقسیم شد.` : 'ردیف بدون مشاوری در این فهرست نیست.', data.assigned ? 'success' : 'info');
        await this.loadCampaignLeadsPage(board, 1);
      } catch (error) {
        this.autoAssignError = error.response?.data?.message || 'تقسیم ردیف‌ها انجام نشد.';
      } finally {
        this.autoAssignSaving = false;
      }
    },

    can(permission) {
      return this.permissions.includes(permission);
    },
    colVisible(key) {
      return this.followupColumnLevels[key] !== 'none';
    },
    // ویرایش ستون: ویرایش کلی جدول + ویرایش همان ستون؛ ردیف تازه (هنوز ذخیره‌نشده) با «افزودن ردیف» هم پر می‌شود.
    colEditable(key, row = null) {
      if (this.followupColumnLevels[key] !== 'edit') return false;
      if (this.can('followups.update')) return true;
      return Boolean(row && !row._serverPersisted && String(row._localId || '').startsWith('new-') && this.canAddFollowupRows);
    },
    // دیالوگ‌های مرورگر (confirm/alert) را کاربر می‌تواند با «جلوگیری از دیالوگ‌های بیشتر» برای همیشه خاموش کند
    // و بعد از آن confirm بی‌صدا «نه» برمی‌گرداند و حذف کار نمی‌کند؛ پس از دیالوگ خود برنامه استفاده می‌شود.
    async confirmDanger(title, text, confirmButtonText = "بله") {
      const result = await Swal.fire({
        icon: "warning",
        title,
        text,
        showCancelButton: true,
        confirmButtonText,
        cancelButtonText: "انصراف",
        confirmButtonColor: "#dc2626",
        reverseButtons: true,
        focusCancel: true,
      });
      return result.isConfirmed;
    },

    notify(text, icon = "warning") {
      Swal.fire({ icon, text, confirmButtonText: "باشه" });
    },

    displayPatientPhone(value, row = null) {
      const text = String(value || "").trim();
      if (!text) return "";
      if (this.canViewCampaignPhone(row) || text.includes("•") || text.includes("*")) return text;
      const digits = text.replace(/\D/g, "");
      if (digits.length <= 4) return "••••";
      return `${digits.slice(0, 3)}••••${digits.slice(-2)}`;
    },

    // محدودیت «شماره فقط برای مشاور همان ردیف» روی سرور اعمال می‌شود: شماره‌ای که مال این کاربر
    // نیست از سرور ماسک‌شده می‌رسد. شماره‌ای که خود کاربر الان وارد کرده باید قابل ویرایش بماند.
    canViewCampaignPhone() {
      return this.canViewPatientPhone;
    },

    isMaskedPhone(value) {
      const text = String(value || "");
      return text.includes("•") || text.includes("*");
    },

    async loadFollowupPhoneVisibilitySetting() {
      try {
        const { data } = await axios.get('/api/settings');
        this.followupConsultantPhoneRestricted = Boolean(data.followup_consultant_phone_restricted);
      } catch { this.followupConsultantPhoneRestricted = false; }
    },

    followupHistoryRows(row) {
      if (!row) return [];
      const patientId = String(row.patient_id || row.patientId || (!row._localId ? row.id : '') || '').trim();
      const fileNumber = this.normalizeFollowupLookup(row.file_number || row.fileNumber);
      const phone = this.normalizePhoneLookup(row.phone);
      const name = this.normalizeFollowupLookup(row.fullName);
      if (!patientId && !fileNumber && phone.length < 7 && name.length < 2) return [];

      const currentId = String(row._localId || "");
      const rows = [];
      this.campaigns.forEach(campaign => {
        (campaign.rows || []).forEach(item => {
          const itemPatientId = String(item.patient_id || item.patientId || '').trim();
          const itemFileNumber = this.normalizeFollowupLookup(item.file_number || item.fileNumber);
          const itemPhone = this.normalizePhoneLookup(item.phone);
          const samePatient = patientId && itemPatientId && itemPatientId === patientId;
          const sameFileNumber = fileNumber && itemFileNumber && itemFileNumber === fileNumber;
          const samePhone = phone.length >= 7 && itemPhone.length >= 7 && itemPhone === phone;
          const itemHasStrongIdentity = Boolean(itemPatientId || itemFileNumber || itemPhone.length >= 7);
          const sameLegacyName = name.length >= 2
            && !itemHasStrongIdentity
            && this.normalizeFollowupLookup(item.fullName) === name;
          if (!samePatient && !sameFileNumber && !samePhone && !sameLegacyName) return;
          rows.push({
            ...item,
            rowId: item._localId,
            campaignId: campaign.id,
            campaignTitle: campaign.title || "کمپین بدون عنوان",
            campaignDate: campaign.date || "",
            campaignStatus: campaign.campaignStatus || "",
            source: item.source || campaign.sourceName || campaign.source || "",
            isCurrent: String(item._localId || "") === currentId,
          });
        });
      });

      return rows.sort((a, b) => {
        const aDate = a.contactDate || a.followUpDate || a.campaignDate || "";
        const bDate = b.contactDate || b.followUpDate || b.campaignDate || "";
        return String(bDate).localeCompare(String(aDate)) || Number(b.campaignId || 0) - Number(a.campaignId || 0);
      });
    },

    // شمارش سابقه از کش سبک؛ هنگام تایپ دوباره همهٔ کمپین‌ها را نمی‌گردد.
    followupHistoryCount(row) {
      if (!row?._localId) return 0;
      if (this.activeBoard && row.historyCount) return row.historyCount;
      return this.followupHistoryCountCache[row._localId] || 0;
    },

    refreshFollowupHistoryCounts(rows = null) {
      const targets = Array.isArray(rows) ? rows : this.activeFilteredRows;
      if (!targets.length) return;
      const cache = { ...this.followupHistoryCountCache };
      for (const row of targets) {
        if (!row?._localId) continue;
        cache[row._localId] = this.followupHistoryRows(row).length;
      }
      this.followupHistoryCountCache = cache;
    },

    markCampaignInputActive() {
      this.campaignInputActive = true;
      clearTimeout(this.endCampaignInputTimer);
      this.endCampaignInputTimer = setTimeout(() => {
        this.campaignInputActive = false;
        this.debouncedSaveLocal?.();
      }, 700);
    },

    async openFollowupHistory(row) {
      if (this.activeBoard) {
        try {
          const { data } = await axios.get('/api/followups/board/history', { params: { row_id: String(row._localId) } });
          this.boardHistoryRows = data?.rows || [];
          this.activeHistoryRow = row;
          this.historyModalOpen = true;
        } catch (error) {
          this.notify(error.response?.data?.message || 'دریافت سابقه انجام نشد.', 'error');
        }
        return;
      }
      this.refreshFollowupHistoryCounts([row]);
      const rows = this.followupHistoryRows(row);
      if (rows.length <= 1) return;
      this.activeHistoryRow = row;
      this.historyModalOpen = true;
    },

    closeFollowupHistory() {
      this.historyModalOpen = false;
      this.activeHistoryRow = null;
      this.boardHistoryRows = null;
    },


    consultantResource(name) { return findResourceByName(this.staffOptions, name); },
    consultantAvatar(name) { return avatarUrl(this.consultantResource(name)); },
    consultantInitial(name) { return avatarInitial(this.consultantResource(name) || { name }); },
    // «مشاهدهٔ عکس مراجعه‌کننده در پیش‌نمایش‌ها» مجوز مستقل دارد؛ بدون آن فقط حرف اول نام دیده می‌شود.
    patientAvatar(row) { return this.can('followups.photo_preview') ? avatarUrl(row) : ''; },
    patientInitial(row) { return avatarInitial(row); },
    // مثل نوبت‌دهی جدولی: برای پیش‌نمایش هاور ترجیح با عکس اصلی است.
    patientPreviewUrl(row) {
      if (!this.can('followups.photo_preview')) return '';
      const original = row?.profile_photo_url || row?.profilePhotoUrl || '';
      if (original) return avatarUrl({ profile_photo_url: original });
      return this.patientAvatar(row);
    },
    normalizeCustomerLevel(level) {
      const value = String(level || '').trim().toLowerCase();
      return ['problematic', 'blue', 'silver', 'gold'].includes(value) ? value : 'silver';
    },
    showAvatarPreview(event, url, level = 'silver') {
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
    followupRowHasPatient(row) { return Boolean(row?.patient_id || row?.patientId); },
    patientAvatarClass(row) {
      if (!this.followupRowHasPatient(row)) return 'level-none';
      const level = String(row?.customer_level || row?.customerLevel || 'silver').trim().toLowerCase();
      return ['silver', 'blue', 'gold', 'problematic'].includes(level) ? `level-${level}` : 'level-silver';
    },
    openFollowupPatientProfile(row) {
      const patientId = row?.patient_id || row?.patientId;
      const fileNumber = String(row?.file_number || row?.fileNumber || '').trim();
      const phone = String(row?.phone || '').trim();
      if (!patientId || (!fileNumber && !phone)) return;

      const url = new URL(window.location.href);
      url.search = '';
      url.hash = '';
      url.searchParams.set('openPatientProfile', '1');
      if (fileNumber) url.searchParams.set('file_number', fileNumber);
      if (phone) url.searchParams.set('phone', phone);
      window.open(url.toString(), '_blank', 'noopener,noreferrer');
    },
    closeFollowupPatientProfile() {
      this.followupProfileModalOpen = false;
      this.followupProfileLoading = false;
      this.followupProfileError = '';
      this.followupProfile = null;
    },
    followupNotesForRow(row) {
      const clone = { ...(row || {}), notes: Array.isArray(row?.notes) ? row.notes.map(note => ({ ...note })) : row?.notes };
      return normalizeFollowupRowNotes(clone).notes || [];
    },
    latestFollowupDescription(row) {
      return followupLatestDescription(row);
    },
    truncateFollowupDescription(row) {
      return truncateFollowupNote(this.latestFollowupDescription(row));
    },
    followupNotesCount(row) {
      return this.followupNotesForRow(row).length;
    },
    currentFollowupAuthor() {
      return String(this.currentUser?.name || this.currentUser?.nickname || '').trim();
    },
    formatDateTimeFa(value) {
      const raw = String(value || '').trim();
      if (!raw) return '—';
      const parsed = moment(raw);
      return parsed.isValid() ? parsed.format('jYYYY/jMM/jDD HH:mm') : raw;
    },
    scrollDescriptionNotesToEnd() {
      this.$nextTick(() => {
        const thread = this.$refs.descriptionNotesThread;
        if (thread) thread.scrollTop = thread.scrollHeight;
      });
    },
    openDescriptionModal(row, readonly = false) {
      normalizeFollowupRowNotes(row);
      this.activeDescriptionRow = row;
      this.descriptionModalReadonly = readonly || !this.colEditable('description', row);
      this.descriptionNotesDraft = this.followupNotesForRow(row).map(note => ({ ...note }));
      this.descriptionEditingNoteId = null;
      this.descriptionEditText = '';
      this.descriptionNewNoteText = '';
      this.descriptionModalOpen = true;
      this.scrollDescriptionNotesToEnd();
    },
    closeDescriptionModal() {
      if (!this.descriptionModalReadonly) {
        if (this.descriptionEditingNoteId) {
          const editing = this.descriptionNotesDraft.find(note => note.id === this.descriptionEditingNoteId);
          if (editing && String(this.descriptionEditText || '').trim()) this.applyEditDescriptionNote(editing);
          else this.cancelEditDescriptionNote();
        }
        if (String(this.descriptionNewNoteText || '').trim()) this.addDescriptionNote();
      }
      this.descriptionModalOpen = false;
      this.activeDescriptionRow = null;
      this.descriptionNotesDraft = [];
      this.descriptionEditingNoteId = null;
      this.descriptionEditText = '';
      this.descriptionNewNoteText = '';
    },
    persistDescriptionNotes() {
      if (!this.activeDescriptionRow) return;
      const notes = this.descriptionNotesDraft
        .map(note => ({ ...note, text: String(note.text || '').trim() }))
        .filter(note => note.text);
      this.descriptionNotesDraft = notes.map(note => ({ ...note }));
      this.activeDescriptionRow.notes = notes.map(note => ({ ...note }));
      this.activeDescriptionRow.description = latestFollowupNoteText(notes);
      this.debouncedSaveLocal?.();
    },
    startEditDescriptionNote(note) {
      this.descriptionEditingNoteId = note.id;
      this.descriptionEditText = note.text || '';
    },
    cancelEditDescriptionNote() {
      this.descriptionEditingNoteId = null;
      this.descriptionEditText = '';
    },
    applyEditDescriptionNote(note) {
      const text = String(this.descriptionEditText || '').trim();
      if (!text) {
        this.notify('متن یادداشت خالی است.');
        return;
      }
      note.text = text;
      note.updated_at = new Date().toISOString();
      if (!note.author) note.author = this.currentFollowupAuthor() || null;
      this.cancelEditDescriptionNote();
      this.persistDescriptionNotes();
    },
    addDescriptionNote() {
      const text = String(this.descriptionNewNoteText || '').trim();
      if (!text) return;
      this.descriptionNotesDraft.push(createFollowupNote(text, this.currentFollowupAuthor()));
      this.descriptionNewNoteText = '';
      this.persistDescriptionNotes();
      this.scrollDescriptionNotesToEnd();
    },

    applyAppointmentResult(result) {
      const followup = result?.followup;
      if (!followup?.campaignId || !followup?.rowId) return;
      const board = Object.values(this.boards).find(item => item.id === String(followup.campaignId));
      if (board) {
        if (this._bookedResult === result) return;
        this._bookedResult = result;
        this.markRowBooked(result).then(() => this.setMainView(board._board));
        return;
      }
      // اگر کمپین‌ها هنوز از سرور نرسیده‌اند، دادهٔ سرور این علامت را رونویسی می‌کند؛ پس صبر می‌کنیم.
      if (this.campaignsLoadingFromServer) {
        this.pendingAppointmentResult = result;
        return;
      }
      let campaign = this.campaigns.find(item => String(item.id) === String(followup.campaignId));
      let row = campaign?.rows?.find(item => String(item._localId) === String(followup.rowId));
      // در کمپین صفحه‌بندی‌شده معمولاً ردیف هنوز در مرورگر نیست؛ سرور همان ردیف را علامت می‌زند.
      if (!row && campaign?._serverPersisted && campaign._rowsMode !== '') {
        if (this._bookedResult === result) return;
        this._bookedResult = result;
        this.markRowBooked(result).then(() => this.openCampaign(campaign.id, followup.rowId));
        return;
      }
      // برای ردیف‌های قدیمی که شناسهٔ محلی‌شان هنگام بارگذاری دوباره ساخته شده است.
      if (!row) {
        const phone = this.normalizePhoneLookup(followup.phone || result.phone);
        const name = this.normalizeFollowupLookup(followup.fullName || result.patientName);
        for (const candidate of this.campaigns) {
          const match = (candidate.rows || []).find(item => {
            const rowPhone = this.normalizePhoneLookup(item.phone);
            const rowName = this.normalizeFollowupLookup(item.fullName);
            return (phone && rowPhone === phone) || (name && rowName === name);
          });
          if (match) { campaign = candidate; row = match; break; }
        }
      }
      if (!row) return;
      row.appointmentRegistered = true;
      row.appointmentId = result.appointmentId || null;
      row.appointmentDate = result.date || "";
      row.appointmentTime = result.time || "";
      row.appointmentPatientName = result.patientName || row.fullName || "";
      row.fullName = row.fullName || result.patientName || "";
      row.phone = row.phone || result.phone || "";
      row.interest = "ok";
      row.status = row.status || "پاسخ داد";
      this.activeCampaignId = campaign.id;
      this.campaignSearch = "";
      this.campaignSearchDraft = "";
      this.activeFilter = null;
      this.filterAnchorEl = null;
      this.filterMenuStyle = {};
      this.saveCampaignsToLocal();
      this.debouncedSaveLocal?.();
    },

    async markRowBooked(result) {
      const { followup } = result;
      try {
        await axios.post('/api/followups/board/booked', {
          campaign_id: Number(followup.campaignId) || null,
          row_id: String(followup.rowId),
          appointment_id: result.appointmentId || null,
          date: result.date || null,
          time: result.time || null,
          patient_name: result.patientName || null,
          phone: this.isMaskedPhone(result.phone) ? null : (result.phone || null),
        });
      } catch (error) {
        this.notify(error.response?.data?.message || 'نوبت ثبت شد، ولی علامت «نوبت ثبت شده» روی ردیف پیگیری ننشست.', 'error');
      }
    },

    // از «سرنخ‌ها»: همان ردیف داخل کمپین خودش باز و پررنگ می‌شود.
    openRequestedLead(request) {
      const { campaignId, localId, general, missed, name } = request.lead;
      if (this._openedLeadRequest === request.requestedAt) return;
      if (general) {
        // «پیگیری کلی» کمپین جدا ندارد و ردیفش در جدول مراکز یا عدم پیگیری است.
        const view = [missed ? 'missed' : 'centers', 'centers', 'missed'].find(key => this.availableViews.some(item => item.key === key));
        if (!view) return;
        this._openedLeadRequest = request.requestedAt;
        this.mainView = view;
        sessionStorage.setItem('followups_view', view);
        this.boardType = 'all';
        this.boardDueToday = false;
        this.openCampaign(this.boards[view].id, localId);
        this.campaignSearchDraft = this.campaignSearch = name || '';
        return;
      }
      // تا رسیدن فهرست سرور صبر می‌شود (وگرنه جای کمپینِ بازشده عوض و جدولش خالی می‌شود)؛ پس از دریافت، همین درخواست دوباره اجرا می‌شود.
      if (!this._campaignsLoadedOnce || this.campaignsLoadingFromServer) return;
      if (!this.findCampaign(campaignId)) {
        this._openedLeadRequest = request.requestedAt;
        this.notify('این کمپین پیدا نشد؛ ممکن است حذف یا آرشیو شده باشد.');
        return;
      }
      this._openedLeadRequest = request.requestedAt;
      if (this.availableViews.some(item => item.key === 'campaigns')) {
        this.mainView = 'campaigns';
        sessionStorage.setItem('followups_view', 'campaigns');
      }
      this.openCampaign(campaignId, localId);
    },

    openRequestedFollowups(request) {
      if (request.lead) { this.$nextTick(() => this.openRequestedLead(request)); return; }
      const rows = this.followupHistoryRows(request);
      if (!rows.length) {
        if (this.campaignsLoadingFromServer) return;
        this.showDateReportModal = true;
        this.reportFilterTab = "customers";
        this.reportSearch = request.phone || request.fullName || "";
        this.reportSearchDraft = this.reportSearch;
        return;
      }

      this.showDateReportModal = false;
      this.activeCampaignId = this.baseCampaignId();
      this.activeHistoryRow = {
        ...request,
        patient_id: request.patient_id || request.patientId || request.id || '',
        file_number: request.file_number || request.fileNumber || '',
        fullName: request.fullName || rows[0]?.fullName || '',
        phone: request.phone || rows[0]?.phone || '',
      };
      this.historyModalOpen = true;
    },

    findFollowupMatch(terms) {
      for (const campaign of this.campaigns) {
        const row = (campaign.rows || []).find(item => this.followupRowMatches(item, terms));
        if (row) return { campaign, row };
      }
      return null;
    },

    followupRowMatches(row, terms) {
      const searchable = this.normalizeFollowupLookup([
        row.fullName,
        row.phone,
        row.consultant,
        followupNotesSearchText(row),
        row.source,
      ].filter(Boolean).join(" "));
      return terms.some(term => searchable.includes(term));
    },

    normalizeFollowupLookup(value) {
      return String(value || "")
        .replace(/[۰-۹]/g, char => String("۰۱۲۳۴۵۶۷۸۹".indexOf(char)))
        .replace(/[٠-٩]/g, char => String("٠١٢٣٤٥٦٧٨٩".indexOf(char)))
        .replace(/\s+/g, " ")
        .trim()
        .toLowerCase();
    },

    normalizePhoneLookup(value) {
      return this.normalizeFollowupLookup(value).replace(/\D/g, "");
    },

    // همهٔ ردیف‌های هم‌شماره در همین کمپین (نه فقط یکی/آخرین) هایلایت می‌شوند.
    isDuplicatePhoneInCampaign(row) {
      if (!this.duplicatePhoneWarningsEnabled || !this.activeCampaign) return false;
      const key = this.duplicatePhoneKey(row);
      return Boolean(key) && this.activeCampaignDuplicatePhoneKeys.has(key);
    },

    duplicatePhonePeers(row) {
      if (!this.isDuplicatePhoneInCampaign(row)) return [];
      const key = this.duplicatePhoneKey(row);
      return (this.activeCampaign.rows || []).filter(item => {
        if (!item || item === row || item._localId === row?._localId) return false;
        return this.duplicatePhoneKey(item) === key;
      });
    },

    duplicatePhoneKey(row) {
      const key = this.followupPhoneKey(row?.phone);
      if (key.length < 7) return "";
      return this.activeBoard ? `${row.centerType || ''}|${row._campaignId || ''}|${key}` : key;
    },

    duplicatePhoneInfo(row) {
      const peers = this.duplicatePhonePeers(row);
      if (!peers.length) return null;
      return { campaign: this.activeCampaign, row: peers[0], peers };
    },

    duplicatePhoneTitle(row) {
      const peers = this.duplicatePhonePeers(row);
      if (!peers.length) return "";
      const names = peers
        .map(item => String(item.fullName || "").trim() || "بدون نام")
        .slice(0, 3);
      const more = peers.length > 3 ? ` و ${peers.length - 3} مورد دیگر` : "";
      return `شماره تکراری در همین ${this.activeBoard ? 'نوع پیگیری' : 'کمپین'} (${peers.length + 1} ردیف): ${names.join("، ")}${more} — فقط هشدار؛ ویرایش آزاد است`;
    },

    lookupPatientByPhone(row) {
      const key = row._localId;
      clearTimeout(this.patientLookupTimers[key]);
      const phone = String(row.phone || "").replace(/\D/g, "");
      if (phone.length < 10) return;
      this.patientLookupTimers[key] = setTimeout(() => this.fillPatientByPhone(row), 350);
    },

    // عکس بزرگ (مثل عکس گوشی) قبل از ارسال کوچک و فشرده می‌شود تا محدودیت حجم سرور رد نشود.
    async compressBannerImage(file) {
      const maxBytes = 1.5 * 1024 * 1024;
      if (file.type === "image/gif") return file;
      let bitmap;
      try {
        bitmap = await createImageBitmap(file);
      } catch {
        bitmap = await new Promise((resolve, reject) => {
          const url = URL.createObjectURL(file);
          const image = new Image();
          image.onload = () => { URL.revokeObjectURL(url); resolve(image); };
          image.onerror = () => { URL.revokeObjectURL(url); reject(new Error("unreadable")); };
          image.src = url;
        });
      }
      const width = bitmap.width || bitmap.naturalWidth;
      const height = bitmap.height || bitmap.naturalHeight;
      const scale = Math.min(1, 1920 / Math.max(width, height));
      if (scale === 1 && file.size <= maxBytes && ["image/jpeg", "image/png", "image/webp"].includes(file.type)) return file;

      const canvas = document.createElement("canvas");
      canvas.width = Math.max(1, Math.round(width * scale));
      canvas.height = Math.max(1, Math.round(height * scale));
      const context = canvas.getContext("2d");
      context.fillStyle = "#ffffff";
      context.fillRect(0, 0, canvas.width, canvas.height);
      context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      bitmap.close?.();

      let blob = null;
      for (const quality of [0.86, 0.78, 0.7, 0.6, 0.5]) {
        blob = await new Promise(resolve => canvas.toBlob(resolve, "image/jpeg", quality));
        if (blob && blob.size <= maxBytes) break;
      }
      if (!blob) throw new Error("compress");
      const name = String(file.name || "banner").replace(/\.[^.]+$/, "") + ".jpg";
      return new File([blob], name, { type: "image/jpeg" });
    },

    // هر بنر به‌صورت فایل روی سرور ذخیره می‌شود و فقط نشانی آن داخل کمپین می‌ماند.
    async filesToCampaignBanners(files) {
      this.bannerUploadError = "";
      const selectedFiles = Array.from(files || []);
      if (selectedFiles.some(file => !String(file.type || "").startsWith("image/"))) {
        this.bannerUploadError = "فقط فایل تصویری را می‌توان به‌عنوان بنر انتخاب کرد.";
        return [];
      }

      const banners = [];
      const failed = [];
      for (const file of selectedFiles) {
        try {
          const image = await this.compressBannerImage(file);
          const form = new FormData();
          form.append("image", image);
          const { data } = await axios.post("/api/campaigns/banners", form);
          banners.push({
            id: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
            name: file.name || data.name || "بنر کمپین",
            data: data.url,
          });
        } catch (error) {
          console.error("Campaign banner upload error", error);
          const message = error.response?.data?.errors?.image?.[0] || error.response?.data?.message || "";
          failed.push(`«${file.name}»${message ? `: ${message}` : ""}`);
        }
      }
      if (failed.length) this.bannerUploadError = `بارگذاری این بنرها انجام نشد: ${failed.join("، ")}`;
      return banners;
    },

    async handleCampaignAttachment(event) {
      if (!event.target.files?.length) return;
      this.bannerUploadLoading = true;
      try {
        const banners = await this.filesToCampaignBanners(event.target.files);
        if (banners.length) {
          this.newCampaign.banners.push(...banners);
          this.newCampaign.attachmentName = this.newCampaign.banners[0]?.name || "";
          this.newCampaign.attachmentData = this.newCampaign.banners[0]?.data || "";
        }
      } finally {
        this.bannerUploadLoading = false;
        event.target.value = "";
      }
    },

    campaignBanners(campaign) {
      if (!campaign) return [];
      if (Array.isArray(campaign.banners)) return campaign.banners;
      if (campaign.attachmentData) {
        return [{
          id: `legacy-${campaign.id}`,
          name: campaign.attachmentName || "بنر کمپین",
          data: campaign.attachmentData,
        }];
      }
      return [];
    },

    openBannerGallery(campaign) {
      this.bannerUploadError = "";
      this.bannerGalleryCampaignId = campaign.id;
    },

    closeBannerGallery() {
      this.bannerGalleryCampaignId = null;
    },

    async handleGalleryBannerUpload(event) {
      if (!event.target.files?.length) return;
      this.bannerUploadLoading = true;
      try {
        const campaign = this.bannerGalleryCampaign;
        const banners = await this.filesToCampaignBanners(event.target.files);
        if (banners.length && campaign) {
          if (!Array.isArray(campaign.banners)) {
            campaign.banners = [...this.campaignBanners(campaign)];
          }
          const list = campaign.banners;
          list.push(...banners);
          campaign.attachmentName = list[0]?.name || "";
          campaign.attachmentData = list[0]?.data || "";
          this.saveCampaignsToLocal();
          if (campaign._serverPersisted) {
            try {
              await this.putCampaign(campaign);
              this.saveCampaignsToLocal();
            } catch (error) {
              if (error.response?.status !== 409) {
                campaign.banners = list.filter(banner => !banners.includes(banner));
                campaign.attachmentName = campaign.banners[0]?.name || "";
                campaign.attachmentData = campaign.banners[0]?.data || "";
                this.saveCampaignsToLocal();
                this.bannerUploadError = error.response?.data?.message || "بنر بارگذاری شد ولی ذخیرهٔ آن در کمپین انجام نشد؛ دوباره تلاش کنید.";
              }
            }
          }
        }
      } finally {
        this.bannerUploadLoading = false;
        event.target.value = "";
      }
    },

    removeCampaignBanner(index) {
      if (!this.bannerGalleryCampaign) return;
      if (!Array.isArray(this.bannerGalleryCampaign.banners)) {
        this.bannerGalleryCampaign.banners = [...this.campaignBanners(this.bannerGalleryCampaign)];
      }
      const banners = this.bannerGalleryCampaign.banners;
      banners.splice(index, 1);
      const first = banners[0] || null;
      this.bannerGalleryCampaign.attachmentName = first?.name || "";
      this.bannerGalleryCampaign.attachmentData = first?.data || "";
      this.saveCampaignsToLocal();
    },

    campaignNumber(campaign) { return this.campaigns.indexOf(campaign) + 1; },
    campaignStatusClass(status) { return `campaign-status-${status || "active"}`; },
    campaignStatusLabel(status) { return ({ active:'فعال', paused:'متوقف', finished:'پایان‌یافته', archived:'آرشیو شده' })[status || 'active'] || status; },
    campaignQualityLabel(campaign) {
      const score = Number(this.calculateCampaignScore(campaign) || 0);
      if (score >= 75) return 'عالی';
      if (score >= 50) return 'خوب';
      if (score >= 25) return 'متوسط';
      return 'ضعیف';
    },
    resetAdvancedReportFilters() {
      this.reportDateFrom = '';
      this.reportDateTo = '';
      this.reportSearch = '';
      this.reportSearchDraft = '';
      this.reportCampaignSources = [];
      this.reportCampaignQualities = [];
      this.reportCostMin = '';
      this.reportCostMax = '';
      this.selectedReportFilters = { gender:[], consultant:[], source:[], status:[], interest:[], reason:[] };
      this.reportCustomersPage = 1;
      if (this.reportFilterTab === 'customers') this.queueReportCustomersReload();
    },

    onCampaignSearchInput() {
      this.markCampaignInputActive();
      this.applyDebouncedCampaignSearch?.();
    },

    onReportSearchInput() {
      this.applyDebouncedReportSearch?.();
    },

    isFollowupRowEditorsActive(row) {
      return Boolean(row?._localId) && this.selectedFollowupRowId === String(row._localId);
    },

    reportInterestLabel(value) {
      const key = String(value ?? '');
      if (!key) return '—';
      const match = this.interestFilterOptions().find((item) => item.value === key);
      return match?.label || key;
    },
    isCampaignArchived(campaign) {
      const status = String(campaign?.campaignStatus || '').trim().toLowerCase();
      return ['archived', 'archive', 'آرشیو', 'آرشیو شده', 'آرشیوشده'].includes(status);
    },
    isGeneralFollowupCampaign(campaign) {
      return Boolean(campaign?.isGeneralFollowup);
    },
    // نام کمپین برای تشخیص تکراری: فاصله‌های اضافه حذف می‌شود و ی/ک عربی و فارسی یکی حساب می‌شوند.
    normalizeCampaignNameKey(campaignOrTitle) {
      const raw = typeof campaignOrTitle === 'string'
        ? campaignOrTitle
        : (campaignOrTitle?.title || campaignOrTitle?.name || '');
      return String(raw)
        .replace(/ي/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/\u200c/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    },
    campaignDedupeScore(campaign) {
      const persisted = campaign?._serverPersisted ? 0 : 1;
      const id = Number(campaign?.id);
      return {
        persisted,
        id: Number.isFinite(id) ? id : Number.MAX_SAFE_INTEGER,
      };
    },
    campaignBeatsDuplicate(candidate, incumbent) {
      const next = this.campaignDedupeScore(candidate);
      const current = this.campaignDedupeScore(incumbent);
      if (next.persisted !== current.persisted) return next.persisted < current.persisted;
      return next.id < current.id;
    },
    // از هر نام فقط کمپین اصلی می‌ماند: اول ذخیره‌شده روی سرور، بعد کوچک‌ترین id. ردیف دیتابیس حذف نمی‌شود.
    dedupeCampaignsByName(campaigns) {
      const kept = [];
      const indexByName = new Map();
      (Array.isArray(campaigns) ? campaigns : []).forEach((campaign) => {
        if (!campaign) return;
        if (this.isGeneralFollowupCampaign(campaign)) {
          kept.push(campaign);
          return;
        }
        const key = this.normalizeCampaignNameKey(campaign);
        if (!key) {
          kept.push(campaign);
          return;
        }
        if (!indexByName.has(key)) {
          indexByName.set(key, kept.length);
          kept.push(campaign);
          return;
        }
        const index = indexByName.get(key);
        if (this.campaignBeatsDuplicate(campaign, kept[index])) kept[index] = campaign;
      });
      return kept;
    },
    applyCampaignNameDedupe() {
      this.campaigns = this.dedupeCampaignsByName(this.campaigns);
    },
    campaignNameTaken(title, exceptId = null) {
      const key = this.normalizeCampaignNameKey(title);
      if (!key) return false;
      return this.campaigns.some((campaign) => {
        if (!campaign || this.isGeneralFollowupCampaign(campaign)) return false;
        if (exceptId != null && String(campaign.id) === String(exceptId)) return false;
        return this.normalizeCampaignNameKey(campaign) === key;
      });
    },
    toggleArchivedView() {
      this.showArchived = !this.showArchived;
      this.$nextTick(() => {
        document.querySelector('.archive-view-banner, .campaign-grid')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    },
    toggleCampaignArchive(campaign) {
      campaign.campaignStatus = this.isCampaignArchived(campaign) ? 'active' : 'archived';
    },
    toggleCampaignPin(campaign) {
      campaign.pinned = !campaign.pinned;
    },
    campaignCpl(campaign) {
      const leads = this.getLeadCount(campaign);
      return leads ? Math.round(this.moneyToNumber(campaign.cost) / leads) : "";
    },

    async openCreateCampaignModal() {
      this.bannerUploadError = "";
      this.editingCampaignId = null;
      this.newCampaign = this.emptyCampaignForm();
      this.campaignFormError = "";
      this.campaignDateError = "";
      this.showCampaignModal = true;
      await this.loadChannels();
    },

    async openEditCampaignModal(campaign) {
      this.bannerUploadError = "";
      if (!campaign || this.isGeneralFollowupCampaign(campaign)) return;
      this.editingCampaignId = campaign.id;
      const banners = Array.isArray(campaign.banners) && campaign.banners.length
        ? campaign.banners
        : campaign.attachmentData
          ? [{ id: `legacy-${campaign.id}`, name: campaign.attachmentName || 'بنر کمپین', data: campaign.attachmentData }]
          : [];
      this.newCampaign = {
        title: campaign.title || '',
        source: campaign.source || '',
        sourceName: campaign.sourceName || '',
        date: campaign.date || '',
        cost: campaign.cost ?? '',
        description: campaign.description || '',
        attachmentName: campaign.attachmentName || '',
        attachmentData: campaign.attachmentData || '',
        banners: banners.map(banner => ({ ...banner })),
      };
      this.campaignFormError = '';
      this.campaignDateError = '';
      this.showCampaignModal = true;
      await this.loadChannels();
    },

    emptyCampaignForm() {
      return { title: '', source: '', sourceName: '', date: '', cost: '', description: '', attachmentName: '', attachmentData: '', banners: [] };
    },

    closeCampaignForm() {
      this.bannerUploadError = "";
      if (this.campaignFormSaving) return;
      this.showCampaignModal = false;
      this.editingCampaignId = null;
      this.newCampaign = this.emptyCampaignForm();
      this.campaignFormError = '';
      this.campaignDateError = '';
    },

    removeCampaignFormBanner(index) {
      this.newCampaign.banners.splice(index, 1);
      const first = this.newCampaign.banners[0] || null;
      this.newCampaign.attachmentName = first?.name || '';
      this.newCampaign.attachmentData = first?.data || '';
    },

    async fillPatientByPhone(row) {

      const phone = (row.phone || "").trim();

      if (!phone) return;

      try {

        const res = await axios.get(
          `/api/patients/find-by-phone/${phone}`
        );

        const patient = res.data;

        if (!patient) return;

        this.applyPatientToFollowupRow(row, patient);
        this.ensureContactDateTime(row);

      } catch (e) {

        if (e.response?.status !== 404) {
          console.error(e);
        }

      }
    },

    handleBeforeUnload(event) {
      this.saveCampaignsToLocal();
      if (this.hasUnsavedCampaignChanges()) {
        this.flushPendingCampaignSave();
        if (event) {
          event.preventDefault();
          event.returnValue = "";
        }
      }
    },

    getTodayString() {
      const now = new Date();
      const tzOffset = now.getTimezoneOffset() * 60000;
      return new Date(now - tzOffset).toISOString().split("T")[0];
    },

    closeAllFilters(event = null) {
      if (event?.type === 'scroll' && event.target?.closest?.('.followup-patient-results')) return;
      if (event?.type === 'scroll' && event.target?.closest?.('.followup-filter-popover')) return;
      // منوی لندینگ با teleport به body می‌رود؛ کلیک روی خود منو/دکمه نباید آن را فوراً ببندد.
      if (event?.target?.closest?.('.landing-multi-menu, .landing-multi-trigger, .landing-sms-icon-btn')) return;
      this.activeFilter = null;
      this.activeReportFilter = null;
      this.filterMenuStyle = {};
      this.filterAnchorEl = null;
      this.reportFilterMenuStyle = {};
      this.closeLandingMenu();
      this.closeSubsectionMenu();
      this.closeFollowupPatientSearch();
    },

    onFilterAnchorSync(event = null) {
      if (event?.type === 'scroll' && event.target?.closest?.('.followup-patient-results')) return;
      if (event?.type === 'scroll' && event.target?.closest?.('.followup-filter-popover')) return;
      if (this.activeFilter) this.repositionActiveFilterMenu();
      if (this.activeReportFilter) {
        this.activeReportFilter = null;
        this.reportFilterMenuStyle = {};
      }
    },

    async hydrateFollowupPatientProfiles() {
      const rows = this.campaigns.flatMap(campaign => campaign.rows || [])
        .filter(row => this.normalizePhoneLookup(row.phone).length >= 10)
        .filter(row => !row.patient_id || !row.customer_level || !row.avatarUrl);
      const seen = new Set();
      const uniqueRows = rows.filter(row => {
        const phone = this.normalizePhoneLookup(row.phone);
        if (seen.has(phone)) return false;
        seen.add(phone);
        return true;
      }).slice(0, 100);

      await Promise.all(uniqueRows.map(async row => {
        try {
          const { data: patient } = await axios.get(`/api/patients/find-by-phone/${encodeURIComponent(this.normalizePhoneLookup(row.phone))}`);
          if (!patient) return;
          this.campaigns.forEach(campaign => (campaign.rows || []).forEach(item => {
            if (this.normalizePhoneLookup(item.phone) !== this.normalizePhoneLookup(row.phone)) return;
            item.patient_id = patient.id || item.patient_id || '';
            item.file_number = patient.file_number || item.file_number || '';
            item.customer_level = patient.customer_level || item.customer_level || 'silver';
            item.profile_thumbnail_url = patient.profile_thumbnail_url || item.profile_thumbnail_url || '';
            item.profile_photo_url = patient.profile_photo_url || item.profile_photo_url || '';
            item.avatar_url = patient.avatar_url || item.avatar_url || '';
            item.avatarUrl = avatarUrl(patient) || item.avatarUrl || '';
          }));
        } catch (error) {
          if (error.response?.status !== 404) console.warn('دریافت اطلاعات پرونده پیگیری انجام نشد.', error);
        }
      }));
    },

    openLandingSmsSearch() {
      this.landingSmsSearchOpen = true;
      this.$nextTick(() => {
        const input = this.$refs.landingSmsSearchInput;
        (Array.isArray(input) ? input[0] : input)?.focus();
      });
    },

    closeLandingSmsSearch() {
      this.landingSmsSearchOpen = false;
      this.landingSmsQuery = '';
    },

    closeLandingMenu() {
      this.closeLandingSmsSearch();
      this.landingSmsSendProgress = {};
      this.activeLandingRowId = null;
      this.landingMenuStyle = {};
      this.landingSmsSendError = '';
    },

    floatingFilterMenuStyle(event, key = null) {
      const anchor = event?.currentTarget || event?.target || this.filterAnchorEl;
      return this.floatingFilterMenuStyleFromAnchor(anchor, key || this.activeFilter);
    },

    floatingFilterMenuStyleFromAnchor(anchorEl, key = null) {
      if (!anchorEl || typeof anchorEl.getBoundingClientRect !== "function") return {};
      if (anchorEl.isConnected === false) return null;
      const rect = anchorEl.getBoundingClientRect();
      const isDate = key === "contactDate" || key === "followUpDate";
      const width = isDate ? 268 : (key === "subsection" ? 320 : 248);
      const gap = 6;
      const maxPanelHeight = Math.min(isDate ? 260 : 360, Math.floor(window.innerHeight * 0.55));
      let top = rect.bottom + gap;
      if (top + Math.min(180, maxPanelHeight) > window.innerHeight - 8) {
        top = Math.max(8, rect.top - gap - maxPanelHeight);
      }
      // Keep the panel under the column control: prefer right-align to the gear,
      // but if that would leave the viewport, shift just enough and stay near the anchor.
      let left = rect.right - width;
      const minLeft = 8;
      const maxLeft = Math.max(minLeft, window.innerWidth - width - 8);
      if (left < minLeft) left = Math.min(maxLeft, Math.max(minLeft, rect.left));
      else if (left > maxLeft) left = maxLeft;
      return {
        position: "fixed",
        top: `${top}px`,
        left: `${left}px`,
        right: "auto",
        width: `${width}px`,
        maxHeight: `${maxPanelHeight}px`,
        zIndex: 2147483640,
      };
    },

    repositionActiveFilterMenu() {
      if (!this.activeFilter) return;
      const anchor = this.filterAnchorEl;
      if (!anchor || anchor.isConnected === false) {
        this.activeFilter = null;
        this.filterMenuStyle = {};
        this.filterAnchorEl = null;
        return;
      }
      const rect = anchor.getBoundingClientRect();
      if (rect.bottom < 0 || rect.top > window.innerHeight || rect.right < 0 || rect.left > window.innerWidth) {
        this.activeFilter = null;
        this.filterMenuStyle = {};
        this.filterAnchorEl = null;
        return;
      }
      const style = this.floatingFilterMenuStyleFromAnchor(anchor, this.activeFilter);
      if (!style) {
        this.activeFilter = null;
        this.filterMenuStyle = {};
        this.filterAnchorEl = null;
        return;
      }
      this.filterMenuStyle = style;
    },

    toggleFilterMenu(key, event) {
      if (this.activeFilter === key) {
        this.activeFilter = null;
        this.filterMenuStyle = {};
        this.filterAnchorEl = null;
        return;
      }
      this.filterAnchorEl = event?.currentTarget || null;
      this.activeFilter = key;
      if (key === 'subsection') {
        this.subsectionFilterSearch = '';
        this.filterTrail = [];
        this.ensureSectionTreeLoaded();
      }
      this.filterMenuStyle = this.floatingFilterMenuStyleFromAnchor(this.filterAnchorEl, key) || {};
      this.$nextTick(() => this.repositionActiveFilterMenu());
    },
    toggleReportFilterMenu(key, event) {
      if (this.activeReportFilter === key) {
        this.activeReportFilter = null;
        this.reportFilterMenuStyle = {};
        return;
      }
      this.reportFilterMenuStyle = this.floatingFilterMenuStyle(event, key);
      this.activeReportFilter = key;
    },

    toggleValue(key, val) {
      const index = this.selectedFilters[key].indexOf(val);
      if (index > -1) {
        this.selectedFilters[key].splice(index, 1);
      } else {
        this.selectedFilters[key].push(val);
      }
    },
    toggleReportValue(key, val) {
      const index = this.selectedReportFilters[key].indexOf(val);
      if (index > -1) {
        this.selectedReportFilters[key].splice(index, 1);
      } else {
        this.selectedReportFilters[key].push(val);
      }
    },

    isFiltered(key) {
      if (this.dateFilters[key]) return Boolean(this.dateFilters[key].from || this.dateFilters[key].to);
      return this.selectedFilters[key] && this.selectedFilters[key].length > 0;
    },

    rowMatchesDateFilter(row, key) {
      const filter = this.dateFilters[key] || {};
      const from = this.normalizeDateValue(filter.from);
      const to = this.normalizeDateValue(filter.to);
      const value = this.normalizeDateValue(row?.[key]).slice(0, 10);
      return dateInInclusiveRange(value, from, to);
    },

    dateFilterModel(key, bound) {
      return this.normalizeDateValue(this.dateFilters?.[key]?.[bound]);
    },

    // هر تقویم فقط همان کران را عوض می‌کند تا انتخاب «از» مقدار «تا» را پاک نکند.
    setDateFilterBound(key, bound, value) {
      const current = this.dateFilters[key] || { from: "", to: "" };
      const next = {
        from: this.normalizeDateValue(current.from),
        to: this.normalizeDateValue(current.to),
      };
      next[bound] = this.normalizeDateValue(value);
      this.dateFilters = {
        ...this.dateFilters,
        [key]: next,
      };
    },

    setDateFilterToday(key) {
      const today = moment().format("YYYY-MM-DD");
      this.dateFilters = {
        ...this.dateFilters,
        [key]: { from: today, to: today },
      };
    },

    clearDateFilter(key) {
      this.dateFilters = {
        ...this.dateFilters,
        [key]: { from: "", to: "" },
      };
    },

    normalizeSubsectionSearch(value) {
      return normalizeSectionSearch(this.normalizeDigits(String(value || "")));
    },

    sectionToken,
    serviceToken,

    followupSubsectionLabel(row) {
      const path = String(row?.sectionPath || "").trim();
      if (path) return path;
      if (row?.serviceName && row?.subsectionName) {
        return `${sectionLeafLabel(row.subsectionName)} / ${row.serviceName}`;
      }
      const id = String(row?.subsectionId || "");
      if (id) {
        const section = this.sectionTreeIndex.sectionById.get(id);
        if (section?.path) {
          return row?.serviceName ? `${section.path} / ${row.serviceName}` : section.path;
        }
      }
      return sectionLeafLabel(row?.subsectionName) || (row?.serviceName || "");
    },

    followupSubsectionFilterValue(row) {
      if (row?.serviceId) return serviceToken(row.serviceId);
      if (row?.subsectionId) return sectionToken(row.subsectionId);
      return this.followupSubsectionLabel(row) || "__none__";
    },

    subsectionFilterLabel(value) {
      const parsed = parseSectionFilterToken(value);
      if (parsed.type === 'none') return 'بدون بخش';
      if (parsed.type === 'service') {
        const service = this.sectionTreeIndex.serviceById.get(String(parsed.id));
        return service?.path || service?.name || `خدمت ${parsed.id}`;
      }
      if (parsed.type === 'section') {
        const section = this.sectionTreeIndex.sectionById.get(String(parsed.id));
        return section?.path || section?.name || `بخش ${parsed.id}`;
      }
      return parsed.label || String(value || '');
    },

    removeSubsectionFilter(value) {
      this.selectedFilters.subsection = (this.selectedFilters.subsection || []).filter((item) => item !== value);
      this.queueActiveLeadsReload();
    },

    clearSubsectionFilters() {
      this.selectedFilters.subsection = [];
      this.queueActiveLeadsReload();
    },

    toggleSubsectionMenu(row, event) {
      if (this.activeSubsectionRowId === row._localId) {
        this.closeSubsectionMenu();
        return;
      }
      this.activeFilter = null;
      this.filterAnchorEl = null;
      this.filterMenuStyle = {};
      this.closeLandingMenu();
      this.subsectionMenuStyle = { ...this.floatingFilterMenuStyle(event), width: "320px" };
      this.subsectionSearch = "";
      this.pickerTrail = this.trailForRow(row);
      this.activeSubsectionRowId = row._localId;
      this.ensureSectionTreeLoaded();
      this.$nextTick(() => document.querySelector(".subsection-menu-floating .subsection-search-input")?.focus());
    },

    closeSubsectionMenu() {
      this.activeSubsectionRowId = null;
      this.subsectionMenuStyle = {};
      this.subsectionSearch = "";
      this.pickerTrail = [];
    },

    trailForRow(row) {
      const pathIds = Array.isArray(row?.sectionPathIds) ? row.sectionPathIds.map(Number) : [];
      if (!pathIds.length) return [];
      const trail = [];
      let nodes = this.sectionTree || [];
      for (const id of pathIds) {
        const node = nodes.find((item) => Number(item.id) === Number(id));
        if (!node) break;
        trail.push(node);
        nodes = node.children || [];
      }
      return trail;
    },

    isRowSectionOptionSelected(row, option) {
      if (!option) return false;
      if (option.type === 'service') return String(row?.serviceId || '') === String(option.id);
      return String(row?.subsectionId || '') === String(option.id) && !row?.serviceId;
    },

    applySectionOptionToRow(row, option) {
      if (!option) return;
      if (option.type === 'service') {
        const section = this.sectionTreeIndex.sectionById.get(String(option.sectionId || option.pathIds?.[option.pathIds.length - 1] || ''));
        const service = this.sectionTreeIndex.serviceById.get(String(option.id));
        Object.assign(row, selectionFieldsFromSection(section || {
          id: option.sectionId,
          name: sectionLeafLabel(option.path),
          path: (service?.path || option.path || '').replace(/\s*\/\s*[^/]+$/, ''),
          path_ids: option.pathIds || [],
        }, service || { id: option.id, name: option.name, path: option.path, path_ids: option.pathIds }));
      } else {
        const section = this.sectionTreeIndex.sectionById.get(String(option.id)) || {
          id: option.id,
          name: option.name,
          path: option.path,
          path_ids: option.pathIds,
        };
        Object.assign(row, selectionFieldsFromSection(section, null));
      }
      this.closeSubsectionMenu();
    },

    setRowSubsection(row, option) {
      if (!option) {
        Object.assign(row, selectionFieldsFromSection(null, null));
        this.closeSubsectionMenu();
        return;
      }
      this.applySectionOptionToRow(row, {
        type: 'section',
        id: option.id,
        name: option.name,
        path: option.path || option.name,
        pathIds: option.path_ids || option.pathIds || [],
      });
    },

    selectPickerSectionLevel(row) {
      if (!this.pickerCurrentSection) return;
      Object.assign(row, selectionFieldsFromSection(this.pickerCurrentSection, null));
      this.closeSubsectionMenu();
    },

    drillOrSelectSection(row, child) {
      if (!child) return;
      const hasMore = (child.children || []).length > 0 || (child.services || []).length > 0;
      if (hasMore) {
        this.pickerTrail = [...this.pickerTrail, child];
        return;
      }
      Object.assign(row, selectionFieldsFromSection(child, null));
      this.closeSubsectionMenu();
    },

    selectPickerService(row, service) {
      Object.assign(row, selectionFieldsFromSection(this.pickerCurrentSection, service));
      this.closeSubsectionMenu();
    },

    selectFirstSubsection(row) {
      const [first] = this.filteredSubsectionOptions;
      if (first) this.applySectionOptionToRow(row, first);
    },

    ensureSectionTreeLoaded(force = false) {
      const host = String(window.location.hostname || '');
      if (force || host !== this.sectionTreeHost || (!this.sectionTree.length && !this.subsectionsLoading)) {
        this.loadSubsections();
      }
    },

    async loadSubsections() {
      this.subsectionsLoading = true;
      this.subsectionsLoadError = "";
      const host = String(window.location.hostname || '');
      try {
        const { data } = await axios.get("/api/campaigns/subsections");
        const payload = data && typeof data === 'object' && !Array.isArray(data)
          ? data
          : { tree: [], sections: Array.isArray(data) ? data : [], services: [] };
        this.sectionTree = Array.isArray(payload.tree) ? payload.tree : [];
        this.sectionTreeIndex = indexSectionTree(payload);
        this.subsectionOptions = (this.sectionTreeIndex.sections || []).map((section) => ({
          id: section.id,
          name: section.path || section.name,
          path: section.path || section.name,
          path_ids: section.path_ids || [],
          is_leaf: section.is_leaf,
        }));
        this.sectionTreeHost = host;
      } catch (error) {
        this.subsectionOptions = [];
        this.sectionTree = [];
        this.sectionTreeIndex = indexSectionTree();
        this.subsectionsLoadError = "بارگذاری بخش‌ها انجام نشد.";
        console.error("Subsections load error", error);
      } finally {
        this.subsectionsLoading = false;
      }
    },
    isReportFiltered(key) {
      return this.selectedReportFilters[key] && this.selectedReportFilters[key].length > 0;
    },

    autoFitFollowupColumn(key) {
      const fixed = { contactDate:150, followUpDate:132, gender:64, interest:80, landingSms:130, automaticSms:124, appointment:116, history:66 };
      if (fixed[key]) {
        this.colWidths[key] = fixed[key];
        return;
      }
      const fieldMap = { campaignTitle:'campaignTitle', fullName:'fullName', phone:'phone', consultant:'consultant', source:'source', subsection:'subsectionName', status:'status', description:'description', reason:'reason' };
      const field = fieldMap[key];
      if (!field) return;
      const rows = this.activeCampaign ? this.activeCampaign.rows : this.reportFilteredRows;
      const cellText = row => key === 'description' ? this.latestFollowupDescription(row) : String(row?.[field] || '');
      const longest = Math.max(String({ campaignTitle:'نام کمپین', fullName:'نام کامل', phone:'شماره تماس', consultant:'مشاور', source:'نحوه آشنایی', subsection:'بخش', status:'وضعیت', description:'توضیحات', reason:'علت' }[key] || '').length, ...(rows || []).map(row => cellText(row).length));
      const extra = key === 'fullName' ? 54 : 26;
      const minimum = { campaignTitle:120, fullName:145, phone:110, consultant:110, source:95, subsection:110, status:95, description:135, reason:90 }[key] || 80;
      const maximum = { description:240, fullName:220, campaignTitle:220 }[key] || 170;
      this.colWidths[key] = Math.max(minimum, Math.min(maximum, longest * 7 + extra));
    },
    initResize(event, key) {
      const startX = event.pageX;
      const startWidth = this.colWidths[key];

      const doDrag = (e) => {
        const delta = startX - e.pageX;
        const newWidth = Math.max(50, startWidth + delta);
        this.colWidths[key] = newWidth;
      };

      const stopDrag = () => {
        window.removeEventListener("mousemove", doDrag);
        window.removeEventListener("mouseup", stopDrag);
        document.body.style.cursor = "default";
      };

      window.addEventListener("mousemove", doDrag);
      window.addEventListener("mouseup", stopDrag);
      document.body.style.cursor = "col-resize";
    },

    async saveCampaignForm() {
      if (this.campaignFormSaving || this.bannerUploadLoading) return;
      this.campaignFormError = "";
      this.campaignDateError = "";

      const title = String(this.newCampaign.title || "").trim();
      if (!title) {
        this.campaignFormError = "موضوع تبلیغات را وارد کنید.";
        return;
      }

      if (this.campaignNameTaken(title, this.editingCampaignId)) {
        this.campaignFormError = 'کمپینی با این نام از قبل وجود دارد.';
        return;
      }

      if (!this.newCampaign.date) {
        this.campaignDateError = "تاریخ کمپین الزامی است؛ لطفاً تاریخ را انتخاب کنید.";
        this.campaignFormError = "برای ذخیره کمپین، تاریخ را انتخاب کنید.";
        return;
      }

      const campaignDate = this.normalizeDateValue(this.newCampaign.date);
      const existing = this.editingCampaignId !== null
        ? this.campaigns.find(item => String(item.id) === String(this.editingCampaignId))
        : null;
      if (this.editingCampaignId !== null && !existing) {
        this.campaignFormError = 'کمپین موردنظر پیدا نشد؛ صفحه را تازه‌سازی کنید.';
        return;
      }
      const banners = this.newCampaign.banners.map(banner => ({ ...banner }));
      const formChanges = {
        title,
        source: this.newCampaign.source,
        sourceName: this.newCampaign.sourceName,
        date: campaignDate,
        cost: this.moneyToNumber(this.newCampaign.cost) || "",
        description: String(this.newCampaign.description || '').trim(),
        attachmentName: banners[0]?.name || '',
        attachmentData: banners[0]?.data || '',
        banners,
      };
      const campaign = {
        ...(existing || {}),
        ...formChanges,
        id: existing?.id ?? Date.now() + Math.floor(Math.random() * 1000),
        campaignStatus: existing?.campaignStatus || 'active',
        pinned: existing?.pinned || false,
        rows: existing?.rows || [],
      };

      this.campaignFormSaving = true;
      try {
        if (existing) {
          if (existing._serverPersisted) {
            await this.putCampaign(existing, formChanges);
          } else {
            const previousKey = this.campaignStorageKey(existing);
            const { data } = await axios.post('/api/campaigns', this.campaignApiPayload(campaign));
            campaign.id = data.id;
            delete this.campaignPersistedFingerprints[previousKey];
            delete this.campaignServerRows[previousKey];
            if (String(this.activeCampaignId) === String(existing.id)) this.activeCampaignId = data.id;
            Object.assign(existing, formChanges, { id: data.id, _serverPersisted: true });
            this.rememberServerRows(existing, data?.ui_payload?.rows);
            this.markCampaignPersisted(existing);
          }
        } else {
          const { data } = await axios.post('/api/campaigns', this.campaignApiPayload(campaign));
          campaign.id = data.id;
          campaign._serverPersisted = true;
          this.campaigns.unshift(campaign);
          this.rememberServerRows(campaign, data?.ui_payload?.rows);
          this.markCampaignPersisted(campaign);
        }
        this.saveCampaignsToLocal();
      } catch (error) {
        console.error('Campaign save error', error);
        this.campaignFormError = error.response?.data?.message || 'ذخیره کمپین روی سرور انجام نشد؛ دوباره تلاش کنید.';
        return;
      } finally {
        this.campaignFormSaving = false;
      }
      this.closeCampaignForm();
    },

    async removeCampaign(id) {
      const ok = await this.confirmDanger("حذف کمپین", "این کمپین و همهٔ پیگیری‌های آن حذف شود؟", "بله، کمپین حذف شود");
      if (!ok) return;

      const campaign = this.campaigns.find((c) => c.id === id);
      if (campaign?._serverPersisted) {
        try {
          await axios.delete(`/api/campaigns/${campaign.id}`);
        } catch (error) {
          console.error('Campaign delete error', error);
          this.campaignFormError = 'حذف کمپین روی سرور انجام نشد.';
          return;
        }
      }

      this.campaigns = this.campaigns.filter((c) => c.id !== id);

      if (this.activeCampaignId === id) {
        this.activeCampaignId = null;
      }
    },

    formatRowNumber(index) {
      return Number(index + 1).toLocaleString("fa-IR", { useGrouping: false });
    },

    selectFollowupRow(row) {
      const id = row?._localId;
      if (id == null || id === "") return;
      this.selectedFollowupRowId = String(id);
    },

    reportRowKey(row) {
      return `${row?._reportCampaignId ?? ""}::${row?._localId ?? ""}`;
    },

    selectReportRow(row) {
      if (row?._localId == null || row._localId === "") return;
      this.selectedReportRowKey = this.reportRowKey(row);
    },

    openCampaign(id, rowId = null) {
      if (!this.can('followups.table.view')) return;
      const sameCampaign = String(this.activeCampaignId ?? "") === String(id ?? "");
      if (!sameCampaign) this.selectedFollowupRowId = "";
      const focusLocalId = rowId == null ? "" : String(rowId).trim();
      this.highlightedFollowupRowId = focusLocalId;
      this._pendingFocusLocalId = focusLocalId;
      clearTimeout(this._leadsReloadTimer);
      this.applyDebouncedCampaignSearch?.cancel?.();

      const now = new Date();
      this.appointmentTimelineDate = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
      this.runWithLeadsReloadSuppressed(() => {
        this.campaignSearch = "";
        this.campaignSearchDraft = "";
        this.activeFilter = null;
        this.filterAnchorEl = null;
        this.filterMenuStyle = {};
        this.closeSubsectionMenu();
        this.subsectionFilterSearch = "";
        this.selectedFilters = {
          gender: [],
          consultant: [],
          source: [],
          subsection: [],
          status: [],
          interest: [],
          reason: [],
        };
        this.dateFilters = {
          contactDate: { from: "", to: "" },
          followUpDate: { from: "", to: "" },
        };
        this.generalDateSort = { key: null, direction: null };
      });

      const campaign = this.findCampaign(id);
      if (!sameCampaign && campaign) {
        this._skipNextActiveCampaignLoadId = id;
      }
      this.activeCampaignId = id;
      if (campaign) {
        this._pendingFocusLocalId = "";
        this.ensureCampaignLeadsLoaded(campaign, { focusLocalId });
      }
      if (this.highlightedFollowupRowId) {
        this.$nextTick(() => this.scrollToHighlightedFollowupRow());
      }
    },

    async closeCampaignModal() {
      clearTimeout(this._leadsReloadTimer);
      this.applyDebouncedCampaignSearch?.cancel?.();
      const closing = this.activeCampaign;
      if (closing) {
        await this.flushPendingCampaignSave(closing);
      }
      // جدول مراکز بسته نمی‌شود؛ بستن پنجرهٔ کمپین هم کاربر را به همان جدول برمی‌گرداند.
      const base = this.baseCampaignId();
      if (base && String(closing?.id) === base) return;
      if (base) { this.openCampaign(base); return; }
      this.runWithLeadsReloadSuppressed(() => {
        this.activeCampaignId = null;
        this.highlightedFollowupRowId = "";
        this._pendingFocusLocalId = "";
        this._skipNextActiveCampaignLoadId = null;
        this.campaignSearch = "";
        this.campaignSearchDraft = "";
        this.activeFilter = null;
        this.filterAnchorEl = null;
        this.filterMenuStyle = {};
        this.generalDateSort = { key: null, direction: null };
      });
    },

    openAppointmentsTimeline() {
      if (!this.appointmentTimelineDate) return;
      const requestedDate = this.appointmentTimelineDate;
      this.closeCampaignModal();
      this.$emit("open-appointments-timeline", { date: requestedDate });
    },

    openRequestedServiceFollowups(request) {
      if (!request) return;
      this.setMainView('centers', { type: String(request.kind || 'period').trim() === 'booking' ? 'booking' : 'period' });
    },

    isCampaignCardCollapsed(campaign) {
      const id = String(campaign?.id ?? '');
      return Boolean(id && this.collapsedCampaignIds[id]);
    },

    collapseAllCampaignCards() {
      const next = { ...this.collapsedCampaignIds };
      (this.visibleCampaigns || []).forEach((campaign) => {
        const id = String(campaign?.id ?? '');
        if (id) next[id] = true;
      });
      this.collapsedCampaignIds = next;
    },

    expandAllCampaignCards() {
      const next = { ...this.collapsedCampaignIds };
      (this.visibleCampaigns || []).forEach((campaign) => {
        const id = String(campaign?.id ?? '');
        if (id) delete next[id];
      });
      this.collapsedCampaignIds = next;
    },

    toggleAllCampaignCards() {
      if (this.allCampaignCardsCollapsed) this.expandAllCampaignCards();
      else this.collapseAllCampaignCards();
    },

    // روز نوبتی که هنوز «در انتظار وقت» است؛ از ستون نوبت‌دهی مستقیم به همان روز می‌رویم.
    sourceAppointmentDate(row) {
      const source = row?._sourceAppointment;
      if (!source?.month || !source?.day_num) return '';
      const date = moment(`${source.month}-${String(source.day_num).padStart(2, '0')}`, 'jYYYY-jMM-jDD', true);
      return date.isValid() ? date.format('YYYY-MM-DD') : '';
    },

    raiseFollowupAppointmentDatePicker(pickerVm = null) {
      const raise = () => {
        const picker = pickerVm?.$refs?.picker || document.querySelector("body > .vpd-wrapper:last-of-type") || document.querySelector(".vpd-wrapper");
        if (!picker) return;
        picker.classList.add("followup-appointment-date-picker-layer");
        picker.style.setProperty("z-index", "2147483006", "important");
        picker.style.setProperty("position", "fixed", "important");
        const container = picker.querySelector(".vpd-container");
        if (container) container.style.setProperty("z-index", "2147483007", "important");
      };
      this.$nextTick(raise);
      setTimeout(raise, 0);
      setTimeout(raise, 50);
    },

    raiseFollowupTableDatePicker(pickerVm = null) {
      const raise = () => {
        const candidates = [
          pickerVm?.$refs?.picker,
          ...document.querySelectorAll("body > .vpd-wrapper, body > .vpd-container, body > .vpd-main"),
        ].filter(Boolean);
        candidates.forEach(picker => {
          picker.classList.add("followup-table-date-picker-layer");
          picker.style.setProperty("z-index", "2147483640", "important");
          if (picker.classList.contains("vpd-wrapper")) {
            picker.style.setProperty("position", "fixed", "important");
          }
          picker.querySelectorAll?.(".vpd-container, .vpd-main").forEach(container => {
            container.style.setProperty("z-index", "2147483641", "important");
          });
        });
      };
      this.$nextTick(raise);
      setTimeout(raise, 0);
      setTimeout(raise, 50);
      setTimeout(raise, 150);
    },

    openRowAppointmentTimeline(row) {
      if (!row || !this.activeCampaign) return;
      const campaignSource = this.activeCampaign.source || this.activeCampaign.sourceName || "";
      const requestedDate = row.appointmentDate || (row.centerType === 'waiting' && this.sourceAppointmentDate(row)) || this.getTodayString();
      const followup = {
        campaignId: this.activeCampaign.id,
        campaignTitle: this.activeBoard ? (row.campaignTitle || followupType(row.centerType).label) : (this.activeCampaign.title || ''),
        campaignSource,
        rowId: row._localId,
        fullName: row.fullName || '',
        phone: row.phone || '',
        gender: row.gender || '',
        consultant: row.consultant || '',
        source: row.source || campaignSource,
        description: this.latestFollowupDescription(row),
        contactDate: row.contactDate || '',
        contactTime: row.contactTime || '',
        followUpDate: row.followUpDate || '',
        status: row.status || '',
        interest: row.interest || '',
        reason: row.reason || '',
        landingSms: this.landingSmsValues(row),
        avatarUrl: row.avatarUrl || row.profile_thumbnail_url || row.profile_photo_url || '',
      };

      this.closeCampaignModal();
      this.$emit('open-appointments-timeline', { date: requestedDate, followup });
    },

    closeFollowupAppointmentModal() {
      if (this.appointmentModalSaving) return;
      this.appointmentModalOpen = false;
      this.appointmentModalError = '';
      this.activeAppointmentRow = null;
    },

    // ---- پیامک اتوماتیک پیگیری ----
    async loadFollowupAutomaticSms() {
      // در مراکز وضعیت پیامک‌ها همراه خود ردیف‌ها از سرور می‌آید.
      if (this.activeBoard) return;
      const campaignId = Number(this.activeCampaign?.id);
      this.automaticSmsByRow = {};
      if (!campaignId) return;
      this.automaticSmsLoading = true;
      try {
        const [rows, scenarios] = await Promise.all([
          axios.get('/api/followup-automatic-sms', { params: { campaign_id: campaignId } }),
          this.automaticSmsScenarios.length ? Promise.resolve(null) : axios.get('/api/followup-automatic-sms/scenarios'),
        ]);
        if (Number(this.activeCampaign?.id) !== campaignId) return;
        this.automaticSmsByRow = rows.data?.rows || {};
        if (scenarios) this.automaticSmsScenarios = scenarios.data?.scenarios || [];
      } catch (error) {
        console.warn('پیامک‌های اتوماتیک پیگیری دریافت نشد.', error);
      } finally {
        this.automaticSmsLoading = false;
      }
    },

    automaticSmsForRow(row) {
      return this.automaticSmsByRow[String(row?._localId)] || [];
    },

    activeAutomaticSms(row) {
      return this.automaticSmsForRow(row).filter(item => item.status === 'active');
    },

    automaticSmsEnrollment(row, scenarioId) {
      return this.automaticSmsForRow(row).find(item => Number(item.scenario_id) === Number(scenarioId) && ['active', 'disabled', 'completed'].includes(item.status));
    },

    automaticSmsRowTitle(row) {
      const items = this.automaticSmsForRow(row).filter(item => item.status !== 'cancelled');
      return items.length ? items.map(item => `${item.scenario_name}: ${this.automaticSmsEnrollmentCaption(item)}`).join('\n') : 'انتخاب سناریوی پیامک اتوماتیک';
    },

    automaticSmsScenarioCaption(scenario) {
      const steps = (scenario.steps || []).map(step => `${Number(step.days_after).toLocaleString('fa-IR')} روز بعد ساعت ${step.send_at}`);
      return [scenario.inventory_tag, steps.length ? `پیامک‌ها: ${steps.join('، ')}` : 'بدون مرحله'].filter(Boolean).join(' · ');
    },

    automaticSmsEnrollmentCaption(item) {
      const status = { active: 'فعال', disabled: 'خاموش شده', completed: 'همهٔ پیامک‌ها ارسال شد', cancelled: 'لغو شده' }[item.status] || item.status;
      const progress = `${Number(item.steps_sent || 0).toLocaleString('fa-IR')} از ${Number(item.steps_total || 0).toLocaleString('fa-IR')} پیامک ارسال شده`;
      const next = item.status === 'active' && item.next_at ? `پیامک بعدی ${new Date(item.next_at).toLocaleDateString('fa-IR')}` : '';
      const by = item.status === 'disabled' && item.disabled_by ? `توسط ${item.disabled_by}` : '';
      return [status, progress, next, by].filter(Boolean).join(' · ');
    },

    async loadFollowupOffers() {
      if (this.followupOffers) return;
      try {
        const { data } = await axios.get('/api/page-offers');
        this.followupOffers = Array.isArray(data?.pages) ? data.pages : [];
      } catch {
        this.followupOffers = [];
      }
    },

    offerKey(page) {
      return `${this.normalizePhoneLookup(this.automaticSmsModalRow?.phone)}|${page.id}`;
    },

    async sendFollowupOffer(page) {
      const row = this.automaticSmsModalRow;
      if (!row || this.followupOfferSending) return;
      this.followupOfferSending = page.id;
      this.followupOfferErrors = { ...this.followupOfferErrors, [page.id]: '' };
      try {
        await axios.post(`/api/page-offers/${page.id}/send`, { phone: String(row.phone || ''), name: String(row.fullName || '').trim(), source: 'followup' });
        this.followupOfferSent = { ...this.followupOfferSent, [this.offerKey(page)]: true };
      } catch (error) {
        this.followupOfferErrors = { ...this.followupOfferErrors, [page.id]: error.response?.data?.message || 'ارسال انجام نشد.' };
      } finally {
        this.followupOfferSending = null;
      }
    },

    async openFollowupAutomaticSms(row) {
      if (!Number(this.rowRef(row).campaignId)) {
        this.notify(this.activeBoard ? 'این ردیف هنوز ذخیره نشده است؛ چند لحظه بعد دوباره بزنید.' : 'ابتدا کمپین را ذخیره کنید، بعد سناریو را فعال کنید.');
        return;
      }
      if (!String(row?.phone || '').trim()) {
        this.notify('برای فعال کردن پیامک اتوماتیک، شماره تماس مخاطب را وارد کنید.');
        return;
      }
      this.automaticSmsError = '';
      this.automaticSmsDraft = this.automaticSmsForRow(row)
        .filter(item => ['active', 'disabled'].includes(item.status))
        .map(item => Number(item.scenario_id));
      this.automaticSmsModalRow = row;
      this.followupOfferErrors = {};
      this.loadFollowupOffers();
      if (!this.automaticSmsScenarios.length) {
        this.automaticSmsLoading = true;
        try {
          const { data } = await axios.get('/api/followup-automatic-sms/scenarios');
          this.automaticSmsScenarios = data?.scenarios || [];
        } finally {
          this.automaticSmsLoading = false;
        }
      }
    },

    async saveFollowupAutomaticSms() {
      const row = this.automaticSmsModalRow;
      if (!row) return;
      this.automaticSmsSaving = true;
      this.automaticSmsError = '';
      try {
        const { data } = await axios.put('/api/followup-automatic-sms', {
          campaign_id: Number(this.rowRef(row).campaignId),
          row_key: this.rowRef(row).rowId,
          phone: row.phone,
          patient_name: row.fullName || '',
          scenario_ids: this.automaticSmsDraft,
        });
        this.automaticSmsByRow = { ...this.automaticSmsByRow, [String(row._localId)]: data?.enrollments || [] };
        this.automaticSmsModalRow = null;
      } catch (error) {
        this.automaticSmsError = error.response?.data?.message || 'ثبت پیامک اتوماتیک انجام نشد.';
      } finally {
        this.automaticSmsSaving = false;
      }
    },

    async showBookedAutomaticSms(phone) {
      if (!String(phone || '').trim()) return;
      try {
        const { data } = await axios.get('/api/followup-automatic-sms/person', { params: { phone } });
        const items = (data?.enrollments || []).filter(item => item.status === 'active');
        if (items.length) this.bookedAutomaticSms = { phone, items };
      } catch (error) {
        console.warn('سناریوهای فعال این مراجع دریافت نشد.', error);
      }
    },

    async toggleFollowupAutomaticSms(item, enabled) {
      this.automaticSmsSaving = true;
      try {
        const { data } = await axios.patch(`/api/followup-automatic-sms/enrollments/${item.enrollment_key}`, { enabled });
        Object.assign(item, data?.enrollment || {});
        if (this.activeBoard) this.loadCampaignLeadsPage(this.activeCampaign, this.activeLeadsMeta?.current_page || 1);
        else this.loadFollowupAutomaticSms();
      } catch (error) {
        this.notify(error.response?.data?.message || 'تغییر سناریو انجام نشد.', 'error');
      } finally {
        this.automaticSmsSaving = false;
      }
    },

    async saveFollowupAppointment() {
      const form = this.appointmentForm;
      const jalali = moment(this.normalizeDateValue(form.date));
      if (!form.lastname.trim() || !jalali.isValid() || !form.time) {
        this.appointmentModalError = 'نام مراجعه‌کننده، تاریخ و ساعت نوبت الزامی است.';
        return;
      }
      this.appointmentModalSaving = true;
      this.appointmentModalError = '';
      try {
        const { data } = await axios.post('/api/appointments/single', {
          month: jalali.format('jYYYY-jMM'), day_num: Number(jalali.format('jD')),
          lastname: form.lastname.trim(), phone: form.phone, gender: form.gender,
          time: form.time, doctor: form.doctor, consultant: form.consultant,
          source: form.source, description: form.description,
        });
        if (this.activeAppointmentRow) {
          this.activeAppointmentRow.appointmentRegistered = true;
          this.activeAppointmentRow.appointmentId = data?.appointment?.id || null;
          this.activeAppointmentRow.appointmentDate = this.normalizeDateValue(form.date);
          this.activeAppointmentRow.appointmentTime = form.time;
          this.activeAppointmentRow.appointmentPatientName = form.lastname.trim();
          // نوبت از همین ردیف پیگیری ثبت شد: تمایل «وقت داده شد» می‌شود (مثل ثبت از نوبت‌دهی).
          this.activeAppointmentRow.interest = "ok";
          this.activeAppointmentRow.status = this.activeAppointmentRow.status || "پاسخ داد";
        }
        this.saveCampaignsToLocal();
        this.debouncedSaveLocal?.();
        this.appointmentModalOpen = false;
        this.activeAppointmentRow = null;
        this.showBookedAutomaticSms(form.phone);
        return data;
      } catch (error) {
        this.appointmentModalError = error.response?.data?.message || 'ثبت نوبت انجام نشد.';
      } finally {
        this.appointmentModalSaving = false;
      }
    },

    // نوبتی که از پیگیری گرفته شده، وقتی در نوبت‌دهی «انجام شد» بخورد، اینجا تیک می‌گیرد.
    // برای کارت‌های کمپین همهٔ ردیف‌های ثبت‌نوبت‌شده را می‌گیریم تا KPI «کار انجام شد» هم به‌روز باشد.
    async loadFollowupAppointmentStatuses() {
      if (!this.canOpenAppointments) return;
      const requestId = (this.followupAppointmentStatusRequestId =
        (this.followupAppointmentStatusRequestId || 0) + 1);
      const items = this.allFollowupLists().flatMap((campaign) =>
        (campaign.rows || [])
          .filter((row) => row?._localId && this.hasRegisteredAppointment(row))
          .map((row) => {
            const date = moment(this.normalizeDateValue(row.appointmentDate), ["YYYY-MM-DD", "YYYY-M-D"], true);
            return {
              key: String(row._localId),
              appointment_id: Number(row.appointmentId) || null,
              phone: row.phone && !this.isMaskedPhone(row.phone) ? row.phone : null,
              month: date.isValid() ? date.format("jYYYY-jMM") : null,
              day_num: date.isValid() ? Number(date.format("jD")) : null,
              time: row.appointmentTime || null,
            };
          }),
      ).filter((item) => item.appointment_id || (item.phone && item.month));
      if (!items.length) {
        if (requestId === this.followupAppointmentStatusRequestId) {
          this.followupAppointmentStatuses = {};
        }
        return;
      }
      try {
        const statuses = {};
        const chunkSize = 2000;
        for (let index = 0; index < items.length; index += chunkSize) {
          const { data } = await axios.post("/api/followups/appointment-statuses", {
            items: items.slice(index, index + chunkSize),
          });
          if (requestId !== this.followupAppointmentStatusRequestId) return;
          Object.assign(statuses, data?.statuses || {});
        }
        this.followupAppointmentStatuses = statuses;
      } catch (error) {
        console.warn("وضعیت انجام نوبت‌های پیگیری دریافت نشد.", error);
      }
    },

    isFollowupAppointmentDone(row) {
      return Boolean(row?.appointmentRegistered && this.followupAppointmentStatuses[String(row._localId)]?.done);
    },

    followupAppointmentTitle(row) {
      if (!row?.appointmentRegistered) return "ثبت نوبت برای این مراجع";
      const status = this.followupAppointmentStatuses[String(row._localId)];
      if (!status?.done) return "نوبت ثبت شده؛ هنوز در نوبت‌دهی «انجام شد» نخورده است.";
      const completedAt = status.completed_at ? moment(status.completed_at) : null;
      return completedAt?.isValid()
        ? `مراجعه کرد و کارش انجام شد (${completedAt.format("jYYYY/jMM/jDD HH:mm")})`
        : "مراجعه کرد و کارش انجام شد.";
    },

    appointmentSummary(row) {
      return [this.formatDateFa(row.appointmentDate), row.appointmentTime].filter(Boolean).join(" - ");
    },

    /** Excel export of the campaign rows currently shown (search and column filters applied). */
    async exportCampaignExcel() {
      if (!this.can('followups.export')) return;
      const campaign = this.activeCampaign;
      if (!campaign) return;
      let source = this.activeFilteredRows;
      if (this.activeBoard) {
        // خروجی مراکز همهٔ ردیف‌های فیلترشده را دارد، نه فقط صفحهٔ فعلی.
        try {
          await this.flushPendingCampaignSave(campaign);
          const { data } = await axios.get(`/api/followups/board/${campaign._board}`, { params: { ...this.activeLeadsQueryParams(1), export: 1 } });
          source = data?.data || [];
        } catch (error) {
          this.notify(error.response?.data?.message || 'خروجی اکسل آماده نشد.', 'error');
          return;
        }
      }
      const rows = source.filter(row => String(row.fullName || '').trim() || String(row.phone || '').trim());
      if (!rows.length) {
        this.notify('ردیفی برای خروجی اکسل وجود ندارد.');
        return;
      }

      const escape = value => String(value ?? '').replace(/[&<>"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[char]));
      const interestLabels = Object.fromEntries(this.interestFilterOptions().map(item => [item.value, item.label]));
      // خروجی اکسل فقط ستون‌هایی را دارد که نقش کاربر اجازهٔ مشاهده‌شان را دارد.
      const columns = [
        ...(this.activeBoard ? [['full_name', 'نوع پیگیری', row => (row.centerType === 'campaign' ? `کمپین ${row.campaignTitle || ''}`.trim() : followupType(row.centerType).label)]] : []),
        ['full_name', 'نام کامل', row => row.fullName],
        ['phone', 'شماره تماس', row => this.displayPatientPhone(row.phone, row)],
        ['gender', 'جنسیت', row => row.gender],
        ['contact_date', 'تاریخ تماس', row => this.formatDateFa(row.contactDate)],
        ['contact_date', 'ساعت تماس', row => row.contactTime],
        ['follow_up_date', 'تاریخ پیگیری', row => this.formatDateFa(row.followUpDate)],
        ['consultant', 'مشاور', row => row.consultant],
        ['source', 'نحوه آشنایی', row => row.source || campaign.source],
        ...(this.isGeneralFollowupCampaign(campaign) ? [['subsection', 'بخش', row => this.followupSubsectionLabel(row)]] : []),
        ['status', 'وضعیت', row => row.status],
        ['interest', 'تمایل', row => interestLabels[String(row.interest ?? '')] || ''],
        ['reason', 'علت', row => row.reason],
        ...(this.activeBoard ? [['description', 'جزئیات', row => row.centerSummary]] : []),
        ['description', 'توضیحات', row => this.latestFollowupDescription(row)],
        ['landing_sms', 'لندینگ', row => this.landingSmsText(row)],
        ['appointment', 'نوبت', row => (row.appointmentRegistered ? this.appointmentSummary(row) || 'ثبت شده' : '')],
      ].filter(([key]) => this.colVisible(key)).map(([, label, value]) => [label, value]);
      const title = this.activeBoard ? campaign.title : this.isGeneralFollowupCampaign(campaign) ? 'پیگیری کلی' : (campaign.title || 'کمپین بدون عنوان');
      const textCell = value => `<td style="mso-number-format:'\\@'">${escape(value)}</td>`;
      const html = `<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body dir="rtl"><table border="1" dir="rtl">`
        + `<tr><th colspan="${columns.length}">${escape(title)}</th></tr>`
        + `<tr>${columns.map(([label]) => `<th style="background:#e0f2fe">${escape(label)}</th>`).join('')}</tr>`
        + rows.map(row => `<tr>${columns.map(([, value]) => textCell(value(row))).join('')}</tr>`).join('')
        + '</table></body></html>';

      const url = URL.createObjectURL(new Blob(['\uFEFF' + html], { type: 'application/vnd.ms-excel;charset=utf-8' }));
      const link = document.createElement('a');
      link.href = url;
      link.download = `${title.replace(/[\\/:*?"<>|]+/g, '-')}.xls`;
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 2000);
    },
    
    setTodayContactDate(row) {
  if (!row.fullName) return;

  if (!row.contactDate) {
    row.contactDate = this.getTodayString();
  }
},

    onFollowupNameInput(row) {
      if (!row) return;
      this.markCampaignInputActive();
      const name = String(row.fullName || '').trim();
      if (row.patient_id && this.normalizeFollowupLookup(name) !== this.normalizeFollowupLookup(row._selectedPatientName)) {
        this.hideAvatarPreview();
        row.patient_id = '';
        row.patientId = '';
        row.file_number = '';
        row.fileNumber = '';
        row.customer_level = 'silver';
        row.profile_thumbnail_url = '';
        row.profile_photo_url = '';
        row.avatar_url = '';
        row.avatarUrl = '';
      }
      if (name) this.ensureContactDateTime(row);
      this.searchFollowupPatients(row);
    },

    onFollowupNameBlur(row) {
      this.closeFollowupPatientSearch(row);
      this.refreshFollowupHistoryCounts(row ? [row] : null);
    },

    onFollowupPhoneInput(row) {
      if (!row) return;
      this.markCampaignInputActive();
      this.lookupPatientByPhone(row);
      this.autoAssignTypedPhone(row);
    },

    onFollowupPhoneBlur(row) {
      this.fillPatientByPhone(row);
      this.autoAssignTypedPhone(row, true);
      this.refreshFollowupHistoryCounts(row ? [row] : null);
    },

    followupPatientName(patient) {
      return [patient?.first_name, patient?.last_name].filter(Boolean).join(' ').trim()
        || String(patient?.full_name || '').trim()
        || 'بدون نام';
    },

    followupPatientLevel(patient) {
      const level = String(patient?.customer_level || patient?.customerLevel || 'silver').trim().toLowerCase();
      return ['silver', 'blue', 'gold', 'problematic'].includes(level) ? level : 'silver';
    },

    followupPatientLevelClass(patient) {
      return `level-${this.followupPatientLevel(patient)}`;
    },

    followupPatientLevelLabel(patient) {
      return ({ problematic: 'دردسرساز', blue: 'آبی', silver: 'نقره‌ای', gold: 'طلایی' })[this.followupPatientLevel(patient)];
    },

    applyPatientToFollowupRow(row, patient) {
      if (!row || !patient) return;
      const fullName = this.followupPatientName(patient);
      row.fullName = fullName === 'بدون نام' ? '' : fullName;
      row.phone = patient.phone || row.phone || '';
      row.gender = patient.gender || '';
      row.profile_thumbnail_url = patient.profile_thumbnail_url || '';
      row.profile_photo_url = patient.profile_photo_url || '';
      row.avatar_url = patient.avatar_url || '';
      row.avatarUrl = avatarUrl(patient);
      row.patient_id = patient.id || '';
      row.file_number = patient.file_number || '';
      row.customer_level = this.followupPatientLevel(patient);
      // نحوه آشنایی پرونده را روی ردیف پیگیری می‌گذارد اگر هنوز خالی باشد.
      const patientSource = String(patient.source || '').trim();
      if (patientSource && !String(row.source || '').trim()) {
        row.source = patientSource;
      }
      row._selectedPatientName = row.fullName;
      this.ensureContactDateTime(row);
    },

    searchFollowupPatients(row) {
      clearTimeout(this.followupPatientSearchTimer);
      const query = String(row?.fullName || '').trim();
      const rowId = row?._localId;
      const requestId = ++this.followupPatientSearchRequest;

      if (!rowId || query.length < 2) {
        this.followupPatientSearchRowId = null;
        this.followupPatientSearchResults = [];
        this.followupPatientSearchLoading = false;
        return;
      }

      // فقط ردیف باز را علامت بزن؛ loading/نتیجه بعد از debounce تا هر حرف رندر اضافه نسازد.
      this.followupPatientSearchRowId = rowId;
      this.followupPatientSearchTimer = setTimeout(async () => {
        if (requestId !== this.followupPatientSearchRequest || this.followupPatientSearchRowId !== rowId) return;
        this.followupPatientSearchLoading = true;
        try {
          const { data } = await axios.get('/api/patients/search', { params: { q: query } });
          if (
            requestId !== this.followupPatientSearchRequest
            || this.followupPatientSearchRowId !== rowId
            || String(row.fullName || '').trim() !== query
          ) return;
          this.followupPatientSearchResults = Array.isArray(data) ? data : [];
        } catch (error) {
          if (requestId !== this.followupPatientSearchRequest) return;
          console.error('خطا در جست‌وجوی بیمار پیگیری', error);
          this.followupPatientSearchResults = [];
        } finally {
          if (requestId === this.followupPatientSearchRequest) this.followupPatientSearchLoading = false;
        }
      }, 250);
    },

    closeFollowupPatientSearch(row = null) {
      const close = () => {
        if (row && this.followupPatientSearchRowId !== row._localId) return;
        this.followupPatientSearchRequest += 1;
        clearTimeout(this.followupPatientSearchTimer);
        this.followupPatientSearchRowId = null;
        this.followupPatientSearchResults = [];
        this.followupPatientSearchLoading = false;
      };
      if (row) setTimeout(close, 120);
      else close();
    },

    selectFollowupPatient(row, patient) {
      this.applyPatientToFollowupRow(row, patient);
      this.autoAssignTypedPhone(row, true);
      this.closeFollowupPatientSearch();
      this.refreshFollowupHistoryCounts(row ? [row] : null);
    },
    ensureContactDateTime(row) {
      if (!row) return;
      if (!row.contactDate) row.contactDate = this.getTodayString();
      if (!row.contactTime) {
        const now = new Date();
        row.contactTime = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
      }
    },

    createEmptyRow() {
      return {
        ...(this.activeBoard ? { centerType: 'general' } : {}),
        _localId: `new-${Date.now()}-${Math.random()}`,
        fullName: "",
        phone: "",
        contactDate: "",
        contactTime: "",
        followUpDate: "",
        gender: "",
        consultant: "",
        description: "",
        notes: [],
        source: "",
        subsectionId: null,
        subsectionName: "",
        rootSectionId: null,
        sectionPathIds: [],
        sectionPath: "",
        serviceId: null,
        serviceName: "",
        status: "",
        landingSms: [],
        landingSmsSent: {},
        appointmentRegistered: false,
        appointmentId: null,
        appointmentDate: "",
        appointmentTime: "",
        appointmentPatientName: "",
        interest: "",
        reason: "",
        avatarUrl: "",
        patient_id: "",
        file_number: "",
        customer_level: "silver",
      };
    },

    cycleGeneralDateSort(key) {
      if (!this.isGeneralFollowupCampaign(this.activeCampaign)) return;
      if (this.generalDateSort.key !== key) this.generalDateSort = { key, direction: "desc" };
      else if (this.generalDateSort.direction === "desc") this.generalDateSort = { key, direction: "asc" };
      else this.generalDateSort = { key: null, direction: null };
      if (this.activeBoard) this.loadCampaignLeadsPage(this.activeCampaign, 1);
    },

    generalDateSortIcon(key) {
      if (this.generalDateSort.key !== key) return "↕";
      return this.generalDateSort.direction === "desc" ? "↓" : "↑";
    },

    generalDateSortTitle(key) {
      if (this.generalDateSort.key !== key) return "مرتب‌سازی: جدیدترین اول";
      if (this.generalDateSort.direction === "desc") return "مرتب‌سازی: قدیمی‌ترین اول";
      return "مرتب‌سازی: بازگشت به ترتیب پیش‌فرض";
    },

    // مقدار قابل‌مقایسه بر اساس تاریخ واقعی (نه متن جلالی نمایشی).
    followupSortInstant(row, key) {
      if (key === "contactDate") {
        const date = this.normalizeDateValue(row?.contactDate);
        if (!date) return null;
        const rawTime = String(row?.contactTime || "00:00").trim() || "00:00";
        const time = /^\d{1,2}:\d{2}$/.test(rawTime) ? `${rawTime.padStart(5, "0")}:00` : rawTime;
        const ts = Date.parse(`${date}T${time}`);
        return Number.isNaN(ts) ? null : ts;
      }
      const date = this.normalizeDateValue(row?.followUpDate);
      if (!date) return null;
      const ts = Date.parse(`${date}T12:00:00`);
      return Number.isNaN(ts) ? null : ts;
    },

    applyGeneralDateSort(rows) {
      if (!Array.isArray(rows) || !rows.length) return rows || [];
      // مراکز روی سرور مرتب می‌شود، چون ترتیب باید بین همهٔ صفحه‌ها درست باشد.
      if (!this.isGeneralFollowupCampaign(this.activeCampaign) || this.activeBoard) return rows;
      const { key, direction } = this.generalDateSort || {};
      if (!key || !direction) return rows;

      const indexed = rows.map((row, index) => ({ row, index, instant: this.followupSortInstant(row, key) }));
      const descending = direction === "desc";
      indexed.sort((a, b) => {
        if (a.instant == null && b.instant == null) return a.index - b.index;
        if (a.instant == null) return 1;
        if (b.instant == null) return -1;
        if (a.instant !== b.instant) return descending ? b.instant - a.instant : a.instant - b.instant;
        return a.index - b.index;
      });
      return indexed.map(item => item.row);
    },

    focusFollowupRowInput(row) {
      if (!row?._localId) return;
      const tableRow = Array.from(document.querySelectorAll(".campaign-table-modal [data-followup-row-id]"))
        .find(element => element.dataset.followupRowId === String(row._localId));
      const input = tableRow?.querySelector(".campaign-patient-cell input, .followup-phone-input:not([readonly])");
      input?.focus({ preventScroll: true });
      input?.select?.();
    },

    normalizeCampaignRows(campaign) {
      if (!campaign || !Array.isArray(campaign.rows)) return campaign;
      campaign.rows.forEach(row => normalizeFollowupRowNotes(row));
      return campaign;
    },

    scrollToHighlightedFollowupRow() {
      if (!this.highlightedFollowupRowId) return;
      const targetId = String(this.highlightedFollowupRowId);
      const runScroll = () => {
        const row = Array.from(document.querySelectorAll(".campaign-table-modal [data-followup-row-id]"))
          .find(element => element.dataset.followupRowId === targetId);
        if (!row) return;
        const scroller = this.$el?.querySelector?.(".campaign-table-modal .table-scroll");
        if (scroller) {
          const scrollerRect = scroller.getBoundingClientRect();
          const rowRect = row.getBoundingClientRect();
          const headerHeight = scroller.querySelector("thead")?.getBoundingClientRect()?.height || 44;
          const visibleHeight = Math.max(80, scroller.clientHeight - headerHeight);
          const targetTop = scroller.scrollTop + (rowRect.top - scrollerRect.top) - headerHeight - Math.max(0, (visibleHeight - rowRect.height) / 2);
          scroller.scrollTo({ top: Math.max(0, targetTop), behavior: "smooth" });
        } else {
          row.scrollIntoView({ behavior: "smooth", block: "center", inline: "nearest" });
        }
      };
      if (typeof window !== "undefined" && typeof window.requestAnimationFrame === "function") {
        window.requestAnimationFrame(runScroll);
      } else {
        runScroll();
      }
    },

    normalizeBulkMobile(value) {
      let digits = String(value || "")
        .replace(/[۰-۹]/g, char => String("۰۱۲۳۴۵۶۷۸۹".indexOf(char)))
        .replace(/[٠-٩]/g, char => String("٠١٢٣٤٥٦٧٨٩".indexOf(char)))
        .replace(/\D/g, "");

      if (digits.startsWith("0098")) digits = `0${digits.slice(4)}`;
      else if (digits.startsWith("98")) digits = `0${digits.slice(2)}`;
      else if (/^9\d{9}$/.test(digits)) digits = `0${digits}`;

      return /^09\d{9}$/.test(digits) ? digits : "";
    },

    extractBulkMobiles(text) {
      const normalized = String(text || "")
        .replace(/[۰-۹]/g, char => String("۰۱۲۳۴۵۶۷۸۹".indexOf(char)))
        .replace(/[٠-٩]/g, char => String("٠١٢٣٤٥٦٧٨٩".indexOf(char)));
      const candidates = normalized.match(/(?:(?:\+98|0098|98)[\s().-]*|0)?9(?:[\s().-]*\d){9}/g) || [];
      return candidates.map(value => this.normalizeBulkMobile(value)).filter(Boolean);
    },

    handleBulkPhonePaste(event, targetRow) {
      if (!this.activeCampaign || !targetRow) return;
      const clipboardText = event.clipboardData?.getData("text") || "";
      const phones = this.extractBulkMobiles(clipboardText);
      if (!phones.length) return;

      event.preventDefault();
      const targetIndex = this.activeCampaign.rows.findIndex(row => row._localId === targetRow._localId);
      if (targetIndex < 0) return;

      targetRow.phone = phones[0];
      const insertedRows = (this.canAddFollowupRows ? phones.slice(1) : []).map(phone => ({
        ...this.createEmptyRow(),
        phone,
      }));
      if (insertedRows.length) {
        this.activeCampaign.rows.splice(targetIndex + 1, 0, ...insertedRows);
      }
      const { rotated, duplicates } = this.autoAssignConsultants([targetRow, ...insertedRows]);

      clearTimeout(this.bulkPhonePasteNoticeTimer);
      this.bulkPhonePasteNotice = `${phones.length.toLocaleString('fa-IR')} شماره وارد شد و ${phones.length.toLocaleString('fa-IR')} ردیف آماده شد.`
        + (rotated ? ` ${rotated.toLocaleString('fa-IR')} ردیف به‌ترتیب بین ${this.autoAssignParticipants.length.toLocaleString('fa-IR')} مشاور تقسیم شد.` : '')
        + (duplicates ? ` ${duplicates.toLocaleString('fa-IR')} شمارهٔ تکراری به مشاور قبلی خودش داده شد.` : '');
      this.bulkPhonePasteNoticeTimer = setTimeout(() => {
        this.bulkPhonePasteNotice = "";
      }, 4500);
    },

    // ---- تقسیم خودکار بین مشاوران ----
    async loadAutoAssignSettings() {
      try {
        const { data } = await axios.get('/api/followups/auto-assign');
        this.autoAssign = { enabled: Boolean(data?.enabled), staff_ids: (data?.staff_ids || []).map(Number) };
      } catch {
        this.autoAssign = { enabled: false, staff_ids: [] };
      }
    },

    openAutoAssignPanel() {
      this.autoAssignError = "";
      // وقتی تقسیم خودکار روشن است انتخاب فعلی نشان داده می‌شود؛ وگرنه پیش‌فرض همهٔ مشاوران تیک دارند.
      this.autoAssignDraft = this.autoAssign.enabled && this.autoAssign.staff_ids.length
        ? [...this.autoAssign.staff_ids]
        : this.staffOptions.map(staff => Number(staff.id));
      this.autoAssignPanelOpen = !this.autoAssignPanelOpen;
    },

    closeAutoAssignPanel(event) {
      if (!this.autoAssignPanelOpen || event?.target?.closest?.('.auto-assign-control')) return;
      this.autoAssignPanelOpen = false;
    },

    toggleAutoAssignDraft(id) {
      const value = Number(id);
      this.autoAssignDraft = this.autoAssignDraft.includes(value)
        ? this.autoAssignDraft.filter(item => item !== value)
        : [...this.autoAssignDraft, value];
    },

    async saveAutoAssign(enabled, staffIds) {
      this.autoAssignSaving = true;
      this.autoAssignError = "";
      try {
        const { data } = await axios.put('/api/followups/auto-assign', { enabled, staff_ids: staffIds });
        this.autoAssign = { enabled: Boolean(data?.enabled), staff_ids: (data?.staff_ids || []).map(Number) };
        return true;
      } catch (error) {
        this.autoAssignError = error.response?.data?.message || 'ذخیرهٔ تقسیم خودکار انجام نشد.';
        return false;
      } finally {
        this.autoAssignSaving = false;
      }
    },

    async toggleAutoAssign() {
      if (this.autoAssign.enabled) {
        await this.saveAutoAssign(false, this.autoAssign.staff_ids);
        return;
      }
      // روشن‌کردن کلید، پیش‌فرض بین همهٔ مشاوران تقسیم می‌کند؛ با دکمهٔ کنارش می‌شود کسی را برداشت.
      const allStaffIds = this.staffOptions.map(staff => Number(staff.id));
      if (!allStaffIds.length) {
        if (!this.autoAssignPanelOpen) this.openAutoAssignPanel();
        return;
      }
      await this.saveAutoAssign(true, allStaffIds);
    },

    async saveAutoAssignPanel() {
      if (await this.saveAutoAssign(true, this.autoAssignDraft)) this.autoAssignPanelOpen = false;
    },

    normalizeConsultantName(value) {
      return String(value || "").replace(/ي/g, "ی").replace(/ك/g, "ک").replace(/\u200c/g, " ").replace(/\s+/g, " ").trim();
    },

    /**
     * آخرین مشاوری که در ترتیب تقسیم شماره گرفته است: اول آخرین ردیف همین کمپین، وگرنه آخرین ردیفِ
     * جدیدترین کمپین قبلی که به یکی از مشاوران تقسیم داده شده است.
     */
    lastAutoAssignedConsultant(campaign, excludeRowIds) {
      const names = this.autoAssignParticipants.map(name => this.normalizeConsultantName(name));
      const lastIn = rows => {
        for (let index = (rows || []).length - 1; index >= 0; index -= 1) {
          const row = rows[index];
          if (excludeRowIds.has(row?._localId) || row?.consultantAutoSource === "duplicate") continue;
          const name = this.normalizeConsultantName(row?.consultant);
          if (names.includes(name)) return name;
        }
        return "";
      };
      const current = lastIn(campaign?.rows);
      if (current) return current;
      const previous = this.campaigns
        .filter(item => String(item.id) !== String(campaign?.id))
        .sort((a, b) => (Number(b.id) || 0) - (Number(a.id) || 0));
      for (const item of previous) {
        const name = lastIn(item.rows);
        if (name) return name;
      }
      return "";
    },

    nextAutoAssignIndex(campaign, excludeRowIds) {
      const names = this.autoAssignParticipants.map(name => this.normalizeConsultantName(name));
      if (!names.length) return -1;
      const last = this.lastAutoAssignedConsultant(campaign, excludeRowIds);
      return last ? (names.indexOf(last) + 1) % names.length : 0;
    },

    /**
     * شمارهٔ تایپ‌شده هم مثل paste نوبتِ مشاور بعدی را می‌گیرد: هنگام تایپ به محض کامل‌شدن شماره،
     * و با رفتن از خانهٔ شماره (leaving=true) برای هر شماره‌ای که وارد شده باشد، حتی ناقص.
     */
    autoAssignTypedPhone(row, leaving = false) {
      if (!row || String(row.consultant || "").trim()) return;
      const hasPhone = leaving
        ? /[0-9۰-۹٠-٩]/.test(String(row.phone || ""))
        : Boolean(this.normalizeBulkMobile(row.phone));
      if (!hasPhone) return;
      this.autoAssignConsultants([row]);
    },

    followupPhoneKey(value) {
      if (this.isMaskedPhone(value)) return "";
      const digits = this.normalizePhoneLookup(value);
      return this.normalizeBulkMobile(digits) || digits;
    },

    /**
     * مشاورِ اولین باری که این شماره در پیگیری‌ها ثبت شده (قدیمی‌ترین کمپین، بالاترین ردیف) و مشاور دارد.
     * فقط مشاوری که هنوز در فهرست پرسنل هست برگردانده می‌شود.
     */
    duplicatePhoneConsultant(row) {
      const key = this.followupPhoneKey(row?.phone);
      if (key.length < 7) return "";
      const staffNames = new Map(this.staffOptions
        .map(staff => String(staff.name || "").trim())
        .filter(Boolean)
        .map(name => [this.normalizeConsultantName(name), name]));
      const campaigns = this.campaigns.slice().sort((a, b) => (Number(a.id) || 0) - (Number(b.id) || 0));
      for (const campaign of campaigns) {
        for (const item of campaign.rows || []) {
          if (!item || item === row || item._localId === row._localId) continue;
          const consultant = this.normalizeConsultantName(item.consultant);
          if (!consultant || this.followupPhoneKey(item.phone) !== key) continue;
          if (staffNames.has(consultant)) return staffNames.get(consultant);
        }
      }
      return "";
    },

    /**
     * ردیف‌های بدون مشاور: شمارهٔ تکراری به مشاورِ اولین ثبتِ همان شماره می‌رسد و بقیه به‌ترتیب بین
     * مشاوران تقسیم می‌شوند؛ مشاوری که دستی انتخاب شده عوض نمی‌شود.
     */
    autoAssignConsultants(rows) {
      const result = { rotated: 0, duplicates: 0 };
      const names = this.autoAssignParticipants;
      if (!this.autoAssign.enabled || !names.length || !this.activeCampaign) return result;
      const targets = rows.filter(row => row && !String(row.consultant || "").trim());
      if (!targets.length) return result;
      let index = this.nextAutoAssignIndex(this.activeCampaign, new Set(targets.map(row => row._localId)));
      targets.forEach(row => {
        const owner = this.duplicatePhoneConsultant(row);
        if (owner) {
          row.consultant = owner;
          row.consultantAutoSource = "duplicate";
          result.duplicates += 1;
          return;
        }
        row.consultant = names[index];
        row.consultantAutoSource = "rotation";
        index = (index + 1) % names.length;
        result.rotated += 1;
      });
      return result;
    },

    addMultipleRowsToActive() {
      if (!this.activeCampaign || !this.canAddFollowupRows) return;
      const count = Math.max(1, Number(this.rowCount) || 1);
      const newRows = Array.from({ length: count }, () => this.createEmptyRow());
      // ردیف تازه بالای جدول؛ برای دیده شدن در بالا مرتب‌سازی تاریخ را هم ریست می‌کنیم.
      this.generalDateSort = { key: null, direction: null };
      this.activeCampaign.rows.unshift(...newRows);
      const focusRow = newRows[0];
      this.highlightedFollowupRowId = String(focusRow._localId);
      this.selectedFollowupRowId = String(focusRow._localId);
      this.$nextTick(() => {
        const scroll = this.$el?.querySelector?.(".campaign-table-modal .table-scroll");
        if (scroll) scroll.scrollTop = 0;
        this.scrollToHighlightedFollowupRow();
        this.focusFollowupRowInput(focusRow);
      });
    },

    // ردیفی که جز تاریخ/ساعت تماسِ خودکار چیزی ندارد؛ فقط این ردیف‌ها با دکمهٔ «−» حذف می‌شوند.
    isEmptyFollowupRow(row) {
      if (!row || row.appointmentRegistered || row.patient_id) return false;
      if (followupRowHasDescription(row)) return false;
      return ![
        row.fullName, row.phone, row.followUpDate, row.gender, row.consultant,
        row.source, row.status, row.interest, row.reason, row.subsectionId, row.serviceId, row.sectionPath, row.file_number,
      ].some(value => String(value ?? "").trim());
    },

    async removeRowsFromActive() {
      if (!this.activeCampaign) return;
      const count = Math.max(0, Number(this.rowCount) || 0);
      if (!count) return;
      const rows = this.activeCampaign.rows;
      const removable = [];
      for (let index = rows.length - 1; index >= 0 && removable.length < count; index--) {
        if (this.isEmptyFollowupRow(rows[index])) removable.push(rows[index]);
      }
      if (!removable.length) {
        this.notify("ردیف خالی برای حذف وجود ندارد. برای حذف یک سرنخ از دکمهٔ حذف همان ردیف استفاده کنید.");
        return;
      }
      const shortfall = count - removable.length;
      const message = `${removable.length.toLocaleString("fa-IR")} ردیف خالی از انتهای جدول حذف شود؟`
        + (shortfall > 0 ? ` بقیهٔ ردیف‌ها اطلاعات دارند و حذف نمی‌شوند.` : "");
      if (!await this.confirmDanger("حذف ردیف‌های خالی", message, "بله، حذف شود")) return;
      const removeSet = new Set(removable);
      if (this.activeCampaign._rowsMode === "paged") {
        const key = this.campaignStorageKey(this.activeCampaign);
        const persistedIds = new Set(
          (Array.isArray(this.campaignServerRows[key]) ? this.campaignServerRows[key] : [])
            .map(row => String(row?._localId ?? ""))
            .filter(Boolean)
        );
        if (!Array.isArray(this.activeCampaign._deletedLocalIds)) {
          this.activeCampaign._deletedLocalIds = [];
        }
        removable.forEach(row => {
          const id = String(row?._localId ?? "");
          if (id && persistedIds.has(id) && !this.activeCampaign._deletedLocalIds.includes(id)) {
            this.activeCampaign._deletedLocalIds.push(id);
          }
        });
      }
      this.activeCampaign.rows = this.activeCampaign.rows.filter(row => !removeSet.has(row));
    },

    async deleteFollowupRow(row) {
      const campaign = this.activeCampaign;
      if (!campaign || !row) return;

      const person = String(row.fullName || '').trim() || this.displayPatientPhone(row.phone, row) || 'این مخاطب';
      const confirmed = await this.confirmDanger("حذف پیگیری", campaign._board && !['campaign', 'general'].includes(row.centerType)
        ? `«${person}» از جدول پیگیری کنار گذاشته شود؟ نوبت، خدمت یا درخواست اصلی او پاک نمی‌شود.`
        : `پیگیری «${person}» حذف شود؟ این ردیف از جدول پیگیری پاک می‌شود.`, "بله، حذف شود");
      if (!confirmed) return;

      const index = campaign.rows.findIndex(item => item._localId === row._localId);
      if (index < 0) return;

      const [removedRow] = campaign.rows.splice(index, 1);
      if (campaign._rowsMode === 'paged' && removedRow?._localId && !removedRow?._localDemo) {
        if (!Array.isArray(campaign._deletedLocalIds)) campaign._deletedLocalIds = [];
        campaign._deletedLocalIds.push(String(removedRow._localId));
      }
      this.saveCampaignsToLocal();

      if (!campaign._serverPersisted) return;

      try {
        await this.putCampaign(campaign);
        this.saveCampaignsToLocal();
        if (campaign._rowsMode === 'paged') {
          await this.loadCampaignLeadsPage(campaign, campaign._leadsMeta?.current_page || 1);
        }
      } catch (error) {
        if (error.response?.status === 409) return;
        campaign.rows.splice(index, 0, removedRow);
        if (campaign._rowsMode === 'paged' && removedRow?._localId) {
          campaign._deletedLocalIds = (campaign._deletedLocalIds || [])
            .filter(id => String(id) !== String(removedRow._localId));
        }
        this.saveCampaignsToLocal();
        this.notify(error.response?.data?.message || 'حذف پیگیری روی سرور انجام نشد؛ ردیف به جدول برگردانده شد.', 'error');
      }
    },

    getUniqueValues(key) {
      if (!this.activeCampaign) return [];
      const vals = this.activeCampaign.rows
        .map((r) => r[key])
        .filter((v) => v !== "" && v !== null && v !== undefined);
      if (key === 'gender') vals.push('زن', 'مرد');
      if (key === 'consultant') {
        vals.push(...this.staffOptions.map(item => item?.name).filter(Boolean));
      }
      if (Array.isArray(this.demoFilterExtras?.[key])) vals.push(...this.demoFilterExtras[key]);
      return [...new Set(vals)].sort((a, b) => String(a).localeCompare(String(b), "fa"));
    },

    getReportUniqueValues(key) {
      // گزینه‌ها را از لیست‌های ثابت/مرجع می‌گیریم تا هر باز شدن فیلتر کل ردیف‌ها را اسکن نکند.
      if (key === 'gender') return ['زن', 'مرد'];
      if (key === 'consultant') {
        return [...new Set(this.staffOptions.map((item) => item?.name).filter(Boolean))]
          .sort((a, b) => String(a).localeCompare(String(b), 'fa'));
      }
      if (key === 'source') {
        return [...new Set(this.channelOptions.map((item) => item?.name).filter(Boolean))]
          .sort((a, b) => String(a).localeCompare(String(b), 'fa'));
      }
      const vals = (this.reportCustomerRows.length ? this.reportCustomerRows : this.reportAllFilteredRows)
        .map((r) => r[key])
        .filter((v) => v !== "" && v !== null && v !== undefined);
      return [...new Set(vals)].sort((a, b) => String(a).localeCompare(String(b), 'fa'));
    },

    getStatusOptions() {
      return ["پاسخ داد", "پاسخ نداد", "اشتباه", "پیگیری"];
    },

    statusFilterOptions() {
      return this.getStatusOptions().map(value => ({ value, label: value }));
    },

    interestFilterOptions() {
      return [
        { value: '1', label: 'کم' },
        { value: '2', label: 'متوسط' },
        { value: '3', label: 'زیاد' },
        { value: 'ok', label: 'وقت داده شد' },
      ];
    },

    reasonFilterOptions(rows = []) {
      return [...new Set([
        ...this.reasonOptions,
        ...(Array.isArray(this.demoFilterExtras?.reason) ? this.demoFilterExtras.reason : []),
        ...(Array.isArray(rows) ? rows : []).map(row => String(row?.reason || '').trim()),
      ].filter(Boolean))];
    },

    normalizedFollowupFilterValue(key, value) {
      if (key === 'status') return normalizeStatus(value);
      if (key === 'interest') return normalizeInterest(value);
      if (key === 'reason') return String(value || '').trim();
      return value;
    },

    landingSmsValues(rowOrValue) {
      const value = rowOrValue && typeof rowOrValue === 'object' && !Array.isArray(rowOrValue)
        ? rowOrValue.landingSms
        : rowOrValue;
      if (Array.isArray(value)) return value.map((item) => String(item || '').trim()).filter(Boolean);
      return String(value || '').split('،').map(item => item.trim()).filter(Boolean);
    },

    landingSmsText(value) {
      return this.landingSmsValues(value)
        .map((slug) => this.landingPageTitleByKey(slug) || slug)
        .join('، ');
    },

    landingPageKey(page) {
      return String(page?.slug || page?.id || page?.name || page || '').trim();
    },

    landingPageTitle(page) {
      return String(page?.title || page?.name || this.landingPageKey(page) || '').trim();
    },

    landingPageTitleByKey(key) {
      const match = (this.landingSmsOptions || []).find((page) => this.landingPageKey(page) === key);
      return match ? this.landingPageTitle(match) : '';
    },

    landingTagName(tag) {
      return this.landingPageKey(tag);
    },

    landingSmsPendingSlugs(row) {
      return this.landingSmsValues(row).filter((slug) => !this.landingSmsWasSent(row, slug));
    },

    landingSmsStatusClass(row) {
      const selected = this.landingSmsValues(row);
      if (!selected.length) return '';
      return selected.every((slug) => this.landingSmsWasSent(row, slug))
        ? 'landing-sms-sent'
        : 'landing-sms-pending';
    },

    landingSmsTriggerLabel(row) {
      const selected = this.landingSmsValues(row);
      if (!selected.length) return 'انتخاب لندینگ';
      if (selected.length === 1) return this.landingPageTitleByKey(selected[0]) || selected[0];
      return `${selected.length.toLocaleString('fa-IR')} لندینگ`;
    },

    landingSmsRowTitle(row) {
      const selected = this.landingSmsValues(row);
      if (!selected.length) return 'یک یا چند لندینگ فعال انتخاب کنید';
      const titles = selected.map((slug) => this.landingPageTitleByKey(slug) || slug).join('، ');
      const status = this.landingSmsStatusClass(row) === 'landing-sms-sent' ? 'ارسال شد' : 'در انتظار ارسال';
      return `${titles} — ${status}`;
    },

    landingSmsWasSent(row, tag) {
      return Boolean(row?.landingSmsSent?.[tag]);
    },

    clearLandingSms(row) {
      row.landingSms = [];
      row.landingSmsSent = {};
    },

    async persistLandingSmsState() {
      this.saveCampaignsToLocal();
      if (!this.activeCampaign?._serverPersisted) return;
      try {
        // از همان صف ذخیرهٔ کمپین استفاده کن تا با autosave موازی تداخل کاذب نسازد.
        await this.flushPendingCampaignSave(this.activeCampaign);
        this.saveCampaignsToLocal();
      } catch (error) {
        if (error.response?.status === 409) return;
        console.warn('ذخیره وضعیت پیامک لندینگ روی سرور انجام نشد.', error);
      }
    },

    landingSmsProgressStatus(slug) {
      return String(this.landingSmsSendProgress?.[slug]?.status || '');
    },

    landingSmsProgressLabel(row, slug) {
      const status = this.landingSmsProgressStatus(slug);
      if (status === 'sending') return 'در حال ارسال...';
      if (status === 'sent') return 'ارسال شد';
      if (status === 'failed') return this.landingSmsSendProgress?.[slug]?.message || 'ارسال نشد';
      if (status === 'waiting') return 'در صف ارسال';
      if (this.landingSmsWasSent(row, slug)) return 'ارسال شد';
      return '';
    },

    resetLandingSmsSendProgress(slugs = []) {
      const next = {};
      (Array.isArray(slugs) ? slugs : []).forEach((slug) => {
        next[slug] = { status: 'waiting', message: '' };
      });
      this.landingSmsSendProgress = next;
    },

    isLandingSmsSettingsError(message) {
      const text = String(message || '');
      return /الگوی پیامک تنظیم نشده|الگوی SHSMS|نام الگو|تعریف نشده|غیرفعال است|لینک لندینگ/.test(text);
    },

    formatLandingSmsError(message) {
      const text = String(message || '').trim();
      if (!text) return 'ارسال پیامک لندینگ انجام نشد.';
      if (text.includes('غیرفعال است')) {
        return 'الگوی «لینک لندینگ» در تنظیمات پیامک غیرفعال است.';
      }
      if (/الگوی SHSMS|نام الگو|تعریف نشده|تنظیم نشده/.test(text)) {
        return 'نام الگوی پیامک تنظیم نشده. در تنظیمات پیامک، الگوی «لینک لندینگ» را وارد کنید.';
      }
      return text;
    },

    async sendLandingSmsForRow(row) {
      if (this.landingSmsSending || !row) return;
      if (!this.can('followups.sms') && !this.permissions.includes('followups.columns.landing_sms.edit')) {
        this.landingSmsSendError = 'مجوز ارسال پیامک لندینگ را ندارید.';
        return;
      }
      const slugs = this.landingSmsPendingSlugs(row);
      const phone = String(row.phone || '').trim();
      if (!slugs.length) {
        this.landingSmsSendError = this.landingSmsValues(row).length
          ? 'همهٔ لندینگ‌های انتخاب‌شده برای این مخاطب قبلاً ارسال شده‌اند.'
          : 'ابتدا حداقل یک لندینگ برای این مخاطب انتخاب کنید.';
        return;
      }
      if (!phone) {
        this.landingSmsSendError = 'شماره تماس این مخاطب وارد نشده است.';
        return;
      }

      this.landingSmsSending = true;
      this.activeLandingSmsRow = row;
      this.landingSmsSendError = '';
      this.resetLandingSmsSendProgress(slugs);
      const failures = [];
      let sentCount = 0;
      try {
        // هر لندینگ جدا و پشت‌سرهم؛ پیشرفت همان لحظه روی منو دیده می‌شود.
        for (const slug of slugs) {
          this.landingSmsSendProgress = {
            ...this.landingSmsSendProgress,
            [slug]: { status: 'sending', message: '' },
          };
          try {
            const { data } = await axios.post('/api/sms/landing', {
              landing_slugs: [slug],
              patient_phone: phone,
              patient_name: row.fullName || '',
            });
            const result = data?.results?.[slug] || Object.values(data?.results || {})[0];
            if (result?.success) {
              row.landingSmsSent = { ...(row.landingSmsSent || {}), [slug]: result.sent_at || new Date().toISOString() };
              sentCount += 1;
              this.landingSmsSendProgress = {
                ...this.landingSmsSendProgress,
                [slug]: { status: 'sent', message: '' },
              };
            } else {
              const message = this.formatLandingSmsError(result?.message || `ارسال «${slug}» انجام نشد.`);
              failures.push(message);
              this.landingSmsSendProgress = {
                ...this.landingSmsSendProgress,
                [slug]: { status: 'failed', message },
              };
            }
          } catch (error) {
            const message = this.formatLandingSmsError(
              error.response?.data?.message || `ارسال «${slug}» انجام نشد.`
            );
            failures.push(message);
            this.landingSmsSendProgress = {
              ...this.landingSmsSendProgress,
              [slug]: { status: 'failed', message },
            };
          }
        }
        if (!sentCount && !failures.length) {
          failures.push(this.formatLandingSmsError('نام الگوی پیامک تنظیم نشده'));
        }
        if (sentCount) {
          await this.persistLandingSmsState();
        }
        if (sentCount && !failures.length) {
          this.landingSmsSendError = '';
          this.notify(`لینک لندینگ برای «${row.fullName || phone}» ارسال شد.`, 'success');
          this.closeLandingMenu();
        } else if (sentCount && failures.length) {
          this.landingSmsSendError = `بخشی از ارسال انجام شد. ${failures[0]}`;
        } else {
          this.landingSmsSendError = failures[0] || this.formatLandingSmsError('نام الگوی پیامک تنظیم نشده');
        }
      } finally {
        this.landingSmsSending = false;
        this.activeLandingSmsRow = null;
      }
    },

    async sendPendingLandingSms() {
      if (this.landingSmsSending) return;
      if (!this.can('followups.sms') && !this.permissions.includes('followups.columns.landing_sms.edit')) {
        this.notify('مجوز ارسال پیامک لندینگ را ندارید.');
        return;
      }
      const targets = this.pendingLandingSmsRows;
      if (!targets.length) {
        this.notify('ردیفی با لندینگ انتخاب‌شده و شماره تماس برای ارسال وجود ندارد.');
        return;
      }
      const confirm = await Swal.fire({
        icon: 'question',
        title: 'ارسال پیامک لندینگ',
        text: `لینک لندینگ برای ${targets.length.toLocaleString('fa-IR')} مخاطب ارسال شود؟`,
        showCancelButton: true,
        confirmButtonText: 'ارسال',
        cancelButtonText: 'انصراف',
      });
      if (!confirm.isConfirmed) return;

      this.landingSmsSending = true;
      this.closeLandingMenu();
      const queue = [];
      targets.forEach((row) => {
        this.landingSmsPendingSlugs(row).forEach((slug) => {
          queue.push({
            id: `${row._localId}:${slug}`,
            row,
            slug,
            label: this.landingPageTitle({ slug, title: slug }) || slug,
            status: 'waiting',
            message: '',
          });
        });
      });
      this.landingSmsBulkProgress = {
        total: queue.length,
        completed: 0,
        items: queue,
      };
      const failures = [];
      let sentCount = 0;
      try {
        for (const item of queue) {
          item.status = 'sending';
          this.landingSmsBulkProgress = {
            ...this.landingSmsBulkProgress,
            items: [...queue],
          };
          try {
            const { data } = await axios.post('/api/sms/landing', {
              landing_slugs: [item.slug],
              patient_phone: item.row.phone,
              patient_name: item.row.fullName || '',
            });
            const result = data?.results?.[item.slug] || Object.values(data?.results || {})[0];
            if (result?.success) {
              item.row.landingSmsSent = {
                ...(item.row.landingSmsSent || {}),
                [item.slug]: result.sent_at || new Date().toISOString(),
              };
              item.status = 'sent';
              sentCount += 1;
            } else {
              item.status = 'failed';
              item.message = this.formatLandingSmsError(result?.message || `ارسال «${item.slug}» انجام نشد.`);
              failures.push(`${item.row.fullName || item.row.phone}: ${item.message}`);
            }
          } catch (error) {
            item.status = 'failed';
            item.message = this.formatLandingSmsError(
              error.response?.data?.message || 'ارسال انجام نشد.'
            );
            failures.push(`${item.row.fullName || item.row.phone}: ${item.message}`);
          }
          this.landingSmsBulkProgress = {
            total: queue.length,
            completed: queue.filter((entry) => entry.status === 'sent' || entry.status === 'failed').length,
            items: [...queue],
          };
        }
        if (sentCount) {
          await this.persistLandingSmsState();
        }
        if (sentCount && !failures.length) {
          this.notify(`پیامک لندینگ برای ${sentCount.toLocaleString('fa-IR')} لینک ارسال شد.`, 'success');
        } else if (sentCount && failures.length) {
          this.notify(`بخشی از ارسال‌ها انجام شد (${sentCount.toLocaleString('fa-IR')}). ${failures[0]}`, 'warning');
        } else {
          this.notify(failures[0] || 'ارسال پیامک لندینگ انجام نشد.', 'error');
        }
      } finally {
        this.landingSmsSending = false;
        this.landingSmsBulkProgress = null;
      }
    },

    toggleLandingMenu(row, event) {
      event?.stopPropagation?.();
      event?.preventDefault?.();
      const rowId = String(row?._localId || '');
      if (!rowId) return;
      if (String(this.activeLandingRowId || '') === rowId) {
        this.closeLandingMenu();
        return;
      }

      this.activeFilter = null;
      this.filterAnchorEl = null;
      this.filterMenuStyle = {};
      this.closeSubsectionMenu();

      const anchor = event?.currentTarget || event?.target;
      const rect = anchor?.getBoundingClientRect?.() || { right: 280, bottom: 120, left: 20 };
      const menuWidth = 280;
      const gap = 6;
      const left = Math.max(8, Math.min(window.innerWidth - menuWidth - 8, rect.right - menuWidth));
      const top = Math.min(window.innerHeight - 24, rect.bottom + gap);
      this.landingMenuStyle = {
        top: `${Math.max(8, top)}px`,
        left: `${left}px`,
        right: "auto",
        width: `${menuWidth}px`,
        zIndex: '2147483575',
      };
      this.activeLandingRowId = rowId;
      this.landingSmsSendError = '';
      this.landingSmsSendProgress = {};
      if ((!this.landingSmsOptions.length || this.landingSmsLoadError) && !this.landingSmsLoading) {
        this.loadLandingSmsTags();
      }
    },

    toggleLandingSms(row, item) {
      const selected = this.landingSmsValues(row);
      if (selected.includes(item)) {
        row.landingSms = selected.filter((value) => value !== item);
        if (row.landingSmsSent && row.landingSmsSent[item]) {
          const next = { ...row.landingSmsSent };
          delete next[item];
          row.landingSmsSent = next;
        }
      } else {
        row.landingSms = [...selected, item];
      }
    },

    genderClass(val) {
      if (val === "زن") return "gender-female";
      if (val === "مرد") return "gender-male";
      return "";
    },

    statusClass(val) {
      if (val === "پاسخ داد") return "status-ok";
      if (val === "پاسخ نداد") return "status-no";
      if (val === "اشتباه") return "status-wrong";
      if (val === "پیگیری") return "status-follow";
      return "";
    },

    interestClass(val) {
      if (val === "1") return "interest-1";
      if (val === "2") return "interest-2";
      if (val === "3") return "interest-3";
      if (val === "ok") return "interest-ok";
      return "";
    },

    isMeaningfulLead(row) {
      if (followupRowHasDescription(row)) return true;
      return [
        row?.fullName,
        row?.phone,
        row?.contactDate,
        row?.followUpDate,
        row?.gender,
        row?.consultant,
        row?.source,
        row?.status,
        row?.interest,
        row?.reason,
      ].some(value => String(value || "").trim());
    },

    hasRegisteredAppointment(row) {
      if (!row?.appointmentRegistered) return false;
      return [
        row.appointmentDate,
        row.appointmentTime,
        row.appointmentPatientName,
        row.fullName,
        row.phone,
      ].some(value => String(value || "").trim());
    },

    campaignLeadRows(campaign) {
      return Array.isArray(campaign?.rows)
        ? campaign.rows.filter(row => this.isMeaningfulLead(row))
        : [];
    },

    campaignLeadStats(campaign) {
      return campaign?.lead_stats && typeof campaign.lead_stats === "object"
        ? campaign.lead_stats
        : null;
    },

    getLeadCount(campaign) {
      const stats = this.campaignLeadStats(campaign);
      if (stats && Number.isFinite(Number(stats.total))) return Number(stats.total);
      return this.campaignLeadRows(campaign).length;
    },

    getComputedRows(campaign) {
      return this.campaignLeadRows(campaign).filter((r) => !!r.status || !!r.interest);
    },

    getComputedCount(campaign) {
      return this.getComputedRows(campaign).length;
    },

    getAnsweredCount(campaign) {
      const stats = this.campaignLeadStats(campaign);
      if (stats && Number.isFinite(Number(stats.answered))) return Number(stats.answered);
      return this.campaignLeadRows(campaign).filter((r) => r.status === "پاسخ داد").length;
    },

    getNoAnswerCount(campaign) {
      const stats = this.campaignLeadStats(campaign);
      if (stats && Number.isFinite(Number(stats.no_answer))) return Number(stats.no_answer);
      return this.campaignLeadRows(campaign).filter((r) => r.status === "پاسخ نداد").length;
    },

    getUncalledCount(campaign) {
      const stats = this.campaignLeadStats(campaign);
      if (stats && Number.isFinite(Number(stats.uncalled))) return Number(stats.uncalled);
      return this.campaignLeadRows(campaign).filter((r) => !r.status).length;
    },

    getInterestCount(campaign, value) {
      const normalizedValue = normalizeInterest(value);
      const stats = this.campaignLeadStats(campaign);
      if (stats) {
        const key = normalizedValue === "ok" ? "appointment" : `interest_${normalizedValue}`;
        if (Number.isFinite(Number(stats[key]))) return Number(stats[key]);
      }
      return this.campaignLeadRows(campaign).filter(
        (r) => normalizeInterest(r.interest) === normalizedValue,
      ).length;
    },

    getAppointmentCount(campaign) {
      // مستقل از «کار انجام شد»: با انجام کار کم نمی‌شود.
      return this.getInterestCount(campaign, "ok");
    },

    getWorkDoneCount(campaign) {
      const stats = this.campaignLeadStats(campaign);
      if (stats && Number.isFinite(Number(stats.work_done))) return Number(stats.work_done);
      // افرادی که از همین کمپین نوبت گرفته‌اند و وضعیت نوبت‌شان «انجام شد» شده است.
      return this.campaignLeadRows(campaign).filter((row) => this.isFollowupAppointmentDone(row)).length;
    },

    calculateCampaignScore(campaign) {
      const stats = this.campaignLeadStats(campaign);
      if (stats && Number.isFinite(Number(stats.score))) return Number(stats.score);

      const validRows = this.getComputedRows(campaign);

      if (!validRows.length) return 0;

      let score = 0;

      validRows.forEach((r) => {
        if (r.status === "پاسخ داد") score += 20;
        if (r.status === "پاسخ نداد") score += 0;
        if (r.status === "پیگیری") score += 10;
        if (r.status === "اشتباه") score -= 5;

        if (r.interest === "1") score += 15;
        if (r.interest === "2") score += 35;
        if (r.interest === "3") score += 60;
        if (normalizeInterest(r.interest) === "ok") score += 80;
      });

      const finalScore = Math.round(score / validRows.length);
      return Math.max(0, Math.min(100, finalScore));
    },

    scoreClass(score) {
      if (score >= 75) return "score-excellent";
      if (score >= 50) return "score-good";
      if (score >= 25) return "score-medium";
      return "score-low";
    },

    hasTodayFollowups(campaign) {
      if (!this.isActiveFollowupCampaign(campaign)) return false;
      const stats = this.campaignLeadStats(campaign);
      if (stats && Number.isFinite(Number(stats.today))) return Number(stats.today) > 0;
      return Array.isArray(campaign.rows) && campaign.rows.some((r) => this.isDueForFollowupToday(r));
    },

    isActiveFollowupCampaign(campaign) {
      return String(campaign?.campaignStatus || 'active').trim().toLowerCase() === 'active';
    },

    isDueForFollowupToday(row) {
      const status = normalizeStatus(row?.status || '');
      const isPending = !row?.appointmentRegistered && !['پاسخ داد', 'اشتباه'].includes(status);
      return isPending && this.normalizeDateValue(row?.followUpDate) === this.getTodayString();
    },

    isMissedFollowup(row) {
      if (!row?.followUpDate || row?.appointmentRegistered) return false;
      const followUpDate = this.normalizeDateValue(row.followUpDate);
      // The latest value of followUpDate is the commitment that matters:
      // changing it postpones the follow-up, and clearing it marks it handled.
      // Only a date left unchanged after its whole day has passed is missed.
      return Boolean(followUpDate && followUpDate < this.getTodayString());
    },

    percent(value, total) {
      if (!total) return 0;
      return Math.round((value / total) * 100);
    },

    dashArray(value, total) {
      if (!total || !value) return "0 100";
      const p = (value / total) * 100;
      return `${p} ${100 - p}`;
    },

    segmentOffset(previousValues, total) {
      if (!total) return 25;
      const sum = previousValues.reduce((a, b) => a + b, 0);
      return 25 - ((sum / total) * 100);
    },

    formatMoney(val) {
      if (val === "" || val === null || val === undefined) return "—";
      const num = this.moneyToNumber(val);
      if (Number.isNaN(num)) return val;
      return num.toLocaleString("fa-IR") + " تومان";
    },

    moneyToNumber(value) {
      const normalized = this.normalizeDigits(value)
        .replace(/,/g, "")
        .replace(/[^\d.-]/g, "");
      const number = Number(normalized);
      return Number.isFinite(number) ? number : 0;
    },

    formatMoneyInput(value) {
      const number = this.moneyToNumber(value);
      return number ? number.toLocaleString("en-US") : "";
    },

    updateNewCampaignCost(event) {
      this.newCampaign.cost = this.moneyToNumber(event.target.value) || "";
    },

    normalizeDigits(value) {
      const persian = "۰۱۲۳۴۵۶۷۸۹";
      const arabic = "٠١٢٣٤٥٦٧٨٩";
      return String(value || "")
        .replace(/[۰-۹]/g, digit => persian.indexOf(digit))
        .replace(/[٠-٩]/g, digit => arabic.indexOf(digit));
    },

    normalizeDateValue(value) {
      if (!value) return "";
      if (value instanceof Date) return moment(value).format("YYYY-MM-DD");
      // تقویم در رویداد change یک شیء moment می‌فرستد؛ متد format آن نباید به‌جای مقدار تاریخ خوانده شود.
      if (moment.isMoment(value) || (typeof value === "object" && typeof value.isValid === "function" && typeof value.format === "function")) {
        return value.isValid() ? value.format("YYYY-MM-DD") : "";
      }
      if (typeof value === "function") return "";
      if (typeof value === "object") {
        const candidate = [value.format, value.date, value.value, value.display, value._d, value.target?.value]
          .find(item => item && typeof item !== "function");
        if (candidate && candidate !== value) return this.normalizeDateValue(candidate);
        return "";
      }

      const normalized = this.normalizeDigits(String(value).trim())
        .replace(/\//g, "-")
        .replace(/\s+/g, "");

      if (!normalized || /^0{4}-/.test(normalized)) return "";

      const jalali = moment(normalized, ["jYYYY-jMM-jDD", "jYYYY-jM-jD"], true);
      if (jalali.isValid() && Number(normalized.slice(0, 4)) < 1700) {
        return jalali.format("YYYY-MM-DD");
      }

      const gregorian = moment(normalized, ["YYYY-MM-DD", "YYYY-M-D"], true);
      if (gregorian.isValid()) return gregorian.format("YYYY-MM-DD");

      return normalized;
    },

    setNewCampaignDate(value) {
      const normalized = this.normalizeDateValue(value);
      if (normalized) {
        this.newCampaign.date = normalized;
        this.campaignDateError = "";
      }
    },

    formatDateFa(dateStr) {
      const raw = this.normalizeDateValue(dateStr);
      if (!raw) return "—";

      const parsed = moment(raw, ["YYYY-MM-DD", "YYYY-M-D"], true);
      if (parsed.isValid()) return parsed.format("jYYYY/jMM/jDD");

      const looseParsed = moment(raw);
      return looseParsed.isValid() ? looseParsed.format("jYYYY/jMM/jDD") : raw;
    },

    markBookedRowsInterest() {
      let changed = false;
      this.campaigns.forEach(campaign => (Array.isArray(campaign.rows) ? campaign.rows : []).forEach(row => {
        if (row.appointmentRegistered && !normalizeInterest(row.interest)) {
          row.interest = "ok";
          changed = true;
        }
      }));
      return changed;
    },

    runWithAutosaveSuspended(fn) {
      this.autosaveSuspendedDepth += 1;
      try {
        return fn();
      } finally {
        this.$nextTick(() => {
          this.autosaveSuspendedDepth = Math.max(0, this.autosaveSuspendedDepth - 1);
        });
      }
    },

    readPendingLeadDrafts() {
      try {
        const raw = localStorage.getItem(PENDING_DRAFTS_STORAGE_KEY);
        if (!raw) return {};
        const parsed = JSON.parse(raw);
        return parsed && typeof parsed === "object" && !Array.isArray(parsed) ? parsed : {};
      } catch {
        return {};
      }
    },

    writePendingLeadDrafts(map) {
      try {
        const entries = Object.entries(map || {}).filter(([, value]) =>
          value && ((Array.isArray(value.upserts) && value.upserts.length) || (Array.isArray(value.deletes) && value.deletes.length))
        );
        if (!entries.length) {
          localStorage.removeItem(PENDING_DRAFTS_STORAGE_KEY);
          return;
        }
        localStorage.setItem(PENDING_DRAFTS_STORAGE_KEY, JSON.stringify(Object.fromEntries(entries)));
      } catch (e) {
        console.warn("Pending drafts storage error", e);
      }
    },

    followupRowComparable(row) {
      if (!row || typeof row !== "object") return null;
      const copy = normalizeFollowupRowNotes({ ...row });
      delete copy._localDemo;
      return normalizeMergeValue(copy);
    },

    getDirtyLeadsForCampaign(campaign) {
      if (!campaign) return { upserts: [], baseRows: [], deletes: [] };
      const key = this.campaignStorageKey(campaign);
      const serverList = Array.isArray(this.campaignServerRows[key]) ? this.campaignServerRows[key] : [];
      const serverById = new Map();
      serverList.forEach(item => {
        if (item?._localId != null && String(item._localId).trim() !== "") {
          serverById.set(String(item._localId), item);
        }
      });

      const upserts = [];
      const baseRows = [];
      (Array.isArray(campaign.rows) ? campaign.rows : []).forEach(row => {
        if (!row || row._localDemo) return;
        const localId = String(row._localId ?? "").trim();
        const serverRow = localId ? serverById.get(localId) : null;
        if (!serverRow) {
          // ردیف خالی تازه (مثلاً چند کلیک روی +) تا وقتی داده‌ای وارد نشود به سرور ارسال نمی‌شود.
          if (this.isEmptyFollowupRow(row)) return;
          const next = normalizeFollowupRowNotes({ ...row });
          delete next._localDemo;
          upserts.push(next);
          return;
        }
        if (JSON.stringify(this.followupRowComparable(row)) !== JSON.stringify(this.followupRowComparable(serverRow))) {
          const next = normalizeFollowupRowNotes({ ...row });
          delete next._localDemo;
          upserts.push(next);
          baseRows.push(normalizeFollowupRowNotes({ ...serverRow }));
        }
      });

      const deletes = Array.from(new Set(
        (Array.isArray(campaign._deletedLocalIds) ? campaign._deletedLocalIds : [])
          .map(id => String(id || "").trim())
          .filter(Boolean)
      ));

      return { upserts, baseRows, deletes };
    },

    syncPendingLeadDraftsForCampaigns() {
      const drafts = this.readPendingLeadDrafts();
      this.allFollowupLists().forEach(campaign => {
        if (!campaign || campaign._rowsMode !== "paged" || !campaign._rowsHydrated) return;
        const key = this.campaignStorageKey(campaign);
        if (!key) return;
        const { upserts, baseRows, deletes } = this.getDirtyLeadsForCampaign(campaign);
        if (upserts.length || deletes.length) {
          drafts[key] = { upserts, baseRows, deletes, updatedAt: Date.now() };
        } else {
          delete drafts[key];
        }
      });
      this.writePendingLeadDrafts(drafts);
    },

    clearPendingLeadDrafts(campaign) {
      const key = this.campaignStorageKey(campaign);
      if (!key) return;
      const drafts = this.readPendingLeadDrafts();
      if (drafts[key]) {
        delete drafts[key];
        this.writePendingLeadDrafts(drafts);
      }
    },

    hasUnsavedCampaignChanges(targetCampaign = null) {
      if (this.campaignSaveInProgress || this.debouncedSaveLocal?.pending?.()) return true;
      const list = targetCampaign ? [targetCampaign] : this.allFollowupLists();
      return list.some(campaign => {
        if (!campaign) return false;
        if (!campaign._serverPersisted) return true;
        const key = this.campaignStorageKey(campaign);
        if (campaign._rowsMode === "paged") {
          const metaDirty = !campaign._board && this.campaignMetaPersistedFingerprints[key] !== this.campaignMetaFingerprint(campaign);
          const { upserts, deletes } = this.getDirtyLeadsForCampaign(campaign);
          return metaDirty || upserts.length > 0 || deletes.length > 0;
        }
        return this.campaignPersistedFingerprints[key] !== this.campaignFingerprint(campaign);
      });
    },

    saveCampaignsToLocal() {
      const now = new Date().toISOString();
      this.runWithAutosaveSuspended(() => {
        this.allFollowupLists().forEach(campaign => {
          const key = this.campaignStorageKey(campaign);
          const serverIds = new Set(
            (Array.isArray(this.campaignServerRows[key]) ? this.campaignServerRows[key] : [])
              .map(item => String(item?._localId ?? ""))
          );
          (Array.isArray(campaign.rows) ? campaign.rows : []).forEach(row => {
            if (!row || row._localDemo) return;
            const current = String(row.answeredWithoutInterestAt || "");
            if (row.status === "پاسخ داد" && !normalizeInterest(row.interest)) {
              if (!current && !serverIds.has(String(row._localId ?? ""))) {
                row.answeredWithoutInterestAt = now;
              }
            } else if (current !== "") {
              row.answeredWithoutInterestAt = "";
            }
          });
        });
      });

      this.syncPendingLeadDraftsForCampaigns();

      // فقط متادیتا و آمار را در localStorage نگه می‌داریم تا دادهٔ حجیم مرورگر را قفل نکند؛
      // پیش‌نویس ردیف‌های ذخیره‌نشده جداگانه در campaigns_flwup_pending_drafts_v1 نگه‌داری می‌شوند.
      const lean = this.campaigns.map(campaign => {
        const copy = { ...campaign };
        if (campaign._rowsMode === "paged" || campaign._rowsMode === "lean" || campaign.rows_omitted) {
          copy.rows = [];
          copy._rowsMode = "lean";
          copy._rowsHydrated = false;
          copy._leadsMeta = null;
          copy._deletedLocalIds = [];
          copy.rows_omitted = true;
        }
        delete copy._leadsRequestId;
        delete copy._leadsInFlightKey;
        delete copy._leadsInFlightPromise;
        delete copy._demoFilterSeeded;
        return copy;
      });
      localStorage.setItem("campaigns_flwup_v1", JSON.stringify(lean));
      window.dispatchEvent(new CustomEvent("app:notifications-changed"));
    },

    campaignApiPayload(campaign, { includeRows = true } = {}) {
      const uiPayload = JSON.parse(JSON.stringify(campaign));
      delete uiPayload._serverPersisted;
      delete uiPayload._demoFilterSeeded;
      delete uiPayload.lead_stats;
      delete uiPayload.rows_omitted;
      delete uiPayload._rowsMode;
      delete uiPayload._rowsHydrated;
      delete uiPayload._leadsMeta;
      delete uiPayload._deletedLocalIds;
      delete uiPayload._leadsRequestId;
      delete uiPayload._leadsInFlightKey;
      delete uiPayload._leadsInFlightPromise;
      if (!Array.isArray(campaign.banners)) {
        delete uiPayload.banners;
        if (!campaign.attachmentData) delete uiPayload.attachmentData;
      }
      if (!includeRows) {
        delete uiPayload.rows;
      } else if (Array.isArray(uiPayload.rows)) {
        uiPayload.rows = uiPayload.rows
          .filter(row => !row?._localDemo)
          .map(row => {
            const next = normalizeFollowupRowNotes({ ...row });
            delete next._localDemo;
            return next;
          });
      }
      const normalizedDate = this.normalizeDateValue(campaign.date);
      const serverDate = normalizedDate && moment(normalizedDate, 'YYYY-MM-DD', true).isValid()
        ? moment(normalizedDate, 'YYYY-MM-DD').format('jYYYY-jMM-jDD')
        : null;
      return {
        name: campaign.title || 'کمپین بدون عنوان',
        starts_on: serverDate,
        ends_on: serverDate,
        budget: this.moneyToNumber(campaign.cost) || 0,
        note: this.isGeneralFollowupCampaign(campaign) ? '__system_general_followups__' : (campaign.sourceName || campaign.source || null),
        active: !this.isCampaignArchived(campaign),
        ui_payload: uiPayload,
      };
    },

    campaignStorageKey(campaign) {
      return String(campaign?.id ?? campaign?._localId ?? "");
    },

    campaignMetaFingerprint(campaign) {
      const {
        _serverPersisted,
        _rowsMode,
        _rowsHydrated,
        _leadsMeta,
        _leadsRequestId,
        _leadsInFlightKey,
        _leadsInFlightPromise,
        _deletedLocalIds,
        _demoFilterSeeded,
        rows_omitted,
        lead_stats,
        rows,
        ...meta
      } = campaign || {};
      return JSON.stringify(normalizeMergeValue(meta));
    },

    campaignFingerprint(campaign) {
      // نرمال‌شده تا تفاوت ""/null و ترتیب کلیدها بین نسخهٔ محلی و سرور، ذخیرهٔ بی‌پایان نسازد.
      const {
        _serverPersisted,
        _rowsMode,
        _rowsHydrated,
        _leadsMeta,
        _leadsRequestId,
        _leadsInFlightKey,
        _leadsInFlightPromise,
        _deletedLocalIds,
        _demoFilterSeeded,
        rows_omitted,
        lead_stats,
        ...rest
      } = campaign || {};
      if (_rowsMode === 'lean' || _rowsMode === 'paged') {
        const { rows, ...meta } = rest;
        const key = this.campaignStorageKey(campaign);
        const persistedIds = new Set(
          (Array.isArray(this.campaignServerRows[key]) ? this.campaignServerRows[key] : [])
            .map(item => String(item?._localId ?? ""))
        );
        const effectiveRows = _rowsMode === 'paged'
          ? (Array.isArray(rows) ? rows : [])
              .filter(row => row && !row._localDemo)
              .filter(row => persistedIds.has(String(row._localId ?? "")) || !this.isEmptyFollowupRow(row))
              .map(row => normalizeFollowupRowNotes({ ...row }))
          : [];
        return JSON.stringify(normalizeMergeValue({
          ...meta,
          _rowsMode,
          _deletedLocalIds: _deletedLocalIds || [],
          rows: effectiveRows,
        }));
      }
      return JSON.stringify(normalizeMergeValue(rest));
    },

    markCampaignPersisted(campaign) {
      const key = this.campaignStorageKey(campaign);
      if (!key) return;
      this.campaignPersistedFingerprints[key] = this.campaignFingerprint(campaign);
      this.campaignMetaPersistedFingerprints[key] = this.campaignMetaFingerprint(campaign);
    },

    markCampaignsPersisted(campaigns = this.campaigns) {
      (campaigns || []).forEach(campaign => this.markCampaignPersisted(campaign));
    },

    rememberServerRows(campaign, rows) {
      const key = this.campaignStorageKey(campaign);
      if (key) {
        this.campaignServerRows[key] = cloneRows(
          (Array.isArray(rows) ? rows : []).filter(row => row && !row._localDemo)
        );
      }
    },

    /**
     * ذخیرهٔ کمپین روی سرور با ادغام ردیف‌ها؛ تغییر هم‌زمان کاربرهای دیگر پاک نمی‌شود.
     * overrides تغییرات فرم کمپین است که فقط بعد از ذخیرهٔ موفق روی خود کمپین می‌نشیند.
     */
    async putCampaign(campaign, overrides = {}) {
      if (campaign._board) return this.syncCampaignLeads(campaign);
      const key = this.campaignStorageKey(campaign);
      const pagedOrLean = campaign._rowsMode === "lean" || campaign._rowsMode === "paged";
      if (pagedOrLean) {
        const hasOverrides = overrides && Object.keys(overrides).length > 0;
        if (hasOverrides) Object.assign(campaign, overrides);
        const metaChanged = hasOverrides || this.campaignMetaPersistedFingerprints[key] !== this.campaignMetaFingerprint(campaign);
        let data = null;

        if (metaChanged) {
          const snapshot = JSON.parse(JSON.stringify(campaign));
          const response = await axios.put(
            `/api/campaigns/${campaign.id}`,
            this.campaignApiPayload(snapshot, { includeRows: false }),
          );
          data = response.data;
          if (data?.lead_stats) campaign.lead_stats = data.lead_stats;
          this.campaignMetaPersistedFingerprints[key] = this.campaignMetaFingerprint(campaign);
        }

        if (campaign._rowsMode === "paged") {
          const syncData = await this.syncCampaignLeads(campaign);
          return syncData || data;
        }

        this.markCampaignPersisted(campaign);
        return data;
      }

      const baseRows = cloneRows(this.campaignServerRows[key]);
      const snapshot = JSON.parse(JSON.stringify({ ...campaign, ...overrides }));
      const payload = { ...this.campaignApiPayload(snapshot), base_rows: baseRows };

      try {
        const { data } = await axios.put(`/api/campaigns/${campaign.id}`, payload);
        Object.assign(campaign, overrides);
        const serverRows = Array.isArray(data?.ui_payload?.rows) ? data.ui_payload.rows : [];
        this.runWithAutosaveSuspended(() => {
          campaign.rows = mergeRowLists(snapshot.rows, serverRows, campaign.rows, "mine").rows;
          this.normalizeCampaignRows(campaign);
        });
        this.rememberServerRows(campaign, serverRows);
        this.campaignPersistedFingerprints[key] = this.campaignFingerprint({ ...snapshot, ...overrides, rows: serverRows });
        this.campaignMetaPersistedFingerprints[key] = this.campaignMetaFingerprint({ ...snapshot, ...overrides });
        return data;
      } catch (error) {
        const serverCampaign = error.response?.status === 409 ? error.response.data?.campaign : null;
        if (serverCampaign) {
          const serverRows = Array.isArray(serverCampaign.ui_payload?.rows) ? serverCampaign.ui_payload.rows : [];
          this.runWithAutosaveSuspended(() => {
            campaign.rows = mergeRowLists(baseRows, serverRows, campaign.rows, "theirs").rows;
            this.normalizeCampaignRows(campaign);
          });
          this.rememberServerRows(campaign, serverRows);
          const names = (error.response.data?.conflicts || [])
            .map(conflict => serverRows.find(row => String(row._localId) === String(conflict.row_id)))
            .map(row => String(row?.fullName || row?.phone || '').trim())
            .filter(Boolean);
          this.notify(`${names.length ? `«${names.join('، ')}»` : 'یکی از سرنخ‌ها'} هم‌زمان توسط کاربر دیگری تغییر کرده بود؛ نسخهٔ ذخیره‌شدهٔ آن نمایش داده شد. لطفاً دوباره بررسی کنید.`);
          this.saveCampaignsToLocal();
        }
        throw error;
      }
    },

    async syncCampaignLeads(campaign, overrides = {}) {
      if (overrides && Object.keys(overrides).length > 0) Object.assign(campaign, overrides);
      const key = this.campaignStorageKey(campaign);
      const { upserts, baseRows, deletes } = this.getDirtyLeadsForCampaign(campaign);
      if (!upserts.length && !deletes.length) {
        this.clearPendingLeadDrafts(campaign);
        this.markCampaignPersisted(campaign);
        return null;
      }

      const sentById = new Map(upserts.map(row => [String(row._localId), cloneRows([row])[0]]));
      const prevServerIds = new Set(
        (Array.isArray(this.campaignServerRows[key]) ? this.campaignServerRows[key] : [])
          .map(row => String(row?._localId ?? ""))
      );

      const { data } = await axios.post(campaign._board ? `/api/followups/board/${campaign._board}/sync` : `/api/campaigns/${campaign.id}/leads/sync`, {
        upserts,
        base_rows: baseRows,
        deletes,
      });

      const returnedUpserted = Array.isArray(data?.upserted) ? data.upserted : [];
      const returnedDeleted = new Set((Array.isArray(data?.deleted) ? data.deleted : deletes).map(id => String(id)));
      const conflicts = Array.isArray(data?.conflicts) ? data.conflicts : [];
      const conflictRowIds = new Set(conflicts.map(item => String(item?.row_id ?? "")));

      // به‌روزرسانی خط پایهٔ سرور برای ردیف‌های همگام‌شده و حذف‌شده
      const serverMap = new Map();
      (Array.isArray(this.campaignServerRows[key]) ? this.campaignServerRows[key] : []).forEach(row => {
        const id = String(row?._localId ?? "");
        if (id && !returnedDeleted.has(id)) serverMap.set(id, row);
      });
      let insertedCount = 0;
      returnedUpserted.forEach(row => {
        const id = String(row?._localId ?? "");
        if (!id) return;
        if (!prevServerIds.has(id)) insertedCount += 1;
        serverMap.set(id, normalizeFollowupRowNotes({ ...row }));
      });
      this.campaignServerRows[key] = cloneRows(Array.from(serverMap.values()));

      this.runWithAutosaveSuspended(() => {
        if (data?.lead_stats) campaign.lead_stats = data.lead_stats;
        if (Array.isArray(campaign._deletedLocalIds)) {
          campaign._deletedLocalIds = campaign._deletedLocalIds.filter(id => !returnedDeleted.has(String(id)));
        }
        if (campaign._leadsMeta && (insertedCount > 0 || returnedDeleted.size > 0)) {
          const nextTotal = Math.max(0, Number(campaign._leadsMeta.total || 0) + insertedCount - returnedDeleted.size);
          campaign._leadsMeta = {
            ...campaign._leadsMeta,
            total: nextTotal,
            last_page: Math.max(1, Math.ceil(nextTotal / Math.max(1, Number(campaign._leadsMeta.per_page || this.leadsPerPage)))),
          };
        }

        // ادغام ردیف‌های برگشتی سرور با وضعیت فعلی صفحه بدون از بین بردن تایپ جدیدِ حین ارسال
        if (returnedUpserted.length && Array.isArray(campaign.rows)) {
          const returnedById = new Map(returnedUpserted.map(row => [String(row._localId), normalizeFollowupRowNotes({ ...row })]));
          campaign.rows = campaign.rows.map(localRow => {
            const id = String(localRow?._localId ?? "");
            if (!id || !returnedById.has(id)) return localRow;
            const serverRow = returnedById.get(id);
            const sentRow = sentById.get(id);
            const conflictMode = conflictRowIds.has(id) ? "theirs" : "mine";
            if (!sentRow) return serverRow;
            return mergeRowLists([sentRow], [serverRow], [localRow], conflictMode).rows[0] || serverRow;
          });
        }
      });

      if (conflicts.length) {
        const names = conflicts
          .map(conflict => returnedUpserted.find(row => String(row._localId) === String(conflict.row_id)))
          .map(row => String(row?.fullName || row?.phone || '').trim())
          .filter(Boolean);
        this.notify(`${names.length ? `«${names.join('، ')}»` : 'یکی از سرنخ‌ها'} هم‌زمان توسط کاربر دیگری تغییر کرده بود؛ نسخهٔ ذخیره‌شدهٔ آن نمایش داده شد. لطفاً دوباره بررسی کنید.`);
      }

      const remaining = this.getDirtyLeadsForCampaign(campaign);
      if (!remaining.upserts.length && !remaining.deletes.length) {
        this.clearPendingLeadDrafts(campaign);
      } else {
        this.syncPendingLeadDraftsForCampaigns();
      }
      this.markCampaignPersisted(campaign);
      if (campaign._board) {
        this.applyBoardInfo(campaign._board, data || {});
        this.pruneBoardRows();
      } else {
        this.loadBoardCounts();
      }
      this.loadFollowupAlerts();
      return data;
    },

    async flushPendingCampaignSave(campaign = null) {
      if (this.endCampaignInputTimer) {
        clearTimeout(this.endCampaignInputTimer);
        this.endCampaignInputTimer = null;
      }
      this.campaignInputActive = false;
      this.debouncedSaveLocal?.cancel?.();

      if (this._campaignSavePromise) {
        try {
          await this._campaignSavePromise;
        } catch {
          // خطای ذخیرهٔ قبلی قبلاً ثبت شده است.
        }
      }

      if (this.hasUnsavedCampaignChanges(campaign)) {
        this.saveCampaignsToLocal();
        await this.saveCampaignsToServer();
      }
    },

    async saveCampaignsToServer() {
      if (this.campaignsLoadingFromServer) return;
      if (this.campaignSaveInProgress) {
        this.campaignSaveQueued = true;
        return this._campaignSavePromise;
      }

      const changedCampaigns = this.allFollowupLists().filter(campaign => {
        if (!campaign._serverPersisted) return true;
        const key = this.campaignStorageKey(campaign);
        if (campaign._rowsMode === "paged") {
          const metaDirty = !campaign._board && this.campaignMetaPersistedFingerprints[key] !== this.campaignMetaFingerprint(campaign);
          const { upserts, deletes } = this.getDirtyLeadsForCampaign(campaign);
          return metaDirty || upserts.length > 0 || deletes.length > 0;
        }
        return this.campaignPersistedFingerprints[key] !== this.campaignFingerprint(campaign);
      });
      if (!changedCampaigns.length) return;

      this.campaignSaveInProgress = true;
      const run = (async () => {
        try {
          for (const campaign of changedCampaigns) {
            try {
              if (campaign._serverPersisted) {
                await this.putCampaign(campaign);
              } else if (this.normalizeCampaignNameKey(campaign) && this.campaigns.some(other => other !== campaign && other._serverPersisted && !this.isGeneralFollowupCampaign(other) && this.normalizeCampaignNameKey(other) === this.normalizeCampaignNameKey(campaign))) {
                // کمپین هم‌نام قبلاً روی سرور هست؛ نسخهٔ محلی دوباره POST نشود.
                this.campaigns = this.campaigns.filter(item => item !== campaign);
              } else {
                const previousKey = this.campaignStorageKey(campaign);
                const { data } = await axios.post('/api/campaigns', this.campaignApiPayload(campaign));
                campaign.id = data.id;
                campaign._serverPersisted = true;
                if (previousKey && previousKey !== this.campaignStorageKey(campaign)) {
                  delete this.campaignPersistedFingerprints[previousKey];
                  delete this.campaignMetaPersistedFingerprints[previousKey];
                  delete this.campaignServerRows[previousKey];
                }
                this.rememberServerRows(campaign, data?.ui_payload?.rows);
                if (data?.lead_stats) campaign.lead_stats = data.lead_stats;
                this.markCampaignPersisted(campaign);
              }
            } catch (error) {
              console.error('Campaign server save error', error);
            }
          }
        } finally {
          this.campaignSaveInProgress = false;
          this._campaignSavePromise = null;
        }

        if (this.campaignSaveQueued) {
          this.campaignSaveQueued = false;
          this.debouncedSaveLocal();
        }
      })();
      this._campaignSavePromise = run;
      return run;
    },

    async loadFollowupAlerts() {
      try {
        const { data } = await axios.get('/api/followups/alerts');
        this.followupAlerts = {
          today: Array.isArray(data?.today) ? data.today : [],
          missed: Array.isArray(data?.missed) ? data.missed : [],
        };
      } catch (error) {
        console.error('Followup alerts load error', error);
      }
    },

    runWithLeadsReloadSuppressed(fn) {
      this.suppressLeadsReloadDepth += 1;
      try {
        return fn();
      } finally {
        this.$nextTick(() => {
          this.suppressLeadsReloadDepth = Math.max(0, this.suppressLeadsReloadDepth - 1);
        });
      }
    },

    queueActiveLeadsReload() {
      if (this.suppressLeadsReloadDepth > 0) return;
      if (!this.activeCampaign || this.activeCampaign._rowsMode !== 'paged') return;
      if (this.campaignsLoadingFromServer || this.leadsPageLoading) return;
      clearTimeout(this._leadsReloadTimer);
      this._leadsReloadTimer = setTimeout(() => {
        if (this.activeCampaign && this.suppressLeadsReloadDepth === 0) {
          this.loadCampaignLeadsPage(this.activeCampaign, 1);
        }
      }, 280);
    },

    queueReportCustomersReload() {
      if (!this.showDateReportModal || this.reportFilterTab !== 'customers') return;
      clearTimeout(this._reportCustomersReloadTimer);
      this._reportCustomersReloadTimer = setTimeout(() => {
        this.loadReportCustomersPage(this.reportCustomersPage || 1);
      }, 40);
    },

    reportCustomersQueryParams(page = 1) {
      const params = {
        page: Math.max(1, Number(page) || 1),
        per_page: this.reportCustomersPerPage,
      };
      const term = String(this.reportSearch || '').trim();
      if (term) params.q = term;
      const filters = this.selectedReportFilters || {};
      ['gender', 'consultant', 'source', 'status', 'interest', 'reason'].forEach((key) => {
        if (Array.isArray(filters[key]) && filters[key].length) params[key] = filters[key];
      });
      if (this.reportDateFrom) params.contact_date_from = this.reportDateFrom;
      if (this.reportDateTo) params.contact_date_to = this.reportDateTo;
      return params;
    },

    async loadReportCustomersPage(page = 1) {
      if (!this.showDateReportModal || this.reportFilterTab !== 'customers') return;
      const requestId = ++this.reportCustomersRequestId;
      this.reportCustomersPage = Math.max(1, Number(page) || 1);
      this.reportCustomersLoading = true;
      this.reportCustomersError = '';
      try {
        const { data } = await axios.get('/api/followups/customers', {
          params: this.reportCustomersQueryParams(this.reportCustomersPage),
        });
        if (requestId !== this.reportCustomersRequestId) return;
        this.reportCustomerRows = Array.isArray(data?.data) ? data.data : [];
        this.reportCustomerMeta = data?.meta || null;
        this.$nextTick(() => this.refreshFollowupHistoryCounts(this.reportCustomerRows));
      } catch (error) {
        if (requestId !== this.reportCustomersRequestId) return;
        console.error('Report customers load error', error);
        this.reportCustomersError = error.response?.data?.message || 'بارگذاری فیلتر مشتری‌ها انجام نشد.';
        this.reportCustomerRows = [];
        this.reportCustomerMeta = null;
      } finally {
        if (requestId === this.reportCustomersRequestId) this.reportCustomersLoading = false;
      }
    },

    async ensureCampaignLeadsLoaded(campaign, { focusLocalId = "" } = {}) {
      campaign = this.findCampaign(campaign?.id) || campaign;
      if (!campaign?._serverPersisted) return;
      if (campaign._board) { await this.loadCampaignLeadsPage(campaign, 1); return; }
      const targetId = String(focusLocalId || "").trim();
      if (campaign._rowsMode === 'paged' && campaign._rowsHydrated) {
        if (!targetId) {
          if ((campaign._leadsMeta?.current_page || 1) > 1 || campaign._lastLeadsFiltered) {
            await this.loadCampaignLeadsPage(campaign, 1);
          }
          return;
        }
        const alreadyVisible = !campaign._lastLeadsFiltered
          && (Array.isArray(campaign.rows) ? campaign.rows : [])
            .some(row => String(row?._localId ?? "") === targetId);
        if (alreadyVisible) {
          this.$nextTick(() => this.scrollToHighlightedFollowupRow());
          return;
        }
        await this.loadCampaignLeadsPage(campaign, 1, { focusLocalId: targetId });
        return;
      }
      await this.loadCampaignLeadsPage(campaign, 1, { focusLocalId: targetId, skipFlush: true });
    },

    activeLeadsQueryParams(page = 1, focusLocalId = "") {
      const params = {
        page: Math.max(1, Number(page) || 1),
        per_page: this.leadsPerPage,
      };
      const focus = String(focusLocalId || "").trim();
      if (focus) params.focus_local_id = focus;
      const term = String(this.campaignSearch || '').trim();
      if (term) params.q = term;
      const filters = this.selectedFilters || {};
      ['gender', 'consultant', 'source', 'status', 'interest', 'reason', 'subsection'].forEach((key) => {
        if (Array.isArray(filters[key]) && filters[key].length) params[key] = filters[key];
      });
      const contact = this.dateFilters?.contactDate || {};
      const follow = this.dateFilters?.followUpDate || {};
      if (contact.from) params.contact_date_from = contact.from;
      if (contact.to) params.contact_date_to = contact.to;
      if (follow.from) params.follow_up_date_from = follow.from;
      if (follow.to) params.follow_up_date_to = follow.to;
      if (this.activeBoard) {
        if (this.boardType !== 'all') params.type = this.boardType;
        if (this.boardDueToday) params.due_today = 1;
        if (this.generalDateSort.key) Object.assign(params, { sort: this.generalDateSort.key, direction: this.generalDateSort.direction });
      }
      return params;
    },

    async loadCampaignLeadsPage(campaign, page = 1, options = {}) {
      campaign = this.findCampaign(campaign?.id) || campaign;
      if (!campaign?._serverPersisted || !campaign.id) return;
      clearTimeout(this._leadsReloadTimer);
      const focusLocalId = String(options?.focusLocalId || "").trim();
      const params = this.activeLeadsQueryParams(page, focusLocalId);
      const hasActiveFilters = Boolean(
        params.q
        || params.gender
        || params.consultant
        || params.source
        || params.status
        || params.interest
        || params.reason
        || params.subsection
        || params.contact_date_from
        || params.contact_date_to
        || params.follow_up_date_from
        || params.follow_up_date_to
      );
      const queryKey = `${campaign.id}:${JSON.stringify(params)}`;

      if (campaign._leadsInFlightKey === queryKey && campaign._leadsInFlightPromise) {
        return campaign._leadsInFlightPromise;
      }

      const task = (async () => {
        const requestId = `${campaign.id}:${page}:${focusLocalId}:${Date.now()}:${Math.random()}`;
        campaign._leadsRequestId = requestId;
        this.leadsPageLoading = true;
        this.leadsPageError = '';

        try {
          if (!options?.skipFlush && campaign._rowsMode === 'paged' && campaign._rowsHydrated) {
            await this.flushPendingCampaignSave(campaign);
            if (campaign._leadsRequestId !== requestId) return;
          }

          const key = this.campaignStorageKey(campaign);
          const unsavedBeforeReload = (campaign._rowsMode === 'paged' && campaign._rowsHydrated)
            ? this.getDirtyLeadsForCampaign(campaign)
            : { upserts: [], baseRows: [], deletes: [] };

          const { data } = await axios.get(campaign._board ? `/api/followups/board/${campaign._board}` : `/api/campaigns/${campaign.id}/leads`, { params });
          if (campaign._leadsRequestId !== requestId) return;

          const serverPageRows = Array.isArray(data?.data) ? data.data : [];
          const normalizedServerRows = serverPageRows.map(row => normalizeFollowupRowNotes({ ...row }));

          // بازیابی پیش‌نویس‌های ذخیره‌نشده (در صورت خطای شبکه یا رفرش حین ذخیره)
          const savedDrafts = this.readPendingLeadDrafts();
          const campaignDraft = savedDrafts[key] || null;
          const preserveUpserts = unsavedBeforeReload.upserts.length
            ? unsavedBeforeReload.upserts
            : (Array.isArray(campaignDraft?.upserts) ? campaignDraft.upserts : []);
          const preserveDeletes = new Set([
            ...unsavedBeforeReload.deletes,
            ...(Array.isArray(campaignDraft?.deletes) ? campaignDraft.deletes : []),
          ].map(id => String(id)));

          const mergedRows = normalizedServerRows.filter(row => !preserveDeletes.has(String(row._localId ?? "")));
          const serverById = new Map(mergedRows.map(row => [String(row._localId ?? ""), row]));
          const pendingNewRows = [];
          preserveUpserts.forEach(draftRow => {
            const id = String(draftRow?._localId ?? "");
            if (!id) return;
            if (serverById.has(id)) {
              const idx = mergedRows.findIndex(r => String(r._localId ?? "") === id);
              if (idx >= 0) mergedRows.splice(idx, 1, normalizeFollowupRowNotes({ ...draftRow }));
            } else if ((data?.meta?.current_page || 1) === 1) {
              pendingNewRows.push(normalizeFollowupRowNotes({ ...draftRow }));
            }
          });
          const finalRows = [...pendingNewRows, ...mergedRows];

          this.runWithAutosaveSuspended(() => {
            campaign.rows = finalRows;
            campaign._leadsMeta = data?.meta || null;
            campaign._lastLeadsFiltered = hasActiveFilters;
            if (data?.lead_stats) campaign.lead_stats = data.lead_stats;
            campaign._rowsMode = 'paged';
            campaign._rowsHydrated = true;
            campaign.rows_omitted = false;
            campaign._deletedLocalIds = Array.from(preserveDeletes);
            this.normalizeCampaignRows(campaign);
          });

          if (campaign._board) {
            this.applyBoardInfo(campaign._board, data || {});
            if (this.activeBoard === campaign._board) this.automaticSmsByRow = data?.automatic_sms || {};
            this.$nextTick(() => this.loadFollowupAppointmentStatuses());
          }

          this.rememberServerRows(campaign, normalizedServerRows);
          if (!preserveUpserts.length && !preserveDeletes.size) {
            this.markCampaignPersisted(campaign);
          } else {
            this.campaignMetaPersistedFingerprints[key] = this.campaignMetaFingerprint(campaign);
            this.debouncedSaveLocal?.();
          }

          this.hydrateFollowupPatientProfilesForCampaign(campaign);
          this.$nextTick(() => this.refreshFollowupHistoryCounts());
          if (this.highlightedFollowupRowId) {
            this.$nextTick(() => this.scrollToHighlightedFollowupRow());
          }
        } catch (error) {
          console.error('Campaign leads page load error', error);
          this.leadsPageError = error.response?.data?.message || 'بارگذاری سرنخ‌ها انجام نشد.';
        } finally {
          if (campaign._leadsRequestId === requestId) this.leadsPageLoading = false;
        }
      })();

      campaign._leadsInFlightKey = queryKey;
      campaign._leadsInFlightPromise = task;
      try {
        return await task;
      } finally {
        if (campaign._leadsInFlightPromise === task) {
          campaign._leadsInFlightKey = "";
          campaign._leadsInFlightPromise = null;
        }
      }
    },

    async hydrateFollowupPatientProfilesForCampaign(campaign) {
      const rows = (Array.isArray(campaign?.rows) ? campaign.rows : [])
        .filter(row => row && !row._localDemo)
        .filter(row => this.normalizePhoneLookup(row.phone).length >= 10)
        .filter(row => !row.patient_id || !row.customer_level || !row.avatarUrl);
      const seen = new Set();
      const uniqueRows = rows.filter(row => {
        const phone = this.normalizePhoneLookup(row.phone);
        if (seen.has(phone)) return false;
        seen.add(phone);
        return true;
      }).slice(0, 30);

      if (!uniqueRows.length) return;
      const key = this.campaignStorageKey(campaign);

      await Promise.all(uniqueRows.map(async row => {
        try {
          const phoneKey = this.normalizePhoneLookup(row.phone);
          const { data: patient } = await axios.get(`/api/patients/find-by-phone/${encodeURIComponent(phoneKey)}`);
          if (!patient) return;
          const applyDisplayFields = (item) => {
            if (!item || this.normalizePhoneLookup(item.phone) !== phoneKey) return;
            item.patient_id = patient.id || item.patient_id || '';
            item.file_number = patient.file_number || item.file_number || '';
            item.customer_level = patient.customer_level || item.customer_level || 'silver';
            item.profile_thumbnail_url = patient.profile_thumbnail_url || item.profile_thumbnail_url || '';
            item.profile_photo_url = patient.profile_photo_url || item.profile_photo_url || '';
            item.avatar_url = patient.avatar_url || item.avatar_url || '';
            item.avatarUrl = avatarUrl(patient) || item.avatarUrl || '';
          };
          const wasClean = !this.hasUnsavedCampaignChanges(campaign);
          this.runWithAutosaveSuspended(() => {
            (campaign.rows || []).forEach(applyDisplayFields);
            (Array.isArray(this.campaignServerRows[key]) ? this.campaignServerRows[key] : []).forEach(applyDisplayFields);
          });
          if (wasClean) this.markCampaignPersisted(campaign);
        } catch (error) {
          if (error.response?.status !== 404) console.warn('دریافت اطلاعات پرونده پیگیری انجام نشد.', error);
        }
      }));
    },

    async loadCampaignsFromServer() {
      this.campaignsLoadingFromServer = true;
      try {
        this.loadCampaignsFromLocal();
        const localCampaigns = this.campaigns.slice();
        const { data } = await axios.get('/api/campaigns');
        if (Array.isArray(data) && data.length) {
          const sharedCampaigns = data.map(item => this.normalizeCampaignRows({
            ...(item.ui_payload || {}),
            id: item.id,
            title: item.ui_payload?.title || item.name || '',
            date: item.ui_payload?.date || item.starts_on || '',
            cost: item.ui_payload?.cost ?? item.budget ?? '',
            campaignStatus: item.ui_payload?.campaignStatus || (item.active ? 'active' : 'archived'),
            rows: [],
            lead_stats: item.lead_stats || null,
            rows_omitted: item.rows_omitted !== false,
            _rowsMode: 'lean',
            _rowsHydrated: false,
            _leadsMeta: null,
            _deletedLocalIds: [],
            _serverPersisted: true,
          }));
          const serverIds = new Set(sharedCampaigns.map(campaign => String(campaign.id)));
          const serverNames = new Set(sharedCampaigns.map(campaign => this.normalizeCampaignNameKey(campaign)).filter(Boolean));
          const unsyncedLocalCampaigns = localCampaigns.filter(campaign =>
            !campaign._serverPersisted
            && !serverIds.has(String(campaign.id))
            && !serverNames.has(this.normalizeCampaignNameKey(campaign))
          );
          unsyncedLocalCampaigns.forEach(campaign => this.normalizeCampaignRows(campaign));
          this.campaigns = this.dedupeCampaignsByName([...sharedCampaigns, ...unsyncedLocalCampaigns]);
          sharedCampaigns.forEach(campaign => this.rememberServerRows(campaign, []));
          this.markCampaignsPersisted(sharedCampaigns);
          this.saveCampaignsToLocal();
          await this.loadFollowupAlerts();
          return;
        }

        this.campaigns = this.dedupeCampaignsByName(localCampaigns);
      } catch (error) {
        console.error('Campaign server load error', error);
        this.loadCampaignsFromLocal();
        this.applyCampaignNameDedupe();
      } finally {
        this.campaignsLoadingFromServer = false;
        this._campaignsLoadedOnce = true;
        // ردیفی که از همین پیگیری نوبت گرفته ولی تمایلش خالی مانده، «وقت داده شد» می‌شود.
        if (this.markBookedRowsInterest()) this.debouncedSaveLocal?.();
        this.loadFollowupAppointmentStatuses();
        this.applyCampaignNameDedupe();
        if (this.campaigns.some(campaign => !campaign._serverPersisted)) {
          await this.saveCampaignsToServer();
          this.applyCampaignNameDedupe();
          this.saveCampaignsToLocal();
        }
        // نتیجهٔ نوبتی که حین بارگذاری رسیده، حالا روی دادهٔ سرور اعمال می‌شود.
        if (this.pendingAppointmentResult) {
          const pendingResult = this.pendingAppointmentResult;
          this.pendingAppointmentResult = null;
          this.applyAppointmentResult(pendingResult);
        }
        if (this.openFollowupRequest) this.openRequestedFollowups(this.openFollowupRequest);
      }
    },

    loadCampaignsFromLocal() {
      try {
        const raw = localStorage.getItem("campaigns_flwup_v1");
        if (!raw) return;

        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) return;

        this.campaigns = parsed.map((campaign) => ({
          id: campaign.id || Date.now() + Math.random(),
          title: campaign.title || "",
          source: campaign.source || "",
          sourceName: campaign.sourceName || "",
          date: campaign.date || "",
          cost: campaign.cost || "",
          description: campaign.description || "",
          attachmentName: campaign.attachmentName || "",
          attachmentData: campaign.attachmentData || "",
          ...(Array.isArray(campaign.banners)
            ? { banners: campaign.banners }
            : (campaign.attachmentData ? {
                banners: [{
                  id: `legacy-${campaign.id || Date.now()}`,
                  name: campaign.attachmentName || "بنر کمپین",
                  data: campaign.attachmentData
                }]
              } : {})),
          campaignStatus: ['archived', 'archive', 'آرشیو', 'آرشیو شده', 'آرشیوشده'].includes(String(campaign.campaignStatus || '').trim().toLowerCase()) ? 'archived' : (campaign.campaignStatus || 'active'),
          pinned: Boolean(campaign.pinned),
          isGeneralFollowup: Boolean(campaign.isGeneralFollowup),
          lead_stats: campaign.lead_stats || null,
          rows_omitted: Boolean(campaign.rows_omitted),
          _rowsMode: campaign._rowsMode || (campaign.rows_omitted ? 'lean' : ''),
          _rowsHydrated: Boolean(campaign._rowsHydrated),
          _leadsMeta: campaign._leadsMeta || null,
          _deletedLocalIds: Array.isArray(campaign._deletedLocalIds) ? campaign._deletedLocalIds : [],
          _serverPersisted: Boolean(campaign._serverPersisted),
          rows: Array.isArray(campaign.rows)
            ? campaign.rows.map((r, idx) => normalizeFollowupRowNotes({
                _localId: r._localId || `local-${Date.now()}-${idx}`,
                fullName: r.fullName ?? "",
                phone: r.phone ?? "",
                contactDate: r.contactDate ?? "",
                contactTime: r.contactTime ?? "",
                followUpDate: r.followUpDate ?? "",
                gender: r.gender ?? "",
                consultant: r.consultant ?? "",
                description: r.description ?? "",
                notes: Array.isArray(r.notes) ? r.notes : [],
                source: r.source ?? "",
                subsectionId: r.subsectionId ?? null,
                subsectionName: r.subsectionName ?? "",
                rootSectionId: r.rootSectionId ?? null,
                sectionPathIds: Array.isArray(r.sectionPathIds) ? r.sectionPathIds : [],
                sectionPath: r.sectionPath ?? "",
                serviceId: r.serviceId ?? null,
                serviceName: r.serviceName ?? "",
                status: normalizeStatus(r.status ?? ""),
                landingSms: Array.isArray(r.landingSms)
                  ? r.landingSms.filter(Boolean)
                  : String(r.landingSms || '').split('،').map(item => item.trim()).filter(Boolean),
                landingSmsSent: r.landingSmsSent && typeof r.landingSmsSent === 'object' ? r.landingSmsSent : {},
                interest: normalizeInterest(r.interest ?? ""),
                reason: r.reason ?? "",
                appointmentRegistered: Boolean(r.appointmentRegistered),
                appointmentId: r.appointmentId ?? null,
                appointmentDate: r.appointmentDate ?? "",
                appointmentTime: r.appointmentTime ?? "",
                appointmentPatientName: r.appointmentPatientName ?? "",
                avatarUrl: r.avatarUrl ?? "",
                patient_id: r.patient_id ?? r.patientId ?? "",
                file_number: r.file_number ?? r.fileNumber ?? "",
                customer_level: r.customer_level ?? r.customerLevel ?? "silver",
                answeredWithoutInterestAt: r.answeredWithoutInterestAt ?? "",
              }))
            : [],
        }));
        this.applyCampaignNameDedupe();
      } catch (e) {
        console.error("Local campaigns load error", e);
      }
    },

    async loadStaff() {
      try {
        const res = await axios.get("/api/staff");
        this.staffOptions = Array.isArray(res.data) ? res.data : [];
      } catch (e) {
        console.error("Staff load error", e);
      }
    },

    async loadChannels() {
      this.channelsLoading = true;
      this.channelsLoadError = "";

      try {
        const res = await axios.get("/api/channels");
        const channels = Array.isArray(res.data)
          ? res.data
          : (Array.isArray(res.data?.data) ? res.data.data : []);

        const seen = new Set();
        this.channelOptions = channels
          .map((channel, index) => ({
            id: channel?.id ?? `channel-${index}`,
            name: String(channel?.name || channel?.title || channel?.label || "").trim(),
          }))
          .filter((channel) => {
            if (!channel.name || seen.has(channel.name)) return false;
            seen.add(channel.name);
            return true;
          });
      } catch (e) {
        this.channelOptions = [];
        const status = e.response?.status;
        this.channelsLoadError = status === 401
          ? "نشست ورود منقضی شده است؛ دوباره وارد شوید."
          : "بارگذاری منابع انجام نشد.";
        console.error("Channels load error", e);
      } finally {
        this.channelsLoading = false;
      }
    },

    async loadDoctors() {
      try {
        const res = await axios.get('/api/doctors');
        this.doctorOptions = Array.isArray(res.data) ? res.data : [];
      } catch (e) {
        console.error('Doctors load error', e);
        this.doctorOptions = [];
      }
    },

    async loadLandingSmsTags() {
      this.landingSmsLoading = true;
      this.landingSmsLoadError = "";

      try {
        const res = await axios.get("/api/sms/landing-options");
        const pages = Array.isArray(res.data?.pages)
          ? res.data.pages
          : (Array.isArray(res.data) ? res.data : []);
        // صفحات منتشر/فعال همین مستأجر از ماژول لندینگ‌ساز
        this.landingSmsOptions = pages
          .filter((page) => page && this.landingPageKey(page))
          .map((page) => ({
            id: page.id,
            slug: page.slug,
            title: page.title || page.slug,
          }));
      } catch (error) {
        this.landingSmsOptions = [];
        const status = error.response?.status;
        this.landingSmsLoadError = status === 403
          ? "دسترسی به لندینگ‌های کمپین ندارید."
          : "دریافت لندینگ‌های فعال انجام نشد.";
        console.error("Landing pages load error", error);
      } finally {
        this.landingSmsLoading = false;
      }
    },
  },
};
</script>


<style scoped>
@font-face {
  font-family: "Vazir";
  src: url("@/assets/fonts/vazir/Vazir-Medium-FD.woff") format("woff");
  font-weight: 500;
  font-style: normal;
}

* {
  box-sizing: border-box;
}

.flwup-root {
  width: 1600px;
  min-height: 100vh;
  background:
    radial-gradient(circle at top right, rgba(99, 102, 241, 0.08), transparent 22%),
    radial-gradient(circle at top left, rgba(16, 185, 129, 0.08), transparent 18%),
    #f6f8fc;
  direction: rtl;
  font-family: "Vazir", sans-serif;
  color: #111827;
  padding: 28px;
}

.page-shell {
  max-width: 1600px;
  margin: 0 auto;
}

.header {
  margin-bottom: 22px;
}

.title-wrap {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}

.title {
  font-size: 28px;
  font-weight: 800;
  color: #111827;
}

.subtitle {
  margin-top: 6px;
  color: #6b7280;
  font-size: 14px;
}

.brand {
  background: linear-gradient(135deg, #2563eb, #7c3aed);
  color: white;
  padding: 12px 20px;
  border-radius: 18px;
  font-size: 16px;
  font-weight: 700;
  box-shadow: 0 12px 30px rgba(59, 130, 246, 0.18);
}

.top-actions {
  display: flex;
  justify-content: flex-start;
  margin-bottom: 22px;
}

.add-campaign-btn {
  border: none;
  background: linear-gradient(135deg, #2563eb, #4f46e5);
  color: white;
  border-radius: 16px;
  padding: 14px 22px;
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 12px 24px rgba(37, 99, 235, 0.18);
  transition: 0.25s ease;
}

.add-campaign-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 16px 28px rgba(37, 99, 235, 0.24);
}

.today-alert-box {
  margin-bottom: 22px;
  background: linear-gradient(180deg, #fff5f5, #fffafb);
  border: 1px solid #fecaca;
  border-radius: 24px;
  padding: 20px;
  box-shadow: 0 10px 30px rgba(239, 68, 68, 0.06);
}

.today-alert-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 8px;
}

.today-alert-title {
  font-size: 18px;
  font-weight: 800;
  color: #b91c1c;
}

.today-alert-badge {
  background: #ef4444;
  color: white;
  padding: 6px 12px;
  border-radius: 999px;
  font-size: 13px;
  font-weight: 700;
}

.today-alert-desc {
  color: #7f1d1d;
  font-size: 14px;
  margin-bottom: 14px;
}

.today-followup-list {
  display: grid;
  gap: 10px;
}

.today-followup-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  background: rgba(255, 255, 255, 0.85);
  border: 1px solid #fee2e2;
  padding: 14px;
  border-radius: 16px;
}

.today-followup-main {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.person-name {
  font-weight: 700;
  color: #111827;
}

.person-meta {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  color: #6b7280;
  font-size: 13px;
}

.quick-open-btn {
  border: none;
  background: #fff;
  color: #dc2626;
  border: 1px solid #fca5a5;
  padding: 10px 14px;
  border-radius: 12px;
  cursor: pointer;
  font-weight: 700;
}

.empty-campaigns {
  background: rgba(255, 255, 255, 0.8);
  border: 1px dashed #d1d5db;
  border-radius: 26px;
  padding: 60px 20px;
  text-align: center;
}

.empty-icon {
  font-size: 46px;
  margin-bottom: 12px;
}

.empty-title {
  font-size: 22px;
  font-weight: 800;
  margin-bottom: 8px;
}

.empty-text {
  color: #6b7280;
  font-size: 14px;
}

.campaign-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 14px;
}

.campaign-card {
  background: rgba(255, 255, 255, 0.92);
  border: 1px solid #e9edf5;
  border-radius: 18px;
  padding: 14px;
  box-shadow: 0 8px 22px rgba(15, 23, 42, 0.05);
  backdrop-filter: blur(10px);
  transition: 0.28s ease;
}

.campaign-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 14px 30px rgba(15, 23, 42, 0.08);
}

.campaign-card.danger {
  border: 1px solid rgb(255, 0, 0);
  background: linear-gradient(180deg, #ff7171, #ff4141);
}

.campaign-card-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 12px;
}

.campaign-title-row {
  display: flex;
  align-items: center;
  gap: 7px;
  flex-wrap: wrap;
  margin-bottom: 7px;
}

.campaign-pin-btn{width:25px;height:25px;display:grid;place-items:center;padding:0;border:1px solid #dbe3ef;border-radius:7px;background:#fff;color:#94a3b8;font-size:13px;line-height:1;filter:grayscale(1);opacity:.62;cursor:pointer;transition:.16s ease}.campaign-pin-btn:hover{border-color:#fbbf24;background:#fffbeb;color:#b45309;filter:none;opacity:1}.campaign-pin-btn.pinned{border-color:#fbbf24;background:#fef3c7;color:#b45309;filter:none;opacity:1}.campaign-card:has(.campaign-pin-btn.pinned){border-color:#fbbf24;box-shadow:0 8px 22px rgba(180,83,9,.12)}

.campaign-banner-indicator {
  width: 22px;
  height: 22px;
  display: grid;
  place-items: center;
  flex: 0 0 22px;
  border: 1px solid #bfdbfe;
  border-radius: 7px;
  background: #eff6ff;
  color: #2563eb;
}

.campaign-banner-indicator svg {
  width: 13px;
  height: 13px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.campaign-title {
  margin: 0;
  font-size: 15px;
  font-weight: 800;
  color: #111827;
  line-height: 1.55;
}

.urgent-pill {
  background: #fee2e2;
  color: #b91c1c;
  border: 1px solid #fecaca;
  padding: 5px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 800;
}

.campaign-meta {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.meta-chip {
  background: #f8fafc;
  border: 1px solid #e5e7eb;
  padding: 5px 8px;
  border-radius: 10px;
  display: flex;
  gap: 8px;
  align-items: center;
}

.meta-label {
  color: #6b7280;
  font-size: 12px;
}

.meta-value {
  color: #111827;
  font-weight: 700;
  font-size: 13px;
}

.score-box {
  min-width: 74px;
  border-radius: 14px;
  padding: 8px 7px;
  text-align: center;
  border: 1px solid transparent;
}

.score-label {
  font-size: 9px;
  margin-bottom: 2px;
  color: #6b7280;
}

.score-value {
  font-size: 20px;
  font-weight: 900;
}

.score-from {
  font-size: 11px;
  color: #6b7280;
}

.score-excellent {
  background: #ecfdf5;
  border-color: #a7f3d0;
  color: #047857;
}

.score-good {
  background: #eff6ff;
  border-color: #bfdbfe;
  color: #1d4ed8;
}

.score-medium {
  background: #fffbeb;
  border-color: #fde68a;
  color: #b45309;
}

.score-low {
  background: #fff1f2;
  border-color: #fecdd3;
  color: #be123c;
}

.stats-grid {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 7px;
  margin-bottom: 12px;
}

.stat-card {
  border-radius: 12px;
  padding: 8px;
  min-height: 58px;
  border: 1px solid transparent;
}

.stat-title {
  font-size: 9px;
  color: #6b7280;
  margin-bottom: 4px;
}

.stat-value {
  font-size: 18px;
  font-weight: 800;
}

.stat-card.answered {
  background: #ecfdf5;
  border-color: #a7f3d0;
  color: #047857;
}

.stat-card.noanswer {
  background: #fff1f2;
  border-color: #fecdd3;
  color: #be123c;
}

.stat-card.pending {
  background: #f8fafc;
  border-color: #e5e7eb;
  color: #334155;
}

.stat-card.oktime {
  background: #eefdf3;
  border-color: #86efac;
  color: #15803d;
}

.stat-card.workdone {
  background: #ecfeff;
  border-color: #a5f3fc;
  color: #0e7490;
}

.chart-card {
  background: #f8fafc;
  border: 1px solid #e5e7eb;
  border-radius: 14px;
  padding: 10px;
  margin-bottom: 12px;
}

.chart-title {
  font-size: 11px;
  font-weight: 800;
  margin-bottom: 9px;
}

.bar-chart {
  display: grid;
  gap: 8px;
}

.bar-item {
  display: grid;
  grid-template-columns: 42px 1fr 28px;
  align-items: center;
  gap: 6px;
}

.bar-label {
  font-size: 10px;
  color: #374151;
  font-weight: 700;
}

.bar-track {
  width: 100%;
  height: 7px;
  border-radius: 999px;
  background: #e5e7eb;
  overflow: hidden;
}

.bar-fill {
  height: 100%;
  border-radius: 999px;
}

.level-1 {
  background: #fca5a5;
}

.level-2 {
  background: #fcd34d;
}

.level-3 {
  background: #93c5fd;
}

.level-ok {
  background: #4ade80;
}

.level-no {
  background: #cbd5e1;
}

.bar-num {
  text-align: left;
  font-weight: 800;
  color: #111827;
}

/* Four actions never fit side by side in a quarter-width card: keep the
   main action on its own row and share the next row between the others. */
.campaign-footer {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}

.campaign-footer > button {
  min-width: 0;
  padding: 11px 6px;
  border-radius: 12px;
  font-size: 13px;
  line-height: 1.4;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.campaign-footer > .open-btn {
  grid-column: 1 / -1;
}

.open-btn,
.delete-btn,
.primary-btn,
.secondary-btn,
.close-btn {
  font-family: inherit;
}

.open-btn {
  flex: 1;
  border: none;
  background: linear-gradient(135deg, #111827, #374151);
  color: white;
  border-radius: 16px;
  padding: 14px 16px;
  font-weight: 800;
  cursor: pointer;
}

.delete-btn {
  border: 1px solid #fecaca;
  background: #fff;
  color: #dc2626;
  border-radius: 16px;
  padding: 14px 16px;
  font-weight: 800;
  cursor: pointer;
}

.campaign-edit-btn {
  border: 1px solid #bfdbfe;
  background: #eff6ff;
  color: #1d4ed8;
  border-radius: 16px;
  padding: 14px 16px;
  font-family: inherit;
  font-weight: 800;
  cursor: pointer;
}

.campaign-edit-btn:hover { background: #dbeafe; }

.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.45);
  backdrop-filter: blur(6px);
  display: flex;
  align-items: center;
  justify-content: center;
  /* این پنجره باید روی ناوبری سراسری و منوی همبرگری باز شود. */
  z-index: 2147483500;
  padding: 20px;
}

.modal-overlay.large {
  align-items: stretch;
}

.campaign-form-overlay { z-index: 2147483510; }

.campaign-modal {
  width: 100%;
  max-width: 620px;
  max-height: calc(100vh - 40px);
  overflow-y: auto;
  background: #fff;
  border-radius: 28px;
  padding: 28px;
  box-shadow: 0 30px 80px rgba(0, 0, 0, 0.18);
}

.modal-title {
  font-size: 24px;
  font-weight: 800;
  margin-bottom: 8px;
}

.modal-subtitle {
  color: #6b7280;
  font-size: 14px;
  margin-bottom: 20px;
  line-height: 1.9;
}

.form-grid {
  display: grid;
  gap: 16px;
}

.field {
  display: grid;
  gap: 8px;
}

.field label {
  font-size: 13px;
  font-weight: 700;
  color: #374151;
}

.field input, .field select, .field textarea {
  border: 1px solid #dbe2ea;
  border-radius: 16px;
  padding: 14px 16px;
  outline: none;
  font-family: inherit;
  background: #fbfdff;
  -webkit-appearance: none; /* برای ظاهر بهتر در مرورگرها */
  -moz-appearance: none;
  appearance: none;
}

.followup-delete-head { width: 64px; }
.followup-delete-cell { width: 64px; text-align: center; }
.followup-row-delete-btn {
  width: 34px;
  height: 34px;
  display: inline-grid;
  place-items: center;
  padding: 0;
  border: 1px solid #fecaca;
  border-radius: 10px;
  background: #fff7f7;
  color: #dc2626;
  cursor: pointer;
  transition: background-color 160ms ease, color 160ms ease, transform 160ms ease;
}
.followup-row-delete-btn:hover { background: #dc2626; color: #fff; transform: translateY(-1px); }
.followup-row-delete-btn svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 1.9; stroke-linecap: round; stroke-linejoin: round; }

.field textarea {
  width: 100%;
  min-height: 104px;
  box-sizing: border-box;
  resize: vertical;
  line-height: 1.9;
}

.campaign-description-field { margin-top: 2px; }

.field input:focus, .field select:focus, .field textarea:focus {
  border-color: #60a5fa;
  box-shadow: 0 0 0 4px rgba(96, 165, 250, 0.12);
}

.campaign-description-view {
  max-width: 760px;
  margin: 9px 0 0;
  padding: 8px 11px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: rgba(255,255,255,.72);
  color: #475569;
  font-size: 11px;
  font-weight: 700;
  line-height: 1.9;
  white-space: pre-wrap;
}

.money-input-wrap {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  overflow: hidden;
  border: 1px solid #dbe2ea;
  border-radius: 16px;
  background: #fbfdff;
}

.money-input-wrap input {
  width: 100%;
  border: 0 !important;
  border-radius: 0 !important;
  background: transparent !important;
  box-shadow: none !important;
  direction: ltr;
  text-align: left;
  font-variant-numeric: tabular-nums;
}

.money-input-wrap span {
  padding: 0 14px;
  border-right: 1px solid #e2e8f0;
  color: #64748b;
  font-size: 12px;
  font-weight: 900;
}

.money-input-wrap:focus-within {
  border-color: #60a5fa;
  box-shadow: 0 0 0 4px rgba(96, 165, 250, 0.12);
}

.field-error,
.field-hint {
  color: #64748b;
  font-size: 11px;
}

.campaign-form-banners { display: grid; gap: 6px; }
.campaign-form-banners > div { display: flex; align-items: center; gap: 8px; min-width: 0; padding: 6px 9px; border: 1px solid #dbeafe; border-radius: 9px; background: #f8fafc; }
.campaign-form-banners span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #334155; font-size: 11px; font-weight: 800; }
.campaign-form-banners button { width: 23px; height: 23px; border: 0; border-radius: 6px; background: #fee2e2; color: #b91c1c; font-size: 17px; cursor: pointer; }

.field-error {
  color: #b91c1c;
}

.field-error button {
  margin-right: 6px;
  padding: 0;
  border: 0;
  background: transparent;
  color: #2563eb;
  font-family: inherit;
  font-weight: 800;
  cursor: pointer;
}

.campaign-form-error {
  margin-top: 14px;
  padding: 10px 12px;
  border: 1px solid #fecaca;
  border-radius: 10px;
  background: #fef2f2;
  color: #b91c1c;
  font-size: 12px;
  font-weight: 800;
}

.campaign-patient-cell { display:flex; align-items:center; gap:7px; }
.resource-select-with-avatar { display:flex; align-items:center; gap:6px; }
.resource-select-with-avatar img,.resource-select-with-avatar>span { width:30px; height:30px; flex:0 0 30px; border:2px solid #60a5fa; border-radius:50%; object-fit:cover; }
.resource-select-with-avatar>span { display:grid; place-items:center; background:#eff6ff; color:#1d4ed8; font-weight:900; }
.resource-select-with-avatar select { min-width:0; flex:1; }
.campaign-patient-cell input { min-width:0; flex:1; }
.campaign-patient-avatar { width:34px; height:34px; flex:0 0 34px; border:3px solid #3b82f6; border-radius:50%; object-fit:cover; background:#eff6ff; }
.campaign-patient-avatar.fallback { display:grid; place-items:center; color:#1d4ed8; font-weight:900; }
.appointment-cell{min-width:0}.row-appointment-btn{width:100%;height:34px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;padding:0 6px;border:1px solid #bfdbfe;border-radius:8px;background:#eff6ff;color:#1d4ed8;font-family:inherit;font-size:10px;font-weight:900;line-height:1.2;cursor:pointer;transition:.16s}.row-appointment-btn:hover{border-color:#60a5fa;background:#dbeafe;transform:translateY(-1px)}.row-appointment-btn.registered{border-color:#bbf7d0;background:#ecfdf5;color:#047857}.row-appointment-btn small{max-width:100%;overflow:hidden;color:inherit;font-size:8px;font-weight:800;opacity:.82;text-overflow:ellipsis;white-space:nowrap}
.row-appointment-btn.done{height:auto;min-height:34px;padding:4px 6px;border-color:#86efac;background:#dcfce7;color:#166534}
.row-appointment-btn.done:hover{border-color:#4ade80;background:#bbf7d0}
.row-appointment-done{display:inline-flex;align-items:center;gap:3px;margin-top:1px;padding:1px 7px 1px 6px;border-radius:999px;background:#16a34a;color:#fff;font-size:9px;font-style:normal;font-weight:900;line-height:1.5}
.row-appointment-done svg{width:10px;height:10px;fill:none;stroke:currentColor;stroke-width:3.2;stroke-linecap:round;stroke-linejoin:round}
.campaign-status-select { padding:7px 10px; border:2px solid transparent; border-radius:10px; font-family:inherit; font-weight:900; }
.campaign-status-active { color:#15803d; background:#dcfce7; border-color:#86efac; }
.campaign-status-paused { color:#b45309; background:#fef3c7; border-color:#fcd34d; }
.campaign-status-finished { color:#1d4ed8; background:#dbeafe; border-color:#93c5fd; }
.campaign-status-archived { color:#475569; background:#e2e8f0; border-color:#94a3b8; }
.archive-btn { border:0; border-radius:10px; padding:10px 14px; background:#e2e8f0; color:#334155; font-family:inherit; font-weight:900; cursor:pointer; }
.archive-toggle-btn { background:#64748b !important; }
.missed-toggle-btn { background:#dc2626 !important; }
.missed-followups-panel { margin:14px 0 20px; padding:16px; border:1px solid #fecaca; border-radius:16px; background:#fff7f7; }
.missed-followups-panel h3 { margin:0 0 12px; color:#b91c1c; }
.missed-followup-row { display:grid; grid-template-columns:1fr 140px 1fr 120px auto; gap:10px; align-items:center; padding:10px; border-bottom:1px solid #fee2e2; }
.missed-followup-row button { border:0; border-radius:8px; padding:7px 10px; background:#dc2626; color:#fff; font-family:inherit; cursor:pointer; }
.service-followups-panel { margin:14px 0 20px; padding:12px; border:1px solid #99f6e4; border-radius:16px; background:#f0fdfa; overflow:hidden; }
.service-followups-panel.landing-leads-panel { border-color:#bfdbfe; background:#f8fbff; overflow:visible; }
html #app.dark .flwup-root .service-followups-panel.landing-leads-panel { background:#15171c; border-color:#2c3038; }
.waiting-slot-panel { margin:14px 0 20px; padding:16px; border:1px solid #fde047; border-radius:16px; background:#fefce8; }
.waiting-slot-head { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom:12px; }
.waiting-slot-panel h3 { margin:0 0 4px; color:#854d0e; }
.waiting-slot-panel p { margin:0; color:#a16207; font-size:12px; }
.waiting-slot-refresh { border:1px solid #facc15; border-radius:8px; padding:7px 12px; background:#fef08a; color:#854d0e; font-family:inherit; font-weight:800; cursor:pointer; }
.waiting-slot-refresh:disabled { opacity:.6; cursor:wait; }
.waiting-slot-table-wrap { overflow:auto; border:1px solid #fde68a; border-radius:12px; background:#fff; }
.waiting-slot-table { width:100%; border-collapse:collapse; min-width:980px; }
.waiting-slot-table th, .waiting-slot-table td { padding:10px 12px; border-bottom:1px solid #fef3c7; text-align:right; font-size:12px; vertical-align:top; }
.waiting-slot-table th { background:#fef9c3; color:#854d0e; font-weight:900; white-space:nowrap; }
.waiting-slot-note { max-width:220px; color:#78716c; }
.waiting-slot-table button { border:0; border-radius:8px; padding:7px 10px; background:#ca8a04; color:#fff; font-family:inherit; cursor:pointer; white-space:nowrap; }
.campaign-attachment-link { padding:5px 9px; border-radius:8px; background:#eef2ff; color:#4338ca; font-weight:800; text-decoration:none; }
.campaign-header-actions{display:flex;align-items:center;gap:8px}.campaign-icon-action{position:relative;width:40px;height:40px;flex:0 0 40px;display:grid;place-items:center;padding:0;border:1px solid #dbeafe;border-radius:11px;background:#eff6ff;color:#2563eb;box-sizing:border-box;cursor:pointer;transition:.16s ease}.campaign-icon-action:hover{border-color:#93c5fd;background:#dbeafe;transform:translateY(-1px)}.campaign-icon-action svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}.campaign-icon-action>span{position:absolute;top:-7px;left:-7px;min-width:19px;height:19px;display:grid;place-items:center;padding:0 4px;border:2px solid #fff;border-radius:999px;background:#2563eb;color:#fff;font-size:9px;font-weight:900}.banner-upload-action input{display:none}.campaign-excel-action{width:40px;flex:0 0 40px;display:grid;place-items:center;padding:0;border-color:#bbf7d0;background:#f0fdf4;color:#15803d}.campaign-excel-action:hover{border-color:#86efac;background:#dcfce7}
.banner-gallery-page{position:fixed;inset:0;z-index:2147483510;padding:24px;background:rgba(15,23,42,.56);backdrop-filter:blur(7px);overflow:auto;direction:rtl}.banner-gallery-shell{width:min(1180px,96vw);min-height:calc(100vh - 48px);box-sizing:border-box;margin:0 auto;padding:22px;border:1px solid rgba(255,255,255,.75);border-radius:26px;background:#f8fafc;box-shadow:0 30px 90px rgba(15,23,42,.34)}.banner-gallery-shell>header{display:flex;align-items:center;justify-content:space-between;gap:20px;margin-bottom:20px;padding:4px 3px 18px;border-bottom:1px solid #e2e8f0}.banner-gallery-shell header small{color:#2563eb;font-size:10px;font-weight:900}.banner-gallery-shell h2{margin:4px 0;color:#0f172a;font-size:23px}.banner-gallery-shell header p{margin:0;color:#64748b;font-size:11px}.banner-gallery-actions{display:flex;gap:8px}.banner-gallery-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}.banner-gallery-grid article{overflow:hidden;border:1px solid #dbe3ed;border-radius:18px;background:#fff;box-shadow:0 10px 28px rgba(15,23,42,.07);transition:.18s}.banner-gallery-grid article:hover{transform:translateY(-2px);box-shadow:0 16px 34px rgba(15,23,42,.11)}.banner-gallery-grid article>a{height:230px;display:block;background:#e2e8f0}.banner-gallery-grid img{width:100%;height:100%;display:block;object-fit:contain}.banner-gallery-grid footer{display:flex;align-items:center;gap:10px;padding:11px 13px}.banner-gallery-grid footer span{min-width:0;flex:1;overflow:hidden;color:#334155;font-size:11px;font-weight:800;text-overflow:ellipsis;white-space:nowrap}.banner-gallery-grid footer button{width:34px;height:34px;display:grid;place-items:center;padding:0;border:1px solid #fecaca;border-radius:9px;background:#fff1f2;color:#dc2626}.banner-gallery-grid footer button:hover{background:#fee2e2}.banner-gallery-grid footer svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}.banner-gallery-empty{min-height:420px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:9px;border:1px dashed #bfdbfe;border-radius:20px;background:#fff;color:#64748b}.banner-gallery-empty svg{width:55px;height:55px;fill:none;stroke:#93c5fd;stroke-width:1.4}.banner-gallery-empty strong{color:#334155}.banner-gallery-empty small{font-size:10px}@media(max-width:850px){.banner-gallery-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.banner-gallery-page{padding:8px}.banner-gallery-shell{min-height:calc(100vh - 16px);padding:14px;border-radius:18px}.banner-gallery-grid{grid-template-columns:1fr}.banner-gallery-shell>header{align-items:flex-start}.banner-gallery-grid article>a{height:210px}}
.banner-upload-loading-overlay{position:fixed;z-index:2147483520;inset:0;display:grid;place-items:center;padding:20px;background:rgba(15,23,42,.38);backdrop-filter:blur(4px);direction:rtl}.banner-upload-loading-card{min-width:220px;display:grid;justify-items:center;gap:8px;padding:24px 28px;border:1px solid rgba(255,255,255,.86);border-radius:21px;background:rgba(255,255,255,.98);color:#0f172a;box-shadow:0 22px 60px rgba(15,23,42,.28);text-align:center}.banner-upload-loading-card strong{font-size:14px;font-weight:1000}.banner-upload-loading-card small{color:#64748b;font-size:11px;font-weight:800}.banner-upload-spinner{width:38px;height:38px;border:4px solid #dbeafe;border-top-color:#2563eb;border-radius:50%;animation:banner-upload-spin .75s linear infinite}@keyframes banner-upload-spin{to{transform:rotate(360deg)}}


.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 24px;
}

.primary-btn {
  border: none;
  background: linear-gradient(135deg, #2563eb, #4f46e5);
  color: white;
  padding: 12px 18px;
  border-radius: 14px;
  cursor: pointer;
  font-weight: 800;
}

.secondary-btn {
  border: 1px solid #d1d5db;
  background: white;
  color: #374151;
  padding: 12px 18px;
  border-radius: 14px;
  cursor: pointer;
  font-weight: 800;
}

.campaign-table-modal {
  width: 100%;
  height: 100%;
  background: #f8fafc;
  border-radius: 28px;
  padding: 20px;
  overflow: auto;
  border: 1px solid #e5e7eb;
}

.campaign-table-modal.danger {
  border-color: #fca5a5;
  background: linear-gradient(180deg, #fffdfd, #fefafa);
}

.campaign-modal-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 14px;
  margin-bottom: 18px;
}

.campaign-modal-title-row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.campaign-modal-title {
  font-size: 24px;
  font-weight: 900;
  color: #111827;
}

.campaign-modal-meta {
  margin-top: 8px;
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  color: #6b7280;
  font-size: 13px;
}

.close-btn {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  border: none;
  background: #fff;
  color: #111827;
  font-size: 28px;
  line-height: 1;
  cursor: pointer;
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
}

.modal-content-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.8fr) minmax(320px, 0.9fr);
  gap: 18px;
  min-width: 0;
}

.modal-content-grid:has(> .table-panel:only-child) {
  grid-template-columns: minmax(0, 1fr);
}

.table-panel,
.side-panel {
  min-width: 0;
}

.table-panel {
  background: #fff;
  border: 1px solid #e7edf5;
  border-radius: 24px;
  padding: 18px;
  box-shadow: 0 12px 30px rgba(15, 23, 42, 0.04);
}

.side-panel {
  display: grid;
  gap: 16px;
  align-content: start;
}

.side-card {
  background: #fff;
  border: 1px solid #e7edf5;
  border-radius: 22px;
  padding: 18px;
  box-shadow: 0 12px 30px rgba(15, 23, 42, 0.04);
}

.side-card-title {
  font-size: 16px;
  font-weight: 800;
  margin-bottom: 14px;
}

.alert-card {
  border-color: #fecaca;
  background: #fff8f8;
}

.analytics-list {
  display: grid;
  gap: 10px;
}

.analytics-item {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  padding: 12px 14px;
  border-radius: 14px;
  background: #f8fafc;
  border: 1px solid #edf2f7;
}

.analytics-item span {
  color: #475569;
  font-size: 14px;
}

.analytics-item strong {
  color: #111827;
  font-size: 15px;
}

.donut-wrap {
  display: grid;
  justify-items: center;
  gap: 16px;
}

.donut-chart {
  width: 210px;
  height: 210px;
  position: relative;
}

.donut-svg {
  width: 100%;
  height: 100%;
  transform: rotate(-90deg);
}

.donut-bg {
  fill: none;
  stroke: #e5e7eb;
  stroke-width: 3.8;
}

.donut-segment {
  fill: none;
  stroke-width: 3.8;
  stroke-linecap: butt;
}

.seg-1 { stroke: #fca5a5; }
.seg-2 { stroke: #fcd34d; }
.seg-3 { stroke: #93c5fd; }
.seg-ok { stroke: #4ade80; }
.seg-no { stroke: #cbd5e1; }

.donut-center {
  position: absolute;
  inset: 0;
  display: grid;
  place-content: center;
  text-align: center;
}

.donut-score {
  font-size: 30px;
  font-weight: 900;
  color: #111827;
}

.donut-score-label {
  font-size: 12px;
  color: #6b7280;
}

.chart-legend {
  width: 100%;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.legend-item {
  display: flex;
  align-items: center;
  gap: 8px;
  color: #374151;
  font-size: 13px;
}

.dot {
  width: 12px;
  height: 12px;
  border-radius: 50%;
}

.dot-1 { background: #fca5a5; }
.dot-2 { background: #fcd34d; }
.dot-3 { background: #93c5fd; }
.dot-ok { background: #4ade80; }
.dot-no { background: #cbd5e1; }

.mini-follow-list {
  display: grid;
  gap: 10px;
}

.mini-follow-item {
  padding: 12px;
  border-radius: 14px;
  background: white;
  border: 1px solid #fee2e2;
}

.mini-follow-item small {
  color: #6b7280;
}

.toolbar {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 9px;
  justify-content: flex-start;
  margin-bottom: 12px;
}

.toolbar-input {
  width: 360px;
  max-width: 100%;
  border: 1px solid #dbe2ea;
  border-radius: 14px;
  padding: 10px 14px;
  background: #fff;
  outline: none;
  font-family: "Vazir", sans-serif;
  font-size: 14px;
}

.toolbar-input:focus {
  border-color: #60a5fa;
  box-shadow: 0 0 0 4px rgba(96, 165, 250, 0.12);
}

.phone-input-wrap {
  position: relative;
  min-width: 0;
}

.phone-input-wrap.duplicate input {
  border-color: #ef4444 !important;
  background: #fef2f2 !important;
  color: #b91c1c !important;
  font-weight: 900;
  padding-left: 54px !important;
  box-shadow: inset 0 0 0 1px rgba(239, 68, 68, .18);
}

.duplicate-phone-badge {
  position: absolute;
  top: 50%;
  left: 4px;
  transform: translateY(-50%);
  height: 20px;
  display: inline-flex;
  align-items: center;
  padding: 0 6px;
  border-radius: 999px;
  background: #dc2626;
  color: #fff;
  font-size: 8px;
  font-weight: 1000;
  pointer-events: none;
}

.contacts-table tbody tr.duplicate-phone-row td {
  background: #fff7f7;
}

.table-scroll {
  overflow: auto;
  border-radius: 18px;
  border: 1px solid #e5eaf1;
}

.open-timeline-btn {
  height: var(--ui-action-height);
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 0 15px;
  border: 1px solid #2563eb;
  border-radius: var(--ui-action-radius);
  background: #2563eb;
  color: #fff;
  font-family: inherit;
  font-size: var(--ui-action-font-size);
  font-weight: 900;
  box-shadow: var(--ui-action-shadow);
  transition: transform 160ms ease, background-color 160ms ease, box-shadow 160ms ease;
}

.open-timeline-btn:hover {
  background: #1d4ed8;
  transform: translateY(-1px);
}

.open-timeline-btn svg {
  width: 17px;
  height: 17px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.timeline-date-field {
  position: relative;
  min-width: 165px;
}

.timeline-date-field :deep(input) {
  width: 165px;
  height: var(--ui-action-height);
  box-sizing: border-box;
  padding: 0 12px 0 58px;
  border: 1px solid #cbd5e1;
  border-radius: var(--ui-action-radius);
  background: #fff;
  color: #334155;
  font-family: inherit;
  font-size: 11px;
  font-weight: 800;
  text-align: center !important;
}

.timeline-date-field > span {
  position: absolute;
  top: 50%;
  left: 8px;
  padding: 3px 7px;
  border-radius: 7px;
  background: #eff6ff;
  color: #2563eb;
  font-size: 9px;
  font-weight: 900;
  pointer-events: none;
  transform: translateY(-50%);
}

.contacts-table {
  width: max-content;
  min-width: 100%;
  border-collapse: collapse;
  table-layout: fixed;
  overflow: visible;
  background: #fff;
}

.contacts-table th,
.contacts-table td {
  padding: 8px;
  border-bottom: 1px solid #eef2f7;
  position: relative;
  overflow: visible;
  text-overflow: ellipsis;
  white-space: nowrap;
  box-sizing: border-box;
  vertical-align: middle;
}

.contacts-table thead th {
  background: #f8fafc;
  font-weight: 800;
  color: #374151;
  z-index: 2;
  height: 48px;
}

.contacts-table tbody tr:hover td {
  background-color: #f8fbff;
}

.contacts-table .th-content {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-width: 0;
}

.contacts-table .vpd-input-group {
  width: 100%;
  min-width: 0;
}

.filtered-cell {
  background: #dbeafe !important;
}

.resizer {
  position: absolute;
  top: 0;
  left: 0;
  width: 4px;
  height: 100%;
  cursor: col-resize;
  z-index: 10;
}

.resizer:hover {
  background: rgba(59, 130, 246, 0.5);
}

.center {
  text-align: center !important;
}

.contacts-table input,
.contacts-table select {
  width: 100%;
  border: 1px solid transparent;
  text-align: center;
  padding: 8px 6px;
  background: transparent;
  font-family: inherit;
  outline: none;
  border-radius: 8px;
}

.contacts-table input:focus,
.contacts-table select:focus {
  border-color: #93c5fd;
  background: #f8fbff;
}

.gender-female {
  background: #f8dfbd !important;
}

.gender-male {
  background: #dbeafe !important;
}

.status-ok {
  background: #5ac68e !important;
}

.status-no {
  background: #fcb0b0 !important;
}

.status-wrong {
  background: #cfcfcf !important;
}

.status-follow {
  background: #d1cbec !important;
}

.interest-1 {
  background: #fee2e2 !important;
}

.interest-2 {
  background: #fef3c7 !important;
}

.interest-3 {
  background: #dbeafe !important;
}

.interest-ok {
  background: #32bb62 !important;
  color: #166534;
  font-weight: 700;
}

.table-footer-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px 14px;
  margin-top: 10px;
  padding: 8px 12px;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  background: #f8fafc;
  position: sticky;
  bottom: 0;
  z-index: 25;
  flex: 0 0 auto;
  box-shadow: 0 -4px 14px rgba(15, 23, 42, 0.05);
}

.row-controls {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 8px;
  margin-top: 0;
  flex: 0 0 auto;
}

.leads-pagination {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px 12px;
  flex: 1 1 auto;
  min-width: 0;
  margin-top: 0;
  padding: 0;
  border: 0;
  background: transparent;
  color: #334155;
  font-size: 12.5px;
}

.leads-pagination-meta {
  white-space: nowrap;
  font-weight: 600;
}

.leads-pagination-error {
  color: #dc2626;
}

.leads-pagination-actions {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
}

.leads-page-btn {
  border: 1px solid #cbd5e1;
  background: #fff;
  color: #0f172a;
  border-radius: 8px;
  padding: 5px 11px;
  min-height: 32px;
  font-family: inherit;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: background-color 0.15s, border-color 0.15s, color 0.15s;
}

.leads-page-btn:hover:not(:disabled) {
  background: #eff6ff;
  border-color: #93c5fd;
  color: #1d4ed8;
}

.leads-page-btn.leads-page-num {
  min-width: 32px;
  padding: 5px 8px;
  text-align: center;
  font-variant-numeric: tabular-nums;
}

.leads-page-btn.leads-page-num.active {
  background: #2563eb;
  border-color: #2563eb;
  color: #fff;
  opacity: 1;
  cursor: default;
}

.leads-page-ellipsis {
  padding: 0 4px;
  color: #64748b;
  font-weight: 700;
  user-select: none;
}

.leads-page-btn:disabled:not(.active) {
  opacity: 0.45;
  cursor: not-allowed;
}

.btn {
  width: 38px;
  height: 38px;
  border: none;
  border-radius: 12px;
  cursor: pointer;
  color: white;
  font-size: 22px;
  line-height: 1;
}

.plus {
  background: #3b82f6;
}

.minus {
  background: #ef4444;
}

.row-input {
  width: 64px;
  text-align: center;
  border: 1px solid #ddd;
  border-radius: 10px;
  padding: 5px;
  font-family: inherit;
}

.th-content {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  width: 100%;
  overflow: hidden;
}

.filter-btn {
  width: 20px;
  height: 20px;
  flex: 0 0 20px;
  display: inline-grid;
  place-items: center;
  margin: 0;
  padding: 0;
  border: 0;
  border-radius: 6px;
  background: transparent;
  color: #64748b;
  cursor: pointer;
  line-height: 1;
}
.filter-btn .filter-icon {
  width: 12px;
  height: 12px;
  display: block;
  fill: currentColor;
}
.filter-btn:hover,
.filter-btn.is-active,
.filtered-cell .filter-btn {
  color: #1d4ed8;
  background: #dbeafe;
}
.th-content .th-label {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sort-btn {
  background: none;
  border: none;
  cursor: pointer;
  flex-shrink: 0;
  width: 19px;
  height: 19px;
  display: grid;
  place-items: center;
  padding: 0;
  border-radius: 6px;
  color: #64748b;
  font-size: 11px;
  line-height: 1;
}

.sort-btn.is-active,
.contacts-table thead th.sort-active-col .sort-btn.is-active {
  color: #1d4ed8;
  background: #dbeafe;
  font-weight: 900;
}

.contacts-table thead th.sort-active-col {
  box-shadow: inset 0 -2px 0 #2563eb;
}

.campaign-table-modal .sort-btn {
  width: 19px;
  height: 19px;
  flex: 0 0 19px;
  display: grid;
  place-items: center;
  padding: 0;
  color: #64748b;
  font-size: 10px;
}

.filter-dropdown {
  position: absolute;
  top: 100%;
  right: 0;
  background: #ffffff;
  border: 1px solid #ddd;
  box-shadow: 0 10px 24px rgba(0, 0, 0, 0.1);
  z-index: 9999;
  min-width: 140px;
  max-height: 180px;
  overflow-y: auto;
  border-radius: 10px;
  padding: 6px 0;
}

.followup-filter-popover {
  position: fixed;
  z-index: 2147483640;
  display: flex;
  flex-direction: column;
  gap: 6px;
  box-sizing: border-box;
  padding: 8px;
  overflow: hidden;
  border: 1px solid #cbd5e1;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 18px 45px rgba(15, 23, 42, 0.24);
  direction: rtl;
  color: #334155;
}
.followup-filter-popover .followup-filter-options {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-height: 0;
  max-height: min(300px, calc(55vh - 48px));
  overflow-x: hidden;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding: 2px;
  scrollbar-width: thin;
}
.followup-filter-popover.is-date {
  gap: 8px;
  max-height: none;
  overflow: visible;
}
.followup-filter-popover .filter-option {
  min-height: 34px;
  gap: 9px;
  padding: 7px 9px;
  overflow: visible;
  white-space: normal;
  color: #334155;
  font-size: 11px;
  line-height: 1.5;
  text-align: right;
  direction: rtl;
}
.followup-filter-popover .filter-option span {
  min-width: 0;
  flex: 1;
  overflow: visible;
  text-overflow: clip;
  white-space: normal;
  word-break: break-word;
}
.followup-filter-popover .filter-option input[type="checkbox"] {
  width: 16px !important;
  min-width: 16px !important;
  height: 16px !important;
  margin: 0 !important;
  padding: 0 !important;
  flex-shrink: 0;
  accent-color: #2563eb;
}
.followup-filter-popover .filter-search-input {
  width: 100%;
  height: 34px;
  box-sizing: border-box;
  margin: 0;
  padding: 0 10px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #f8fafc;
  color: #0f172a;
  font-family: inherit;
  font-size: 11px;
}
.followup-filter-popover .filter-empty,
.followup-filter-popover .date-filter-title {
  padding: 4px 6px;
  color: #64748b;
  font-size: 11px;
  font-weight: 800;
}
.followup-filter-popover .date-filter-field {
  display: grid;
  grid-template-columns: 28px minmax(0, 1fr);
  align-items: center;
  gap: 8px;
}
.followup-filter-popover .date-filter-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.followup-filter-popover .date-filter-actions button,
.followup-filter-popover .filter-clear-btn {
  height: 30px;
  padding: 0 10px;
  border: 0;
  border-radius: 8px;
  background: #e2e8f0;
  color: #334155;
  font-family: inherit;
  font-size: 11px;
  font-weight: 800;
  cursor: pointer;
}
.followup-filter-popover .date-filter-actions button.danger,
.followup-filter-popover .filter-clear-btn {
  background: #fee2e2;
  color: #b91c1c;
}

.filter-option {
  display: flex;
  align-items: center;
  flex-direction: row;
  gap: 5px;
  padding: 6px 10px;
  cursor: pointer;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  user-select: none;
}

.filter-option:hover {
  background: #f3f4f6;
}

.filter-option input {
  flex-shrink: 0;
  width: 14px;
  height: 14px;
}

.empty-state {
  text-align: center;
  padding: 24px;
  color: #6b7280;
}

/* ===== Persian Date Picker ===== */

.date-input,
.table-date-input {
  width: 100%;
  height: 42px;
  border: 1px solid #dbe2ea;
  border-radius: 16px;
  padding: 0 14px;
  outline: none;
  font-family: "Vazir", sans-serif;
  font-size: 14px;
  background: #fbfdff;
  transition: .2s;
}

.date-input:focus,
.table-date-input:focus {
  border-color: #60a5fa;
  box-shadow: 0 0 0 4px rgba(96, 165, 250, 0.12);
  background: #fff;
}

.date-input-invalid,
.date-input-invalid:focus {
  border-color: #ef4444 !important;
  background: #fff7f7 !important;
  box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.12) !important;
}

.required-mark { color: #dc2626; }

/* popup calendar */

:global(.vpd-container) {
  font-family: "Vazir", sans-serif !important;
  z-index: 2147483601 !important;
}

:global(.vpd-wrapper) {
  z-index: 2147483600 !important;
}

:global(.followup-appointment-date-picker-layer) {
  position: fixed !important;
  inset: 0 !important;
  z-index: 2147483006 !important;
}

:global(.followup-appointment-date-picker-layer .vpd-container) {
  z-index: 2147483007 !important;
}

.vpd-input-group input {
  font-family: "Vazir", sans-serif !important;
}

.vpd-day-effect:hover,
.vpd-selected {
  background: #4f46e5 !important;
  color: #fff !important;
}

.vpd-actions button {
  font-family: "Vazir", sans-serif !important;
}

@media (max-width: 1200px) {
  .campaign-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .modal-content-grid {
    grid-template-columns: 1fr;
  }

  .side-panel {
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  }
}

@media (max-width: 900px) {
  .campaign-grid {
    grid-template-columns: 1fr;
  }

  .stats-grid {
    grid-template-columns: repeat(2, 1fr);
  }

  .title-wrap {
    flex-direction: column;
    align-items: flex-start;
  }
}

@media (max-width: 640px) {
  .flwup-root {
    padding: 16px;
  }

  .campaign-modal,
  .campaign-table-modal {
    border-radius: 20px;
    padding: 14px;
  }

  .stats-grid {
    grid-template-columns: 1fr;
  }

  .today-followup-item {
    flex-direction: column;
    align-items: flex-start;
  }
}
.sortable-ghost {
  opacity: 0.4;
}

.sortable-chosen {
  cursor: grabbing;
}

.campaign-card {
  cursor: grab;
}
.report-filter-tabs{display:flex;align-items:center;gap:8px;margin:14px 0 10px;padding:6px;border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc}.report-filter-tabs button{height:40px;padding:0 18px;border:0;border-radius:10px;background:transparent;color:#64748b;font-family:inherit;font-weight:900;cursor:pointer}.report-filter-tabs button.active{background:#2563eb;color:#fff;box-shadow:0 7px 18px rgba(37,99,235,.2)}.report-filter-tabs>span{margin-right:auto;padding:5px 10px;border-radius:999px;background:#e2e8f0;color:#475569;font-size:11px;font-weight:900}.report-filter-panel{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;padding:16px;border:1px solid #dbeafe;border-radius:16px;background:linear-gradient(135deg,#f8fbff,#f0fdf4)}.report-filter-group{min-width:0;display:flex;flex-direction:column;gap:8px}.report-filter-group.wide{grid-column:span 2}.report-filter-group>b{color:#334155;font-size:12px}.report-filter-group>input,.report-cost-range input{height:40px;padding:0 11px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;font-family:inherit;outline:none}.report-filter-group>input:focus,.report-cost-range input:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.13)}.report-filter-chips{display:flex;gap:6px;flex-wrap:wrap}.report-filter-chips label{display:flex;align-items:center;gap:5px;padding:7px 10px;border:1px solid #dbe3ed;border-radius:999px;background:#fff;color:#475569;font-size:10px;font-weight:900;cursor:pointer}.report-filter-chips label.selected{border-color:#60a5fa;background:#dbeafe;color:#1d4ed8}.report-filter-chips input{display:none}.report-cost-range>div{display:grid;grid-template-columns:1fr 1fr;gap:7px}.report-filter-actions{grid-column:1/-1;display:flex;justify-content:flex-end;padding:8px 0}.report-filter-actions button{padding:8px 13px;border:1px solid #fecaca;border-radius:9px;background:#fff7f7;color:#b91c1c;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.filtered-campaign-results{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;max-height:52vh;overflow:auto;padding:5px}.filtered-campaign-results article{padding:15px;border:1px solid #e2e8f0;border-radius:15px;background:#fff;box-shadow:0 6px 18px rgba(15,23,42,.06);cursor:pointer;transition:.18s}.filtered-campaign-results article:hover{transform:translateY(-2px);border-color:#93c5fd;box-shadow:0 12px 25px rgba(15,23,42,.1)}.filtered-campaign-results header{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:13px}.filtered-campaign-results header strong{overflow:hidden;color:#0f172a;text-overflow:ellipsis;white-space:nowrap}.filtered-campaign-results header span{padding:4px 7px;border-radius:999px;font-size:9px;font-weight:900}.filtered-campaign-results article>div{display:grid;grid-template-columns:1fr 1fr;gap:8px}.filtered-campaign-results article>div span{display:flex;justify-content:space-between;padding:7px;border-radius:8px;background:#f8fafc;color:#64748b;font-size:10px}.filtered-campaign-results article>div b{color:#1e293b}@media(max-width:900px){.report-filter-panel,.filtered-campaign-results{grid-template-columns:1fr 1fr}}@media(max-width:640px){.report-filter-panel,.filtered-campaign-results{grid-template-columns:1fr}.report-filter-group.wide{grid-column:auto}.report-filter-tabs button{padding:0 10px}.report-filter-tabs>span{display:none}}
.section-filter-chips{display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding:0 2px 8px}.section-filter-chip{display:inline-flex;align-items:center;gap:6px;max-width:100%;padding:4px 8px;border:1px solid #c4b5fd;border-radius:999px;background:#f5f3ff;color:#5b21b6;font:inherit;font-size:11px;font-weight:800;cursor:pointer}.section-filter-chip span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.section-filter-chip b{font-size:13px;line-height:1}.section-filter-clear-all{border:0;background:transparent;color:#7c3aed;font:inherit;font-size:11px;font-weight:800;cursor:pointer;padding:4px 6px}.section-picker-crumb{display:flex;flex-wrap:wrap;gap:4px;align-items:center}.section-crumb{border:0;background:#f1f5f9;color:#475569;border-radius:999px;padding:3px 8px;font:inherit;font-size:10px;font-weight:800;cursor:pointer}.section-crumb.active{background:#ede9fe;color:#5b21b6}.filter-tree-row{display:flex;align-items:center;gap:4px}.filter-tree-row .filter-option{flex:1;min-width:0}.filter-drill-btn{border:0;background:#f8fafc;color:#64748b;border-radius:8px;width:28px;height:28px;font:inherit;font-weight:900;cursor:pointer}.subsection-option.path-option span,.filter-option.path-option span,.subsection-option.service-option span{display:flex;flex-direction:column;align-items:flex-start;gap:2px;text-align:right}.subsection-option.path-option small,.subsection-option.service-option small,.filter-option.path-option small{color:#94a3b8;font-size:9px;font-weight:700}.subsection-option.select-level{background:#f5f3ff;color:#5b21b6}.subsection-menu-floating.hierarchical{max-height:min(420px,calc(100vh - 24px))}.subsection-cell{position:relative;overflow:visible!important}.subsection-trigger{width:100%;height:36px;display:flex;align-items:center;justify-content:space-between;gap:6px;padding:0 9px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#94a3b8;font-family:inherit;font-size:11px;font-weight:800;cursor:pointer}.subsection-trigger.active{border-color:#a78bfa;background:#f5f3ff;color:#5b21b6}.subsection-trigger span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.subsection-menu-floating{position:fixed!important;z-index:2147483575!important;display:flex;flex-direction:column;gap:6px;max-height:min(330px,calc(100vh - 24px));padding:8px;border:1px solid #ddd6fe;border-radius:13px;background:#fff;box-shadow:0 18px 42px rgba(15,23,42,.2);direction:rtl;box-sizing:border-box}.subsection-options{display:grid;gap:2px;overflow:auto;max-height:260px}.subsection-option{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;padding:8px 9px;border:0;border-radius:8px;background:transparent;color:#334155;font-family:inherit;font-size:11px;font-weight:800;text-align:right;cursor:pointer}.subsection-option:hover,.subsection-option.selected{background:#f5f3ff;color:#5b21b6}.subsection-option.clear{color:#b91c1c}.subsection-option.clear:hover{background:#fee2e2}.subsection-option i{color:#16a34a;font-style:normal;font-weight:1000}.subsection-retry{margin-right:4px;border:0;background:none;color:#2563eb;font-family:inherit;font-weight:900;cursor:pointer}.filter-search-input{width:100%;height:32px;margin:0 0 6px;padding:0 9px;border:1px solid #cbd5e1;border-radius:8px;background:#f8fafc;color:#0f172a;font-family:inherit;font-size:11px;box-sizing:border-box}.filter-search-input:focus{outline:none;border-color:#8b5cf6;background:#fff}.filter-empty{padding:9px 6px;color:#94a3b8;font-size:10px;font-weight:800;text-align:center}.filter-clear-btn{width:100%;margin-top:6px;padding:7px;border:0;border-radius:8px;background:#fee2e2;color:#b91c1c;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}.date-filter-dropdown{min-width:230px!important}.date-filter-title{padding:2px 4px 8px;color:#334155;font-size:11px;font-weight:1000}.date-filter-field{display:grid;grid-template-columns:22px 1fr;align-items:center;gap:6px;margin-bottom:6px;color:#64748b;font-size:11px;font-weight:900}.date-filter-actions{display:flex;gap:6px;margin-top:4px}.date-filter-actions button{flex:1;padding:7px;border:0;border-radius:8px;background:#ede9fe;color:#5b21b6;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}.date-filter-actions button.danger{background:#fee2e2;color:#b91c1c}
.landing-multi-cell{position:relative;overflow:visible!important}.landing-multi-trigger{width:100%;height:36px;display:flex;align-items:center;justify-content:space-between;gap:6px;padding:0 9px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#64748b;font-family:inherit;font-size:10px;font-weight:800;cursor:pointer}.landing-multi-trigger.active{border-color:#60a5fa;background:#eff6ff;color:#1d4ed8}.landing-multi-trigger.pending,.landing-multi-cell.landing-sms-pending .landing-multi-trigger{border-color:#f87171;background:#fef2f2;color:#b91c1c}.landing-multi-trigger.sent,.landing-multi-cell.landing-sms-sent .landing-multi-trigger{border-color:#4ade80;background:#f0fdf4;color:#166534}.landing-multi-trigger span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.landing-sms-head .th-content{display:inline-flex;align-items:center;justify-content:center;gap:6px}.landing-sms-icon-btn{width:28px;height:28px;flex:0 0 28px;display:inline-grid;place-items:center;padding:0;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#2563eb;cursor:pointer;box-shadow:0 2px 6px rgba(37,99,235,.12)}.landing-sms-icon-btn svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}.landing-sms-icon-btn:hover:not(:disabled){border-color:#60a5fa;background:#eff6ff}.landing-sms-icon-btn:disabled{opacity:.42;cursor:not-allowed;color:#94a3b8;box-shadow:none}.landing-multi-menu{position:absolute;z-index:500;top:calc(100% + 5px);right:4px;width:230px;padding:8px;border:1px solid #dbeafe;border-radius:13px;background:#fff;box-shadow:0 18px 42px rgba(15,23,42,.2)}.landing-multi-menu-floating{position:fixed!important;z-index:2147483575!important;max-height:min(320px,calc(100vh - 24px));overflow:auto}.landing-multi-title{padding:5px 7px 9px;border-bottom:1px solid #eef2f7;color:#334155;font-size:11px;font-weight:1000}.landing-multi-menu label{display:flex;align-items:center;gap:8px;padding:9px 7px;border-radius:8px;color:#475569;font-size:11px;font-weight:800;cursor:pointer}.landing-multi-menu label:hover,.landing-multi-menu label.selected{background:#eff6ff;color:#1d4ed8}.landing-multi-menu label.sent{border:1px solid #bbf7d0;background:#f0fdf4}.landing-multi-menu label.sending{border:1px solid #bfdbfe;background:#eff6ff}.landing-multi-menu label.failed{border:1px solid #fecaca;background:#fff7f7}.landing-multi-menu input{width:16px!important;height:16px!important;accent-color:#2563eb}.landing-multi-menu label span{flex:1;display:grid;gap:2px;min-width:0}.landing-multi-menu label span b{font-size:11px;font-weight:900}.landing-multi-menu label span small{color:#16a34a;font-size:9px;font-weight:800}.landing-multi-menu label.sending span small{color:#2563eb}.landing-multi-menu label.failed span small{color:#b91c1c}.landing-multi-menu label i{color:#16a34a;font-style:normal;font-weight:1000}.landing-multi-menu label.sending i{color:#2563eb}.landing-multi-menu label.failed i{color:#b91c1c}.landing-multi-actions{display:flex;gap:6px;margin-top:5px}.landing-clear-btn,.landing-send-row-btn{flex:1;padding:8px;border:0;border-radius:8px;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}.landing-clear-btn{background:#fee2e2;color:#b91c1c}.landing-send-row-btn{background:#2563eb;color:#fff}.landing-send-row-btn:disabled{opacity:.45;cursor:not-allowed}.landing-sms-inline-error{margin:8px 0 0;padding:8px 9px;border:1px solid #fecaca;border-radius:8px;background:#fff7f7;color:#b91c1c;font-size:10px;font-weight:900;line-height:1.7}.landing-sms-settings-link{display:inline;margin-right:6px;border:0;padding:0;background:none;color:#2563eb;font:inherit;font-size:10px;font-weight:1000;text-decoration:underline;cursor:pointer}
.landing-multi-empty{padding:13px 7px;color:#94a3b8;font-size:10px;font-weight:800;text-align:center}
.landing-multi-head{position:sticky;top:-8px;z-index:2;display:flex;align-items:center;gap:6px;margin:-8px -8px 4px;padding:8px 8px 7px;border-bottom:1px solid #eef2f7;background:inherit;border-radius:13px 13px 0 0}
.landing-multi-head .landing-multi-title{flex:1;padding:5px 7px;border-bottom:0}
.landing-multi-search-btn{width:28px;height:28px;flex:0 0 28px;display:grid;place-items:center;padding:0;border:1px solid #e2e8f0;border-radius:8px;background:#fff;color:#64748b;cursor:pointer}
.landing-multi-search-btn:hover,.landing-multi-search-btn.active{border-color:#93c5fd;background:#eff6ff;color:#2563eb}
.landing-multi-search-btn svg,.landing-multi-search svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.landing-multi-menu label.landing-multi-search{flex:1;min-width:0;display:flex;align-items:center;gap:6px;height:30px;padding:0 9px;border:1px solid #93c5fd;border-radius:8px;background:#fff;color:#2563eb;cursor:text;box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.landing-multi-menu label.landing-multi-search:hover{background:#fff}
.landing-multi-menu .landing-multi-search input{flex:1;min-width:0;width:auto!important;height:auto!important;padding:0;border:0;outline:0;background:transparent;color:#0f172a;font-family:inherit;font-size:11px;font-weight:800}
html body.dark .landing-multi-search-btn,html #app.dark .landing-multi-search-btn{border-color:#334155;background:#1e293b;color:#94a3b8}
html body.dark .landing-multi-menu label.landing-multi-search,html #app.dark .landing-multi-menu label.landing-multi-search{border-color:#3b82f6;background:#0f172a!important}
html body.dark .landing-multi-search input,html #app.dark .landing-multi-search input{color:#e2e8f0}
html body.dark .landing-multi-head,html #app.dark .landing-multi-head{border-bottom-color:#334155}
.landing-sms-bulk-overlay{z-index:2147483600}.landing-sms-bulk-modal{width:min(460px,94vw)}.landing-sms-bulk-bar{height:8px;margin:0 18px 12px;overflow:hidden;border-radius:999px;background:#e2e8f0}.landing-sms-bulk-bar>span{display:block;height:100%;background:linear-gradient(90deg,#2563eb,#22c55e);transition:width .25s ease}.landing-sms-bulk-list{display:grid;gap:8px;max-height:46vh;overflow:auto;padding:0 16px 16px}.landing-sms-bulk-item{display:grid;grid-template-columns:28px 1fr;gap:10px;align-items:start;padding:10px 12px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc}.landing-sms-bulk-item>span{display:grid;place-items:center;width:28px;height:28px;border-radius:50%;background:#e2e8f0;color:#475569;font-weight:1000}.landing-sms-bulk-item.sending{border-color:#bfdbfe;background:#eff6ff}.landing-sms-bulk-item.sending>span{background:#dbeafe;color:#1d4ed8}.landing-sms-bulk-item.sent{border-color:#bbf7d0;background:#f0fdf4}.landing-sms-bulk-item.sent>span{background:#dcfce7;color:#166534}.landing-sms-bulk-item.failed{border-color:#fecaca;background:#fff7f7}.landing-sms-bulk-item.failed>span{background:#fee2e2;color:#b91c1c}.landing-sms-bulk-item strong{display:block;color:#0f172a;font-size:12px}.landing-sms-bulk-item small,.landing-sms-bulk-item em{display:block;margin-top:2px;color:#64748b;font-size:10px;font-style:normal}.landing-sms-bulk-item.failed em{color:#b91c1c}

/* Compact responsive follow-up header */
.flwup-root{width:100%;max-width:100%;min-width:0;padding:clamp(12px,1.5vw,24px);overflow-x:hidden}
.page-shell{width:100%;max-width:1600px;min-width:0}
.header{margin-bottom:16px;padding:12px 14px;border:1px solid #e5eaf2;border-radius:16px;background:rgba(255,255,255,.82);box-shadow:0 7px 22px rgba(15,23,42,.05);backdrop-filter:blur(8px)}
.title-wrap{min-width:0;display:flex;align-items:center;justify-content:flex-start;gap:12px;flex-wrap:wrap}
.title{flex:0 0 auto;font-size:20px;line-height:1.5;font-weight:1000;color:#172033;white-space:nowrap}
.header .top-actions{min-width:0;display:flex;align-items:center;justify-content:flex-start;gap:6px;flex-wrap:wrap;margin:0;width:100%}
.followup-action{position:relative;height:36px;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:0 10px;border:1px solid #dbe3ed;border-radius:10px;background:#fff;color:#475569;font-family:inherit;font-size:10px;font-weight:900;line-height:1;white-space:nowrap;cursor:pointer;box-shadow:none;transition:.16s ease}
.followup-action:hover{border-color:#93c5fd;background:#f8fbff;color:#1d4ed8;transform:translateY(-1px)}
.followup-action svg{width:15px;height:15px;flex:0 0 15px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.followup-action b{min-width:17px;height:17px;display:grid;place-items:center;padding:0 4px;border-radius:999px;background:#e2e8f0;color:#475569;font-size:8px}
.followup-action.campaigns-tab-action{border-color:#bfdbfe;background:#eff6ff;color:#1d4ed8}
.followup-action.campaigns-tab-action:hover{border-color:#60a5fa;background:#dbeafe;color:#1e40af}
.followup-action.campaigns-tab-action.active{border-color:#3b82f6;background:#2563eb;color:#fff;box-shadow:0 5px 14px rgba(37,99,235,.22)}
.followup-action.campaigns-tab-action b{background:#dbeafe;color:#1d4ed8}
.followup-action.campaigns-tab-action.active b{background:#fff;color:#1d4ed8;box-shadow:0 0 0 1px rgba(37,99,235,.12)}
.followup-action.create-action{border-color:#bfdbfe;background:#eff6ff;color:#1d4ed8}
.followup-action.create-action:hover{border-color:#60a5fa;background:#dbeafe}
.followup-action.landing-leads-action{border-color:#fda4af;background:#fff1f2;color:#be123c}
.followup-action.landing-leads-action:hover{border-color:#fb7185;background:#ffe4e6;color:#9f1239}
.followup-action.landing-leads-action.active{border-color:#fb7185;background:#e11d48;color:#fff;box-shadow:0 5px 14px rgba(225,29,72,.22)}
.followup-action.landing-leads-action b{background:#fecdd3;color:#be123c}
.followup-action.landing-leads-action.active b{background:#fff;color:#be123c;box-shadow:0 0 0 1px rgba(190,18,60,.12)}
.followup-action.archive-action.active{border-color:#94a3b8;background:#e2e8f0;color:#334155}
.followup-action.missed-action{color:#b91c1c}
.followup-action.missed-action.active{border-color:#f87171;background:#dc2626;color:#fff;box-shadow:0 5px 14px rgba(220,38,38,.22)}
.followup-action.missed-action b{background:#fee2e2;color:#b91c1c}
.followup-action.missed-action.active b{background:#fff;color:#b91c1c;box-shadow:0 0 0 1px rgba(185,28,28,.12)}
.followup-action.waiting-slot-action{color:#a16207}
.followup-action.waiting-slot-action.active{border-color:#facc15;background:#fef9c3;color:#854d0e}
.followup-action.waiting-slot-action b{background:#fef08a;color:#854d0e}
.followup-action.general-followup-action{border-color:#c4b5fd;background:#f5f3ff;color:#6d28d9}
.followup-action.general-followup-action:hover{border-color:#8b5cf6;background:#ede9fe;color:#5b21b6}
.followup-action.general-followup-action b{background:#ddd6fe;color:#5b21b6}
.followup-action.period-followups-action{border-color:#fcd34d;background:#fffbeb;color:#b45309}
.followup-action.period-followups-action:hover{border-color:#f59e0b;background:#fef3c7;color:#92400e}
.followup-action.period-followups-action.active{border-color:#f59e0b;background:#d97706;color:#fff;box-shadow:0 5px 14px rgba(217,119,6,.22)}
.followup-action.period-followups-action b{background:#fde68a;color:#92400e}
.followup-action.period-followups-action.active b{background:#fff;color:#b45309;box-shadow:0 0 0 1px rgba(180,83,9,.12)}
.campaigns-collapse-all-btn{width:34px;height:34px;display:grid;place-items:center;padding:0;border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc;color:#475569;cursor:pointer;transition:transform .16s ease,border-color .16s ease,background .16s ease,color .16s ease}
.campaigns-collapse-all-btn svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;transition:transform .16s ease}
.campaigns-collapse-all-btn.collapsed svg{transform:rotate(180deg)}
.campaigns-collapse-all-btn:hover{border-color:#94a3b8;background:#f1f5f9;color:#334155}
.campaign-card.is-collapsed{padding-bottom:12px}
.campaign-card.is-collapsed .campaign-card-body{display:none}
.campaign-card-body{min-width:0}
.followup-action.appointment-followups-action{border-color:#99f6e4;background:#f0fdfa;color:#0f766e}
.followup-action.appointment-followups-action:hover{border-color:#2dd4bf;background:#ccfbf1;color:#115e59}
.followup-action.appointment-followups-action.active{border-color:#2dd4bf;background:#0f766e;color:#fff;box-shadow:0 5px 14px rgba(15,118,110,.22)}
.followup-action.appointment-followups-action b{background:#ccfbf1;color:#0f766e}
.followup-action.appointment-followups-action.active b{background:#fff;color:#0f766e;box-shadow:0 0 0 1px rgba(15,118,110,.12)}
@media(min-width:1500px){.header{padding:10px 14px}.title{font-size:19px}.followup-action{height:34px;padding:0 9px}}
@media(max-width:760px){.header{padding:11px}.title-wrap{align-items:flex-start;flex-direction:column}.header .top-actions{width:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.followup-action{width:100%}}
@media(max-width:420px){.header .top-actions{grid-template-columns:1fr}.title{font-size:18px}}
/* Explicit archived-campaign view */
.followup-action.archive-action.active{border-color:#8b5cf6;background:#7c3aed;color:#fff;box-shadow:0 5px 14px rgba(124,58,237,.2)}
.followup-action.archive-action.active b{background:#fff;color:#6d28d9}
.archive-view-banner{scroll-margin-top:18px;display:grid;grid-template-columns:42px minmax(0,1fr) auto;align-items:center;gap:12px;margin:0 0 16px;padding:12px 14px;border:1px solid #c4b5fd;border-radius:15px;background:linear-gradient(135deg,#faf5ff,#f5f3ff);box-shadow:0 8px 22px rgba(109,40,217,.08);direction:rtl}
.archive-view-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:12px;background:#7c3aed;color:#fff}
.archive-view-icon svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.archive-view-banner>div:nth-child(2){min-width:0;display:flex;align-items:center;gap:9px;flex-wrap:wrap}
.archive-view-banner small{color:#7c3aed;font-size:9px;font-weight:900}
.archive-view-banner strong{color:#3b0764;font-size:13px}
.archive-view-banner span{padding:4px 8px;border-radius:999px;background:#ede9fe;color:#6d28d9;font-size:9px;font-weight:900}
.archive-view-banner button,.archive-empty-state button{height:34px;padding:0 11px;border:1px solid #c4b5fd;border-radius:9px;background:#fff;color:#6d28d9;font-family:inherit;font-size:9px;font-weight:900;cursor:pointer}
.archive-view-banner button:hover,.archive-empty-state button:hover{border-color:#8b5cf6;background:#ede9fe}
.campaign-card.archived{border-color:#ddd6fe;background:linear-gradient(180deg,#fff,#faf5ff)}
.archive-empty-state{min-height:220px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;margin-bottom:16px;border:1px dashed #c4b5fd;border-radius:18px;background:#faf5ff;color:#6d28d9}
.archive-empty-state>span{color:#3b0764;font-size:15px;font-weight:1000}.archive-empty-state small{color:#7c3aed;font-size:10px}
@media(max-width:650px){.archive-view-banner{grid-template-columns:38px 1fr}.archive-view-banner>button{grid-column:1/-1;width:100%}.archive-view-banner>div:nth-child(2){align-items:flex-start;flex-direction:column;gap:3px}}
/* Dense, fitted follow-up data table */
.campaign-table-modal .table-scroll{border-radius:11px;scrollbar-width:thin}
.campaign-table-modal .table-scroll{
  width:100%;
  max-width:100%;
  min-width:0;
  max-height:min(58dvh,680px);
  overflow-x:auto;
  overflow-y:auto;
  overscroll-behavior:contain;
}
/* چیدمان ستونی ثابت برای مودال پیگیری تا صفحه‌بندی در رزولوشن‌های کوچک هم همیشه قابل‌مشاهده باشد */
.campaign-table-modal.active-campaign-modal{
  display:flex;
  flex-direction:column;
  overflow:hidden;
}
.campaign-table-modal.active-campaign-modal > .campaign-modal-header{
  flex:0 0 auto;
  margin-bottom:12px;
}
.campaign-table-modal.active-campaign-modal > .modal-content-grid{
  flex:1 1 auto;
  min-height:0;
  align-items:stretch;
}
.campaign-table-modal.active-campaign-modal .table-panel{
  display:flex;
  flex-direction:column;
  min-height:0;
  height:100%;
  overflow:hidden;
  padding:12px 14px;
}
.campaign-table-modal.active-campaign-modal .table-panel > .toolbar{
  flex:0 0 auto;
  margin-bottom:10px;
}
.campaign-table-modal.active-campaign-modal .table-scroll{
  flex:1 1 auto;
  min-height:140px;
  max-height:none;
}
.campaign-table-modal.active-campaign-modal .side-panel{
  min-height:0;
  overflow-y:auto;
}
.campaign-table-modal.active-campaign-modal .bulk-phone-paste-notice{
  flex:0 0 auto;
}
@media (max-height: 780px){
  .modal-overlay.large{padding:10px}
  .campaign-table-modal.active-campaign-modal{padding:12px 14px;border-radius:18px}
  .campaign-table-modal.active-campaign-modal > .campaign-modal-header{margin-bottom:8px;gap:10px}
  .campaign-table-modal.active-campaign-modal .campaign-modal-title{font-size:19px}
  .campaign-table-modal.active-campaign-modal .campaign-modal-meta{margin-top:4px;font-size:12px}
  .campaign-table-modal.active-campaign-modal .table-panel{padding:10px 12px;border-radius:16px}
  .campaign-table-modal.active-campaign-modal .table-panel > .toolbar{margin-bottom:8px;gap:8px}
  .campaign-table-modal.active-campaign-modal .table-footer-bar{margin-top:8px;padding:6px 10px;gap:8px 10px}
  .campaign-table-modal.active-campaign-modal .row-controls .btn{width:32px;height:32px;font-size:18px;border-radius:9px}
  .campaign-table-modal.active-campaign-modal .row-controls .row-input{width:54px;height:32px;padding:3px}
  .campaign-table-modal.active-campaign-modal .leads-page-btn{min-height:28px;padding:4px 9px;font-size:11.5px}
  .campaign-table-modal.active-campaign-modal .leads-page-btn.leads-page-num{min-width:28px;padding:4px 6px}
}
@media (max-width: 1180px){
  .campaign-table-modal.active-campaign-modal:has(.side-panel){overflow:auto}
  .campaign-table-modal.active-campaign-modal:has(.side-panel) .table-panel{height:auto;overflow:visible}
  .campaign-table-modal.active-campaign-modal:has(.side-panel) .table-scroll{max-height:min(54dvh,520px)}
}
@media (max-width: 640px){
  .campaign-table-modal.active-campaign-modal .table-footer-bar{justify-content:center}
  .campaign-table-modal.active-campaign-modal .leads-pagination{justify-content:center}
}
.campaign-table-modal .contacts-table thead th{position:sticky;top:0}
.campaign-table-modal .filterable{position:relative;overflow:visible!important}
.campaign-table-modal .filter-dropdown{
  position:fixed;
  z-index:1000006;
  min-width:190px;
  max-width:min(280px,calc(100vw - 32px));
  max-height:min(300px,45vh);
  padding:8px;
  border-color:#cbd5e1;
  box-shadow:0 18px 45px rgba(15,23,42,.24);
}
.campaign-table-modal .contacts-table .filter-dropdown .filter-option{
  min-height:34px;
  gap:9px;
  padding:7px 9px;
  overflow:visible;
  color:#334155;
  font-size:11px;
  line-height:1.5;
  text-align:right;
  direction:rtl;
}
.campaign-table-modal .contacts-table .filter-dropdown .filter-option input[type="checkbox"]{
  width:16px!important;
  min-width:16px!important;
  height:16px!important;
  margin:0!important;
  padding:0!important;
  border:1px solid #94a3b8!important;
  border-radius:4px!important;
  background:#fff!important;
  accent-color:#2563eb;
  line-height:normal!important;
}
.campaign-table-modal .filter-dropdown .filter-option span{
  min-width:0;
  flex:1;
  overflow:visible;
  text-overflow:clip;
}
.auto-assign-control{position:relative;display:flex;align-items:center;gap:4px}
.auto-assign-toggle{display:flex;align-items:center;gap:8px;flex:0 0 auto;height:auto;min-height:38px;padding:4px 10px 4px 12px;box-sizing:border-box;white-space:nowrap;border:1px solid #e2e8f0;border-radius:12px;background:#fff;color:#475569;font-family:inherit;cursor:pointer;transition:border-color .15s,background .15s}
.auto-assign-toggle:hover{border-color:#cbd5e1;background:#f8fafc}
.auto-assign-toggle.active{border-color:#86efac;background:#f0fdf4;color:#166534}
.auto-assign-toggle:disabled{opacity:.6;cursor:wait}
.auto-assign-switch{position:relative;flex:0 0 auto;width:30px;height:17px;border-radius:999px;background:#cbd5e1;transition:background .15s}
.auto-assign-switch i{position:absolute;top:2px;right:2px;width:13px;height:13px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(15,23,42,.25);transition:transform .15s}
.auto-assign-toggle.active .auto-assign-switch{background:#16a34a}
.auto-assign-toggle.active .auto-assign-switch i{transform:translateX(-13px)}
.auto-assign-copy{display:flex;flex-direction:column;align-items:flex-start;gap:1px;min-width:0;text-align:right}
.auto-assign-copy b,.auto-assign-copy small{display:block;margin:0;padding:0;line-height:1.3;white-space:nowrap}
.auto-assign-copy b{font-size:11px;font-weight:900}
.auto-assign-copy small{color:#94a3b8;font-size:9.5px;font-weight:700}
.auto-assign-toggle.active .auto-assign-copy small{color:#15803d}
.auto-assign-people{display:grid;place-items:center;width:38px;height:38px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;color:#64748b;cursor:pointer}
.auto-assign-people:hover{border-color:#bfdbfe;background:#eff6ff;color:#2563eb}
.auto-assign-people svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.auto-assign-panel{position:absolute;top:calc(100% + 8px);left:0;z-index:40;display:grid;gap:10px;width:290px;padding:14px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;box-shadow:0 18px 44px rgba(15,23,42,.18);direction:rtl;text-align:right}
.auto-assign-panel header{display:grid;gap:4px}
.auto-assign-panel header strong{color:#0f172a;font-size:13px;font-weight:900}
.auto-assign-panel header small{color:#64748b;font-size:10.5px;line-height:1.7}
.auto-assign-list{display:grid;gap:4px;max-height:220px;overflow-y:auto;padding:4px;border-radius:12px;background:#f8fafc}
.auto-assign-list label{display:flex;align-items:center;gap:8px;padding:7px 8px;border-radius:9px;color:#334155;font-size:12px;font-weight:700;cursor:pointer}
.auto-assign-list label:hover{background:#fff}
.auto-assign-list input{width:16px;height:16px;margin:0;accent-color:#16a34a}
.auto-assign-empty{margin:0;padding:8px;color:#94a3b8;font-size:11px;text-align:center}
.auto-assign-next{margin:0;padding:7px 10px;border-radius:10px;background:#f0fdf4;color:#166534;font-size:11px}
.auto-assign-error{margin:0;color:#dc2626;font-size:11px;font-weight:700}
.auto-assign-panel footer{display:flex;justify-content:flex-end;gap:8px}
.auto-assign-panel footer button{height:34px;padding:0 14px;border:0;border-radius:10px;font-family:inherit;font-size:11.5px;font-weight:900;cursor:pointer}
.auto-assign-panel footer .ghost{background:#f1f5f9;color:#475569}
.auto-assign-panel footer .primary{background:#16a34a;color:#fff}
.auto-assign-panel footer .primary:disabled{opacity:.5;cursor:not-allowed}
.bulk-phone-paste-notice{
  position:fixed;
  z-index:1000020;
  right:24px;
  bottom:24px;
  max-width:min(420px,calc(100vw - 48px));
  padding:12px 16px;
  border:1px solid #86efac;
  border-radius:12px;
  background:#f0fdf4;
  color:#166534;
  box-shadow:0 14px 35px rgba(15,23,42,.18);
  font-size:12px;
  font-weight:1000;
}
/* عرض جدول پیگیری از مجموع ستون‌ها (followupTableWidth) می‌آید؛ max-content باعث کشیده شدن «توضیحات» و «بخش» می‌شد. */
.campaign-table-modal .contacts-table{width:100%;min-width:1018px;border-collapse:separate;border-spacing:0;table-layout:fixed;font-size:10px}
.campaign-table-modal .report-customers-table{
  width:max-content!important;
  min-width:1382px!important;
  table-layout:fixed!important;
}
.campaign-table-modal .report-customers-table th,
.campaign-table-modal .report-customers-table td{
  min-width:0;
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
  vertical-align:middle;
}
.campaign-table-modal .report-customers-table .th-content{
  max-width:100%;
}
.campaign-table-modal .report-customers-table .report-readonly-cell{
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
}
.campaign-table-modal .table-panel{
  min-width:0;
  overflow:hidden;
}
.campaign-table-modal .contacts-table thead th{height:42px;padding:0 4px;border-left:1px solid #edf1f5;border-bottom:1px solid #dbe3ed;background:#f8fafc;color:#475569;font-size:10px;font-weight:1000;line-height:1.35}
.campaign-table-modal .contacts-table tbody tr{height:40px}
.campaign-table-modal .contacts-table tbody tr.followup-highlight-row td{background:#fef08a!important;color:#713f12;box-shadow:inset 0 2px 0 #eab308,inset 0 -2px 0 #eab308}
.campaign-table-modal .contacts-table tbody tr.followup-highlight-row td:first-child{border-right:4px solid #eab308}
.campaign-table-modal .contacts-table tbody tr.followup-highlight-row{animation:followup-highlight-pulse 1.8s ease-in-out 2}
@keyframes followup-highlight-pulse{0%,100%{filter:none}50%{filter:brightness(1.06)}}
/* شماره ردیف و ردیف انتخاب‌شده (برای گم‌نکردن جای کار در جدول کمپین) */
.campaign-table-modal .contacts-table th.row-number-head{padding:0 2px;color:#94a3b8;font-size:9px}
.campaign-table-modal .contacts-table td.row-number-cell{padding:0 2px;color:#94a3b8;font-size:10px;font-weight:900;text-align:center!important;font-variant-numeric:tabular-nums;cursor:pointer;user-select:none;overflow:hidden;text-overflow:clip}
.campaign-table-modal .contacts-table tbody tr.followup-row-selected td:not(.row-number-cell):not([class*="status-"]):not([class*="interest-"]){background:#e0edff!important}
.campaign-table-modal .contacts-table tbody tr.followup-row-selected td{box-shadow:inset 0 1px 0 #93c5fd,inset 0 -1px 0 #93c5fd}
.campaign-table-modal .contacts-table tbody tr.followup-row-selected td.row-number-cell{background:#bfdbfe!important;color:#1d4ed8;box-shadow:inset -3px 0 0 #2563eb,inset 0 1px 0 #93c5fd,inset 0 -1px 0 #93c5fd}
.dark .campaign-table-modal .contacts-table td.row-number-cell{color:#64748b}
.dark .campaign-table-modal .contacts-table tbody tr.followup-row-selected td:not(.row-number-cell):not([class*="status-"]):not([class*="interest-"]){background:#1e3a5f!important;color:#e0f2fe!important}
.dark .campaign-table-modal .contacts-table tbody tr.followup-row-selected td{box-shadow:inset 0 1px 0 #2563eb,inset 0 -1px 0 #2563eb}
.dark .campaign-table-modal .contacts-table tbody tr.followup-row-selected td.row-number-cell{background:#1d4ed8!important;color:#fff!important;box-shadow:inset -3px 0 0 #60a5fa,inset 0 1px 0 #2563eb,inset 0 -1px 0 #2563eb}
.campaign-table-modal .contacts-table tbody td{height:40px;padding:0 3px;border-left:1px solid #edf1f5;border-bottom:1px solid #e5e7eb;background:#fff;line-height:1.2}
.campaign-table-modal .contacts-table th:last-child,.campaign-table-modal .contacts-table td:last-child{border-left:0}
.campaign-table-modal .contacts-table input,.campaign-table-modal .contacts-table select{width:100%;height:36px;min-width:0;margin:0;padding:0 5px;border:1px solid transparent;border-radius:6px;background:transparent;font-size:10px;line-height:34px;text-align:center;text-overflow:ellipsis;white-space:nowrap}
.campaign-table-modal .contacts-table input:focus,.campaign-table-modal .contacts-table select:focus{border-color:#93c5fd;background:#eff6ff;box-shadow:0 0 0 2px rgba(96,165,250,.12)}
.campaign-table-modal .contacts-table .vpd-input-group,.campaign-table-modal .contacts-table .vpd-input-group input,.campaign-table-modal .contacts-table .table-date-input{width:100%!important;min-width:0!important;height:36px!important;margin:0!important;padding:0 3px!important;font-size:9px!important}
.followup-readonly-cell,.report-readonly-cell{display:block;width:100%;min-width:0;margin:0;padding:6px 8px;border:0;border-radius:7px;background:transparent;color:inherit;font:inherit;font-size:11px;font-weight:800;text-align:right;line-height:1.35;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;cursor:pointer}
.followup-readonly-cell:hover{background:#eff6ff;color:#1d4ed8}
.report-readonly-cell{cursor:default}
/* وقتی این کلاس روی خودِ td است نباید block شود؛ وگرنه سلول‌ها زیر هم می‌افتند و جدول فیلتر مشتری‌ها به هم می‌ریزد. */
td.report-readonly-cell{display:table-cell;width:auto;border-radius:0;vertical-align:middle;max-width:0}
.report-customers-status{margin-right:10px;font-size:11px;font-weight:800;color:#64748b}
.report-customers-status.error{color:#b91c1c}
.report-customers-pagination{margin-top:8px}
.contact-date-time{display:grid;grid-template-columns:minmax(0,1fr) 48px;align-items:center;gap:3px;min-width:0;overflow:hidden}.contact-date-time>span,.contact-time-input{display:grid!important;place-items:center;height:36px!important;min-width:0!important;margin:0!important;padding:0 2px!important;border:1px solid transparent!important;border-radius:6px!important;background:#f1f5f9!important;color:#475569!important;font-size:9px!important;font-weight:900!important;direction:ltr;text-align:center!important}.contact-date-time :deep(.vpd-input-group){display:flex!important;width:100%!important;min-width:0!important;max-width:100%!important;overflow:hidden}.contact-date-time :deep(.vpd-input-group input){width:0!important;min-width:0!important;flex:1 1 0!important}.contact-date-time :deep(.vpd-input-group button){flex:0 0 36px!important;width:36px!important}.contact-time-input:focus{border-color:#93c5fd!important;background:#eff6ff!important;outline:0}.description-preview{display:flex;align-items:center;gap:5px;width:100%;height:34px;min-width:0;padding:0 7px;border:1px solid transparent;border-radius:7px;background:#f8fafc;color:#334155;font-family:inherit;font-size:10px;font-weight:800;text-align:right;cursor:pointer}.description-preview-text{min-width:0;flex:1 1 auto;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:32px}.description-notes-count{flex:0 0 auto;min-width:14px;height:14px;padding:0 4px;display:inline-grid;place-items:center;border-radius:999px;background:#e2e8f0;color:#64748b;font-size:8px;font-weight:1000;line-height:1}.description-preview:hover{border-color:#bfdbfe;background:#eff6ff;color:#1d4ed8}.description-preview:hover .description-notes-count{background:#dbeafe;color:#2563eb}.description-preview.empty{color:#94a3b8;font-weight:700}
.campaign-table-modal .contacts-table .th-content{width:100%;min-width:0;display:inline-flex;align-items:center;justify-content:center;gap:4px;overflow:visible;white-space:nowrap}
.campaign-table-modal .contacts-table .th-content .th-label{min-width:0;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.campaign-table-modal .filter-btn{width:20px!important;height:20px!important;min-width:20px!important;flex:0 0 20px!important;display:inline-grid!important;place-items:center!important;margin:0!important;padding:0!important;border:0!important;border-radius:6px!important;background:transparent!important;color:#64748b!important;opacity:1!important;box-shadow:none!important;font-size:10px;line-height:1}
.campaign-table-modal .filter-btn .filter-icon{width:12px!important;height:12px!important;display:block!important;fill:currentColor!important}
.campaign-table-modal .filter-btn:hover,
.campaign-table-modal .filter-btn.is-active,
.campaign-table-modal .filtered-cell .filter-btn{color:#1d4ed8!important;background:#dbeafe!important}
.campaign-table-modal .resizer{width:5px}.campaign-table-modal .resizer:hover{background:#60a5fa}
.campaign-patient-cell{position:relative;height:38px;min-width:0;gap:4px;overflow:visible}
.campaign-patient-cell input{min-width:0;flex:1}
.campaign-patient-cell.patient-search-open{z-index:610}
.campaign-table-modal .contacts-table tbody tr:has(.followup-patient-results),.campaign-table-modal .contacts-table tbody td:has(.followup-patient-results){position:relative;z-index:609;overflow:visible!important}
.followup-patient-results{position:absolute;z-index:620;top:calc(100% + 5px);right:30px;width:min(390px,calc(100vw - 42px));max-height:280px;overflow:auto;padding:7px;border:1px solid #dbeafe;border-radius:13px;background:#fff;box-shadow:0 18px 45px rgba(15,23,42,.22);text-align:right}
.followup-patient-result{width:100%;min-height:52px;display:flex;align-items:center;gap:9px;padding:7px;border:0;border-radius:10px;background:#fff;color:#0f172a;font-family:inherit;text-align:right;cursor:pointer}
.followup-patient-result:hover,.followup-patient-result:focus{background:#eff6ff;outline:0}
.followup-patient-result>img,.followup-patient-result-avatar{width:36px;height:36px;flex:0 0 36px;border:2px solid #bfdbfe;border-radius:50%;object-fit:cover;background:#eff6ff}
.followup-patient-result-avatar{display:grid;place-items:center;color:#1d4ed8;font-size:11px;font-weight:1000}
.followup-patient-result-info{min-width:0;flex:1;display:flex;flex-direction:column;gap:3px}
.followup-patient-result-info strong{overflow:hidden;color:#1e293b;font-size:11px;font-weight:1000;text-overflow:ellipsis;white-space:nowrap}
.followup-patient-result-info small{color:#64748b;font-size:9px;font-weight:800;white-space:nowrap}.followup-patient-result-info small b{padding:0 3px;color:#cbd5e1}
.followup-patient-result em{flex:0 0 auto;padding:3px 6px;border-radius:999px;background:#f1f5f9;color:#64748b;font-size:8px;font-style:normal;font-weight:1000}.followup-patient-result em.level-blue{background:#dbeafe;color:#2563eb}.followup-patient-result em.level-gold{background:#fef3c7;color:#a16207}.followup-patient-result em.level-problematic{background:#fee2e2;color:#dc2626}
.followup-patient-search-state{padding:16px;color:#64748b;font-size:10px;font-weight:900;text-align:center}
.campaign-patient-avatar{position:relative;z-index:2;width:28px;height:28px;flex:0 0 28px;border:2px solid #cbd5e1;box-shadow:0 2px 6px rgba(15,23,42,.10);transition:box-shadow .18s ease;cursor:pointer}.campaign-patient-avatar.level-none{border-color:#dbe3ed;box-shadow:none;cursor:default}.campaign-patient-avatar.level-silver{border-color:#94a3b8;box-shadow:0 0 0 2px rgba(148,163,184,.16)}.campaign-patient-avatar.level-blue{border-color:#3b82f6;box-shadow:0 0 0 2px rgba(59,130,246,.16)}.campaign-patient-avatar.level-gold{border-color:#f59e0b;box-shadow:0 0 0 2px rgba(245,158,11,.18)}.campaign-patient-avatar.level-problematic{border-color:#ef4444;box-shadow:0 0 0 2px rgba(239,68,68,.16)}
/* مثل نوبت‌دهی جدولی: هاور فقط پیش‌نمایش ثابت را بزرگ می‌کند، خود تصویر scale نمی‌شود. */
.campaign-patient-avatar:hover{z-index:500;transform:none;box-shadow:0 7px 16px rgba(15,23,42,.2)}
.contacts-table td:has(.campaign-patient-avatar:hover),.contacts-table tr:has(.campaign-patient-avatar:hover){position:relative;z-index:450;overflow:visible}
.resource-select-with-avatar{height:38px;min-width:0;gap:3px}.resource-select-with-avatar img,.resource-select-with-avatar>span{width:24px;height:24px;flex:0 0 24px;border-width:2px;font-size:9px}.resource-select-with-avatar select{min-width:0}
.campaign-table-modal .landing-multi-trigger{height:34px;padding:0 6px;border-radius:7px;font-size:9px}
.campaign-table-modal .landing-multi-trigger span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.history-cell{text-align:center}
.history-light-btn{width:100%;height:34px;display:inline-flex;align-items:center;justify-content:center;gap:5px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;color:#94a3b8;font-family:inherit;font-size:9px;font-weight:1000;cursor:not-allowed}
.history-light-btn span{width:10px;height:10px;border-radius:999px;background:#cbd5e1;box-shadow:inset 0 0 0 2px rgba(255,255,255,.8)}
.history-light-btn b{min-width:16px;height:16px;display:grid;place-items:center;border-radius:999px;background:#e2e8f0;color:#64748b;font-size:8px}
.history-light-btn.active{border-color:#86efac;background:#f0fdf4;color:#047857;cursor:pointer}
.history-light-btn.active span{background:#22c55e;box-shadow:0 0 0 4px rgba(34,197,94,.14),0 0 12px rgba(34,197,94,.55)}
.history-light-btn.active b{background:#dcfce7;color:#047857}
.history-light-btn.active:hover{border-color:#22c55e;background:#dcfce7}
.history-modal-overlay{position:fixed;z-index:1000010;inset:0;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.5);backdrop-filter:blur(5px)}
.history-modal{width:min(940px,96vw);max-height:92vh;display:flex;flex-direction:column;overflow:hidden;border:1px solid rgba(255,255,255,.8);border-radius:22px;background:#fff;color:#0f172a;box-shadow:0 28px 90px rgba(15,23,42,.35)}
.history-modal>header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:18px 20px;border-bottom:1px solid #e2e8f0;background:linear-gradient(135deg,#f8fbff,#f0fdf4)}
.history-modal small{color:#2563eb;font-size:11px;font-weight:1000}.history-modal h3{margin:4px 0;font-size:21px}.history-modal p{margin:0;color:#64748b;font-size:12px;font-weight:800}
.history-modal>header>button{width:36px;height:36px;border:0;border-radius:10px;background:#fff;color:#64748b;font-size:24px;line-height:1;cursor:pointer;box-shadow:0 5px 14px rgba(15,23,42,.08)}
.history-timeline{overflow:auto;padding:18px 22px 22px}
.history-timeline article{position:relative;display:grid;grid-template-columns:22px minmax(0,1fr);gap:10px;padding-bottom:14px}
.history-timeline article:not(:last-child)::before{content:"";position:absolute;right:10px;top:20px;bottom:-2px;width:2px;background:#e2e8f0}
.history-marker{position:relative;z-index:1;width:20px;height:20px;border:4px solid #dbeafe;border-radius:999px;background:#2563eb;box-shadow:0 0 0 4px #fff}
.history-timeline article.current .history-marker{border-color:#bbf7d0;background:#16a34a}
.history-card{min-width:0;padding:14px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;box-shadow:0 8px 22px rgba(15,23,42,.05)}
.history-timeline article.current .history-card{border-color:#86efac;background:#f7fef9}
.history-card-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:11px}.history-card-head strong{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:14px}.history-card-head span{padding:4px 8px;border-radius:999px;background:#dcfce7;color:#047857;font-size:9px;font-weight:1000}
.history-card dl{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:0}.history-card dl div{min-width:0;padding:8px;border-radius:9px;background:#f8fafc}.history-card dt{margin-bottom:4px;color:#94a3b8;font-size:9px;font-weight:900}.history-card dd{margin:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#334155;font-size:11px;font-weight:900}
.history-description{margin-top:10px!important;padding:10px;border-radius:10px;background:#f8fafc;color:#334155!important;font-size:12px!important;line-height:1.9!important;white-space:pre-wrap}
.history-table-wrap{overflow:auto;padding:16px 18px 20px}.history-table{width:100%;min-width:920px;border-collapse:separate;border-spacing:0;font-size:11px}.history-table th,.history-table td{padding:10px 9px;border-left:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0;text-align:center;vertical-align:middle}.history-table th:first-child,.history-table td:first-child{border-right:1px solid #e2e8f0}.history-table th{position:sticky;top:0;z-index:1;background:#f8fafc;color:#475569;font-size:10px;font-weight:1000}.history-table tbody tr:nth-child(even) td{background:#fbfdff}.history-table tbody tr.current td{background:#eff6ff;border-bottom-color:#bfdbfe}.history-table td strong{display:block;color:#1e3a8a;font-size:11px}.history-table td small{display:block;margin-top:4px;color:#2563eb;font-size:9px;font-weight:1000}.history-table .history-note{min-width:210px;max-width:310px;text-align:right;white-space:pre-wrap;line-height:1.8;color:#334155}
.description-modal-overlay{position:fixed;z-index:1000014;inset:0;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.5);backdrop-filter:blur(5px)}.description-modal{width:min(620px,96vw);overflow:hidden;border:1px solid rgba(255,255,255,.85);border-radius:19px;background:#fff;box-shadow:0 24px 70px rgba(15,23,42,.35)}.description-notes-modal{width:min(680px,96vw);max-height:92vh;display:flex;flex-direction:column}.description-modal>header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:17px 18px;border-bottom:1px solid #e2e8f0;background:#f8fbff}.description-modal>header small{color:#2563eb;font-size:10px;font-weight:1000}.description-modal>header h3{margin:4px 0 0;color:#172033;font-size:17px}.description-modal>header p{margin:4px 0 0;color:#64748b;font-size:11px;font-weight:800}.description-modal>header>button{width:34px;height:34px;border:0;border-radius:9px;background:#fff;color:#64748b;font-size:22px;cursor:pointer}.description-notes-thread{flex:1 1 auto;overflow:auto;display:flex;flex-direction:column;gap:10px;padding:16px;background:linear-gradient(180deg,#f8fbff 0%,#fff 42%)}.description-notes-empty{margin:28px 0;text-align:center;color:#94a3b8;font-size:12px;font-weight:800}.description-note-bubble{align-self:stretch;max-width:100%;padding:11px 12px;border:1px solid #e2e8f0;border-radius:14px 14px 4px 14px;background:#fff;box-shadow:0 6px 16px rgba(15,23,42,.05)}.description-note-bubble.editing{border-color:#93c5fd;background:#f8fbff}.description-note-bubble>header{display:flex;align-items:center;gap:8px;margin-bottom:7px;flex-wrap:wrap}.description-note-bubble>header time{color:#64748b;font-size:10px;font-weight:900}.description-note-bubble>header span{color:#2563eb;font-size:10px;font-weight:1000}.description-note-edit{margin-right:auto;height:28px;padding:0 10px;border:1px solid #dbe3ed;border-radius:8px;background:#f8fafc;color:#334155;font:1000 9px inherit;cursor:pointer}.description-note-bubble>p{margin:0;color:#334155;font:800 12px/1.9 inherit;white-space:pre-wrap}.description-note-bubble textarea{display:block;width:100%;min-height:84px;resize:vertical;padding:10px;border:1px solid #dbe3ed;border-radius:10px;background:#fff;color:#334155;font:800 12px/1.9 inherit;outline:0}.description-note-bubble textarea:focus,.description-notes-composer textarea:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.14)}.description-note-bubble>footer{display:flex;justify-content:flex-end;gap:8px;margin-top:10px}.description-notes-composer{padding:0 16px 12px;border-top:1px solid #eef2f7}.description-notes-composer label{display:grid;gap:6px;margin-top:12px}.description-notes-composer span{color:#64748b;font-size:10px;font-weight:1000}.description-notes-composer textarea{display:block;width:100%;min-height:88px;resize:vertical;padding:11px;border:1px solid #dbe3ed;border-radius:11px;background:#fff;color:#334155;font:800 12px/1.9 inherit;outline:0}.description-add-note{margin-top:8px;height:34px;padding:0 12px;border:0;border-radius:9px;background:#e2e8f0;color:#334155;font:1000 10px inherit;cursor:pointer}.description-add-note:disabled{opacity:.55;cursor:not-allowed}.description-modal>footer{display:flex;justify-content:flex-end;gap:8px;padding:13px 16px;border-top:1px solid #e2e8f0}.description-modal>footer button,.description-note-bubble>footer button{height:37px;padding:0 14px;border:0;border-radius:9px;font-family:inherit;font-size:10px;font-weight:1000;cursor:pointer}.description-cancel{background:#e2e8f0;color:#475569}.description-save{background:#2563eb;color:#fff}.history-latest-banner{margin:14px 18px 0;padding:12px 14px;border:1px solid #bfdbfe;border-radius:14px;background:linear-gradient(135deg,#eff6ff,#f8fbff)}.history-latest-banner small{display:block;color:#2563eb;font-size:10px;font-weight:1000}.history-latest-banner strong{display:block;margin:5px 0;color:#0f172a;font-size:13px;line-height:1.8;white-space:pre-wrap}.history-latest-banner span{display:block;color:#64748b;font-size:11px;font-weight:800}.history-notes-thread{display:grid;gap:8px;text-align:right}.history-notes-latest{margin:0 0 4px;color:#1d4ed8;font-size:11px;font-weight:900;line-height:1.7}.history-note-bubble{padding:8px 10px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc}.history-note-bubble.latest{border-color:#93c5fd;background:#eff6ff}.history-note-bubble>header{display:flex;gap:8px;align-items:center;margin-bottom:4px;color:#64748b;font-size:9px;font-weight:900}.history-note-bubble>header span{color:#2563eb}.history-note-bubble>p{margin:0;color:#334155;font-size:11px;line-height:1.8;white-space:pre-wrap}
.followup-profile-overlay{position:fixed;z-index:1000012;inset:0;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.5);backdrop-filter:blur(5px)}.followup-profile-modal{width:min(680px,96vw);max-height:92vh;overflow:auto;border:1px solid rgba(255,255,255,.85);border-radius:22px;background:#fff;color:#0f172a;box-shadow:0 28px 90px rgba(15,23,42,.35)}.followup-profile-modal>header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:18px 20px;border-bottom:1px solid #e2e8f0;background:linear-gradient(135deg,#f8fbff,#f0fdf4)}.followup-profile-head{display:flex;align-items:center;gap:12px;min-width:0}.followup-profile-avatar{width:58px;height:58px;flex:0 0 58px;border:3px solid #94a3b8;border-radius:50%;object-fit:cover;background:#e2e8f0}.followup-profile-avatar.fallback{display:grid;place-items:center;color:#475569;font-size:20px;font-weight:1000}.followup-profile-avatar.level-none{border-color:#dbe3ed}.followup-profile-avatar.level-silver{border-color:#94a3b8}.followup-profile-avatar.level-blue{border-color:#3b82f6}.followup-profile-avatar.level-gold{border-color:#f59e0b}.followup-profile-avatar.level-problematic{border-color:#ef4444}.followup-profile-head small{color:#2563eb;font-size:10px;font-weight:1000}.followup-profile-head h3{margin:4px 0;font-size:19px}.followup-profile-head p{margin:0;color:#64748b;font-size:11px;font-weight:800}.followup-profile-modal>header>button{width:36px;height:36px;border:0;border-radius:10px;background:#fff;color:#64748b;font-size:24px;line-height:1;cursor:pointer;box-shadow:0 5px 14px rgba(15,23,42,.08)}.followup-profile-loading,.followup-profile-error{padding:40px 20px;text-align:center;font-size:13px;font-weight:900}.followup-profile-loading{color:#2563eb}.followup-profile-error{color:#b91c1c}.followup-profile-body{padding:18px}.followup-profile-stats,.followup-profile-details{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}.followup-profile-stats{margin-bottom:14px}.followup-profile-stats article,.followup-profile-details article{min-width:0;padding:11px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;text-align:center}.followup-profile-stats span,.followup-profile-details span{display:block;margin-bottom:5px;color:#94a3b8;font-size:9px;font-weight:900}.followup-profile-stats strong,.followup-profile-details strong{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#334155;font-size:11px}.followup-profile-stats article.danger{border-color:#fecaca;background:#fff7f7}.followup-profile-stats article.danger strong{color:#b91c1c}.followup-profile-hint{margin:14px 0 0;padding:10px 12px;border-radius:10px;background:#eff6ff;color:#1d4ed8;font-size:10px;font-weight:800;line-height:1.8}@media(max-width:560px){.followup-profile-stats,.followup-profile-details{grid-template-columns:1fr}.followup-profile-modal>header{padding:15px}.followup-profile-head h3{font-size:17px}}
@media(max-width:760px){.history-card dl{grid-template-columns:1fr 1fr}.history-modal>header{padding:15px}.history-timeline{padding:14px}.history-modal h3{font-size:18px}}
@media(max-width:480px){.history-card dl{grid-template-columns:1fr}}
/* باید بالاتر از .modal-overlay کمپین باشد وگرنه لیست لندینگ پشت پنجره دیده نمی‌شود. */
.landing-multi-menu-floating {
  z-index: 2147483575 !important;
}
/* پنجره‌های پیامک (لندینگ و اتوماتیک) از داخل جدول کمپین باز می‌شوند و باید روی همان پنجره بیایند. */
.landing-sms-modal-overlay {
  z-index: 2147483580 !important;
}
/* مدال اصلی پیگیری باید روی منوی سراسری باز شود؛ پنجره‌های داخلی یک لایه بالاترند. */
.modal-overlay {
  z-index: 2147483570 !important;
}
/* فرم ساخت/ویرایش کمپین از داخل جدول کمپین هم باز می‌شود و باید روی آن بیاید (زیر گالری بنر). */
.modal-overlay.campaign-form-overlay {
  z-index: 2147483585 !important;
}

/* گالری بنر از داخل جدول کمپین هم باز می‌شود؛ باید روی همان پنجره (و پنجره‌های داخل جدول) بیاید. */
.banner-gallery-page {
  z-index: 2147483590 !important;
}

.banner-upload-error {
  display: block;
  margin-top: 6px !important;
  color: #dc2626 !important;
  font-size: 11px !important;
  font-weight: 800;
}

.banner-upload-loading-overlay {
  z-index: 2147483595 !important;
}
.campaign-table-modal .contacts-table .followup-phone-input {
  font-size: 14px;
  font-weight: 900;
  direction: ltr;
}

.history-modal-overlay,
.followup-appointment-overlay,
.description-modal-overlay,
.followup-profile-overlay {
  /* پنجره‌های بازشونده از داخل جدول باید بالاتر از خود جدول باشند. */
  z-index: 2147483580 !important;
}
.automatic-sms-hint{margin:0 16px 12px!important;color:#64748b!important;font-size:10.5px!important;line-height:1.8}.automatic-sms-cell .landing-multi-trigger b{color:#7c3aed}.landing-sms-modal-overlay{position:fixed;inset:0;z-index:1000010;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.55);backdrop-filter:blur(4px)}.landing-sms-modal{width:min(520px,96vw);overflow:hidden;border-radius:19px;background:#fff;box-shadow:0 24px 70px rgba(15,23,42,.35)}.landing-sms-modal header{display:flex;justify-content:space-between;gap:12px;padding:18px;border-bottom:1px solid #e2e8f0;background:#f8fbff}.landing-sms-modal header small{color:#2563eb;font-size:11px;font-weight:900}.landing-sms-modal h3{margin:4px 0;font-size:18px}.landing-sms-modal p{margin:0;color:#64748b;font-size:11px}.landing-sms-modal header button{width:34px;height:34px;border:0;border-radius:9px;background:#e2e8f0;color:#475569;font-size:22px;cursor:pointer}.landing-sms-list{display:grid;gap:8px;max-height:340px;overflow:auto;padding:16px}.landing-sms-list label{display:grid;grid-template-columns:18px 1fr auto;align-items:center;gap:10px;padding:11px;border:1px solid #e2e8f0;border-radius:11px;cursor:pointer}.landing-sms-list label.selected{border-color:#93c5fd;background:#eff6ff}.landing-sms-list label.sent{border-color:#86efac;background:#f0fdf4}.landing-sms-list input{width:17px;height:17px;accent-color:#2563eb}.landing-sms-list span{display:grid;gap:3px}.landing-sms-list b{font-size:12px}.landing-sms-list small{color:#64748b;font-size:10px}.landing-sms-list i{width:22px;height:22px;display:grid;place-items:center;border-radius:50%;background:#16a34a;color:#fff;font-style:normal;font-weight:1000}.landing-sms-empty{padding:20px;text-align:center}.followup-offer-list{padding-top:0!important}.followup-offer-title{color:#64748b;font-size:11px;font-weight:900}.followup-offer-list label{cursor:default}.followup-offer-list .followup-offer-icon{background:none;width:auto;height:auto;font-size:17px;color:inherit}.followup-offer-send{height:32px;padding:0 13px;border:0;border-radius:9px;background:#2563eb;color:#fff;font:900 11px inherit;cursor:pointer}.followup-offer-send:disabled{opacity:.55;cursor:wait}.followup-offer-list .followup-offer-error{color:#dc2626}.landing-sms-error{margin:0 16px 12px!important;padding:10px;border-radius:9px;background:#fef2f2;color:#b91c1c!important}.landing-sms-modal footer{display:flex;justify-content:flex-end;gap:8px;padding:14px;border-top:1px solid #e2e8f0}.landing-sms-modal footer button{height:39px;padding:0 15px;border:0;border-radius:10px;font-family:inherit;font-weight:900;cursor:pointer}.landing-sms-cancel{background:#e2e8f0;color:#475569}.landing-sms-send{background:#2563eb;color:#fff}.landing-sms-send:disabled{opacity:.55;cursor:wait}.followup-appointment-overlay{position:fixed;inset:0;z-index:1000011;display:grid;place-items:center;padding:18px;background:rgba(15,23,42,.56);backdrop-filter:blur(5px)}.followup-appointment-modal{width:min(570px,96vw);overflow:visible;border-radius:19px;background:#fff;box-shadow:0 24px 70px rgba(15,23,42,.35)}.followup-appointment-modal header{display:flex;justify-content:space-between;gap:12px;padding:18px;border-bottom:1px solid #e2e8f0;background:#f8fbff}.followup-appointment-modal header small{color:#2563eb;font-size:11px;font-weight:900}.followup-appointment-modal h3{margin:4px 0;font-size:18px}.followup-appointment-modal header p{margin:0;color:#64748b;font-size:11px}.followup-appointment-modal header button{width:34px;height:34px;border:0;border-radius:9px;background:#e2e8f0;color:#475569;font-size:22px;cursor:pointer}.followup-appointment-form{display:grid;grid-template-columns:1fr 1fr;gap:13px;padding:18px}.followup-appointment-form label{display:grid;gap:6px;color:#475569;font-size:11px;font-weight:900}.followup-appointment-form label.full{grid-column:1/-1}.followup-appointment-form input,.followup-appointment-form select,.followup-appointment-form textarea{width:100%;min-height:40px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#1e293b;font:inherit;outline:0}.followup-appointment-form textarea{min-height:78px;resize:vertical}.followup-appointment-form input:focus,.followup-appointment-form select:focus,.followup-appointment-form textarea:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.13)}.followup-appointment-modal :deep(.vpd-container){z-index:1000020!important}.followup-appointment-error{margin:0 18px 14px;padding:10px;border-radius:9px;background:#fef2f2;color:#b91c1c;font-size:11px;font-weight:800}.followup-appointment-modal footer{display:flex;justify-content:flex-end;gap:8px;padding:14px 18px;border-top:1px solid #e2e8f0}.followup-appointment-modal footer button{height:39px;padding:0 15px;border:0;border-radius:10px;font-family:inherit;font-weight:900;cursor:pointer}.followup-appointment-cancel{background:#e2e8f0;color:#475569}.followup-appointment-save{background:#2563eb;color:#fff}.followup-appointment-save:disabled{opacity:.55;cursor:wait}@media(max-width:900px){.campaign-table-modal .contacts-table{min-width:1018px}}@media(max-width:540px){.followup-appointment-form{grid-template-columns:1fr}.followup-appointment-modal footer{padding:12px}.followup-appointment-modal footer button{flex:1}}</style>

<style>
/* پیش‌نمایش هاور عکس بیمار — Teleport به body؛ باید unscoped باشد (مثل نوبت‌دهی جدولی). */
.appointment-avatar-preview{--avatar-preview-color:#94a3b8;--avatar-preview-ring:rgba(148,163,184,.18);position:fixed;z-index:2147483000;width:116px;height:116px;padding:5px;pointer-events:none;border:1px solid var(--avatar-preview-color);border-radius:50%;background:rgba(255,255,255,.98);box-shadow:0 0 0 5px var(--avatar-preview-ring),0 18px 45px rgba(15,23,42,.35);backdrop-filter:blur(8px)}
.appointment-avatar-preview.level-problematic{--avatar-preview-color:#dc2626;--avatar-preview-ring:rgba(220,38,38,.18)}
.appointment-avatar-preview.level-blue{--avatar-preview-color:#3b82f6;--avatar-preview-ring:rgba(59,130,246,.18)}
.appointment-avatar-preview.level-gold{--avatar-preview-color:#d4a72c;--avatar-preview-ring:rgba(212,167,44,.2)}
.appointment-avatar-preview img{width:100%;height:100%;display:block;object-fit:cover;border-radius:50%}
.avatar-preview-enter-active,.avatar-preview-leave-active{transition:opacity .18s ease,transform .2s cubic-bezier(.2,.8,.2,1)}
.avatar-preview-enter-from,.avatar-preview-leave-to{opacity:0;transform:scale(.72) translateY(8px)}

/* Dark mode پیگیری (flwup) — unscoped charcoal overrides */
/* DARK_MODE_FLWUP */
html body.dark .flwup-root,
html #app.dark .flwup-root {
  background: #121316 !important;
  color: #e8eaed !important;
}
html body.dark .flwup-root .page-shell,
html #app.dark .flwup-root .page-shell {
  color: #e8eaed !important;
}
/* کادر بالای صفحه «تماس‌ها و تبلیغات»: یک سطح تیره، بدون قاب روشن و نوار سفید */
html body.dark .flwup-root .header {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  box-shadow: 0 8px 24px rgba(0, 0, 0, .32) !important;
}
html body.dark .flwup-root .header .title-wrap,
html body.dark .flwup-root .header .title,
html body.dark .flwup-root .header .top-actions {
  background: transparent !important;
  box-shadow: none !important;
}

/* سطح‌های روشنی که هنوز حالت شب نداشتند (جدول کمپین، تقسیم خودکار، تاریخچه، فیلترها، فرم‌ها) */
html body.dark :is(.flwup-root, .modal-overlay) :is(
  .campaign-description-view, .money-input-wrap, .banner-gallery-empty, .secondary-btn, .close-btn,
  .analytics-item, .mini-follow-item, .toolbar-input, .timeline-date-field input, .report-cost-range input,
  .filtered-campaign-results article, .filtered-campaign-results article > div span, .filter-search-input,
  .auto-assign-toggle, .auto-assign-people, .auto-assign-list, .auto-assign-list label:hover,
  .auto-assign-panel footer .ghost, .contact-date-time > span, .contact-time-input, .description-preview,
  .followup-patient-results, .followup-patient-result, .followup-patient-result em, .history-light-btn,
  .history-description, .history-table th, .description-cancel
) {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark :is(.flwup-root, .modal-overlay) :is(.auto-assign-toggle:hover, .filter-search-input:focus, .history-table tbody tr:nth-child(even) td) {
  background: #1d2026 !important;
}
html body.dark :is(.flwup-root, .modal-overlay) :is(
  .resource-select-with-avatar > span, .campaign-patient-avatar, .row-appointment-btn, .timeline-date-field > span,
  .auto-assign-people:hover, .contact-time-input:focus, .description-preview:hover, .followup-patient-result:hover,
  .followup-patient-result:focus, .followup-patient-result > img, .followup-patient-result-avatar,
  .followup-patient-result em.level-blue, .history-table tbody tr.current td
) {
  background: #1e2a3f !important;
  border-color: #2f4a73 !important;
  color: #93c5fd !important;
}
html body.dark :is(.flwup-root, .modal-overlay) .row-appointment-btn:hover { background: #23324b !important; }
html body.dark :is(.flwup-root, .modal-overlay) :is(
  .row-appointment-btn.registered, .row-appointment-btn.done, .row-appointment-btn.done:hover, .auto-assign-next, .history-card-head span
) {
  background: #14352a !important;
  border-color: #1f6b45 !important;
  color: #86efac !important;
}
html body.dark :is(.flwup-root, .modal-overlay) :is(
  .date-input-invalid, .subsection-option.clear:hover, .filter-clear-btn, .landing-clear-btn, .followup-patient-result em.level-problematic
) {
  background: #3a1d1d !important;
  border-color: #6b2c2c !important;
  color: #fca5a5 !important;
}
html body.dark :is(.flwup-root, .modal-overlay) .followup-patient-result em.level-gold {
  background: #3a2e14 !important;
  color: #fde68a !important;
}
html body.dark :is(.flwup-root, .modal-overlay) .date-filter-actions button {
  background: #2e1065 !important;
  border-color: #4c1d95 !important;
  color: #c4b5fd !important;
}
html body.dark :is(.flwup-root, .modal-overlay) :is(.auto-assign-switch, .history-light-btn span, .history-light-btn b) {
  background: #3a3f4a !important;
}
html body.dark :is(.flwup-root, .modal-overlay) .followup-profile-avatar { background: #2a2f3a !important; }
/* حالت روشنِ «تقسیم خودکار» همچنان سبز دیده شود */
html body.dark :is(.flwup-root, .modal-overlay) .auto-assign-toggle.active.active {
  background: #14352a !important;
  border-color: #1f6b45 !important;
  color: #86efac !important;
}
html body.dark :is(.flwup-root, .modal-overlay) .auto-assign-toggle.active .auto-assign-switch { background: #16a34a !important; }
html body.dark :is(.flwup-root, .modal-overlay) .auto-assign-toggle.active .auto-assign-copy small { color: #86efac !important; }
html body.dark .flwup-root .title,
html body.dark .flwup-root .modal-title,
html body.dark .flwup-root .campaign-title,
html body.dark .flwup-root .chart-title,
html body.dark .flwup-root .side-card-title,
html body.dark .flwup-root .empty-title,
html body.dark .flwup-root .person-name,
html #app.dark .flwup-root .title,
html #app.dark .flwup-root .modal-title,
html #app.dark .flwup-root .campaign-title,
html #app.dark .flwup-root .chart-title,
html #app.dark .flwup-root .side-card-title,
html #app.dark .flwup-root .empty-title,
html #app.dark .flwup-root .person-name {
  color: #f1f3f4 !important;
}
html body.dark .flwup-root .subtitle,
html body.dark .flwup-root .modal-subtitle,
html body.dark .flwup-root .empty-text,
html body.dark .flwup-root .person-meta,
html body.dark .flwup-root .meta-label,
html body.dark .flwup-root .score-label,
html body.dark .flwup-root .score-from,
html body.dark .flwup-root .stat-title,
html body.dark .flwup-root .field-hint,
html body.dark .flwup-root .automatic-sms-hint,
html body.dark .flwup-root .empty-state,
html #app.dark .flwup-root .subtitle,
html #app.dark .flwup-root .modal-subtitle,
html #app.dark .flwup-root .empty-text,
html #app.dark .flwup-root .person-meta,
html #app.dark .flwup-root .meta-label,
html #app.dark .flwup-root .score-label,
html #app.dark .flwup-root .score-from,
html #app.dark .flwup-root .stat-title,
html #app.dark .flwup-root .field-hint,
html #app.dark .flwup-root .automatic-sms-hint,
html #app.dark .flwup-root .empty-state {
  color: #9aa0a6 !important;
}

/* Campaign cards + empty states */
html body.dark .flwup-root .campaign-card,
html body.dark .flwup-root .empty-campaigns,
html body.dark .flwup-root .archive-empty-state,
html body.dark .flwup-root .chart-card,
html body.dark .flwup-root .table-panel,
html body.dark .flwup-root .side-card,
html body.dark .flwup-root .campaign-modal,
html body.dark .flwup-root .campaign-table-modal,
html #app.dark .flwup-root .campaign-card,
html #app.dark .flwup-root .empty-campaigns,
html #app.dark .flwup-root .archive-empty-state,
html #app.dark .flwup-root .chart-card,
html #app.dark .flwup-root .table-panel,
html #app.dark .flwup-root .side-card,
html #app.dark .flwup-root .campaign-modal,
html #app.dark .flwup-root .campaign-table-modal {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 12px 28px rgba(0, 0, 0, .32) !important;
}
html body.dark .flwup-root .campaign-card:hover,
html #app.dark .flwup-root .campaign-card:hover {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  box-shadow: 0 14px 30px rgba(0, 0, 0, .4) !important;
}
html body.dark .flwup-root .campaign-card.danger,
html #app.dark .flwup-root .campaign-card.danger {
  background: linear-gradient(180deg, #5a1f1f, #3a1515) !important;
  border-color: #ef4444 !important;
  color: #fecaca !important;
}
html body.dark .flwup-root .campaign-card.archived,
html #app.dark .flwup-root .campaign-card.archived {
  background: linear-gradient(180deg, #1a1c22, #1e1a28) !important;
  border-color: #4c3b6e !important;
}
html body.dark .flwup-root .meta-chip,
html #app.dark .flwup-root .meta-chip {
  background: #22252d !important;
  border-color: #2c3038 !important;
}
html body.dark .flwup-root .meta-value,
html #app.dark .flwup-root .meta-value {
  color: #f1f3f4 !important;
}
html body.dark .flwup-root .urgent-pill,
html #app.dark .flwup-root .urgent-pill {
  background: #3a1d1d !important;
  border-color: #7f1d1d !important;
  color: #fca5a5 !important;
}
html body.dark .flwup-root .campaign-pin-btn,
html #app.dark .flwup-root .campaign-pin-btn {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #9aa0a6 !important;
}
html body.dark .flwup-root .campaign-pin-btn:hover,
html body.dark .flwup-root .campaign-pin-btn.pinned,
html #app.dark .flwup-root .campaign-pin-btn:hover,
html #app.dark .flwup-root .campaign-pin-btn.pinned {
  background: #3a2f1a !important;
  border-color: #b45309 !important;
  color: #fbbf24 !important;
}
html body.dark .flwup-root .campaign-banner-indicator,
html #app.dark .flwup-root .campaign-banner-indicator {
  background: #2a2f3a !important;
  color: #93c5fd !important;
}

/* Stats — keep semantic hues as dark-muted variants */
html body.dark .flwup-root .stat-card.answered,
html #app.dark .flwup-root .stat-card.answered {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .flwup-root .stat-card.noanswer,
html #app.dark .flwup-root .stat-card.noanswer {
  background: #3a1d24 !important;
  border-color: #9f1239 !important;
  color: #fda4af !important;
}
html body.dark .flwup-root .stat-card.pending,
html #app.dark .flwup-root .stat-card.pending {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .flwup-root .stat-card.oktime,
html #app.dark .flwup-root .stat-card.oktime {
  background: #163528 !important;
  border-color: #15803d !important;
  color: #86efac !important;
}
html body.dark .flwup-root .stat-card.workdone,
html #app.dark .flwup-root .stat-card.workdone {
  background: #12353b !important;
  border-color: #0e7490 !important;
  color: #67e8f9 !important;
}
html body.dark .flwup-root .stat-card .stat-title,
html #app.dark .flwup-root .stat-card .stat-title {
  color: inherit !important;
  opacity: .78;
}
html body.dark .flwup-root .score-excellent,
html #app.dark .flwup-root .score-excellent {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .flwup-root .score-good,
html #app.dark .flwup-root .score-good {
  background: #1e3a5f !important;
  border-color: #1d4ed8 !important;
  color: #93c5fd !important;
}
html body.dark .flwup-root .score-medium,
html #app.dark .flwup-root .score-medium {
  background: #3a2f14 !important;
  border-color: #b45309 !important;
  color: #fcd34d !important;
}
html body.dark .flwup-root .score-low,
html #app.dark .flwup-root .score-low {
  background: #3a1d24 !important;
  border-color: #9f1239 !important;
  color: #fda4af !important;
}
html body.dark .flwup-root .bar-track,
html #app.dark .flwup-root .bar-track {
  background: #2a2f3a !important;
}
html body.dark .flwup-root .bar-label,
html body.dark .flwup-root .bar-num,
html #app.dark .flwup-root .bar-label,
html #app.dark .flwup-root .bar-num {
  color: #c5cad3 !important;
}

/* Today / missed / archive banners */
html body.dark .flwup-root .today-alert-box,
html #app.dark .flwup-root .today-alert-box {
  background: linear-gradient(180deg, #2a1a1a, #1a1c22) !important;
  border-color: #7f1d1d !important;
  box-shadow: 0 10px 28px rgba(0, 0, 0, .35) !important;
}
html body.dark .flwup-root .today-alert-title,
html #app.dark .flwup-root .today-alert-title {
  color: #fca5a5 !important;
}
html body.dark .flwup-root .today-alert-desc,
html #app.dark .flwup-root .today-alert-desc {
  color: #f5c2c2 !important;
}
html body.dark .flwup-root .today-followup-item,
html #app.dark .flwup-root .today-followup-item {
  background: #22252d !important;
  border-color: #3a1f24 !important;
}
html body.dark .flwup-root .quick-open-btn,
html #app.dark .flwup-root .quick-open-btn {
  background: #3a1d1d !important;
  border-color: #7f1d1d !important;
  color: #fecaca !important;
}
html body.dark .flwup-root .missed-followups-panel,
html #app.dark .flwup-root .missed-followups-panel {
  background: #2a1a1a !important;
  border-color: #7f1d1d !important;
}
html body.dark .flwup-root .missed-followups-panel h3,
html #app.dark .flwup-root .missed-followups-panel h3 {
  color: #fca5a5 !important;
}
html body.dark .flwup-root .missed-followup-row,
html #app.dark .flwup-root .missed-followup-row {
  border-bottom-color: #3a1f24 !important;
  color: #e8eaed !important;
}
html body.dark .flwup-root .archive-view-banner,
html #app.dark .flwup-root .archive-view-banner {
  background: linear-gradient(135deg, #1e1a28, #1a1c22) !important;
  border-color: #4c3b6e !important;
  box-shadow: 0 8px 22px rgba(0, 0, 0, .35) !important;
}
html body.dark .flwup-root .archive-view-banner strong,
html #app.dark .flwup-root .archive-view-banner strong {
  color: #e9d5ff !important;
}
html body.dark .flwup-root .archive-view-banner small,
html #app.dark .flwup-root .archive-view-banner small {
  color: #c4b5fd !important;
}
html body.dark .flwup-root .archive-view-banner span,
html #app.dark .flwup-root .archive-view-banner span {
  background: #2a2340 !important;
  color: #ddd6fe !important;
}
html body.dark .flwup-root .archive-view-banner button,
html body.dark .flwup-root .archive-empty-state button,
html #app.dark .flwup-root .archive-view-banner button,
html #app.dark .flwup-root .archive-empty-state button {
  background: #22252d !important;
  border-color: #4c3b6e !important;
  color: #ddd6fe !important;
}
html body.dark .flwup-root .archive-view-banner button:hover,
html body.dark .flwup-root .archive-empty-state button:hover,
html #app.dark .flwup-root .archive-view-banner button:hover,
html #app.dark .flwup-root .archive-empty-state button:hover {
  background: #2a2340 !important;
  border-color: #8b5cf6 !important;
  color: #f1f3f4 !important;
}

/* Toolbar actions */
html body.dark .flwup-root .followup-action,
html #app.dark .flwup-root .followup-action {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .flwup-root .followup-action:hover,
html #app.dark .flwup-root .followup-action:hover {
  background: #2a2f3a !important;
  border-color: #4f8cff !important;
  color: #f1f3f4 !important;
}
html body.dark .flwup-root .followup-action b,
html #app.dark .flwup-root .followup-action b {
  background: #2a2f3a !important;
  color: #e8eaed !important;
}
html body.dark .flwup-root .followup-action.create-action,
html #app.dark .flwup-root .followup-action.create-action {
  background: #1e3a5f !important;
  border-color: #2563eb !important;
  color: #93c5fd !important;
}
html body.dark .flwup-root .followup-action.create-action:hover,
html #app.dark .flwup-root .followup-action.create-action:hover {
  background: #1e40af !important;
  color: #fff !important;
}
html body.dark .flwup-root .followup-action.missed-action,
html #app.dark .flwup-root .followup-action.missed-action {
  background: #3a1d1d !important;
  border-color: #7f1d1d !important;
  color: #fca5a5 !important;
}
html body.dark .flwup-root .followup-action.missed-action.active,
html #app.dark .flwup-root .followup-action.missed-action.active {
  background: #b91c1c !important;
  border-color: #f87171 !important;
  color: #fff !important;
  box-shadow: 0 5px 14px rgba(185, 28, 28, .35) !important;
}
html body.dark .flwup-root .followup-action.missed-action b,
html #app.dark .flwup-root .followup-action.missed-action b {
  background: #450a0a !important;
  color: #fecaca !important;
}
html body.dark .flwup-root .followup-action.missed-action.active b,
html #app.dark .flwup-root .followup-action.missed-action.active b {
  background: #fff !important;
  color: #b91c1c !important;
  box-shadow: 0 0 0 1px rgba(255, 255, 255, .18) !important;
}
html body.dark .flwup-root .followup-action.general-followup-action,
html #app.dark .flwup-root .followup-action.general-followup-action {
  background: #2a2340 !important;
  border-color: #6d28d9 !important;
  color: #c4b5fd !important;
}
html body.dark .flwup-root .followup-action.general-followup-action:hover,
html #app.dark .flwup-root .followup-action.general-followup-action:hover {
  background: #3b2a5c !important;
  color: #ede9fe !important;
}
html body.dark .flwup-root .followup-action.appointment-followups-action,
html #app.dark .flwup-root .followup-action.appointment-followups-action {
  background: #14352a !important;
  border-color: #0f766e !important;
  color: #5eead4 !important;
}
html body.dark .flwup-root .followup-action.appointment-followups-action:hover,
html #app.dark .flwup-root .followup-action.appointment-followups-action:hover {
  background: #115e59 !important;
  color: #ccfbf1 !important;
}
html body.dark .flwup-root .followup-action.appointment-followups-action.active,
html #app.dark .flwup-root .followup-action.appointment-followups-action.active {
  background: #0f766e !important;
  border-color: #2dd4bf !important;
  color: #fff !important;
  box-shadow: 0 5px 14px rgba(15, 118, 110, .35) !important;
}
html body.dark .flwup-root .followup-action.appointment-followups-action b,
html #app.dark .flwup-root .followup-action.appointment-followups-action b {
  background: #115e59 !important;
  color: #99f6e4 !important;
}
html body.dark .flwup-root .followup-action.appointment-followups-action.active b,
html #app.dark .flwup-root .followup-action.appointment-followups-action.active b {
  background: #fff !important;
  color: #0f766e !important;
}
html body.dark .flwup-root .service-followups-panel,
html #app.dark .flwup-root .service-followups-panel {
  background: #14352a !important;
  border-color: #0f766e !important;
}
html body.dark .flwup-root .followup-action.archive-action.active,
html #app.dark .flwup-root .followup-action.archive-action.active {
  background: #6d28d9 !important;
  border-color: #8b5cf6 !important;
  color: #fff !important;
}
html body.dark .flwup-root .campaign-footer > button,
html body.dark .flwup-root .campaign-edit-btn,
html body.dark .flwup-root .open-btn,
html body.dark .flwup-root .archive-btn,
html #app.dark .flwup-root .campaign-footer > button,
html #app.dark .flwup-root .campaign-edit-btn,
html #app.dark .flwup-root .open-btn,
html #app.dark .flwup-root .archive-btn {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .flwup-root .campaign-edit-btn:hover,
html body.dark .flwup-root .campaign-footer > button:hover,
html body.dark .flwup-root .open-btn:hover,
html #app.dark .flwup-root .campaign-edit-btn:hover,
html #app.dark .flwup-root .campaign-footer > button:hover,
html #app.dark .flwup-root .open-btn:hover {
  background: #2a2f3a !important;
  border-color: #4f8cff !important;
  color: #f1f3f4 !important;
}
html body.dark .flwup-root .delete-btn,
html #app.dark .flwup-root .delete-btn {
  background: #450a0a !important;
  border-color: #7f1d1d !important;
  color: #fca5a5 !important;
}

/* Campaign status select */
html body.dark .flwup-root .campaign-status-active,
html #app.dark .flwup-root .campaign-status-active {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .flwup-root .campaign-status-paused,
html #app.dark .flwup-root .campaign-status-paused {
  background: #3a2f14 !important;
  border-color: #b45309 !important;
  color: #fcd34d !important;
}
html body.dark .flwup-root .campaign-status-finished,
html #app.dark .flwup-root .campaign-status-finished {
  background: #1e3a5f !important;
  border-color: #1d4ed8 !important;
  color: #93c5fd !important;
}
html body.dark .flwup-root .campaign-status-archived,
html #app.dark .flwup-root .campaign-status-archived {
  background: #2a2f3a !important;
  border-color: #5b6472 !important;
  color: #c5cad3 !important;
}

/* Header icon actions inside campaign table */
html body.dark .flwup-root .campaign-icon-action,
html #app.dark .flwup-root .campaign-icon-action {
  background: #1e3a5f !important;
  border-color: #2563eb !important;
  color: #93c5fd !important;
}
html body.dark .flwup-root .campaign-icon-action:hover,
html #app.dark .flwup-root .campaign-icon-action:hover {
  background: #1e40af !important;
  color: #fff !important;
}
html body.dark .flwup-root .campaign-excel-action,
html #app.dark .flwup-root .campaign-excel-action {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .flwup-root .campaign-attachment-link,
html #app.dark .flwup-root .campaign-attachment-link {
  background: #2a2340 !important;
  color: #c4b5fd !important;
}
html body.dark .flwup-root .campaign-form-banners > div,
html #app.dark .flwup-root .campaign-form-banners > div {
  background: #22252d !important;
  border-color: #3a3f4a !important;
}
html body.dark .flwup-root .campaign-form-banners span,
html #app.dark .flwup-root .campaign-form-banners span {
  color: #e8eaed !important;
}
html body.dark .flwup-root .campaign-form-error,
html body.dark .flwup-root .landing-sms-error,
html body.dark .flwup-root .followup-appointment-error,
html #app.dark .flwup-root .campaign-form-error,
html #app.dark .flwup-root .landing-sms-error,
html #app.dark .flwup-root .followup-appointment-error {
  background: #3a1d1d !important;
  color: #fca5a5 !important;
}

/* Forms / inputs */
html body.dark .flwup-root .field label,
html #app.dark .flwup-root .field label {
  color: #c5cad3 !important;
}
html body.dark .flwup-root input,
html body.dark .flwup-root select,
html body.dark .flwup-root textarea,
html body.dark .flwup-root .date-input,
html body.dark .flwup-root .table-date-input,
html body.dark .flwup-root .row-input,
html body.dark .flwup-root .vpd-input-group input,
html body.dark .flwup-root .phone-input-wrap input,
html body.dark .flwup-root .followup-phone-input,
html #app.dark .flwup-root input,
html #app.dark .flwup-root select,
html #app.dark .flwup-root textarea,
html #app.dark .flwup-root .date-input,
html #app.dark .flwup-root .table-date-input,
html #app.dark .flwup-root .row-input,
html #app.dark .flwup-root .vpd-input-group input,
html #app.dark .flwup-root .phone-input-wrap input,
html #app.dark .flwup-root .followup-phone-input {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  -webkit-text-fill-color: #f1f3f4 !important;
  box-shadow: none !important;
}
html body.dark .flwup-root input:focus,
html body.dark .flwup-root select:focus,
html body.dark .flwup-root textarea:focus,
html body.dark .flwup-root .contacts-table input:focus,
html body.dark .flwup-root .contacts-table select:focus,
html #app.dark .flwup-root input:focus,
html #app.dark .flwup-root select:focus,
html #app.dark .flwup-root textarea:focus,
html #app.dark .flwup-root .contacts-table input:focus,
html #app.dark .flwup-root .contacts-table select:focus {
  border-color: #4f8cff !important;
  background: #121417 !important;
  box-shadow: 0 0 0 3px rgba(79, 140, 255, .18) !important;
}
html body.dark .flwup-root .phone-input-wrap.duplicate input,
html #app.dark .flwup-root .phone-input-wrap.duplicate input {
  border-color: #ef4444 !important;
  background: #2a1515 !important;
}
html body.dark .flwup-root .sort-btn,
html #app.dark .flwup-root .sort-btn {
  color: #9aa0a6 !important;
}
html body.dark .flwup-root .sort-btn.is-active,
html body.dark .flwup-root .contacts-table thead th.sort-active-col .sort-btn.is-active,
html #app.dark .flwup-root .sort-btn.is-active,
html #app.dark .flwup-root .contacts-table thead th.sort-active-col .sort-btn.is-active {
  color: #93c5fd !important;
  background: #1e3a5f !important;
}
html body.dark .flwup-root .contacts-table thead th.sort-active-col,
html #app.dark .flwup-root .contacts-table thead th.sort-active-col {
  box-shadow: inset 0 -2px 0 #60a5fa !important;
}

/* Report filter panels */
html body.dark .flwup-root .report-filter-tabs,
html body.dark .flwup-root .report-filter-panel,
html #app.dark .flwup-root .report-filter-tabs,
html #app.dark .flwup-root .report-filter-panel {
  background: #22252d !important;
  border-color: #2c3038 !important;
}
html body.dark .flwup-root .report-filter-tabs button,
html #app.dark .flwup-root .report-filter-tabs button {
  color: #9aa0a6 !important;
  background: transparent !important;
}
html body.dark .flwup-root .report-filter-tabs button.active,
html #app.dark .flwup-root .report-filter-tabs button.active {
  background: #4f8cff !important;
  color: #fff !important;
}
html body.dark .flwup-root .report-filter-tabs > span,
html #app.dark .flwup-root .report-filter-tabs > span {
  background: #2a2f3a !important;
  color: #c5cad3 !important;
}
html body.dark .flwup-root .report-filter-group > b,
html #app.dark .flwup-root .report-filter-group > b {
  color: #e8eaed !important;
}
html body.dark .flwup-root .report-filter-chips label,
html #app.dark .flwup-root .report-filter-chips label {
  background: #1a1c22 !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .flwup-root .report-filter-chips label.selected,
html #app.dark .flwup-root .report-filter-chips label.selected {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .flwup-root .report-filter-actions button,
html #app.dark .flwup-root .report-filter-actions button {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}

/* Contacts table */
html body.dark .flwup-root .contacts-table,
html #app.dark .flwup-root .contacts-table {
  color: #e8eaed !important;
}
html body.dark .flwup-root .contacts-table thead th,
html body.dark .flwup-root .campaign-table-modal .contacts-table thead th,
html #app.dark .flwup-root .contacts-table thead th,
html #app.dark .flwup-root .campaign-table-modal .contacts-table thead th {
  background: #22252d !important;
  color: #c5cad3 !important;
  border-color: #2c3038 !important;
}
html body.dark .flwup-root .contacts-table td,
html body.dark .flwup-root .campaign-table-modal .contacts-table td,
html #app.dark .flwup-root .contacts-table td,
html #app.dark .flwup-root .campaign-table-modal .contacts-table td {
  background: #1a1c22 !important;
  color: #e8eaed !important;
  border-color: #2c3038 !important;
}
html body.dark .flwup-root .contacts-table tbody tr:hover td,
html #app.dark .flwup-root .contacts-table tbody tr:hover td {
  background: #22252d !important;
  color: #f1f3f4 !important;
}
html body.dark .flwup-root .contacts-table tbody tr.duplicate-phone-row td,
html #app.dark .flwup-root .contacts-table tbody tr.duplicate-phone-row td {
  background: #3a1d1d !important;
}
html body.dark .flwup-root .campaign-table-modal .contacts-table tbody tr.followup-highlight-row td,
html #app.dark .flwup-root .campaign-table-modal .contacts-table tbody tr.followup-highlight-row td {
  background: #3a3214 !important;
  color: #fde68a !important;
  box-shadow: inset 0 2px 0 #ca8a04, inset 0 -2px 0 #ca8a04 !important;
}
html body.dark .flwup-root .filtered-cell,
html #app.dark .flwup-root .filtered-cell {
  background: #1e3a5f !important;
}

/* Status / interest / gender cells — muted but distinguishable */
html body.dark .flwup-root .status-ok,
html #app.dark .flwup-root .status-ok {
  background: #166534 !important;
  color: #bbf7d0 !important;
}
html body.dark .flwup-root .status-no,
html #app.dark .flwup-root .status-no {
  background: #7f1d1d !important;
  color: #fecaca !important;
}
html body.dark .flwup-root .status-wrong,
html #app.dark .flwup-root .status-wrong {
  background: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .flwup-root .status-follow,
html #app.dark .flwup-root .status-follow {
  background: #4c3b6e !important;
  color: #e9d5ff !important;
}
html body.dark .flwup-root .interest-1,
html #app.dark .flwup-root .interest-1 {
  background: #7f1d1d !important;
  color: #fecaca !important;
}
html body.dark .flwup-root .interest-2,
html #app.dark .flwup-root .interest-2 {
  background: #78350f !important;
  color: #fde68a !important;
}
html body.dark .flwup-root .interest-3,
html #app.dark .flwup-root .interest-3 {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .flwup-root .interest-ok,
html #app.dark .flwup-root .interest-ok {
  background: #166534 !important;
  color: #bbf7d0 !important;
}
html body.dark .flwup-root .gender-female,
html #app.dark .flwup-root .gender-female {
  background: #5b3a1a !important;
  color: #fdba74 !important;
}
html body.dark .flwup-root .gender-male,
html #app.dark .flwup-root .gender-male {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .flwup-root .followup-row-delete-btn,
html #app.dark .flwup-root .followup-row-delete-btn {
  background: #3a1d1d !important;
  border-color: #7f1d1d !important;
  color: #fca5a5 !important;
}
html body.dark .flwup-root .followup-row-delete-btn:hover,
html #app.dark .flwup-root .followup-row-delete-btn:hover {
  background: #dc2626 !important;
  color: #fff !important;
}
html body.dark .flwup-root .alert-card,
html #app.dark .flwup-root .alert-card {
  background: #2a1a1a !important;
  border-color: #7f1d1d !important;
}

/* Filter dropdowns + subsection / landing menus */
html body.dark .flwup-root .filter-dropdown,
html body.dark .flwup-root .subsection-menu-floating,
html body.dark .flwup-root .landing-multi-menu,
html body.dark .landing-multi-menu-floating,
html body.dark .subsection-menu-floating,
html #app.dark .flwup-root .filter-dropdown,
html #app.dark .flwup-root .subsection-menu-floating,
html #app.dark .flwup-root .landing-multi-menu,
html #app.dark .landing-multi-menu-floating,
html #app.dark .subsection-menu-floating {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 18px 42px rgba(0, 0, 0, .45) !important;
}
html body.dark .flwup-root .filter-option,
html body.dark .flwup-root .subsection-option,
html body.dark .flwup-root .landing-multi-menu label,
html body.dark .landing-multi-menu label,
html body.dark .subsection-option,
html #app.dark .flwup-root .filter-option,
html #app.dark .flwup-root .subsection-option,
html #app.dark .flwup-root .landing-multi-menu label,
html #app.dark .landing-multi-menu label,
html #app.dark .subsection-option {
  color: #e8eaed !important;
  background: transparent !important;
}
html body.dark .flwup-root .filter-option:hover,
html body.dark .flwup-root .subsection-option:hover,
html body.dark .flwup-root .landing-multi-menu label:hover,
html body.dark .landing-multi-menu label:hover,
html body.dark .subsection-option:hover,
html #app.dark .flwup-root .filter-option:hover,
html #app.dark .flwup-root .subsection-option:hover,
html #app.dark .flwup-root .landing-multi-menu label:hover,
html #app.dark .landing-multi-menu label:hover,
html #app.dark .subsection-option:hover {
  background: #2a2f3a !important;
  color: #f1f3f4 !important;
}
html body.dark .flwup-root .subsection-trigger,
html body.dark .flwup-root .landing-multi-trigger,
html #app.dark .flwup-root .subsection-trigger,
html #app.dark .flwup-root .landing-multi-trigger {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #9aa0a6 !important;
}
html body.dark .flwup-root .subsection-trigger.active,
html #app.dark .flwup-root .subsection-trigger.active {
  background: #2a2340 !important;
  border-color: #8b5cf6 !important;
  color: #ddd6fe !important;
}
html body.dark .flwup-root .landing-multi-trigger.active,
html #app.dark .flwup-root .landing-multi-trigger.active {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .flwup-root .landing-multi-title,
html body.dark .landing-multi-title,
html #app.dark .flwup-root .landing-multi-title,
html #app.dark .landing-multi-title {
  color: #e8eaed !important;
  border-bottom-color: #2c3038 !important;
}
html body.dark .flwup-root .landing-multi-empty,
html body.dark .landing-multi-empty,
html #app.dark .flwup-root .landing-multi-empty,
html #app.dark .landing-multi-empty {
  color: #9aa0a6 !important;
}
html body.dark .flwup-root .automatic-sms-cell .landing-multi-trigger b,
html #app.dark .flwup-root .automatic-sms-cell .landing-multi-trigger b {
  color: #c4b5fd !important;
}
html body.dark .table-footer-bar,
html #app.dark .table-footer-bar {
  background: #151820 !important;
  border-color: #2c3038 !important;
  box-shadow: 0 -4px 14px rgba(0, 0, 0, .35) !important;
}
html body.dark .leads-pagination,
html #app.dark .leads-pagination {
  color: #cbd5e1 !important;
}
html body.dark .leads-page-btn,
html #app.dark .leads-page-btn {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .leads-page-btn:hover:not(:disabled),
html #app.dark .leads-page-btn:hover:not(:disabled) {
  background: #1e2a3f !important;
  border-color: #3b82f6 !important;
  color: #93c5fd !important;
}
html body.dark .leads-page-btn.leads-page-num.active,
html #app.dark .leads-page-btn.leads-page-num.active {
  background: #2563eb !important;
  border-color: #2563eb !important;
  color: #fff !important;
}

/* Modals that teleport / sit outside scoped root sometimes */
html body.dark .landing-sms-modal,
html body.dark .followup-appointment-modal,
html body.dark .history-modal,
html body.dark .description-modal,
html body.dark .followup-profile-modal,
html body.dark .banner-gallery-shell,
html body.dark .banner-upload-loading-card,
html #app.dark .landing-sms-modal,
html #app.dark .followup-appointment-modal,
html #app.dark .history-modal,
html #app.dark .description-modal,
html #app.dark .followup-profile-modal,
html #app.dark .banner-gallery-shell,
html #app.dark .banner-upload-loading-card {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 28px 80px rgba(0, 0, 0, .55) !important;
}
html body.dark .landing-sms-modal header,
html body.dark .followup-appointment-modal header,
html body.dark .history-modal > header,
html body.dark .description-modal header,
html body.dark .followup-profile-modal > header,
html body.dark .banner-gallery-shell > header,
html #app.dark .landing-sms-modal header,
html #app.dark .followup-appointment-modal header,
html #app.dark .history-modal > header,
html #app.dark .description-modal header,
html #app.dark .followup-profile-modal > header,
html #app.dark .banner-gallery-shell > header {
  background: #22252d !important;
  border-bottom-color: #2c3038 !important;
  color: #f1f3f4 !important;
}
html body.dark .landing-sms-modal header small,
html body.dark .followup-appointment-modal header small,
html body.dark .history-modal small,
html body.dark .description-modal header small,
html body.dark .followup-profile-modal small,
html body.dark .banner-gallery-shell header small,
html #app.dark .landing-sms-modal header small,
html #app.dark .followup-appointment-modal header small,
html #app.dark .history-modal small,
html #app.dark .description-modal header small,
html #app.dark .followup-profile-modal small,
html #app.dark .banner-gallery-shell header small {
  color: #4f8cff !important;
}
html body.dark .landing-sms-modal h3,
html body.dark .followup-appointment-modal h3,
html body.dark .history-modal h3,
html body.dark .description-modal h3,
html body.dark .followup-profile-modal h3,
html body.dark .banner-gallery-shell h2,
html #app.dark .landing-sms-modal h3,
html #app.dark .followup-appointment-modal h3,
html #app.dark .history-modal h3,
html #app.dark .description-modal h3,
html #app.dark .followup-profile-modal h3,
html #app.dark .banner-gallery-shell h2 {
  color: #f1f3f4 !important;
}
html body.dark .landing-sms-modal p,
html body.dark .followup-appointment-modal header p,
html body.dark .history-modal p,
html body.dark .banner-gallery-shell header p,
html body.dark .followup-profile-modal header p,
html body.dark .automatic-sms-hint,
html #app.dark .landing-sms-modal p,
html #app.dark .followup-appointment-modal header p,
html #app.dark .history-modal p,
html #app.dark .banner-gallery-shell header p,
html #app.dark .followup-profile-modal header p,
html #app.dark .automatic-sms-hint {
  color: #9aa0a6 !important;
}
html body.dark .landing-sms-modal header button,
html body.dark .followup-appointment-modal header button,
html body.dark .history-modal > header > button,
html body.dark .description-modal header button,
html body.dark .followup-profile-modal header button,
html body.dark .campaign-modal-header > button,
html #app.dark .landing-sms-modal header button,
html #app.dark .followup-appointment-modal header button,
html #app.dark .history-modal > header > button,
html #app.dark .description-modal header button,
html #app.dark .followup-profile-modal header button,
html #app.dark .campaign-modal-header > button {
  background: #2a2f3a !important;
  color: #c5cad3 !important;
}
html body.dark .landing-sms-list label,
html #app.dark .landing-sms-list label {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .landing-sms-list label:hover,
html #app.dark .landing-sms-list label:hover {
  background: #2a2f3a !important;
}
html body.dark .landing-sms-list label.selected,
html #app.dark .landing-sms-list label.selected {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
}
html body.dark .landing-sms-list label.sent,
html #app.dark .landing-sms-list label.sent {
  background: #14352a !important;
  border-color: #166534 !important;
}
html body.dark .landing-sms-list small,
html body.dark .landing-sms-empty,
html #app.dark .landing-sms-list small,
html #app.dark .landing-sms-empty {
  color: #9aa0a6 !important;
}
html body.dark .landing-sms-cancel,
html body.dark .followup-appointment-cancel,
html #app.dark .landing-sms-cancel,
html #app.dark .followup-appointment-cancel {
  background: #2a2f3a !important;
  color: #c5cad3 !important;
}
html body.dark .landing-sms-send,
html body.dark .followup-appointment-save,
html #app.dark .landing-sms-send,
html #app.dark .followup-appointment-save {
  background: #4f8cff !important;
  color: #fff !important;
}
html body.dark .followup-appointment-form label,
html #app.dark .followup-appointment-form label {
  color: #9aa0a6 !important;
}
html body.dark .followup-appointment-form input,
html body.dark .followup-appointment-form select,
html body.dark .followup-appointment-form textarea,
html body.dark .description-modal textarea,
html #app.dark .followup-appointment-form input,
html #app.dark .followup-appointment-form select,
html #app.dark .followup-appointment-form textarea,
html #app.dark .description-modal textarea {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}
html body.dark .description-notes-thread,
html #app.dark .description-notes-thread {
  background: linear-gradient(180deg, #22252d 0%, #1a1c22 42%) !important;
}
html body.dark .description-note-bubble,
html body.dark .history-note-bubble,
html body.dark .history-latest-banner,
html #app.dark .description-note-bubble,
html #app.dark .history-note-bubble,
html #app.dark .history-latest-banner {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .description-note-bubble.editing,
html body.dark .history-note-bubble.latest,
html #app.dark .description-note-bubble.editing,
html #app.dark .history-note-bubble.latest {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
}
html body.dark .description-notes-empty,
html body.dark .description-note-bubble > header time,
html body.dark .history-latest-banner span,
html body.dark .history-note-bubble > header,
html #app.dark .description-notes-empty,
html #app.dark .description-note-bubble > header time,
html #app.dark .history-latest-banner span,
html #app.dark .history-note-bubble > header {
  color: #9aa0a6 !important;
}
html body.dark .description-note-bubble > p,
html body.dark .history-notes-latest,
html body.dark .history-note-bubble > p,
html body.dark .history-latest-banner strong,
html #app.dark .description-note-bubble > p,
html #app.dark .history-notes-latest,
html #app.dark .history-note-bubble > p,
html #app.dark .history-latest-banner strong {
  color: #e8eaed !important;
}
html body.dark .description-note-edit,
html body.dark .description-add-note,
html body.dark .description-cancel,
html #app.dark .description-note-edit,
html #app.dark .description-add-note,
html #app.dark .description-cancel {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .description-notes-count,
html #app.dark .description-notes-count {
  background: #2a2f3a !important;
  color: #9aa0a6 !important;
}
html body.dark .description-preview:hover .description-notes-count,
html #app.dark .description-preview:hover .description-notes-count {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .history-timeline,
html body.dark .history-card,
html body.dark .followup-profile-body,
html body.dark .followup-profile-stats span,
html body.dark .followup-profile-details,
html body.dark .banner-gallery-grid article,
html #app.dark .history-timeline,
html #app.dark .history-card,
html #app.dark .followup-profile-body,
html #app.dark .followup-profile-stats span,
html #app.dark .followup-profile-details,
html #app.dark .banner-gallery-grid article {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .followup-profile-hint,
html body.dark .followup-profile-loading,
html body.dark .followup-profile-error,
html body.dark .banner-upload-loading-card small,
html #app.dark .followup-profile-hint,
html #app.dark .followup-profile-loading,
html #app.dark .followup-profile-error,
html #app.dark .banner-upload-loading-card small {
  color: #9aa0a6 !important;
}
html body.dark .campaign-modal-header,
html body.dark .campaign-modal-title,
html body.dark .campaign-modal-meta,
html #app.dark .campaign-modal-header,
html #app.dark .campaign-modal-title,
html #app.dark .campaign-modal-meta {
  color: #e8eaed !important;
  border-color: #2c3038 !important;
}
html body.dark .modal-actions button,
html #app.dark .modal-actions button {
  background: #2a2f3a !important;
  color: #e8eaed !important;
  border-color: #3a3f4a !important;
}
html body.dark .bulk-phone-paste-notice,
html #app.dark .bulk-phone-paste-notice {
  background: #1e3a5f !important;
  color: #93c5fd !important;
  border-color: #2563eb !important;
}
</style>

<style>
/* Dark charcoal: followups-page */
html body.dark .page-shell,
html #app.dark .page-shell {
  background: #121316 !important;
  color: #e8eaed !important;
}
html body.dark .page-shell .campaign-card,
html body.dark .page-shell .chart-card,
html body.dark .page-shell .missed-followups-panel,
html body.dark .page-shell .stat-card,
html body.dark .campaign-modal,
html body.dark .campaign-table-modal,
html body.dark .report-filter-panel,
html body.dark .table-panel,
html body.dark .auto-assign-panel,
html body.dark .landing-sms-modal,
html body.dark .followup-appointment-modal,
html body.dark .history-modal,
html body.dark .followup-profile-modal,
html #app.dark .page-shell .campaign-card,
html #app.dark .page-shell .chart-card,
html #app.dark .page-shell .missed-followups-panel,
html #app.dark .page-shell .stat-card,
html #app.dark .campaign-modal,
html #app.dark .campaign-table-modal,
html #app.dark .report-filter-panel,
html #app.dark .table-panel,
html #app.dark .auto-assign-panel,
html #app.dark .landing-sms-modal,
html #app.dark .followup-appointment-modal,
html #app.dark .history-modal,
html #app.dark .followup-profile-modal {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 12px 28px rgba(0,0,0,.32) !important;
}
html body.dark .page-shell .campaign-card:hover,
html #app.dark .page-shell .campaign-card:hover {
  background: #22252d !important;
  border-color: #5b6472 !important;
}
html body.dark .page-shell .stat-card.answered,
html #app.dark .page-shell .stat-card.answered {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .page-shell .stat-card.noanswer,
html #app.dark .page-shell .stat-card.noanswer {
  background: #3a1d1d !important;
  border-color: #7f1d1d !important;
  color: #fecaca !important;
}
html body.dark .page-shell .stat-card.pending,
html #app.dark .page-shell .stat-card.pending {
  background: #3a2e14 !important;
  border-color: #a16207 !important;
  color: #fde68a !important;
}
html body.dark .page-shell .stat-card.oktime,
html #app.dark .page-shell .stat-card.oktime {
  background: #1e3a5f !important;
  border-color: #1e40af !important;
  color: #93c5fd !important;
}
html body.dark .page-shell .stat-card.workdone,
html #app.dark .page-shell .stat-card.workdone {
  background: #12353b !important;
  border-color: #0e7490 !important;
  color: #67e8f9 !important;
}
html body.dark .campaign-modal-header,
html body.dark .landing-sms-modal header,
html body.dark .followup-appointment-modal header,
html body.dark .history-modal header,
html body.dark .campaign-card-top,
html body.dark .title-wrap,
html #app.dark .campaign-modal-header,
html #app.dark .landing-sms-modal header,
html #app.dark .followup-appointment-modal header,
html #app.dark .history-modal header,
html #app.dark .campaign-card-top,
html #app.dark .title-wrap {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .page-shell h2,
html body.dark .page-shell h3,
html body.dark .campaign-modal-title,
html body.dark .modal-title,
html #app.dark .page-shell h2,
html #app.dark .page-shell h3,
html #app.dark .campaign-modal-title,
html #app.dark .modal-title { color: #f1f3f4 !important; }
html body.dark .page-shell small,
html body.dark .page-shell p,
html body.dark .modal-subtitle,
html body.dark .campaign-modal-meta,
html body.dark .automatic-sms-hint,
html #app.dark .page-shell small,
html #app.dark .page-shell p,
html #app.dark .modal-subtitle,
html #app.dark .campaign-modal-meta,
html #app.dark .automatic-sms-hint { color: #9aa0a6 !important; }
html body.dark .page-shell input,
html body.dark .page-shell select,
html body.dark .page-shell textarea,
html body.dark .campaign-modal input,
html body.dark .campaign-modal select,
html body.dark .campaign-modal textarea,
html body.dark .campaign-table-modal input,
html body.dark .campaign-table-modal select,
html body.dark .campaign-table-modal textarea,
html body.dark .followup-appointment-form input,
html body.dark .followup-appointment-form select,
html body.dark .followup-appointment-form textarea,
html body.dark .filter-dropdown,
html body.dark .subsection-menu-floating,
html #app.dark .page-shell input,
html #app.dark .page-shell select,
html #app.dark .page-shell textarea,
html #app.dark .campaign-modal input,
html #app.dark .campaign-modal select,
html #app.dark .campaign-modal textarea,
html #app.dark .campaign-table-modal input,
html #app.dark .campaign-table-modal select,
html #app.dark .campaign-table-modal textarea,
html #app.dark .followup-appointment-form input,
html #app.dark .followup-appointment-form select,
html #app.dark .followup-appointment-form textarea,
html #app.dark .filter-dropdown,
html #app.dark .subsection-menu-floating {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}
html body.dark .campaign-table-modal table th,
html body.dark .table-panel table th,
html #app.dark .campaign-table-modal table th,
html #app.dark .table-panel table th {
  background: #22252d !important;
  color: #c5cad3 !important;
  border-color: #2c3038 !important;
}
html body.dark .campaign-table-modal table td,
html body.dark .table-panel table td,
html #app.dark .campaign-table-modal table td,
html #app.dark .table-panel table td {
  background: #1a1c22 !important;
  color: #e8eaed !important;
  border-color: #2c3038 !important;
}
html body.dark .campaign-table-modal table tbody tr:hover td,
html #app.dark .campaign-table-modal table tbody tr:hover td {
  background: #22252d !important;
}
html body.dark .landing-sms-list label,
html body.dark .subsection-option,
html body.dark .filter-dropdown label,
html #app.dark .landing-sms-list label,
html #app.dark .subsection-option,
html #app.dark .filter-dropdown label {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .landing-sms-list label.selected,
html body.dark .subsection-option.selected,
html #app.dark .landing-sms-list label.selected,
html #app.dark .subsection-option.selected {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .landing-sms-list label.sent,
html #app.dark .landing-sms-list label.sent {
  background: #14352a !important;
  border-color: #166534 !important;
  color: #86efac !important;
}
html body.dark .modal-actions button,
html body.dark .landing-sms-cancel,
html body.dark .followup-appointment-cancel,
html body.dark .landing-sms-modal header button,
html body.dark .followup-appointment-modal header button,
html body.dark .history-modal header button,
html #app.dark .modal-actions button,
html #app.dark .landing-sms-cancel,
html #app.dark .followup-appointment-cancel,
html #app.dark .landing-sms-modal header button,
html #app.dark .followup-appointment-modal header button,
html #app.dark .history-modal header button {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .landing-sms-send,
html body.dark .followup-appointment-save,
html #app.dark .landing-sms-send,
html #app.dark .followup-appointment-save {
  background: #4f8cff !important;
  color: #fff !important;
}
html body.dark .landing-sms-error,
html body.dark .followup-appointment-error,
html #app.dark .landing-sms-error,
html #app.dark .followup-appointment-error {
  background: #3a1d1d !important;
  color: #fecaca !important;
}
html body.dark .filtered-cell,
html #app.dark .filtered-cell {
  background: #1e3a5f !important;
}

/* سه دکمهٔ اصلی، زیردکمه‌های کمپین و جدول یکپارچهٔ مراکز */
.followup-views{display:flex;justify-content:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}
.followup-view{position:relative;min-width:168px;height:52px;display:inline-flex;align-items:center;justify-content:center;gap:10px;padding:0 18px;border:1px solid #dbe3ed;border-radius:14px;background:#fff;color:#334155;font-family:inherit;font-size:14px;font-weight:800;cursor:pointer;transition:background .16s ease,border-color .16s ease,color .16s ease}
.followup-view svg{width:22px;height:22px;fill:none;stroke:var(--fv);stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.followup-view:hover{border-color:var(--fv);background:var(--fv-soft)}
.followup-view.active{border-color:var(--fv);background:var(--fv);color:#fff}.followup-view.active svg{stroke:#fff}
.followup-view b{min-width:24px;height:24px;display:grid;place-items:center;padding:0 6px;border-radius:999px;background:var(--fv-soft);color:var(--fv);font-size:12px;font-variant-numeric:tabular-nums}
.followup-view.active b{background:#fff}
.followup-view:focus-visible,.fchip:focus-visible,.followup-today-btn:focus-visible,.followup-board-add:focus-visible,.followup-recordings-btn:focus-visible{outline:2px solid #2563eb;outline-offset:2px}
.followup-no-access{padding:40px 16px;text-align:center;color:#64748b}
.campaign-subactions{display:flex;justify-content:center;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.campaign-subactions .followup-action{font-size:12px;padding:0 14px}
.followup-board-wrap{width:100%;max-width:1600px;margin:0 auto}
.campaign-table-modal.followup-board{height:calc(100dvh - 190px);min-height:460px;padding:12px;border-radius:16px}
.campaign-table-modal.followup-board .table-panel{border-radius:12px;box-shadow:none}
.campaign-table-modal.followup-board > .campaign-modal-header{align-items:center;margin-bottom:10px}
.followup-board-title{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap}
.followup-board-title strong{font-size:16px}.followup-board-title span{color:#64748b;font-size:12px}
.followup-board-toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.followup-board-toolbar .toolbar-input{flex:0 1 260px;min-width:180px}
.followup-board-add{width:38px;height:38px;border:0;border-radius:10px;background:#15803d;color:#fff;font-size:22px;line-height:1;cursor:pointer}
.followup-board-add:hover{background:#166534}
.followup-board-filters{display:flex;align-items:center;gap:5px;flex-wrap:wrap;margin-right:auto}
.fchip,.followup-today-btn{height:30px;display:inline-flex;align-items:center;gap:5px;padding:0 10px;border:1px solid #dbe3ed;border-radius:999px;background:#f8fafc;color:#475569;font-family:inherit;font-size:11px;font-weight:700;white-space:nowrap;cursor:pointer}
.fchip svg{width:15px;height:15px;fill:none;stroke:var(--fc);stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
.fchip b,.followup-today-btn b{font-variant-numeric:tabular-nums;color:var(--fc,#0f172a)}
.fchip:hover{border-color:var(--fc)}
.fchip.on{border-color:var(--fc);background:var(--fc);color:#fff}.fchip.on svg{stroke:#fff}.fchip.on b{color:#fff}
.followup-today-btn{margin-left:8px;border-radius:9px;background:#fff;color:#0f172a}
.followup-today-btn:hover{border-color:#0f172a}.followup-today-btn.on{border-color:#0f172a;background:#0f172a;color:#fff}.followup-today-btn.on b{color:#fff}
.followup-type-tag{max-width:100%;display:inline-flex;align-items:center;gap:5px;padding:4px 8px;border:0;border-radius:999px;font-family:inherit;font-size:10px;font-weight:800;line-height:1.4}
button.followup-type-tag{cursor:pointer}
.followup-type-tag svg{flex:0 0 14px;width:14px;height:14px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
.followup-type-tag span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.campaign-table-modal .contacts-table tbody td.followup-type-cell,.campaign-table-modal .contacts-table tbody td.followup-recordings-cell{text-align:center}
.campaign-table-modal .contacts-table tbody tr.followup-row-today:not(.followup-row-selected) td.row-number-cell{box-shadow:inset -4px 0 0 var(--ft);color:#0f172a}
.campaign-table-modal .contacts-table tbody tr.followup-row-today:has(+ tr:not(.followup-row-today)) td{border-bottom:2px solid #94a3b8}
.campaign-table-modal .contacts-table tbody tr.followup-row-moved td{opacity:.6}
.followup-board .desc-col .description-preview{flex-wrap:wrap;row-gap:0}
.center-summary{flex:1 0 100%;color:#475569;font-weight:600}
.followup-board td.desc-col{position:relative}
.center-photos-btn{position:absolute;left:4px;bottom:3px;display:inline-flex;align-items:center;gap:3px;padding:2px 6px;border:0;border-radius:7px;background:#f5f3ff;color:#7c3aed;font-family:inherit;font-size:10px;font-weight:800;cursor:pointer}
.center-photos-btn svg{width:13px;height:13px;fill:none;stroke:currentColor;stroke-width:2}
.followup-recordings-btn{width:30px;height:30px;display:inline-grid;place-items:center;border:0;border-radius:50%;background:#e2e8f0;color:#0f172a;cursor:pointer}
.followup-recordings-btn:hover:not(:disabled){background:#2563eb;color:#fff}.followup-recordings-btn:disabled{opacity:.35;cursor:not-allowed}
.followup-recordings-btn svg{width:15px;height:15px;fill:currentColor}
.followup-per-page{display:inline-flex;align-items:center;gap:6px;margin-right:12px}
.followup-per-page select{height:28px;border:1px solid #dbe3ed;border-radius:8px;background:#fff;font-family:inherit;font-size:12px}
.auto-assign-distribute{width:100%;height:36px;margin:8px 0;border:1px solid #bfdbfe;border-radius:9px;background:#eff6ff;color:#1d4ed8;font-family:inherit;font-size:12px;font-weight:800;cursor:pointer}
.auto-assign-distribute:disabled{opacity:.5;cursor:not-allowed}
.center-details{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px 16px;margin:0 0 12px;padding:12px;border-radius:12px;background:#f1f5f9}
.center-details dt{color:#64748b;font-size:11px}.center-details dd{margin:2px 0 0;color:#0f172a;font-size:13px;font-weight:700;line-height:1.7;overflow-wrap:anywhere}
html body.dark .flwup-root .followup-view,html body.dark .flwup-root .fchip,html body.dark .flwup-root .followup-today-btn{border-color:#334155;background:#1e293b;color:#e2e8f0}
html body.dark .flwup-root .followup-view.active{border-color:var(--fv);background:var(--fv);color:#fff}
html body.dark .flwup-root .fchip.on{border-color:var(--fc);background:var(--fc);color:#fff}
html body.dark .flwup-root .followup-today-btn b{color:inherit}
html body.dark .flwup-root .followup-today-btn.on{background:#e2e8f0;color:#0f172a}
html body.dark .flwup-root .center-details{background:#0f172a}html body.dark .flwup-root .center-details dd{color:#e2e8f0}
html body.dark .flwup-root .center-summary{color:#cbd5e1}
html body.dark .flwup-root .campaign-table-modal .contacts-table tbody tr.followup-row-today:not(.followup-row-selected) td.row-number-cell{color:#e2e8f0}
@media(max-width:760px){.followup-views{gap:6px}.followup-board-toolbar .toolbar-input{flex:1 1 0!important;width:auto!important;min-width:0!important}.followup-board-toolbar>button{margin:0!important}.followup-view{flex:1 1 0;min-width:0;padding:0 8px;gap:6px;font-size:12px}.followup-view svg{width:18px;height:18px}.campaign-table-modal.followup-board{height:auto;min-height:70dvh;padding:8px}.campaign-table-modal.followup-board .table-scroll{max-height:62dvh}.followup-board-filters{margin-right:0;width:100%;flex-wrap:nowrap;overflow-x:auto;padding-bottom:4px}.fchip,.followup-today-btn{flex:0 0 auto}.followup-board-toolbar .toolbar-input{flex:1 1 auto}}
/* بازچینی جدول پیگیری: جدول کل فضای صفحه را می‌گیرد، حاشیه‌ها کمتر و نوار اسکرول افقی همیشه داخل صفحه است */
.followup-board-wrap{max-width:none}
.campaign-table-modal.followup-board{height:calc(100dvh - 206px);min-height:420px;padding:0;border:0;border-radius:0;background:transparent;box-shadow:none}
.campaign-table-modal.followup-board .table-panel{padding:10px 10px 8px;border-radius:14px}
.campaign-table-modal.active-campaign-modal .table-panel{overflow:visible}
.campaign-table-modal.active-campaign-modal .table-panel > .toolbar{position:relative;z-index:5;margin-bottom:8px;gap:8px}
.campaign-table-modal.active-campaign-modal .table-panel > .toolbar .toolbar-input{padding:8px 12px}
.campaign-table-modal.active-campaign-modal .table-scroll{min-height:200px;border-radius:12px;overflow-anchor:none}
.campaign-table-modal.active-campaign-modal .table-scroll::-webkit-scrollbar{height:12px;width:10px}
.campaign-table-modal.active-campaign-modal .table-scroll::-webkit-scrollbar-thumb{border:3px solid transparent;border-radius:999px;background:#94a3b8;background-clip:padding-box}
.campaign-table-modal.active-campaign-modal .table-scroll::-webkit-scrollbar-track{background:#f1f5f9}
.followup-board-hint{color:#64748b;font-size:11.5px;line-height:1.7}
.toolbar .campaign-excel-action{flex:0 0 auto}
html body.dark .flwup-root .campaign-table-modal.followup-board{background:transparent;border:0}
html body.dark .flwup-root .campaign-table-modal.active-campaign-modal .table-scroll::-webkit-scrollbar-track{background:#1e293b}
@media(max-width:760px){.campaign-table-modal.followup-board{height:auto;min-height:70dvh}.campaign-table-modal.followup-board .table-panel{padding:8px}}
</style>
