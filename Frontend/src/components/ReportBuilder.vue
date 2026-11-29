<template>
  <div class="rb" dir="rtl">
    <!-- فیلتر گزارشات -->
    <div class="rb-card rb-mb">
      <div class="rb-head" @click="filtersOpen = !filtersOpen">
        <div class="rb-icon">⛃</div>
        <div class="rb-title">فیلتر گزارشات</div>
        <div class="rb-sub">انتخاب فیلدها و شرط‌های گزارش</div>
        <div class="rb-headright">
          <div class="rb-badge">{{ pd(cols.length) }} فیلد در نمایش</div>
          <div class="rb-collapse">{{ filtersOpen ? 'بستن ⌃' : 'باز کردن ⌄' }}</div>
        </div>
      </div>

      <div v-if="filtersOpen && canCreateReports" class="rb-body">
        <div class="rb-scope-row">
          <label class="rb-scope-label" for="report-scope">جست‌وجو در</label>
          <select id="report-scope" v-model="reportScope" class="rb-input rb-select rb-scope-select" @change="onFiltersMutated">
            <option v-for="source in reportSources" :key="source.id" :value="source.id">{{ source.label }}</option>
          </select>
        </div>
        <div class="rb-secrow">
          <div class="rb-h2">تعریف گزارش</div>
          <div class="rb-line"></div>
          <div class="rb-btn rb-btn--ghostTeal" @click.stop="selectAll">انتخاب همه نمایش‌ها</div>
          <div class="rb-btn rb-btn--ghost" @click.stop="clearAll">پاک کردن</div>
        </div>
        <p class="rb-text-hint">در فیلدهای متنی: «متن» یعنی شروع با متن، «*متن» یعنی شامل متن، «*» یعنی دارای مقدار و «-» یعنی خالی.</p>

        <div v-for="g in groups" :key="g.title" class="rb-group">
          <div class="rb-grouphead"><span class="rb-bar"></span><span>{{ g.title }}</span></div>
          <div class="rb-grid">
            <div v-for="f in g.fields" :key="f.id" class="rb-field">
              <div class="rb-fieldhead">
                <div class="rb-label">{{ f.label }}</div>
                <div class="rb-showtoggle" @click="toggleShow(f.id)">
                  <span v-if="show[f.id]" class="rb-check rb-check--on">✓</span>
                  <span v-else class="rb-check"></span>
                  <span class="rb-showtext">نمایش</span>
                </div>
              </div>

              <input v-if="f.type === 'text'" class="rb-input" :placeholder="f.ph || ''"
                     v-model="vals[f.id]" :inputmode="['discount','debt','deposit'].includes(f.id) ? 'numeric' : undefined" @input="['discount','debt','deposit'].includes(f.id) && formatMoney(f.id)" />

              <select v-else-if="f.type === 'select'" class="rb-input rb-select" v-model="vals[f.id]">
                <option v-for="o in f.options" :key="o" :value="o">{{ o }}</option>
              </select>

              <div v-else-if="f.type === 'compare'" class="rb-compare">
                <select class="rb-compare-op" v-model="comparators[f.id]" :title="comparators[f.id] === 'lt' ? 'کمتر از' : comparators[f.id] === 'gt' ? 'بیشتر از' : 'دقیقاً برابر با'"><option value="lt">کمتر</option><option value="gt">بیشتر</option><option value="eq">دقیقاً برابر با</option></select>
                <input class="rb-input" :placeholder="f.ph || ''" v-model="vals[f.id]" @input="formatMoney(f.id)" inputmode="numeric" />
              </div>

              <div v-else-if="isPicker(f)" class="rb-picker" @click="openField(f)">
                <div v-if="f.type === 'date'" class="rb-date-summary" :class="{ 'rb-muted': !date.from && !date.to }">
                  <template v-if="date.from || date.to">
                    <span><small>از</small>{{ date.from ? fmt(date.from) : '—' }}</span>
                    <i></i>
                    <span><small>تا</small>{{ date.to ? fmt(date.to) : '—' }}</span>
                  </template>
                  <span v-else>انتخاب بازه تاریخ تولد</span>
                </div>
                <span v-else class="rb-pickertext" :class="{ 'rb-muted': selectedText(f).muted }">{{ selectedText(f).text }}</span>
                <button v-if="f.type === 'date' && (date.from || date.to)" type="button" class="rb-picker-clear"
                        title="پاک کردن بازه" @click.stop="clearDateRange">×</button>
                <span class="rb-pickericon">{{ f.type === 'date' ? '▦' : (f.type === 'range' ? '⇿' : '⌄') }}</span>
              </div>

              <div v-else class="rb-display">
                <span>فقط نمایشی</span><span class="rb-dim">⌁</span>
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- قالب‌های مستقل گزارش‌ساز -->
    <div class="rb-card rb-builder-card rb-mb">
      <div class="rb-builder-head">
        <div class="rb-report-range-copy">
          <div class="rb-icon">▤</div>
          <div>
            <div class="rb-title">گزارش‌ساز</div>
            <div class="rb-sub">کلیک روی قالب فقط فیلترها را اعمال می‌کند؛ برای ویرایش و ذخیره، آیکون ویرایش را بزنید.</div>
          </div>
        </div>
        <div class="rb-builder-actions">
          <div
            v-if="editingDisplayLabel"
            class="rb-editing-chip"
            :title="editingCustomId ? 'تغییرات روی همین قالب ذخیره می‌شود' : 'با ذخیره، نسخهٔ قابل‌ویرایش همین گزارش ساخته می‌شود'"
          >
            <span>ویرایش: {{ editingDisplayLabel }}</span>
            <button type="button" class="rb-editing-cancel" @click.stop="cancelEditPreset">انصراف</button>
            <button
              type="button"
              class="rb-editing-save"
              :disabled="!cols.length || presetSaving"
              @click.stop="saveFromEditBar"
            >{{ presetSaving ? '…' : 'ذخیره' }}</button>
          </div>
          <div
            v-else-if="canCreateReports"
            class="rb-btn rb-btn--dashed rb-push"
            role="button"
            tabindex="0"
            @click.stop="openSaveModal()"
            @keydown.enter.stop="openSaveModal()"
          >
            <span class="rb-plus">＋</span>
            <span>اضافه به گزارش‌ساز</span>
          </div>
        </div>
      </div>
      <div v-if="showDirtySavePrompt" class="rb-dirty-prompt" role="status">
        <span>می‌خواهید این تغییرات ذخیره شود؟</span>
        <div class="rb-dirty-actions">
          <button type="button" class="rb-dirty-yes" :disabled="presetSaving" @click.stop="confirmDirtySave">بله</button>
          <button type="button" class="rb-dirty-no" :disabled="presetSaving" @click.stop="dismissDirtySave">خیر</button>
        </div>
      </div>
      <div class="rb-presets">
        <div v-for="p in visiblePresets" :key="p.id" class="rb-preset"
             :class="{ 'rb-preset--on': isPresetChipActive(p), 'rb-preset--dirty': samePresetId(boundCustomPresetId, p.id) && isBoundCustomDirty }"
             @click="selectPreset(p)">
          <span>{{ p.label }}</span>
          <span class="rb-presetcount">{{ pd(p.fields.length) }} فیلد</span>
          <button
            v-if="canCreateReports"
            type="button"
            class="rb-presetedit"
            title="ویرایش قالب"
            aria-label="ویرایش قالب"
            @click.stop="startEditPreset(p)"
          >
            <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
              <path fill="currentColor" d="M4 17.25V20h2.75L17.81 8.94l-2.75-2.75L4 17.25zm16.71-11.46a1 1 0 0 0 0-1.41l-2.09-2.09a1 1 0 0 0-1.41 0l-1.83 1.83 3.5 3.5 1.83-1.83z"/>
            </svg>
          </button>
          <span v-if="canCreateReports" class="rb-presetx" title="حذف قالب" @click.stop="askRemove(p)">✕</span>
        </div>
      </div>
    </div>

    <!-- بازه زمانی اجباری گزارش -->
    <div class="rb-card rb-report-range-card rb-mb">
      <div class="rb-report-range-copy">
        <div class="rb-icon">▦</div>
        <div>
          <div class="rb-title">بازه گزارش <span class="rb-required">اجباری</span></div>
          <div class="rb-sub">{{ isPatientFileReport ? 'همهٔ پرونده‌ها نمایش داده می‌شوند؛ اطلاعات وابسته به نوبت فقط از این بازه محاسبه می‌شود.' : 'هر نوبت داخل این بازه یک ردیف جداگانه دارد.' }}</div>
        </div>
      </div>
      <div class="rb-picker rb-report-range-picker" role="button" tabindex="0" @click="openReportDate" @keydown.enter.prevent="openReportDate">
        <div class="rb-date-summary">
          <span><small>از تاریخ</small>{{ fmt(reportDate.from) }}</span><i></i>
          <span><small>تا تاریخ</small>{{ fmt(reportDate.to) }}</span>
        </div>
        <span class="rb-pickericon">▦</span>
      </div>
    </div>

    <!-- نمونه گزارش -->
    <div ref="resultCard" class="rb-card rb-card--rel">
      <div v-if="assistantTitle" class="rb-assistant-banner">
        <span aria-hidden="true">✦</span>
        <div><b>{{ assistantTitle }}</b><small>این گزارش را دستیار هوش مصنوعی با فیلترهای درخواست شما ساخت.</small></div>
        <button type="button" @click="editAssistantFilters">ویرایش فیلترها</button>
      </div>
      <div class="rb-reporthead">
        <div class="rb-title">نمونه گزارش</div>
        <div class="rb-sub">
          {{ cols.length ? pd(totalRows) + ' رکورد · ' + pd(cols.length) + ' ستون' : 'بدون ستون' }}
          · برای نهایی شدن و مشاهدهٔ گزارش، روی «ایجاد گزارش» بزنید
        </div>
        <div v-if="canExportReports" class="rb-btn rb-btn--teal rb-push" :style="{ opacity: busy || !reportId || !totalRows ? .6 : 1 }" @click="exportExcel">
          <span v-if="busy === 'export'" class="rb-spin rb-spin--sm"></span>
          <span v-else class="rb-dl">⤓</span>
          <span>{{ busy === 'export' ? 'در حال آماده‌سازی…' : 'خروجی اکسل' }}</span>
        </div>
        <div class="rb-btn rb-btn--dark" :style="{ opacity: busy ? .6 : 1 }" @click="buildReport">
          <span v-if="busy === 'build'" class="rb-spin rb-spin--sm"></span>
          <span>{{ busy === 'build' ? 'در حال ساخت…' : 'ایجاد گزارش' }}</span>
        </div>
      </div>

      <div v-if="busy" class="rb-overlay">
        <div class="rb-loader">
          <div class="rb-loader-track"></div>
          <div class="rb-loader-arc"></div>
          <div class="rb-loader-dot"></div>
        </div>
        <div class="rb-loadertext">
          <div class="rb-loadertitle">{{ busy === 'export' ? 'در حال ساخت فایل اکسل' : 'در حال ساخت گزارش' }}</div>
          <div class="rb-sub">{{ busyStep }}</div>
        </div>
        <div class="rb-progress"><div class="rb-progress-fill" :style="{ width: reportProgress + '%' }"></div></div>
        <div class="rb-progress-number">{{ pd(reportProgress) }}٪</div>
      </div>

      <div v-if="reportError" class="rb-report-error" role="alert">{{ reportError }}</div>
      <div v-if="builtReportDate" class="rb-built-range">
        بازه گزارش: از تاریخ <strong>{{ fmt(builtReportDate.from) }}</strong> تا تاریخ <strong>{{ fmt(builtReportDate.to) }}</strong>
      </div>

      <template v-if="cols.length">
        <div class="rb-tablewrap">
          <table class="rb-table">
            <thead>
              <tr>
                <th class="rb-thnum">#</th>
                <th v-for="c in cols" :key="c.key">{{ c.label }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in rows" :key="r.no">
                <td class="rb-tdnum">{{ r.no }}</td>
                <td v-for="cell in r.cells" :key="cell.key">
                  <button
                    v-if="cell.key === patientIdentityColumnKey && r.patient?.id"
                    type="button"
                    class="rb-patient-link"
                    :class="{ 'is-disabled': !canOpenPatientProfiles }"
                    :disabled="!canOpenPatientProfiles"
                    :title="canOpenPatientProfiles ? 'باز کردن پرونده در صفحه جدید' : 'دسترسی مشاهده پرونده ندارید'"
                    @click="openPatientProfile(r.patient)"
                  >
                    <PatientAvatar
                      :patient="r.patient"
                      :src="r.patient.avatar_url || r.patient.profile_thumbnail_url || r.patient.profile_photo_url || ''"
                      :size="34"
                      :alt="patientDisplayName(r.patient)"
                      :clickable="canOpenPatientProfiles"
                    />
                    <span>{{ cell.value }}</span>
                    <small v-if="canOpenPatientProfiles" aria-hidden="true">↗</small>
                  </button>
                  <template v-else>{{ cell.value }}</template>
                </td>
              </tr>
            </tbody>
            <tfoot v-if="cols.some(column => hasReportTotal(column.key))">
              <tr class="rb-total-row" title="جمع همهٔ ردیف‌های گزارش در همهٔ صفحه‌ها"><td class="rb-tdnum">جمع کل</td><td v-for="c in cols" :key="c.key">{{ reportTotalLabel(c.key) }}</td></tr>
            </tfoot>
          </table>
        </div>

        <div class="rb-pager">
          <div class="rb-sub rb-nowrap">
            نمایش {{ pd(pageMeta.from || 0) }} تا {{ pd(pageMeta.to || 0) }} از {{ pd(totalRows) }} رکورد
          </div>
          <div class="rb-pagesize">
            <span class="rb-sub rb-nowrap">ترتیب</span>
            <select class="rb-minisel" v-model="sortDir" @change="buildReport">
              <option value="asc">قدیمی‌ترین اول</option>
              <option value="desc">جدیدترین اول</option>
            </select>
          </div>
          <div class="rb-pagesize">
            <span class="rb-sub rb-nowrap">تعداد در صفحه</span>
            <select class="rb-minisel" v-model.number="pageSize" @change="changePageSize">
              <option v-for="s in [10, 25, 50, 100]" :key="s" :value="s">{{ pd(s) }}</option>
            </select>
          </div>
          <div class="rb-pagenums">
            <div class="rb-pg" title="صفحه قبل" aria-label="صفحه قبل" @click="goToPage(page - 1)">‹</div>
            <div v-for="(p, i) in pageNums" :key="i" class="rb-pg"
                 :class="{ 'rb-pg--on': p === page, 'rb-pg--gap': p === '…' }"
                 @click="p !== '…' && goToPage(p)">{{ p === '…' ? '…' : pd(p) }}</div>
            <div class="rb-pg" title="صفحه بعد" aria-label="صفحه بعد" @click="goToPage(page + 1)">›</div>
          </div>
        </div>
      </template>
      <div v-else class="rb-empty">
        هنوز فیلدی برای نمایش انتخاب نشده است — تیک «نمایش» هر فیلد را بزنید تا ستون آن در گزارش درج شود.
      </div>
    </div>

    <!-- تقویم شمسی بازه گزارش -->
    <div v-if="reportDateOpen" class="rb-scrim" @click="reportDateOpen = false">
      <div class="rb-modal rb-modal--sm" @click.stop>
        <div class="rb-modalhead">
          <div class="rb-modaltitle">بازه گزارش — از / تا</div>
          <div class="rb-x rb-push" @click="reportDateOpen = false">✕</div>
        </div>
        <div class="rb-tabs">
          <div class="rb-tab" :class="{ 'rb-tab--on': reportDateTarget === 'from' }" @click="selectReportDateTarget('from')">از: {{ fmt(reportDate.from) }}</div>
          <div class="rb-tab" :class="{ 'rb-tab--on': reportDateTarget === 'to' }" @click="selectReportDateTarget('to')">تا: {{ fmt(reportDate.to) }}</div>
        </div>
        <div class="rb-calhead">
          <div class="rb-navbtn" @click="shiftReportMonth(-1)">‹</div>
          <div class="rb-cal-selects">
            <label><span>ماه</span><select v-model.number="reportCalM" class="rb-cal-select"><option v-for="(month, index) in JM" :key="month" :value="index + 1">{{ month }}</option></select></label>
            <label><span>سال</span><select v-model.number="reportCalY" class="rb-cal-select"><option v-for="year in reportYears" :key="year" :value="year">{{ pd(year) }}</option></select></label>
          </div>
          <div class="rb-navbtn" @click="shiftReportMonth(1)">›</div>
        </div>
        <div class="rb-cal rb-cal--dow"><div v-for="w in ['ش','ی','د','س','چ','پ','ج']" :key="w">{{ w }}</div></div>
        <div class="rb-cal">
          <div v-for="(c, i) in reportCalCells" :key="i" class="rb-day" :class="{ 'rb-day--on': c.selected, 'rb-day--range': c.inRange, 'rb-day--void': !c.day }" @click="c.day && pickReportDay(c.day)">{{ c.day ? pd(c.day) : '' }}</div>
        </div>
        <div v-if="reportDateError" class="rb-date-error">{{ reportDateError }}</div>
        <div class="rb-modalactions">
          <div class="rb-sub rb-flex">انتخاب هر دو تاریخ الزامی است.</div>
          <div class="rb-btn rb-btn--teal rb-flex" @click="confirmReportDate">تایید بازه</div>
        </div>
      </div>
    </div>

    <!-- مدال انتخاب چندگانه / جدول پرسنل -->
    <div v-if="pickerField" class="rb-scrim" @click="pickerId = null">
      <div class="rb-modal rb-modal--list" @click.stop>
        <div class="rb-modalhead">
          <div class="rb-modaltitle">{{ pickerField.label }}</div>
          <div class="rb-sub">انتخاب چندگانه</div>
          <div class="rb-x" @click="pickerId = null">✕</div>
        </div>
        <div class="rb-modalsearch">
          <input class="rb-input rb-input--sm" v-model="pickerSearch" placeholder="جستجو…" />
        </div>
        <div v-if="pickerField.type === 'table'" class="rb-tablelegend">
          <span>نام</span><span class="rb-push">دستمزد</span>
        </div>
        <div class="rb-optlist">
          <div v-for="o in pickerOptions" :key="o.label" class="rb-opt" @click="toggleMulti(pickerField.id, o.label)">
            <span v-if="isSelected(pickerField.id, o.label)" class="rb-check rb-check--on">✓</span>
            <span v-else class="rb-check"></span>
            <span class="rb-optlabel">{{ o.label }}</span>
            <span class="rb-optmeta">{{ o.meta }}</span>
          </div>
        </div>
        <div class="rb-modalfoot">
          <div class="rb-sub">{{ pd((multi[pickerField.id] || []).length) }} مورد انتخاب شده</div>
          <div class="rb-btn rb-btn--ghost rb-push" @click="multi[pickerField.id] = []">پاک کردن</div>
          <div class="rb-btn rb-btn--teal" @click="pickerId = null">تایید</div>
        </div>
      </div>
    </div>

    <!-- مدال بازه عددی (مبلغ) -->
    <div v-if="rangeField" class="rb-scrim" @click="rangeId = null">
      <div class="rb-modal rb-modal--xs" @click.stop>
        <div class="rb-modalhead">
          <div class="rb-modaltitle">{{ rangeField.label }} — از / تا</div>
          <div class="rb-x rb-push" @click="rangeId = null">✕</div>
        </div>
        <div class="rb-tworow">
          <label><span class="rb-minilabel">از</span>
            <input class="rb-input rb-input--center" v-model="rangeModel.from" @input="formatRangeMoney('from')" placeholder="۰" /></label>
          <label><span class="rb-minilabel">تا</span>
            <input class="rb-input rb-input--center" v-model="rangeModel.to" @input="formatRangeMoney('to')" placeholder="بی‌نهایت" /></label>
        </div>
        <div class="rb-modalactions">
          <div class="rb-btn rb-btn--ghost rb-flex" @click="rangeModel.from = ''; rangeModel.to = ''">پاک کردن</div>
          <div class="rb-btn rb-btn--teal rb-flex" @click="rangeId = null">تایید</div>
        </div>
      </div>
    </div>

    <!-- تقویم شمسی (تاریخ تولد از/تا) -->
    <div v-if="dateOpen" class="rb-scrim" @click="dateOpen = false">
      <div class="rb-modal rb-modal--sm" @click.stop>
        <div class="rb-modalhead">
          <div class="rb-modaltitle">تاریخ تولد — از / تا</div>
          <div class="rb-x rb-push" @click="dateOpen = false">✕</div>
        </div>
        <div class="rb-tabs">
          <div class="rb-tab" :class="{ 'rb-tab--on': dateTarget === 'from' }" @click="dateTarget = 'from'">
            از: {{ date.from ? fmt(date.from) : '—' }}
          </div>
          <div class="rb-tab" :class="{ 'rb-tab--on': dateTarget === 'to' }" @click="dateTarget = 'to'">
            تا: {{ date.to ? fmt(date.to) : '—' }}
          </div>
        </div>
        <div class="rb-calhead">
          <div class="rb-navbtn" @click="shiftMonth(-1)">‹</div>
          <div class="rb-cal-selects">
            <label>
              <span>ماه</span>
              <select v-model.number="calM" class="rb-cal-select">
                <option v-for="(month, index) in JM" :key="month" :value="index + 1">{{ month }}</option>
              </select>
            </label>
            <label>
              <span>سال</span>
              <select v-model.number="calY" class="rb-cal-select">
                <option v-for="year in birthYears" :key="year" :value="year">{{ pd(year) }}</option>
              </select>
            </label>
          </div>
          <div class="rb-navbtn" @click="shiftMonth(1)">›</div>
        </div>
        <div class="rb-cal rb-cal--dow">
          <div v-for="w in ['ش','ی','د','س','چ','پ','ج']" :key="w">{{ w }}</div>
        </div>
        <div class="rb-cal">
          <div v-for="(c, i) in calCells" :key="i" class="rb-day"
               :class="{ 'rb-day--on': c.selected, 'rb-day--range': c.inRange, 'rb-day--void': !c.day }"
               @click="c.day && pickDay(c.day)">{{ c.day ? pd(c.day) : '' }}</div>
        </div>
        <div v-if="dateError" class="rb-date-error">{{ dateError }}</div>
        <div class="rb-modalactions">
          <div class="rb-btn rb-btn--ghost rb-flex" @click="clearDateRange">پاک کردن</div>
          <div class="rb-btn rb-btn--teal rb-flex" @click="confirmDateRange">تایید بازه</div>
        </div>
      </div>
    </div>

    <!-- ذخیره / به‌روزرسانی قالب در گزارش‌ساز -->
    <div v-if="newOpen" class="rb-scrim" @click="closeSaveModal">
      <div class="rb-modal rb-modal--sm" @click.stop>
        <div class="rb-modalhead">
          <div class="rb-modaltitle">{{ saveModalTitle }}</div>
          <div class="rb-x rb-push" @click="closeSaveModal">✕</div>
        </div>
        <div class="rb-modalpad">
          <label class="rb-stack"><span class="rb-minilabel">نام قالب</span>
            <input class="rb-input" v-model="newName" placeholder="مثلاً: گزارش ماهانه لیزر" /></label>
          <div class="rb-summary">
            <div class="rb-minilabel">فیلدهای این قالب — {{ pd(cols.length) }} فیلد · {{ reportSourceLabel(reportScope) }}</div>
            <div v-if="cols.length" class="rb-chips">
              <span v-for="c in cols" :key="c.key" class="rb-chip">{{ c.label }}</span>
            </div>
            <div v-else class="rb-sub">ابتدا تیک «نمایش» فیلدهای موردنظر را در بالا بزنید.</div>
          </div>
          <div v-if="shareableRoles.length" class="rb-stack rb-share-roles">
            <span class="rb-minilabel">نمایش این گزارش برای نقش‌ها (خالی = همهٔ نقش‌های دارای «گزارش‌های ذخیره‌شده»)</span>
            <div class="rb-chips">
              <label v-for="role in shareableRoles" :key="role.id" class="rb-chip rb-share-chip" :class="{ 'rb-share-chip--on': shareRoleIds.includes(role.id) }">
                <input type="checkbox" :value="role.id" v-model="shareRoleIds" />
                <span>{{ role.name }}</span>
              </label>
            </div>
          </div>
          <div v-if="editingPreset && !editingIsSystem" class="rb-update-note">
            تغییرات روی همین قالب ذخیره‌شده («{{ editingPreset.label }}») اعمال می‌شود؛ شناسه عوض نمی‌شود.
          </div>
          <div v-else-if="editingIsSystem" class="rb-update-note">
            قالب‌های آمادهٔ داخلی بازنویسی نمی‌شوند. با ذخیره، یک قالب شخصی جدید از روی «{{ editingPreset.label }}» ساخته می‌شود.
          </div>
          <div class="rb-modalactions">
            <div class="rb-btn rb-btn--ghost rb-flex" @click="closeSaveModal">انصراف</div>
            <div class="rb-btn rb-flex" :class="cols.length && !presetSaving ? 'rb-btn--teal' : 'rb-btn--disabled'"
                 :aria-disabled="!cols.length || presetSaving" @click.stop="savePreset">
              {{ presetSaving ? 'در حال ذخیره…' : saveModalConfirmLabel }}
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- تایید حذف قالب -->
    <div v-if="confirm" class="rb-scrim rb-scrim--top" @click="confirm = null">
      <div class="rb-modal rb-modal--confirm" @click.stop>
        <div class="rb-warn">!</div>
        <div class="rb-modaltitle">حذف قالب «{{ confirm.label }}»</div>
        <div class="rb-sub rb-loose">این قالب از گزارش‌ساز حذف می‌شود. فیلدهای انتخاب‌شده در بالا تغییری نمی‌کنند.</div>
        <div class="rb-modalactions rb-full">
          <div class="rb-btn rb-btn--ghost rb-flex" @click="confirm = null">انصراف</div>
          <div class="rb-btn rb-btn--danger rb-flex" @click="removeConfirmed">حذف</div>
        </div>
      </div>
    </div>

    <!-- مهاجرت قالب‌های محلی به سرور کلینیک -->
    <div v-if="migratePrompt" class="rb-scrim rb-scrim--top" @click.stop>
      <div class="rb-modal rb-modal--confirm" @click.stop>
        <div class="rb-warn">⇪</div>
        <div class="rb-modaltitle">انتقال قالب‌های ذخیره‌شده</div>
        <div class="rb-sub rb-loose">
          {{ pd(migratePrompt.length) }} قالب فقط روی این مرورگر ذخیره شده‌اند.
          برای اینکه همهٔ کاربران مجاز این کلینیک در همهٔ دستگاه‌ها ببینند، به سرور منتقل شوند؟
        </div>
        <div class="rb-modalactions rb-full">
          <div class="rb-btn rb-btn--ghost rb-flex" @click="skipLocalMigrate">بعداً</div>
          <div class="rb-btn rb-btn--teal rb-flex" :style="{ opacity: migrateBusy ? .6 : 1 }" @click="confirmLocalMigrate">
            {{ migrateBusy ? 'در حال انتقال…' : 'انتقال به سرور' }}
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import axios from 'axios';
import { subscribeReportProgress } from '../services/presence';
import PatientAvatar from './PatientAvatar.vue';

const FA = '۰۱۲۳۴۵۶۷۸۹';
const pd = s => String(s).replace(/[0-9]/g, d => FA[d]);
const JM = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
const currentJalaliYear = () => {
  const part = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { year: 'numeric' })
    .formatToParts(new Date()).find(item => item.type === 'year')?.value || '1405';
  return Number(part.replace(/[۰-۹]/g, digit => String(FA.indexOf(digit)))) || 1405;
};
const jalaliParts = date => {
  const parts = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { year: 'numeric', month: 'numeric', day: 'numeric' }).formatToParts(date);
  const number = type => Number((parts.find(item => item.type === type)?.value || '').replace(/[۰-۹]/g, digit => String(FA.indexOf(digit))));
  return [number('year'), number('month'), number('day')];
};
const defaultReportDate = () => {
  const today = new Date();
  const from = new Date(today); from.setDate(from.getDate() - 30);
  return { from: jalaliParts(from), to: jalaliParts(today) };
};

const jIsLeap = jy => [1, 5, 9, 13, 17, 22, 26, 30].indexOf((jy + 12) % 33) > -1;
const jDays = (jy, jm) => (jm <= 6 ? 31 : jm <= 11 ? 30 : jIsLeap(jy) ? 30 : 29);
function j2g(jy, jm, jd) {
  jy += 1595;
  let days = -355668 + 365 * jy + ~~(jy / 33) * 8 + ~~(((jy % 33) + 3) / 4) + jd +
    (jm < 7 ? (jm - 1) * 31 : (jm - 7) * 30 + 186);
  let gy = 400 * ~~(days / 146097); days %= 146097;
  if (days > 36524) { gy += 100 * ~~(--days / 36524); days %= 36524; if (days >= 365) days++; }
  gy += 4 * ~~(days / 1461); days %= 1461;
  if (days > 365) { gy += ~~((days - 1) / 365); days = (days - 1) % 365; }
  let gd = days + 1;
  const ml = [0, 31, (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0 ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
  let gm = 1;
  while (gm <= 12 && gd > ml[gm]) { gd -= ml[gm]; gm++; }
  return [gy, gm, gd];
}

const OPT = {
  source: ['اینستاگرام','معرفی دوستان','گوگل','تبلیغات محیطی','مراجعه حضوری','تلگرام'],
  work: ['انجام شد','انجام نشد','ترمیم','مشاوره'],
  section2: ['پوست','مو','لیزر','زیبایی','دندان'],
  subsection: ['بوتاکس','ژل و فیلر','مزوتراپی','هیدرودرم','کاشت مو','لیزر موهای زائد'],
  areas: ['صورت','گردن','دست','شکم','پا','زیر بغل'],
  problem: ['آکنه','لک و کک‌مک','چروک','ریزش مو','اسکار','منافذ باز'],
  extra: ['مشاوره','عکس‌برداری','تست پوست','ویزیت مجدد'],
  payment: ['نقدی','کارت‌خوان','کارت به کارت','چک','اقساط'],
  account: ['بانک ملت','بانک ملی','بانک سامان','بانک پاسارگاد','صندوق'],
  finstatus: ['ضعیف','متوسط','خوب','عالی'],
  custseg: ['نقره‌ای','آبی','طلایی','دردسرساز'],
  doctor: [
    { label: 'دکتر مریم احمدی', meta: '۳۵٪' }, { label: 'دکتر سارا کریمی', meta: '۴۰٪' },
    { label: 'دکتر رضا موسوی', meta: '۳۰٪' }, { label: 'دکتر نگار رستمی', meta: '۴۵٪' },
    { label: 'دکتر امیر صادقی', meta: '۲۵٪' }, { label: 'دکتر هانیه پورزند', meta: '۳۸٪' }
  ],
  consultant: [
    { label: 'زهرا نیکو', meta: '۱۰٪' }, { label: 'مهسا رضوی', meta: '۱۲٪' },
    { label: 'علی شریفی', meta: '۸٪' }, { label: 'الهام داوری', meta: '۱۵٪' }, { label: 'نازنین فلاح', meta: '۹٪' }
  ]
};

const FIELDS = [
  { g: 'مشخصات مراجع', id: 'name', label: 'نام', type: 'text' },
  { g: 'مشخصات مراجع', id: 'family', label: 'نام خانوادگی', type: 'text' },
  { g: 'مشخصات مراجع', id: 'gender', label: 'جنسیت', type: 'select', options: ['همه','مرد','زن'] },
  { g: 'مشخصات مراجع', id: 'phone', label: 'شماره تماس', type: 'text', ph: '۰۹…' },
  { g: 'مشخصات مراجع', id: 'nationalId', label: 'کد ملی', type: 'text', ph: '۱۰ رقم' },
  { g: 'مشخصات مراجع', id: 'fileNo', label: 'شماره پرونده', type: 'text' },
  { g: 'مشخصات مراجع', id: 'city', label: 'شهر', type: 'text' },
  { g: 'مشخصات مراجع', id: 'birth', label: 'تاریخ تولد', type: 'date' },
  { g: 'مشخصات مراجع', id: 'custseg', label: 'تفکیک مشتری', type: 'multi' },
  { g: 'مشخصات مراجع', id: 'referrer', label: 'معرف', type: 'text' },
  { g: 'مشخصات مراجع', id: 'noreturn', label: 'عدم بازگشت', type: 'select',
    options: ['بدون محدودیت','۱ ماه','۲ ماه','۳ ماه','۴ ماه','۵ ماه','۶ ماه'] },

  { g: 'خدمات و درمان', id: 'status', label: 'وضعیت', type: 'multi' },
  { g: 'خدمات و درمان', id: 'appointmentCreatedDate', label: 'تاریخ ثبت نوبت', type: 'display' },
  { g: 'خدمات و درمان', id: 'appointmentDate', label: 'تاریخ نوبت (خدمت)', type: 'display' },
  { g: 'خدمات و درمان', id: 'source', label: 'نحوه آشنایی', type: 'multi' },
  { g: 'خدمات و درمان', id: 'work', label: 'انجام کار', type: 'multi' },
  { g: 'خدمات و درمان', id: 'section2', label: 'بخش', type: 'multi' },
  { g: 'خدمات و درمان', id: 'subsection', label: 'زیر بخش', type: 'multi' },
  { g: 'خدمات و درمان', id: 'count', label: 'تعداد (سی‌سی)', type: 'display' },
  { g: 'خدمات و درمان', id: 'areas', label: 'نواحی', type: 'multi' },
  { g: 'خدمات و درمان', id: 'problem', label: 'مشکل (سابقهٔ پزشکی)', type: 'text', ph: 'مثلاً آکنه' },
  { g: 'خدمات و درمان', id: 'extra', label: 'جانبی', type: 'multi' },

  { g: 'مالی', id: 'amount', label: 'مبلغ', type: 'range' },
  { g: 'مالی', id: 'income', label: 'درآمد', type: 'display' },
  { g: 'مالی', id: 'expense', label: 'هزینه مواد', type: 'display' },
  { g: 'مالی', id: 'discount', label: 'تخفیف', type: 'compare' },
  { g: 'مالی', id: 'finstatus', label: 'وضعیت مالی', type: 'multi' },
  { g: 'مالی', id: 'debt', label: 'بدهی', type: 'compare' },
  { g: 'مالی', id: 'deposit', label: 'بیعانه', type: 'compare' },
  { g: 'مالی', id: 'payment', label: 'روش پرداخت', type: 'multi' },
  { g: 'مالی', id: 'account', label: 'حساب واریزی', type: 'multi' },
  { g: 'مالی', id: 'walletDeposit', label: 'واریز کیف پول', type: 'compare' },
  { g: 'مالی', id: 'walletWithdraw', label: 'برداشت کیف پول', type: 'compare' },

  { g: 'پرسنل', id: 'doctor', label: 'پزشک', type: 'table' },
  { g: 'پرسنل', id: 'consultant', label: 'مشاور', type: 'table' },
  { g: 'پرسنل', id: 'doctorCommission', label: 'پورسانت پزشک', type: 'compare' },
  { g: 'پرسنل', id: 'consultantCommission', label: 'پورسانت مشاور', type: 'compare' },
  { g: 'پرسنل', id: 'salary', label: 'حقوق', type: 'display' },
  { g: 'پرسنل', id: 'overtime', label: 'اضافه کار', type: 'display' }
];

const PRESETS = [
  { id: 'files', label: 'لیست پرونده‌ها', scope: 'patients', fields: ['fileNo','name','family','phone','gender','birth','city','custseg'] },
  { id: 'fin', label: 'مالی', scope: 'appointments', fields: ['amount','income','expense','discount','finstatus','debt','deposit','payment','account','walletDeposit','walletWithdraw'] },
  { id: 'pay', label: 'حقوق', scope: 'appointments', fields: ['doctor','consultant','doctorCommission','consultantCommission','salary','overtime','work','amount'] },
  { id: 'cli', label: 'مراجعین', scope: 'appointments', fields: ['name','family','gender','phone','city','birth','custseg'] },
  { id: 'trt', label: 'عملکرد درمان', scope: 'appointments', fields: ['section2','subsection','areas','problem','extra','count'] },
  { id: 'mkt', label: 'بازاریابی', scope: 'appointments', fields: ['source','referrer','custseg','noreturn','city'] }
];
const SYSTEM_PRESET_IDS = new Set(PRESETS.map(p => p.id));
const LOCAL_PRESETS_KEY = 'report-builder-custom-presets';
const LOCAL_PRESETS_MIGRATED_KEY = 'report-builder-custom-presets-migrated';
const SYSTEM_FORKS_KEY = 'report-builder-system-forks';
// همهٔ فیلدهای «کمتر/بیشتر/دقیقاً برابر با» با پیش‌فرض «eq» (نمایش: دقیقاً برابر با).
const defaultComparators = () => Object.fromEntries(FIELDS.filter(f => f.type === 'compare').map(f => [f.id, 'eq']));
const REPORT_SOURCES = [
  { id: 'appointments', label: 'نوبت‌دهی' },
  { id: 'patients', label: 'پرونده‌ها' }
];
const knownFieldIds = () => new Set(FIELDS.map(f => f.id));

// داده نمونه — در پروژه واقعی جای آن از API استفاده کنید
const MOCK = {
  name: ['سارا','مهدی','نگین','فرهاد','الهام','آرش'],
  family: ['محمدی','رضایی','کاظمی','جعفری','نوری','سلطانی'],
  gender: ['زن','مرد','زن','مرد','زن','مرد'],
  phone: ['۰۹۱۲۳۳۴۵۵۶۷','۰۹۳۵۱۱۲۴۴۷۸','۰۹۱۹۸۸۷۶۵۴۳','۰۹۳۰۲۲۱۱۳۴۵','۰۹۱۲۷۷۸۸۹۹۰','۰۹۳۷۴۵۶۱۲۳۴'],
  nationalId: ['۰۰۱۰۰۰۰۰۰۱','۰۰۱۰۰۰۰۰۰۲','۰۰۱۰۰۰۰۰۰۳','۰۰۱۰۰۰۰۰۰۴','۰۰۱۰۰۰۰۰۰۵','۰۰۱۰۰۰۰۰۰۶'],
  fileNo: ['۱۰۲۴','۱۰۲۵','۱۰۲۶','۱۰۲۷','۱۰۲۸','۱۰۲۹'],
  city: ['تهران','کرج','اصفهان','تهران','شیراز','مشهد'],
  birth: ['۱۳۷۲/۰۴/۱۱','۱۳۶۸/۰۹/۲۳','۱۳۷۵/۰۱/۰۵','۱۳۶۵/۱۱/۱۷','۱۳۷۹/۰۶/۲۹','۱۳۷۰/۰۳/۰۸'],
  custseg: ['جدید','بازگشتی','VIP','بازگشتی','جدید','معرفی‌شده'],
  referrer: ['—','زهرا نیکو','اینستاگرام','علی شریفی','—','مهسا رضوی'],
  noreturn: ['۳ ماه','۱ ماه','—','۶ ماه','۲ ماه','—'],
  status: ['فعال','تکمیل شده','در انتظار','فعال','لغو شده','فعال'],
  source: ['اینستاگرام','معرفی دوستان','گوگل','اینستاگرام','مراجعه حضوری','تلگرام'],
  work: ['انجام شده','انجام شده','نیمه‌کاره','انجام نشده','کنسل شده','انجام شده'],
  section2: ['پوست','لیزر','مو','زیبایی','پوست','دندان'],
  subsection: ['بوتاکس','لیزر موهای زائد','کاشت مو','ژل و فیلر','مزوتراپی','—'],
  areas: ['صورت','پا','—','صورت','گردن','—'],
  problem: ['چروک','—','ریزش مو','—','آکنه','—'],
  extra: ['مشاوره','عکس‌برداری','مشاوره','—','تست پوست','ویزیت مجدد'],
  count: ['۲','۱','۴','۳','۱','۲'],
  amount: ['۴٬۵۰۰٬۰۰۰','۱۲٬۰۰۰٬۰۰۰','۸٬۲۰۰٬۰۰۰','۳٬۱۰۰٬۰۰۰','۶٬۷۵۰٬۰۰۰','۹٬۹۰۰٬۰۰۰'],
  income: ['۳٬۲۰۰٬۰۰۰','۸٬۹۰۰٬۰۰۰','۵٬۱۰۰٬۰۰۰','۴۰۰٬۰۰۰','۴٬۳۰۰٬۰۰۰','۷٬۰۰۰٬۰۰۰'],
  expense: ['۸۰۰٬۰۰۰','۱٬۲۰۰٬۰۰۰','۹۰۰٬۰۰۰','۱۵۰٬۰۰۰','۷۰۰٬۰۰۰','۱٬۱۰۰٬۰۰۰'],
  discount: ['۵۰۰٬۰۰۰','۰','۱٬۲۰۰٬۰۰۰','۰','۳۰۰٬۰۰۰','۸۰۰٬۰۰۰'],
  finstatus: ['تسویه شده','بدهکار','اقساطی','تسویه شده','بدهکار','تسویه شده'],
  debt: ['۰','۲٬۰۰۰٬۰۰۰','۴٬۱۰۰٬۰۰۰','۰','۱٬۵۰۰٬۰۰۰','۰'],
  deposit: ['۱٬۰۰۰٬۰۰۰','۳٬۰۰۰٬۰۰۰','۲٬۰۰۰٬۰۰۰','۵۰۰٬۰۰۰','۱٬۲۰۰٬۰۰۰','۲٬۵۰۰٬۰۰۰'],
  payment: ['کارت‌خوان','نقدی','اقساط','کارت به کارت','کارت‌خوان','چک'],
  account: ['بانک ملت','صندوق','بانک سامان','بانک ملی','بانک ملت','بانک پاسارگاد'],
  doctor: ['دکتر مریم احمدی','دکتر رضا موسوی','دکتر نگار رستمی','دکتر سارا کریمی','دکتر امیر صادقی','دکتر مریم احمدی'],
  consultant: ['زهرا نیکو','مهسا رضوی','الهام داوری','علی شریفی','نازنین فلاح','زهرا نیکو'],
  salary: ['۱٬۵۷۵٬۰۰۰','۳٬۶۰۰٬۰۰۰','۳٬۶۹۰٬۰۰۰','۱٬۲۴۰٬۰۰۰','۱٬۶۸۷٬۵۰۰','۳٬۷۶۲٬۰۰۰'],
  overtime: ['۲ ساعت','—','۴ ساعت','۱ ساعت','—','۳ ساعت']
};

export default {
  name: 'ReportBuilder',
  components: { PatientAvatar },
  props: {
    permissions: { type: Array, default: () => [] },
    assistantRequest: { type: Object, default: null }
  },
  data() {
    const vals = {};
    FIELDS.forEach(f => { if (f.type === 'text' || f.type === 'compare') vals[f.id] = ''; if (f.type === 'select') vals[f.id] = f.options[0]; });
    const initialReportDate = defaultReportDate();
    return {
      JM, FIELDS, reportSources: REPORT_SOURCES, reportScope: 'appointments',
      filtersOpen: false,
      show: { name: true, family: true }, vals, multi: {}, range: { amount: { from: '', to: '' } },
      appointmentStatuses: ['وقت داده شد','آمد','کنسل شد','پاسخ نداد','پیگیری','انتقال داده شده'], comparators: defaultComparators(),
      // گزینه‌های واقعی از /api/report-builder/options خوانده می‌شوند.
      reportSourceOptions: [], reportSections: [], reportSubsections: [], reportWork: OPT.work.slice(),
      reportCustomerLevels: OPT.custseg.slice(), reportFinancialStatuses: OPT.finstatus.slice(),
      reportAreas: OPT.areas.slice(),
      reportExtras: OPT.extra.slice(),
      reportPaymentMethods: OPT.payment.slice(),
      reportPaymentAccounts: OPT.account.slice(),
      reportDoctors: OPT.doctor.slice(), reportConsultants: OPT.consultant.slice(),
      date: { from: null, to: null }, dateOpen: false, dateTarget: 'from', dateError: '',
      reportDate: initialReportDate, reportDateOpen: false, reportDateTarget: 'from', reportDateError: '',
      reportCalY: initialReportDate.from[0], reportCalM: initialReportDate.from[1], builtReportDate: null,
      calY: currentJalaliYear() - 30, calM: 1,
      pickerId: null, pickerSearch: '', rangeId: null,
      custom: [], removed: [], activePreset: null, editingPresetId: null,
      // شناسهٔ قالب شخصیِ در حال ویرایش — جدا از editingPresetId تا PUT همیشه همان ردیف را بزند نه POST تکراری.
      editingCustomId: null,
      editingSystemId: null,
      systemForks: {},
      boundCustomPresetId: null, dirtySavePromptDismissed: false, skipPresetSaveConfirm: false,
      newOpen: false, newName: '', confirm: null, presetSaving: false,
      shareableRoles: [], shareRoleIds: [],
      migratePrompt: null, migrateBusy: false, presetsLoading: false, presetError: '',
      busy: null, busyStep: '', timer: null,
      reportId: null, reportProgress: 0, reportError: '', resultRows: [], totalRows: 0,
      unsubscribeReport: null,
      pageMeta: { from: 0, to: 0 }, page: 1, pageSize: 10, reportTotals: {},
      assistantTitle: '', scrollToResults: false, sortDir: 'asc'
    };
  },
  computed: {
    groups() {
      const out = [];
      FIELDS.forEach(f => {
        let g = out.find(x => x.title === f.g);
        if (!g) { g = { title: f.g, fields: [] }; out.push(g); }
        g.fields.push(f);
      });
      return out;
    },
    canCreateReports() { return this.permissions.includes('reports.builder.create'); },
    canUseSavedReports() { return this.permissions.includes('reports.builder.saved'); },
    canExportReports() { return this.permissions.includes('reports.export'); },
    visiblePresets() {
      // بدون «ساخت گزارش جدید» فقط قالب‌های ذخیره‌شده روی سرور (که مدیر برای نقش ساخته) قابل اجراست.
      if (!this.canCreateReports) {
        return this.canUseSavedReports ? this.custom.filter(p => !p.localOnly) : [];
      }
      const forks = this.systemForks || {};
      const forkIds = new Set(Object.values(forks).map(String));
      const system = PRESETS
        .filter(p => this.removed.indexOf(p.id) === -1)
        .map(p => {
          const forkId = forks[String(p.id)];
          const fork = forkId ? this.custom.find(c => this.samePresetId(c.id, forkId)) : null;
          if (!fork) return p;
          return { ...p, fields: fork.fields, scope: fork.scope || p.scope, _forkId: fork.id };
        });
      const customs = this.custom.filter(p => !forkIds.has(String(p.id)));
      return system.concat(customs);
    },
    editingPreset() {
      if (!this.editingPresetId) return null;
      return this.visiblePresets.find(p => this.samePresetId(p.id, this.editingPresetId))
        || PRESETS.find(p => this.samePresetId(p.id, this.editingPresetId))
        || this.custom.find(p => this.samePresetId(p.id, this.editingPresetId))
        || null;
    },
    editingIsSystem() {
      return !!this.editingSystemId || (!!this.editingPreset && this.isSystemPreset(this.editingPreset) && !this.editingCustomId);
    },
    editingIsCustom() {
      return !!this.editingCustomId;
    },
    boundCustomPreset() {
      if (!this.boundCustomPresetId) return null;
      return this.custom.find(p => this.samePresetId(p.id, this.boundCustomPresetId)) || null;
    },
    editingCustomPreset() {
      if (!this.editingCustomId) return null;
      return this.custom.find(p => this.samePresetId(p.id, this.editingCustomId)) || null;
    },
    editingDisplayLabel() {
      // فقط وقتی آیکون ویرایش زده شده — انتخاب چیپ نباید نوار ذخیره را باز کند.
      if (!this.editingPresetId && !this.editingCustomId && !this.editingSystemId) return null;
      return this.editingCustomPreset?.label
        || this.editingPreset?.label
        || this.boundCustomPreset?.label
        || null;
    },
    isBoundCustomDirty() {
      const preset = this.boundCustomPreset;
      if (!preset) return false;
      return !this.presetMatchesCurrent(preset);
    },
    showDirtySavePrompt() {
      if (this.editingDisplayLabel) return false;
      return !!this.boundCustomPreset
        && this.isBoundCustomDirty
        && !this.dirtySavePromptDismissed
        && !this.newOpen;
    },
    saveActionLabel() {
      if (this.editingPresetId || this.editingCustomId || this.boundCustomPresetId) return 'ذخیره';
      return 'اضافه به گزارش‌ساز';
    },
    saveModalTitle() {
      if (this.editingIsCustom || this.editingSystemId) return 'ذخیره تغییرات قالب';
      return 'اضافه به گزارش‌ساز';
    },
    saveModalConfirmLabel() {
      if (this.editingIsCustom || this.editingSystemId) return 'ذخیره';
      return 'ذخیره قالب';
    },
    birthYears() {
      const years = [];
      for (let year = currentJalaliYear(); year >= 1250; year--) years.push(year);
      return years;
    },
    reportYears() {
      const years = [];
      for (let year = currentJalaliYear() + 1; year >= 1300; year--) years.push(year);
      return years;
    },
    cols() { return FIELDS.filter(f => this.show[f.id]).map(f => ({ key: f.id, label: f.label })); },
    canOpenPatientProfiles() { return this.permissions.includes('patients.view'); },
    patientIdentityColumnKey() {
      return ['name', 'family', 'fileNo', 'phone'].find(key => this.cols.some(column => column.key === key)) || null;
    },
    isPatientFileReport() { return this.reportScope === 'patients'; },
    pageCount() { return Math.max(1, Math.ceil(this.totalRows / this.pageSize)); },
    rows() {
      const offset = (this.page - 1) * this.pageSize;
      return this.resultRows.map((row, index) => ({
        no: pd(offset + index + 1),
        patient: row._patient || null,
        cells: this.cols.map(column => ({ key: column.key, value: row[column.key] ?? '—' }))
      }));
    },
    pageNums() {
      const out = [];
      for (let p = 1; p <= this.pageCount; p++) {
        if (p === 1 || p === this.pageCount || Math.abs(p - this.page) <= 1) out.push(p);
        else if (out[out.length - 1] !== '…') out.push('…');
      }
      return out;
    },
    pickerField() { return this.pickerId ? FIELDS.find(f => f.id === this.pickerId) : null; },
    rangeField() { return this.rangeId ? FIELDS.find(f => f.id === this.rangeId) : null; },
    rangeModel() {
      if (!this.range[this.rangeId]) this.range[this.rangeId] = { from: '', to: '' };
      return this.range[this.rangeId];
    },
    pickerOptions() {
      if (!this.pickerField) return [];
      const realOptions = {
        status: this.appointmentStatuses, areas: this.reportAreas, extra: this.reportExtras,
        payment: this.reportPaymentMethods, account: this.reportPaymentAccounts,
        doctor: this.reportDoctors, consultant: this.reportConsultants,
        source: this.reportSourceOptions, section2: this.reportSections, subsection: this.reportSubsections,
        work: this.reportWork, custseg: this.reportCustomerLevels, finstatus: this.reportFinancialStatuses,
      };
      const raw = realOptions[this.pickerField.id] || OPT[this.pickerField.id] || [];
      const q = this.pickerSearch.trim();
      return raw.map(o => (typeof o === 'string' ? { label: o, meta: '' } : o))
        .filter(o => !q || o.label.indexOf(q) > -1);
    },
    calCells() {
      const g = j2g(this.calY, this.calM, 1);
      const off = (new Date(g[0], g[1] - 1, g[2]).getDay() + 1) % 7;
      const sel = this.date[this.dateTarget];
      const cells = [];
      for (let i = 0; i < off; i++) cells.push({ day: 0, selected: false });
      for (let d = 1; d <= jDays(this.calY, this.calM); d++) {
        const value = this.dateValue([this.calY, this.calM, d]);
        const from = this.dateValue(this.date.from), to = this.dateValue(this.date.to);
        cells.push({
          day: d,
          selected: !!sel && sel[0] === this.calY && sel[1] === this.calM && sel[2] === d,
          inRange: !!from && !!to && value >= from && value <= to
        });
      }
      return cells;
    },
    reportCalCells() {
      const g = j2g(this.reportCalY, this.reportCalM, 1);
      const off = (new Date(g[0], g[1] - 1, g[2]).getDay() + 1) % 7;
      const selected = this.reportDate[this.reportDateTarget];
      const cells = [];
      for (let i = 0; i < off; i++) cells.push({ day: 0, selected: false, inRange: false });
      for (let day = 1; day <= jDays(this.reportCalY, this.reportCalM); day++) {
        const value = this.dateValue([this.reportCalY, this.reportCalM, day]);
        cells.push({ day, selected: !!selected && selected[0] === this.reportCalY && selected[1] === this.reportCalM && selected[2] === day, inRange: value >= this.dateValue(this.reportDate.from) && value <= this.dateValue(this.reportDate.to) });
      }
      return cells;
    }
  },
  methods: {
    applyAssistantRequest(request) {
      // گزارشی که دستیار ساخته: همان payload گزارش‌ساز با ستون‌ها و فیلترها.
      if (request?.filters && Array.isArray(request.columns)) {
        const filters = request.filters;
        const vals = {};
        FIELDS.forEach(field => { if (field.type === 'text' || field.type === 'compare') vals[field.id] = ''; if (field.type === 'select') vals[field.id] = field.options[0]; });
        const validDate = value => Array.isArray(value) && value.length === 3 ? value.map(Number) : null;
        this.reportScope = filters.scope === 'patients' ? 'patients' : 'appointments';
        this.show = Object.fromEntries(request.columns.filter(key => FIELDS.some(field => field.id === key)).map(key => [key, true]));
        this.vals = { ...vals, ...Object.fromEntries(Object.entries(filters.values || {}).filter(([key]) => key in vals)) };
        this.multi = { ...(filters.multi || {}) };
        this.range = { amount: { from: filters.range?.amount?.from || '', to: filters.range?.amount?.to || '' } };
        this.date = { from: validDate(filters.birthDate?.from), to: validDate(filters.birthDate?.to) };
        const from = validDate(filters.reportDate?.from), to = validDate(filters.reportDate?.to);
        if (from && to) { this.reportDate = { from, to }; this.reportCalY = from[0]; this.reportCalM = from[1]; }
        this.comparators = Object.fromEntries(Object.keys(defaultComparators()).map(key => [key, filters.comparators?.[key] || 'eq']));
        this.sortDir = filters.sort === 'desc' ? 'desc' : 'asc';
        this.activePreset = null;
        this.page = 1;
        this.pageSize = 25;
        this.assistantTitle = String(request.title || 'گزارش دستیار');
        // فیلترها جمع می‌شوند و صفحه مستقیم به نتیجه می‌رود؛ با «ویرایش فیلترها» دوباره باز می‌شوند.
        this.filtersOpen = false;
        this.scrollToResults = true;
        this.$nextTick(() => { this.revealResults(); this.buildReport(); });
        return;
      }
      if (!request?.doctor || !/^1[34]\d{2}-\d{2}-\d{2}$/.test(request.from || '') || !/^1[34]\d{2}-\d{2}-\d{2}$/.test(request.to || '')) return;
      const parts = value => value.split('-').map(Number);
      this.reportScope = 'patients';
      this.show = { name: true, family: true, fileNo: true };
      this.multi = { ...this.multi, doctor: [request.doctor] };
      this.reportDate = { from: parts(request.from), to: parts(request.to) };
      this.filtersOpen = true;
      this.$nextTick(() => this.buildReport());
    },
    pd,
    patientDisplayName(patient) {
      return [patient?.first_name, patient?.last_name].map(value => String(value || '').trim()).filter(Boolean).join(' ') || 'مشتری';
    },
    openPatientProfile(patient) {
      if (!this.canOpenPatientProfiles || !patient?.id || !patient?.file_number) return;
      const url = new URL(window.location.href);
      url.search = '';
      url.hash = '';
      url.searchParams.set('openPatientProfile', '1');
      url.searchParams.set('file_number', String(patient.file_number));
      window.open(url.toString(), '_blank', 'noopener,noreferrer');
    },
    reportSourceLabel(scope) { return this.reportSources.find(source => source.id === scope)?.label || 'نوبت‌دهی'; },
    async loadReportOptions() {
      try {
        const { data } = await axios.get('/api/report-builder/options');
        if (Array.isArray(data.sources) && data.sources.length) this.reportSources = data.sources;
        if (Array.isArray(data.appointment_statuses) && data.appointment_statuses.length) {
          this.appointmentStatuses = data.appointment_statuses;
        }
        if (Array.isArray(data.areas) && data.areas.length) this.reportAreas = data.areas;
        if (Array.isArray(data.extras) && data.extras.length) this.reportExtras = data.extras;
        const payment = await axios.get('/api/payment-options');
        if (Array.isArray(payment.data?.methods) && payment.data.methods.length) this.reportPaymentMethods = payment.data.methods;
        if (Array.isArray(payment.data?.accounts) && payment.data.accounts.length) this.reportPaymentAccounts = payment.data.accounts;
        if (Array.isArray(data.doctors) && data.doctors.length) this.reportDoctors = data.doctors;
        if (Array.isArray(data.consultants) && data.consultants.length) this.reportConsultants = data.consultants;
        if (Array.isArray(data.source_options)) this.reportSourceOptions = data.source_options;
        if (Array.isArray(data.sections)) this.reportSections = data.sections;
        if (Array.isArray(data.subsections)) this.reportSubsections = data.subsections;
        if (Array.isArray(data.work) && data.work.length) this.reportWork = data.work;
        if (Array.isArray(data.customer_levels) && data.customer_levels.length) this.reportCustomerLevels = data.customer_levels;
        if (Array.isArray(data.financial_statuses) && data.financial_statuses.length) this.reportFinancialStatuses = data.financial_statuses;
      } catch (error) {
        console.warn('گزینه‌های وضعیت گزارش‌ساز دریافت نشد؛ مقادیر استاندارد استفاده شد.', error);
      }
    },
    isPicker(f) { return ['multi', 'table', 'range', 'date'].indexOf(f.type) > -1; },
    toggleShow(id) { this.show = Object.assign({}, this.show, { [id]: !this.show[id] }); this.onFiltersMutated(); },
    selectAll() { const s = {}; FIELDS.forEach(f => { s[f.id] = true; }); this.show = s; this.onFiltersMutated(); },
    clearAll() { this.show = {}; this.onFiltersMutated(); },
    samePresetId(a, b) {
      if (a == null || b == null) return false;
      return String(a) === String(b);
    },
    isSystemPreset(p) {
      return !!p && SYSTEM_PRESET_IDS.has(p.id);
    },
    findCustomPreset(id) {
      if (id == null || id === '') return null;
      return this.custom.find(p => this.samePresetId(p.id, id)) || null;
    },
    presetFieldKey(fields = []) {
      return [...fields].map(String).sort().join('\0');
    },
    presetMatchesCurrent(preset) {
      if (!preset) return false;
      const currentFields = this.cols.map(c => c.key);
      const scope = preset.scope || 'appointments';
      return scope === this.reportScope
        && this.presetFieldKey(preset.fields) === this.presetFieldKey(currentFields);
    },
    bindCustomPreset(p) {
      if (p && !this.isSystemPreset(p)) {
        this.boundCustomPresetId = String(p.id);
        this.dirtySavePromptDismissed = false;
      } else {
        this.boundCustomPresetId = null;
        this.dirtySavePromptDismissed = false;
      }
    },
    clearEditingState() {
      this.editingPresetId = null;
      this.editingCustomId = null;
      this.editingSystemId = null;
      this.newOpen = false;
    },
    loadSystemForks() {
      try {
        const raw = JSON.parse(localStorage.getItem(SYSTEM_FORKS_KEY) || '{}');
        this.systemForks = raw && typeof raw === 'object' ? raw : {};
      } catch (_) { this.systemForks = {}; }
    },
    rememberSystemFork(systemId, customId) {
      if (!systemId || !customId) return;
      this.systemForks = { ...this.systemForks, [String(systemId)]: String(customId) };
      try { localStorage.setItem(SYSTEM_FORKS_KEY, JSON.stringify(this.systemForks)); } catch (_) {}
    },
    reconcileSystemForks() {
      const next = { ...(this.systemForks || {}) };
      PRESETS.forEach(sys => {
        const key = String(sys.id);
        if (next[key] && this.findCustomPreset(next[key])) return;
        const matches = this.custom.filter(c =>
          c.label === sys.label && (c.scope || 'appointments') === (sys.scope || 'appointments')
        );
        if (!matches.length) { delete next[key]; return; }
        next[key] = String(matches[matches.length - 1].id);
      });
      this.systemForks = next;
      try { localStorage.setItem(SYSTEM_FORKS_KEY, JSON.stringify(this.systemForks)); } catch (_) {}
    },
    findSystemFork(systemId) {
      const customId = this.systemForks[String(systemId)];
      return customId ? this.findCustomPreset(customId) : null;
    },
    isPresetChipActive(p) {
      if (!p) return false;
      if (this.samePresetId(this.activePreset, p.id) || this.samePresetId(this.editingPresetId, p.id)) return true;
      if (this.isSystemPreset(p)) {
        const forkId = this.systemForks[String(p.id)];
        if (forkId && (
          this.samePresetId(forkId, this.activePreset)
          || this.samePresetId(forkId, this.editingCustomId)
          || this.samePresetId(forkId, this.boundCustomPresetId)
        )) return true;
      }
      return false;
    },
    onFiltersMutated() {
      if (this.editingPresetId || this.boundCustomPresetId || this.editingSystemId) return;
      this.activePreset = null;
    },
    async applyPreset(p) {
      if (this.boundCustomPresetId && this.isBoundCustomDirty && !this.samePresetId(this.boundCustomPresetId, p.id) && !this.dirtySavePromptDismissed) {
        if (window.confirm('می‌خواهید این تغییرات ذخیره شود؟')) {
          const saved = await this.confirmDirtySave();
          if (!saved) return false;
        } else {
          this.dirtySavePromptDismissed = true;
        }
      }
      const show = {};
      p.fields.forEach(id => { show[id] = true; });
      this.show = show; this.activePreset = p.id; this.page = 1;
      this.reportScope = p.scope || 'appointments';
      this.bindCustomPreset(p);
      // ویرایش قالب نباید اشتراک‌گذاری نقش‌ها را پاک کند.
      this.shareRoleIds = Array.isArray(p.role_ids) ? [...p.role_ids] : [];
      return true;
    },
    enterEditForPreset(p) {
      if (!p) return;
      this.editingPresetId = p.id;
      this.filtersOpen = true;
      this.newName = p.label || '';
      if (this.isSystemPreset(p)) {
        this.editingCustomId = null;
        this.editingSystemId = String(p.id);
        this.boundCustomPresetId = null;
      } else {
        this.editingCustomId = String(p.id);
        this.editingSystemId = null;
        this.boundCustomPresetId = String(p.id);
      }
    },
    /** کلیک عادی روی چیپ: فقط اعمال فیلتر — ویرایش/جستجو باز نمی‌شود. */
    async selectPreset(p) {
      if (!p || !Array.isArray(p.fields) || !p.fields.length) return;
      if (this.isSystemPreset(p)) {
        const fork = this.findSystemFork(p.id);
        const target = fork || p;
        if ((await this.applyPreset(target)) === false) return;
        if (fork) this.activePreset = p.id;
        this.clearEditingState();
        this.filtersOpen = false;
        return;
      }
      if ((await this.applyPreset(p)) === false) return;
      this.clearEditingState();
      this.filtersOpen = false;
    },
    /** فقط آیکون ویرایش: باز کردن فیلترها + نوار ذخیره. */
    async startEditPreset(p) {
      if (!p || !Array.isArray(p.fields) || !p.fields.length) return;
      if (this.isSystemPreset(p)) {
        const fork = this.findSystemFork(p.id);
        if (fork) {
          if ((await this.applyPreset(fork)) === false) return;
          this.enterEditForPreset(fork);
          this.editingSystemId = String(p.id);
          this.editingPresetId = p.id;
          this.activePreset = p.id;
          return;
        }
        if ((await this.applyPreset(p)) === false) return;
        this.enterEditForPreset(p);
        return;
      }
      if ((await this.applyPreset(p)) === false) return;
      this.enterEditForPreset(p);
    },
    cancelEditPreset() {
      const custom = this.editingCustomPreset || this.boundCustomPreset;
      const systemId = this.editingSystemId;
      this.clearEditingState();
      this.filtersOpen = false;
      if (custom) {
        const show = {};
        custom.fields.forEach(id => { show[id] = true; });
        this.show = show;
        this.activePreset = custom.id;
        this.reportScope = custom.scope || 'appointments';
        this.boundCustomPresetId = String(custom.id);
        this.dirtySavePromptDismissed = true;
        return;
      }
      if (systemId) {
        const system = PRESETS.find(x => this.samePresetId(x.id, systemId));
        if (system) {
          const show = {};
          system.fields.forEach(id => { show[id] = true; });
          this.show = show;
          this.activePreset = system.id;
          this.reportScope = system.scope || 'appointments';
        }
      }
    },
    saveFromEditBar() {
      if (!this.cols.length || this.presetSaving) return;
      const customId = this.editingCustomId || this.boundCustomPresetId;
      if (customId) {
        const preset = this.findCustomPreset(customId);
        this.newName = (this.newName.trim() || preset?.label || 'قالب بدون نام');
        if (!window.confirm('می‌خواهید این تغییرات ذخیره شود؟')) return;
        this.updateCustomPresetInPlace(customId, this.newName);
        return;
      }
      if (this.editingSystemId) {
        const system = PRESETS.find(x => this.samePresetId(x.id, this.editingSystemId));
        this.newName = this.newName.trim() || system?.label || 'قالب بدون نام';
        if (!window.confirm('می‌خواهید این تغییرات ذخیره شود؟')) return;
        this.saveSystemPresetAsEditable(this.editingSystemId, this.newName);
        return;
      }
      this.openSaveModal();
    },
    async confirmDirtySave() {
      const customId = this.editingCustomId || this.boundCustomPresetId;
      if (customId) {
        const preset = this.findCustomPreset(customId);
        if (!preset || !this.cols.length || this.presetSaving) return false;
        this.newName = preset.label || '';
        return await this.updateCustomPresetInPlace(preset.id, this.newName);
      }
      if (this.editingSystemId) {
        const system = PRESETS.find(x => this.samePresetId(x.id, this.editingSystemId));
        this.newName = system?.label || this.newName || 'قالب بدون نام';
        return await this.saveSystemPresetAsEditable(this.editingSystemId, this.newName);
      }
      return false;
    },
    dismissDirtySave() { this.dirtySavePromptDismissed = true; },
    openSaveModal() {
      const customId = this.editingCustomId || this.boundCustomPresetId;
      if (customId) {
        const preset = this.findCustomPreset(customId);
        this.newName = this.newName.trim() || preset?.label || '';
        if (!window.confirm('می‌خواهید این تغییرات ذخیره شود؟')) return;
        this.updateCustomPresetInPlace(customId, this.newName);
        return;
      }
      if (this.editingSystemId) {
        const system = PRESETS.find(x => this.samePresetId(x.id, this.editingSystemId));
        this.newName = this.newName.trim() || system?.label || '';
        if (!window.confirm('می‌خواهید این تغییرات ذخیره شود؟')) return;
        this.saveSystemPresetAsEditable(this.editingSystemId, this.newName);
        return;
      }
      this.newName = '';
      this.newOpen = true;
    },
    closeSaveModal() { this.newOpen = false; },
    async saveSystemPresetAsEditable(systemId, nameOverride = null) {
      const fields = this.cols.map(c => c.key);
      if (!fields.length || this.presetsLoading || this.presetSaving) return false;
      const system = PRESETS.find(x => this.samePresetId(x.id, systemId));
      if (!system) return false;
      const existingFork = this.findSystemFork(systemId);
      if (existingFork) {
        this.editingCustomId = String(existingFork.id);
        this.boundCustomPresetId = String(existingFork.id);
        return await this.updateCustomPresetInPlace(existingFork.id, nameOverride || existingFork.label);
      }
      const name = String(nameOverride ?? this.newName).trim() || system.label || 'قالب بدون نام';
      this.presetSaving = true;
      try {
        const { data } = await axios.post('/api/report-builder/templates', {
          name, source: this.reportScope, columns: fields, role_ids: this.shareRoleIds,
        });
        const saved = this.normalizeServerPreset(data?.template || {});
        if (!saved.id || !saved.fields.length) throw new Error('invalid template');
        const without = this.custom.filter(x => !this.samePresetId(x.id, saved.id) && !(x.localOnly && x.label === saved.label && x.scope === saved.scope));
        this.custom = without.concat([saved]);
        this.rememberSystemFork(systemId, saved.id);
        this.activePreset = systemId;
        this.boundCustomPresetId = String(saved.id);
        this.editingPresetId = systemId;
        this.editingCustomId = String(saved.id);
        this.editingSystemId = String(systemId);
        this.dirtySavePromptDismissed = false;
        this.newOpen = false;
        this.newName = saved.label || name;
        return true;
      } catch (error) {
        console.warn('ذخیره نسخهٔ قابل‌ویرایش قالب آماده ناموفق بود.', error);
        window.alert(error.response?.data?.message || 'ذخیره قالب انجام نشد.');
        return false;
      } finally {
        this.presetSaving = false;
      }
    },
    normalizeServerPreset(template) {
      const fields = Array.isArray(template?.fields)
        ? template.fields
        : (Array.isArray(template?.columns) ? template.columns : []);
      const valid = knownFieldIds();
      const scope = REPORT_SOURCES.some(source => source.id === (template?.scope || template?.source))
        ? (template.scope || template.source)
        : 'appointments';
      return {
        id: String(template.id),
        role_ids: Array.isArray(template.role_ids) ? template.role_ids.map(Number) : [],
        label: String(template.label || template.name || 'قالب بدون نام').trim() || 'قالب بدون نام',
        scope,
        fields: fields.filter(id => valid.has(id)),
        creator_name: template.creator_name || '',
        created_at: template.created_at || null,
        custom: true,
      };
    },
    readLocalPresets() {
      try {
        const presets = JSON.parse(localStorage.getItem(LOCAL_PRESETS_KEY) || '[]');
        if (!Array.isArray(presets)) return [];
        const valid = knownFieldIds();
        return presets
          .filter(p => p && p.id && (p.label || p.name) && Array.isArray(p.fields))
          .map(p => ({
            id: String(p.id),
            label: String(p.label || p.name || 'قالب بدون نام').trim() || 'قالب بدون نام',
            scope: REPORT_SOURCES.some(source => source.id === p.scope) ? p.scope : 'appointments',
            fields: p.fields.filter(id => valid.has(id)),
            custom: true,
            localOnly: true,
          }))
          .filter(p => p.fields.length);
      } catch (_) {
        return [];
      }
    },
    async loadCustomPresets() {
      this.presetsLoading = true;
      this.presetError = '';
      try {
        const { data } = await axios.get('/api/report-builder/templates');
        const server = Array.isArray(data?.templates)
          ? data.templates.map(t => this.normalizeServerPreset(t)).filter(p => p.id && p.fields.length)
          : [];
        this.custom = server;
        this.reconcileSystemForks();
        await this.maybeMigrateLocalPresets(server);
      } catch (error) {
        console.warn('قالب‌های گزارش‌ساز از سرور خوانده نشد.', error);
        this.presetError = error.response?.data?.message || 'بارگذاری قالب‌ها انجام نشد.';
        // فقط اگر هنوز مهاجرت نشده، موقت از localStorage نشان بده.
        if (localStorage.getItem(LOCAL_PRESETS_MIGRATED_KEY) !== '1') {
          this.custom = this.readLocalPresets();
          this.reconcileSystemForks();
        }
      } finally {
        this.presetsLoading = false;
      }
    },
    mergeLocalPresetsIntoCustom(localPresets) {
      const seen = new Set(this.custom.map(p => `${p.label}|${p.scope}|${p.fields.join(',')}`));
      (localPresets || []).forEach(p => {
        const key = `${p.label}|${p.scope}|${p.fields.join(',')}`;
        if (!seen.has(key) && !this.custom.some(c => c.id === p.id)) {
          this.custom.push(p);
          seen.add(key);
        }
      });
    },
    async maybeMigrateLocalPresets(serverPresets = this.custom) {
      if (localStorage.getItem(LOCAL_PRESETS_MIGRATED_KEY) === '1') {
        localStorage.removeItem(LOCAL_PRESETS_KEY);
        return;
      }
      const local = this.readLocalPresets();
      if (!local.length) {
        localStorage.setItem(LOCAL_PRESETS_MIGRATED_KEY, '1');
        localStorage.removeItem(LOCAL_PRESETS_KEY);
        return;
      }
      const serverKeys = new Set((serverPresets || []).map(p => p.id));
      const fingerprints = new Set((serverPresets || []).map(p => `${p.label}|${p.scope}|${p.fields.join(',')}`));
      const pending = local.filter(p => !serverKeys.has(p.id) && !fingerprints.has(`${p.label}|${p.scope}|${p.fields.join(',')}`));
      if (!pending.length) {
        localStorage.setItem(LOCAL_PRESETS_MIGRATED_KEY, '1');
        localStorage.removeItem(LOCAL_PRESETS_KEY);
        return;
      }
      // در همین نشست دوباره نپرس؛ قالب‌های محلی را موقتاً کنار سرور نشان بده.
      if (sessionStorage.getItem('report-builder-migrate-skipped') === '1') {
        this.mergeLocalPresetsIntoCustom(pending);
        return;
      }
      this.migratePrompt = pending;
    },
    skipLocalMigrate() {
      sessionStorage.setItem('report-builder-migrate-skipped', '1');
      this.mergeLocalPresetsIntoCustom(this.migratePrompt || this.readLocalPresets());
      this.migratePrompt = null;
    },
    async confirmLocalMigrate() {
      if (this.migrateBusy || !this.migratePrompt?.length) return;
      this.migrateBusy = true;
      try {
        const { data } = await axios.post('/api/report-builder/templates/migrate', {
          templates: this.migratePrompt.map(p => ({
            client_key: String(p.id).slice(0, 64),
            name: p.label,
            source: p.scope,
            columns: p.fields,
          })),
        });
        this.custom = Array.isArray(data?.templates)
          ? data.templates.map(t => this.normalizeServerPreset(t)).filter(p => p.id && p.fields.length)
          : this.custom;
        localStorage.setItem(LOCAL_PRESETS_MIGRATED_KEY, '1');
        localStorage.removeItem(LOCAL_PRESETS_KEY);
        this.migratePrompt = null;
      } catch (error) {
        console.warn('مهاجرت قالب‌های محلی ناموفق بود.', error);
        window.alert(error.response?.data?.message || 'انتقال قالب‌ها به سرور انجام نشد.');
      } finally {
        this.migrateBusy = false;
      }
    },
    async updateCustomPresetInPlace(customId, nameOverride = null) {
      const fields = this.cols.map(c => c.key);
      if (!fields.length || this.presetsLoading || this.presetSaving) return false;
      const editing = this.findCustomPreset(customId);
      if (!editing) {
        window.alert('قالب شخصی برای به‌روزرسانی پیدا نشد.');
        return false;
      }
      const name = String(nameOverride ?? this.newName).trim() || editing.label || 'قالب بدون نام';
      this.presetSaving = true;
      try {
        if (editing.localOnly) {
          const updated = {
            ...editing,
            id: String(editing.id),
            label: name,
            scope: this.reportScope,
            fields,
            custom: true,
            localOnly: true,
          };
          this.custom = this.custom.map(x => (this.samePresetId(x.id, editing.id) ? updated : x));
          try {
            const remaining = this.readLocalPresets()
              .filter(x => !this.samePresetId(x.id, editing.id))
              .concat([updated]);
            localStorage.setItem(LOCAL_PRESETS_KEY, JSON.stringify(remaining));
          } catch (_) { /* ignore */ }
          this.activePreset = updated.id;
          this.boundCustomPresetId = String(updated.id);
          this.editingPresetId = updated.id;
          this.editingCustomId = String(updated.id);
          this.dirtySavePromptDismissed = false;
          this.newOpen = false;
          this.newName = updated.label || '';
          return true;
        }

        const { data } = await axios.put(`/api/report-builder/templates/${editing.id}`, {
          name,
          source: this.reportScope,
          columns: fields,
          role_ids: this.shareRoleIds,
        });
        const saved = this.normalizeServerPreset(data?.template || {});
        if (!saved.id || !saved.fields.length) throw new Error('invalid template');
        if (!this.samePresetId(saved.id, editing.id)) throw new Error('template id changed');
        this.custom = this.custom
          .filter(x => !this.samePresetId(x.id, saved.id) && !(x.localOnly && x.label === saved.label && x.scope === saved.scope))
          .concat([saved]);
        this.activePreset = saved.id;
        this.boundCustomPresetId = String(saved.id);
        this.editingPresetId = saved.id;
        this.editingCustomId = String(saved.id);
        this.dirtySavePromptDismissed = false;
        this.newOpen = false;
        this.newName = saved.label || '';
        return true;
      } catch (error) {
        console.warn('ذخیره تغییرات قالب گزارش‌ساز ناموفق بود.', error);
        window.alert(error.response?.data?.message || 'ذخیره تغییرات قالب انجام نشد.');
        return false;
      } finally {
        this.presetSaving = false;
      }
    },
    async savePreset() {
      const customId = this.editingCustomId || this.boundCustomPresetId;
      if (customId) return this.updateCustomPresetInPlace(customId, this.newName);
      if (this.editingSystemId) return this.saveSystemPresetAsEditable(this.editingSystemId, this.newName);
      const fields = this.cols.map(c => c.key);
      if (!fields.length || this.presetsLoading || this.presetSaving) return false;
      const name = this.newName.trim() || 'قالب بدون نام';
      this.skipPresetSaveConfirm = false;
      this.presetSaving = true;
      try {
        const { data } = await axios.post('/api/report-builder/templates', {
          name, source: this.reportScope, columns: fields, role_ids: this.shareRoleIds,
        });
        const saved = this.normalizeServerPreset(data?.template || {});
        if (!saved.id || !saved.fields.length) throw new Error('invalid template');
        const without = this.custom.filter(x => !this.samePresetId(x.id, saved.id) && !(x.localOnly && x.label === saved.label && x.scope === saved.scope));
        this.custom = without.concat([saved]);
        this.activePreset = saved.id;
        this.boundCustomPresetId = String(saved.id);
        this.editingPresetId = saved.id;
        this.editingCustomId = String(saved.id);
        this.editingSystemId = null;
        this.dirtySavePromptDismissed = false;
        this.newOpen = false;
        this.newName = saved.label || name;
        return true;
      } catch (error) {
        console.warn('ذخیره قالب گزارش‌ساز ناموفق بود.', error);
        window.alert(error.response?.data?.message || 'ذخیره قالب انجام نشد.');
        return false;
      } finally {
        this.presetSaving = false;
      }
    },
    askRemove(p) { this.confirm = p; },
    async removeConfirmed() {
      const target = this.confirm;
      if (!target) return;
      const id = target.id;
      if (SYSTEM_PRESET_IDS.has(id)) {
        if (this.removed.indexOf(id) === -1) this.removed.push(id);
        if (this.samePresetId(this.activePreset, id)) this.activePreset = null;
        if (this.samePresetId(this.editingPresetId, id) || this.samePresetId(this.editingCustomId, id)) this.clearEditingState();
        if (this.samePresetId(this.boundCustomPresetId, id)) this.boundCustomPresetId = null;
        this.confirm = null;
        return;
      }
      if (target.localOnly) {
        this.custom = this.custom.filter(x => !this.samePresetId(x.id, id));
        try {
          const remaining = this.readLocalPresets().filter(x => !this.samePresetId(x.id, id));
          if (remaining.length) localStorage.setItem(LOCAL_PRESETS_KEY, JSON.stringify(remaining));
          else localStorage.removeItem(LOCAL_PRESETS_KEY);
        } catch (_) { /* ignore */ }
        if (this.samePresetId(this.activePreset, id)) this.activePreset = null;
        if (this.samePresetId(this.editingPresetId, id) || this.samePresetId(this.editingCustomId, id)) this.clearEditingState();
        if (this.samePresetId(this.boundCustomPresetId, id)) this.boundCustomPresetId = null;
        this.confirm = null;
        return;
      }
      try {
        await axios.delete(`/api/report-builder/templates/${id}`);
        this.custom = this.custom.filter(x => !this.samePresetId(x.id, id));
        if (this.samePresetId(this.activePreset, id)) this.activePreset = null;
        if (this.samePresetId(this.editingPresetId, id) || this.samePresetId(this.editingCustomId, id)) this.clearEditingState();
        if (this.samePresetId(this.boundCustomPresetId, id)) this.boundCustomPresetId = null;
        this.confirm = null;
      } catch (error) {
        console.warn('حذف قالب گزارش‌ساز ناموفق بود.', error);
        window.alert(error.response?.data?.message || 'حذف قالب انجام نشد.');
      }
    },
    openField(f) {
      if (f.type === 'range') this.rangeId = f.id;
      else if (f.type === 'date') {
        this.dateOpen = true; this.dateTarget = 'from'; this.dateError = '';
        const initial = this.date.from || [currentJalaliYear() - 30, 1, 1];
        this.calY = initial[0]; this.calM = initial[1];
      }
      else { this.pickerId = f.id; this.pickerSearch = ''; }
    },
    isSelected(id, label) { return (this.multi[id] || []).indexOf(label) > -1; },
    toggleMulti(id, label) {
      const cur = (this.multi[id] || []).slice();
      const i = cur.indexOf(label);
      if (i > -1) cur.splice(i, 1); else cur.push(label);
      this.multi = Object.assign({}, this.multi, { [id]: cur });
    },
    selectedText(f) {
      if (f.type === 'multi' || f.type === 'table') {
        const sel = this.multi[f.id] || [];
        if (!sel.length) return { text: 'انتخاب کنید', muted: true };
        if (sel.length <= 2) return { text: sel.join('، '), muted: false };
        return { text: sel[0] + ' + ' + pd(sel.length - 1) + ' مورد دیگر', muted: false };
      }
      if (f.type === 'range') {
        const r = this.range[f.id] || { from: '', to: '' };
        if (!r.from && !r.to) return { text: 'از — تا', muted: true };
        return { text: 'از ' + pd(r.from || '۰') + ' تا ' + pd(r.to || '∞'), muted: false };
      }
      if (f.type === 'date') {
        if (!this.date.from && !this.date.to) return { text: 'از — تا', muted: true };
        return {
          text: (this.date.from ? this.fmt(this.date.from) : '…') + ' — ' + (this.date.to ? this.fmt(this.date.to) : '…'),
          muted: false
        };
      }
      return { text: '', muted: true };
    },
    fmt(d) { return d ? pd(d[0] + '/' + String(d[1]).padStart(2, '0') + '/' + String(d[2]).padStart(2, '0')) : '—'; },
    formatMoney(id) { const v = String(this.vals[id] || '').replace(/[۰-۹]/g, d => String(FA.indexOf(d))).replace(/[٬,\s]/g, ''); if (v && /^\d+(\.\d+)?$/.test(v)) this.vals[id] = Number(v).toLocaleString('en-US'); },
    formatRangeMoney(side) { const v = String(this.rangeModel[side] || '').replace(/[۰-۹]/g, d => String(FA.indexOf(d))).replace(/[٬,\s]/g, ''); if (v && /^\d+(\.\d+)?$/.test(v)) this.rangeModel[side] = Number(v).toLocaleString('en-US'); },
    dateValue(d) { return d ? d[0] * 10000 + d[1] * 100 + d[2] : 0; },
    shiftMonth(n) {
      let m = this.calM + n, y = this.calY;
      if (m < 1) { m = 12; y--; } else if (m > 12) { m = 1; y++; }
      this.calM = m; this.calY = y;
    },
    pickDay(d) {
      const picked = [this.calY, this.calM, d];
      this.dateError = '';
      if (this.dateTarget === 'from') {
        this.date = { from: picked, to: this.date.to && this.dateValue(this.date.to) >= this.dateValue(picked) ? this.date.to : null };
        this.dateTarget = 'to';
      } else if (this.date.from && this.dateValue(picked) < this.dateValue(this.date.from)) {
        this.date = { from: picked, to: this.date.from };
      } else {
        this.date = { from: this.date.from, to: picked };
      }
    },
    clearDateRange() {
      this.date = { from: null, to: null }; this.dateTarget = 'from'; this.dateError = '';
    },
    confirmDateRange() {
      if (this.date.from && this.date.to && this.dateValue(this.date.from) > this.dateValue(this.date.to)) {
        this.dateError = 'تاریخ شروع باید قبل از تاریخ پایان باشد.';
        return;
      }
      this.dateOpen = false;
    },
    openReportDate() {
      this.reportDateOpen = true; this.reportDateTarget = 'from'; this.reportDateError = '';
      this.reportCalY = this.reportDate.from[0]; this.reportCalM = this.reportDate.from[1];
    },
    selectReportDateTarget(target) {
      this.reportDateTarget = target;
      const selected = this.reportDate[target];
      if (selected) { this.reportCalY = selected[0]; this.reportCalM = selected[1]; }
    },
    shiftReportMonth(n) {
      let month = this.reportCalM + n, year = this.reportCalY;
      if (month < 1) { month = 12; year--; } else if (month > 12) { month = 1; year++; }
      this.reportCalM = month; this.reportCalY = year;
    },
    pickReportDay(day) {
      const picked = [this.reportCalY, this.reportCalM, day]; this.reportDateError = '';
      if (this.reportDateTarget === 'from') {
        this.reportDate = { from: picked, to: this.dateValue(this.reportDate.to) >= this.dateValue(picked) ? this.reportDate.to : null };
        this.reportDateTarget = 'to';
      } else if (this.dateValue(picked) < this.dateValue(this.reportDate.from)) {
        this.reportDate = { from: picked, to: this.reportDate.from };
      } else this.reportDate = { from: this.reportDate.from, to: picked };
    },
    confirmReportDate() {
      if (!this.reportDate.from || !this.reportDate.to) { this.reportDateError = 'تاریخ شروع و پایان گزارش هر دو الزامی هستند.'; return; }
      if (this.dateValue(this.reportDate.from) > this.dateValue(this.reportDate.to)) { this.reportDateError = 'تاریخ شروع باید قبل از تاریخ پایان باشد.'; return; }
      this.reportDateOpen = false;
    },
    async buildReport() {
      if (!this.cols.length || this.busy) return;
      if (!this.reportDate.from || !this.reportDate.to) { this.reportError = 'برای ایجاد گزارش، تاریخ شروع و پایان بازه گزارش را انتخاب کنید.'; this.openReportDate(); return; }
      clearTimeout(this.timer);
      this.busy = 'build'; this.busyStep = 'ارسال گزارش به صف پردازش…';
      this.reportProgress = 0; this.reportError = ''; this.resultRows = []; this.totalRows = 0; this.page = 1;
      this.builtReportDate = { from: [...this.reportDate.from], to: [...this.reportDate.to] };
      try {
        const { data } = await axios.post('/api/report-builder/reports', this.payload());
        this.reportId = data.report.id;
        this.unsubscribeReport?.();
        this.unsubscribeReport = subscribeReportProgress(this.reportId, report => this.handleRealtimeStatus(report));
        this.applyReportStatus(data.report);
        this.pollReport();
      } catch (error) {
        this.failReport(error.response?.data?.message || 'ایجاد گزارش ناموفق بود.');
      }
    },
    async pollReport() {
      if (!this.reportId || this.busy !== 'build') return;
      try {
        const { data } = await axios.get(`/api/report-builder/reports/${this.reportId}`);
        this.applyReportStatus(data.report);
        if (data.report.status === 'completed') {
          this.busy = null;
          this.unsubscribeReport?.(); this.unsubscribeReport = null;
          await this.loadReportRows();
          this.$emit('build', this.payload());
          return;
        }
        if (data.report.status === 'failed') {
          this.unsubscribeReport?.(); this.unsubscribeReport = null;
          this.failReport(data.report.error || 'ساخت گزارش ناموفق بود.');
          return;
        }
        this.timer = setTimeout(() => this.pollReport(), 2000);
      } catch (error) {
        this.failReport(error.response?.data?.message || 'دریافت وضعیت گزارش ناموفق بود.');
      }
    },
    async handleRealtimeStatus(report) {
      if (!report || report.id !== this.reportId || this.busy !== 'build') return;
      this.applyReportStatus(report);
      if (report.status === 'completed') {
        clearTimeout(this.timer);
        this.busy = null;
        this.unsubscribeReport?.(); this.unsubscribeReport = null;
        await this.loadReportRows();
        this.$emit('build', this.payload());
      } else if (report.status === 'failed') {
        this.unsubscribeReport?.(); this.unsubscribeReport = null;
        this.failReport(report.error || 'ساخت گزارش ناموفق بود.');
      }
    },
    applyReportStatus(report) {
      this.reportProgress = Number(report.progress || 0);
      this.busyStep = report.stage || 'در حال پردازش گزارش…';
      this.totalRows = Number(report.total_rows || 0);
    },
    failReport(message) {
      clearTimeout(this.timer);
      this.unsubscribeReport?.(); this.unsubscribeReport = null;
      this.busy = null; this.reportError = message; this.busyStep = '';
    },
    async loadReportRows() {
      if (!this.reportId) return;
      try {
        const { data } = await axios.get(`/api/report-builder/reports/${this.reportId}/rows`, {
          params: { page: this.page, per_page: this.pageSize }
        });
        this.resultRows = data.data || [];
        this.totalRows = Number(data.meta?.total || 0);
        this.pageMeta = { from: data.meta?.from || 0, to: data.meta?.to || 0 };
        // جمع ستون‌های مبلغی از سرور و روی همهٔ صفحه‌های گزارش است، نه فقط ردیف‌های همین صفحه.
        this.reportTotals = data.summary?.totals || { amount: Number(data.summary?.amount_total || 0) };
        if (this.scrollToResults) { this.scrollToResults = false; this.revealResults(); }
      } catch (error) {
        this.reportError = error.response?.data?.message || 'دریافت ردیف‌های گزارش ناموفق بود.';
      }
    },
    revealResults() {
      this.$nextTick(() => this.$refs.resultCard?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },
    editAssistantFilters() {
      this.filtersOpen = true;
      this.$nextTick(() => this.$el?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },
    formatReportTotal(value) { return Number(value || 0).toLocaleString('en-US'); },
    hasReportTotal(key) { return Object.prototype.hasOwnProperty.call(this.reportTotals || {}, key); },
    reportTotalLabel(key) {
      if (!this.hasReportTotal(key)) return '—';
      return this.formatReportTotal(this.reportTotals[key]);
    },
    goToPage(page) {
      const next = Math.min(this.pageCount, Math.max(1, Number(page) || 1));
      if (next === this.page) return;
      this.page = next; this.loadReportRows();
    },
    changePageSize() {
      this.page = 1; this.loadReportRows();
    },
    async exportExcel() {
      if (!this.reportId || !this.totalRows || this.busy) return;
      this.busy = 'export';
      this.busyStep = `دریافت همهٔ ${pd(this.totalRows)} ردیف گزارش…`;
      this.reportProgress = 0;
      this.reportError = '';
      try {
        const { data } = await axios.get(`/api/report-builder/reports/${this.reportId}/export`, {
          responseType: 'blob',
          onDownloadProgress: event => {
            if (event.total) this.reportProgress = Math.min(99, Math.round(event.loaded * 100 / event.total));
          }
        });
        const url = URL.createObjectURL(data);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'گزارش-کلینیک.xls';
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 2000);
        this.reportProgress = 100;
        this.$emit('export', this.payload());
      } catch (error) {
        let message = 'دریافت فایل گزارش ناموفق بود. دوباره تلاش کنید.';
        if (error.response?.data instanceof Blob) {
          try { message = JSON.parse(await error.response.data.text()).message || message; } catch (_) { /* Keep the fallback message. */ }
        }
        this.reportError = message;
      } finally {
        this.busy = null;
        this.busyStep = '';
      }
    },
    // ساختار فیلترها برای ارسال به API
    async loadShareableRoles() {
      try {
        const { data } = await axios.get('/api/settings');
        this.shareableRoles = Array.isArray(data?.roles) ? data.roles.map(role => ({ id: Number(role.id), name: role.name })) : [];
      } catch {
        this.shareableRoles = [];
      }
    },
    payload() {
      const template = this.boundCustomPresetId || (this.custom.find(p => this.samePresetId(p.id, this.activePreset)) || {}).id;
      return {
        template_id: template || null,
        columns: this.cols.map(c => c.key),
        filters: { scope: this.reportScope, values: this.vals, multi: this.multi, range: this.range, birthDate: this.date, reportDate: this.reportDate, comparators: this.comparators, sort: this.sortDir },
        pagination: { page: this.page, pageSize: this.pageSize }
      };
    }
  },
  watch: { assistantRequest: { handler(value) { this.applyAssistantRequest(value); }, deep: false } },
  mounted() {
    this.loadSystemForks();
    this.loadCustomPresets();
    this.loadReportOptions();
    if (this.canCreateReports) this.loadShareableRoles();
    this.applyAssistantRequest(this.assistantRequest);
  },
  beforeUnmount() { clearTimeout(this.timer); this.unsubscribeReport?.(); },
  beforeDestroy() { clearTimeout(this.timer); this.unsubscribeReport?.(); }
};
</script>

<style scoped>
.rb-compare{display:grid;grid-template-columns:108px minmax(0,1fr);gap:6px}.rb-compare-op{width:108px;height:38px;padding:0 4px;border:1px solid #CFE3DD;border-radius:9px;background:#F7FBFA;color:#0E6B5E;font:700 10px Vazir, sans-serif;text-align:center;cursor:pointer}.rb-compare-op:focus{outline:0;border-color:#0E6B5E;box-shadow:0 0 0 3px rgba(14,107,94,.12)}
.rb-total-row td{padding:13px 10px!important;border-top:2px solid #0E6B5E!important;background:#EAF6F3!important;color:#075A4F!important;font-weight:900!important}
.rb { direction: rtl; background: #F4F7F8; color: #1F2A37; padding: 18px 20px 60px;
  font-family: Vazirmatn, system-ui, sans-serif; }
.rb * { box-sizing: border-box; }
.rb-share-roles { margin-top: 10px; }
.rb-share-chip { cursor: pointer; display: inline-flex; align-items: center; gap: 5px; }
.rb-share-chip input { margin: 0; accent-color: #0E6B5E; }
.rb-share-chip--on { background: #E1F2EE !important; color: #0E6B5E !important; }
.rb-card { background: #fff; border-radius: 18px; box-shadow: 0 2px 12px rgba(20,45,60,.05); }
.rb-card--rel { position: relative; padding: 22px 26px 26px; }
.rb-mb { margin-bottom: 18px; overflow: hidden; }
.rb-push { margin-inline-start: auto; }
.rb-flex { flex: 1; text-align: center; }
.rb-nowrap { white-space: nowrap; }
.rb-builder-card { padding: 20px 26px 22px; }
.rb-builder-head { display: flex; align-items: center; gap: 18px; margin-bottom: 16px; }
.rb-report-range-card { padding: 18px 26px; display: flex; align-items: center; gap: 22px; }
.rb-report-range-copy { display: flex; align-items: center; gap: 12px; min-width: 280px; }
.rb-report-range-picker { max-width: 430px; margin-inline-start: auto; background: #F9FCFB; border-color: #CFE3DD; }
.rb-scope-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; padding: 16px 0 12px; border-bottom: 1px solid #EDF1F4; }
.rb-card--rel { scroll-margin-top: 96px; }
.rb-assistant-banner { display: flex; align-items: center; gap: 12px; margin: -4px 0 16px; padding: 12px 14px; border: 1px solid #CFE3DD; border-radius: 14px; background: linear-gradient(120deg, #EEF7F4, #F2F7FF); }
.rb-assistant-banner > span { display: grid; place-items: center; width: 34px; height: 34px; flex: none; border-radius: 11px; background: #0E6B5E; color: #fff; font-size: 16px; }
.rb-assistant-banner > div { display: grid; gap: 2px; flex: 1; min-width: 0; }
.rb-assistant-banner b { color: #0B3D36; font-size: 13px; }
.rb-assistant-banner small { color: #4F6F68; font-size: 11px; }
.rb-assistant-banner button { flex: none; height: 34px; padding: 0 14px; border: 1px solid #0E6B5E; border-radius: 10px; background: #fff; color: #0E6B5E; font: 800 12px Vazirmatn, system-ui, sans-serif; cursor: pointer; }
.rb-text-hint { margin: 2px 0 10px; color: #5B6B78; font-size: 11px; line-height: 1.9; }
.rb-scope-label { color: #16232F; font-size: 13px; font-weight: 800; white-space: nowrap; }
.rb-scope-select { width: min(100%, 240px); min-height: 42px; }
.rb-report-range-picker .rb-pickericon { margin-inline-start: auto; }
.rb-required { display: inline-block; margin-inline-start: 6px; padding: 2px 7px; border-radius: 999px; background: #FDECEA; color: #B7352A; font-size: 10px; vertical-align: middle; }
.rb-built-range { margin: -4px 0 16px; padding: 10px 14px; border: 1px solid #CFE3DD; border-radius: 11px; background: #F1F8F6; color: #315B54; font-size: 13px; }
.rb-built-range strong { color: #0E6B5E; }

.rb-head { display: flex; align-items: center; gap: 12px; padding: 20px 26px; cursor: pointer; user-select: none; }
.rb-icon { width: 34px; height: 34px; border-radius: 10px; background: #E8F3F0; color: #0E6B5E;
  display: flex; align-items: center; justify-content: center; font-size: 16px; }
.rb-title { font-size: 17px; font-weight: 700; color: #16232F; }
.rb-sub { font-size: 12.5px; color: #5A6675; }
.rb-headright { margin-inline-start: auto; display: flex; align-items: center; gap: 14px; }
.rb-badge { font-size: 12.5px; color: #0E6B5E; background: #E8F3F0; border-radius: 999px;
  padding: 5px 12px; font-weight: 600; white-space: nowrap; }
.rb-collapse { font-size: 13px; color: #6B7784; white-space: nowrap; }
.rb-body { border-top: 1px solid #EDF1F4; padding: 6px 26px 26px; }

.rb-secrow { display: flex; align-items: center; gap: 10px; padding: 18px 0 4px; flex-wrap: wrap; }
.rb-secrow--tight { padding: 0 0 14px; }
.rb-h2 { font-size: 15px; font-weight: 700; color: #16232F; }
.rb-line { height: 1px; flex: 1; background: #EDF1F4; }
.rb-hr { height: 1px; background: #EDF1F4; margin: 22px 0 20px; }

.rb-btn { display: flex; align-items: center; justify-content: center; gap: 8px; border-radius: 12px;
  padding: 11px 18px; font-size: 13.5px; font-weight: 600; cursor: pointer; white-space: nowrap;
  border: 1px solid transparent; }
.rb-btn--teal { background: #0E6B5E; color: #fff; }
.rb-btn--teal:hover { background: #0A5247; }
.rb-btn--dark { background: #2B3445; color: #fff; }
.rb-btn--dark:hover { background: #1E2734; }
.rb-btn--danger { background: #C0392B; color: #fff; }
.rb-btn--danger:hover { background: #A53023; }
.rb-btn--disabled { background: #AEBDC4; color: #fff; }
.rb-btn--ghost { color: #5A6675; border-color: #E3E9ED; font-size: 13px; padding: 9px 16px; }
.rb-btn--ghost:hover { background: #F3F6F8; }
.rb-btn--ghostTeal { color: #0E6B5E; border-color: #CFE3DD; font-size: 12.5px; padding: 6px 12px; border-radius: 9px; }
.rb-btn--ghostTeal:hover { background: #E8F3F0; }
.rb-btn--dashed { border: 1px dashed #B9CFC9; background: #F7FBFA; color: #0E6B5E; }
.rb-btn--dashed:hover { background: #EAF3F1; }
.rb-plus { font-size: 15px; }
.rb-dl { font-size: 14px; }
.rb-addrow { display: flex; justify-content: flex-end; margin-top: 24px; }

.rb-group { margin-top: 22px; }
.rb-grouphead { display: flex; align-items: center; gap: 10px; margin-bottom: 14px;
  font-size: 13.5px; font-weight: 700; color: #33414E; }
.rb-bar { width: 5px; height: 16px; border-radius: 3px; background: #0E6B5E; }
.rb-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(215px, 1fr)); gap: 16px; }
.rb-field { display: flex; flex-direction: column; gap: 7px; }
.rb-fieldhead { display: flex; align-items: center; gap: 8px; }
.rb-label { font-size: 12.5px; font-weight: 600; color: #46525F; }
.rb-showtoggle { margin-inline-start: auto; display: flex; align-items: center; gap: 5px;
  cursor: pointer; user-select: none; }
.rb-showtext { font-size: 11.5px; color: #5A6675; font-weight: 500; }
.rb-check { width: 16px; height: 16px; border-radius: 5px; border: 1.5px solid #D2DBE2;
  background: #fff; flex: none; }
.rb-check--on { background: #0E6B5E; border-color: #0E6B5E; color: #fff; font-size: 10px;
  display: flex; align-items: center; justify-content: center; }

.rb-input { width: 100%; height: 44px; border: 1px solid #E3E9ED; border-radius: 11px; background: #fff;
  padding: 0 14px; font-size: 13.5px; color: #1F2A37; outline: none; font-family: inherit; }
.rb-input:focus { border-color: #0E6B5E; box-shadow: 0 0 0 3px rgba(14,107,94,.08); }
.rb-input--sm { height: 40px; border-radius: 10px; font-size: 13px; padding: 0 12px; }
.rb-input--center { text-align: center; height: 42px; border-radius: 10px; }
.rb-input::placeholder { color: #A6B1BC; }
.rb-select { appearance: none; cursor: pointer; padding: 0 12px; }

.rb-picker { width: 100%; min-height: 44px; border: 1px solid #E3E9ED; border-radius: 11px; background: #fff;
  padding: 0 12px; display: flex; align-items: center; gap: 8px; cursor: pointer; }
.rb-picker:hover { border-color: #BFD6D0; background: #FBFDFC; }
.rb-pickertext { font-size: 13px; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rb-date-summary { min-width: 0; display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; }
.rb-date-summary span { display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; }
.rb-date-summary small { color: #7C8894; font-size: 10px; font-weight: 600; }
.rb-date-summary i { width: 12px; height: 1px; background: #D2DBE2; }
.rb-picker-clear { width: 22px; height: 22px; margin-inline-start: auto; padding: 0; border: 0; border-radius: 7px;
  background: #FDECEA; color: #C0392B; font-family: inherit; font-size: 16px; line-height: 1; cursor: pointer; }
.rb-picker-clear:hover { background: #F9D8D4; }
.rb-muted { color: #A6B1BC; }
.rb-pickericon { color: #A6B1BC; font-size: 11px; }
.rb-pickertext + .rb-pickericon { margin-inline-start: auto; }
.rb-display { width: 100%; min-height: 44px; border: 1px dashed #DCE4E9; border-radius: 11px;
  background: #F8FAFB; padding: 10px 12px; display: flex; align-items: center; gap: 8px;
  font-size: 12px; color: #5A6675; }
.rb-dim { margin-inline-start: auto; color: #B6C0C9; font-size: 11px; }

.rb-builder-actions { margin-inline-start: auto; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.rb-builder-actions .rb-push { margin-inline-start: 0; }
.rb-editing-chip { display: flex; align-items: center; gap: 8px; max-width: min(100%, 280px);
  padding: 7px 10px; border: 1px solid #CFE3DD; border-radius: 11px; background: #EAF6F3;
  color: #0E6B5E; font-size: 12px; font-weight: 700; }
.rb-editing-chip > span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rb-editing-cancel { appearance: none; border: 0; background: #fff; color: #5A6675; border-radius: 8px;
  padding: 4px 8px; font: 700 11px inherit; cursor: pointer; }
.rb-editing-cancel:hover { color: #C0392B; background: #FDECEA; }
.rb-update-note { padding: 10px 12px; border-radius: 11px; background: #F1F8F6; border: 1px solid #CFE3DD;
  color: #315B54; font-size: 12px; line-height: 1.8; }
.rb-presets { display: flex; flex-wrap: wrap; gap: 10px; }
.rb-preset { display: flex; align-items: center; gap: 9px; border: 1px solid #E3E9ED; background: #fff;
  color: #46525F; border-radius: 12px; padding: 11px 16px; cursor: pointer; font-size: 13.5px;
  font-weight: 600; white-space: nowrap; }
.rb-preset:hover { border-color: #0E6B5E; }
.rb-preset--on { background: #E8F3F0; color: #0E6B5E; border-color: #0E6B5E; }
.rb-presetcount { font-size: 11px; opacity: .7; }
.rb-presetedit { appearance: none; display: inline-grid; place-items: center; width: 28px; height: 28px;
  margin-inline-start: 2px; padding: 0; border: 0; border-radius: 8px; background: transparent;
  color: #7A8A96; cursor: pointer; }
.rb-presetedit:hover { background: #EAF6F3; color: #0E6B5E; }
.rb-presetedit:focus-visible { outline: 2px solid #0E6B5E; outline-offset: 1px; }
.rb-preset--dirty { border-style: dashed; }
.rb-dirty-prompt { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
  margin: 0 0 12px; padding: 10px 12px; border: 1px solid #CFE3DD; border-radius: 12px; background: #F4FAF8;
  color: #315B54; font-size: 13px; font-weight: 700; }
.rb-dirty-actions { display: flex; align-items: center; gap: 8px; }
.rb-dirty-yes, .rb-dirty-no { appearance: none; min-height: 32px; padding: 0 12px; border-radius: 9px;
  font: 800 12px inherit; cursor: pointer; }
.rb-dirty-yes { border: 0; background: #0E6B5E; color: #fff; }
.rb-dirty-yes:hover { background: #0a564b; }
.rb-dirty-no { border: 1px solid #D5DEE4; background: #fff; color: #5A6675; }
.rb-dirty-no:hover { background: #F3F6F8; }
.rb-editing-save { appearance: none; border: 0; border-radius: 8px; background: #0E6B5E; color: #fff;
  padding: 5px 11px; font: 800 11px inherit; cursor: pointer; white-space: nowrap; }
.rb-editing-save:hover { background: #0a564b; }
.rb-editing-save:disabled { opacity: .55; cursor: not-allowed; }
.rb-presetx { color: #B6C0C9; font-size: 12px; }
.rb-presetx:hover { color: #C0392B; }

.rb-reporthead { display: flex; align-items: center; gap: 12px; margin-bottom: 18px; flex-wrap: wrap; }
.rb-tablewrap { max-height: min(520px, 58vh); overflow: auto; overscroll-behavior: contain;
  scrollbar-gutter: stable; border: 1px solid #EDF1F4; border-radius: 14px; }
.rb-table { width: 100%; border-collapse: collapse; font-size: 12.5px; white-space: nowrap; }
.rb-table th { background: #F7FAFB; padding: 13px 14px; text-align: right; font-weight: 700;
  color: #33414E; border-bottom: 1px solid #EDF1F4; position: sticky; top: 0; z-index: 2; }
.rb-thnum { color: #5A6675 !important; }
.rb-table td { padding: 12px 14px; color: #2B3845; border-bottom: 1px solid #F2F5F7; }
.rb-tdnum { color: #9AA6B1 !important; }
.rb-table tbody tr:hover { background: #FAFCFD; }
/* ردیف «جمع کل» پایین جدول ثابت می‌ماند و با اسکرول جابه‌جا نمی‌شود؛ خط بالای آن
   سایه است چون حاشیهٔ جدولِ collapse همراه سلول sticky نمی‌ماند. */
.rb-table tfoot .rb-total-row td { position: sticky; bottom: 0; z-index: 3; border-top: 0 !important; box-shadow: inset 0 2px 0 #0E6B5E, 0 -6px 14px rgba(15, 23, 42, .06); }
.rb-patient-link{appearance:none;display:inline-flex;align-items:center;gap:9px;min-height:36px;padding:0;border:0;background:transparent;color:#0f6b5e;font:inherit;font-weight:800;cursor:pointer;text-align:right}.rb-patient-link>span{border-bottom:1px dashed transparent}.rb-patient-link>small{color:#94a3b8;font-size:11px;transition:.15s}.rb-patient-link:not(:disabled):hover>span{border-bottom-color:#0f6b5e}.rb-patient-link:not(:disabled):hover>small{color:#0f6b5e;transform:translate(-1px,-1px)}.rb-patient-link.is-disabled{color:#2B3845;cursor:default}.rb-patient-link:focus-visible{outline:2px solid #0E6B5E;outline-offset:4px;border-radius:8px}
.rb-empty { border: 1px dashed #DCE4E9; border-radius: 14px; padding: 54px; text-align: center;
  color: #5A6675; font-size: 13.5px; }

.rb-pager { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 14px; }
.rb-pagesize { display: flex; align-items: center; gap: 7px; }
.rb-minisel { height: 34px; border: 1px solid #E3E9ED; border-radius: 9px; padding: 0 10px;
  font-size: 12.5px; color: #1F2A37; outline: none; cursor: pointer; font-family: inherit; }
.rb-pagenums { margin-inline-start: auto; display: flex; align-items: center; gap: 6px; }
.rb-pg { min-width: 34px; height: 34px; padding: 0 9px; border-radius: 9px; border: 1px solid #E3E9ED;
  background: #fff; color: #46525F; display: flex; align-items: center; justify-content: center;
  cursor: pointer; font-size: 12.5px; font-weight: 600; }
.rb-pg:hover { background: #F3F6F8; }
.rb-pg--on { background: #0E6B5E; border-color: #0E6B5E; color: #fff; }
.rb-pg--gap { border-color: transparent; cursor: default; background: transparent; }

.rb-overlay { position: absolute; inset: 0; background: rgba(255,255,255,.82); backdrop-filter: blur(3px);
  border-radius: 18px; display: flex; flex-direction: column; align-items: center; justify-content: center;
  gap: 16px; z-index: 20; animation: rb-fade .2s ease; }
.rb-loader { position: relative; width: 66px; height: 66px; }
.rb-loader-track { position: absolute; inset: 0; border-radius: 50%; border: 3px solid #E4EFEC; }
.rb-loader-arc { position: absolute; inset: 0; border-radius: 50%; border: 3px solid transparent;
  border-top-color: #0E6B5E; border-inline-end-color: #0E6B5E;
  animation: rb-spin .9s cubic-bezier(.5,.1,.4,.9) infinite; }
.rb-loader-dot { position: absolute; inset: 16px; border-radius: 50%; background: #0E6B5E;
  animation: rb-pulse 1.4s ease-in-out infinite; }
.rb-loadertext { display: flex; flex-direction: column; align-items: center; gap: 7px; }
.rb-loadertitle { font-size: 14px; font-weight: 700; color: #16232F; }
.rb-progress { width: 190px; height: 4px; border-radius: 4px; background: #E8EFF1; overflow: hidden; }
.rb-progress-fill { height: 100%; border-radius: 4px; transition: width .35s ease;
  background: linear-gradient(90deg,#0E6B5E,#3FAF95); }
.rb-progress-number { color: #0E6B5E; font-size: 12px; font-weight: 800; }
.rb-report-error { margin-bottom: 16px; padding: 12px 14px; border: 1px solid #fecaca; border-radius: 11px;
  background: #fff1f2; color: #b91c1c; font-size: 13px; font-weight: 600; }
.rb-spin { width: 14px; height: 14px; border-radius: 50%; border: 2px solid rgba(255,255,255,.35);
  border-top-color: #fff; animation: rb-spin .7s linear infinite; }

.rb-scrim { position: fixed; inset: 0; z-index: 50; background: rgba(18,30,40,.36); display: flex; align-items: center;
  justify-content: center; z-index: 50; padding: 24px; }
.rb-scrim--top { z-index: 60; }
.rb-modal { background: #fff; border-radius: 18px; box-shadow: 0 24px 60px rgba(10,25,35,.25);
  overflow: hidden; max-width: 100%; animation: rb-fade .15s ease; }
.rb-modal--list { width: 440px; max-height: 78vh; display: flex; flex-direction: column; }
.rb-modal--sm { width: 400px; }
.rb-modal--xs { width: 330px; }
.rb-modal--confirm { width: 340px; padding: 22px; display: flex; flex-direction: column;
  align-items: center; gap: 12px; text-align: center; }
.rb-modalhead { padding: 16px 20px; border-bottom: 1px solid #EDF1F4; display: flex; align-items: center; gap: 10px; }
.rb-modaltitle { font-size: 14.5px; font-weight: 700; color: #16232F; }
.rb-x { margin-inline-start: auto; color: #5A6675; cursor: pointer; font-size: 15px; }
.rb-modalsearch { padding: 14px 20px 6px; }
.rb-modalpad { padding: 18px; display: flex; flex-direction: column; gap: 14px; }
.rb-modalfoot { padding: 10px 16px; border-top: 1px solid #EDF1F4; display: flex; align-items: center; gap: 6px; }
.rb-modalactions { display: flex; gap: 6px; padding: 0 14px 14px; }
.rb-modalactions.rb-full { padding: 0; width: 100%; margin-top: 6px; }
.rb-modal--list .rb-modalfoot .rb-btn,
.rb-modalactions .rb-btn { padding: 7px 12px; font-size: 11px; }
.rb-tablelegend { display: flex; padding: 10px 20px 6px; font-size: 11.5px; color: #5A6675; font-weight: 600; }
.rb-optlist { overflow: auto; padding: 4px 12px 12px; flex: 1; }
.rb-opt { display: flex; align-items: center; gap: 7px; padding: 7px 8px; min-height: 30px; border-bottom: 1px dashed #DCE5E2; border-radius: 6px; cursor: pointer; }
.rb-opt:last-child { border-bottom: 0; }
.rb-opt:hover { background: #F5F9F8; }
.rb-optlabel { font-size: 11.5px; color: #2B3845; font-weight: 500; }
.rb-optmeta { margin-inline-start: auto; font-size: 10.5px; color: #7C8894; }
.rb-tworow { padding: 18px; display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.rb-tworow label, .rb-stack { display: flex; flex-direction: column; gap: 6px; }
.rb-minilabel { font-size: 12px; color: #46525F; font-weight: 600; }
.rb-summary { background: #F7FAFB; border: 1px solid #EDF1F4; border-radius: 12px; padding: 12px 14px;
  display: flex; flex-direction: column; gap: 8px; }
.rb-chips { display: flex; flex-wrap: wrap; gap: 6px; max-height: 110px; overflow: auto; }
.rb-chip { font-size: 11.5px; background: #E8F3F0; color: #0E6B5E; border-radius: 8px; padding: 5px 9px;
  font-weight: 600; white-space: nowrap; }
.rb-warn { width: 46px; height: 46px; border-radius: 14px; background: #FDECEA; color: #C0392B;
  display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 700; }
.rb-loose { line-height: 1.8; }

.rb-tabs { display: flex; gap: 8px; padding: 14px 18px 0; }
.rb-tab { flex: 1; text-align: center; border-radius: 10px; padding: 9px; font-size: 12.5px;
  font-weight: 600; cursor: pointer; background: #F5F8F9; color: #6B7784; }
.rb-tab--on { background: #E8F3F0; color: #0E6B5E; }
.rb-calhead { display: flex; align-items: center; gap: 10px; padding: 16px 18px 8px; }
.rb-cal-selects { flex: 1; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.rb-cal-selects label { display: flex; align-items: center; gap: 6px; }
.rb-cal-selects label > span { color: #6B7784; font-size: 10.5px; font-weight: 600; }
.rb-cal-select { min-width: 0; flex: 1; height: 34px; padding: 0 8px; border: 1px solid #E3E9ED;
  border-radius: 9px; background: #fff; color: #1F2A37; font-family: inherit; font-size: 12px; outline: none; }
.rb-cal-select:focus { border-color: #0E6B5E; box-shadow: 0 0 0 2px rgba(14,107,94,.08); }
.rb-navbtn { width: 30px; height: 30px; border-radius: 9px; border: 1px solid #E9EEF1; display: flex;
  align-items: center; justify-content: center; cursor: pointer; color: #5A6675; }
.rb-navbtn:hover { background: #F3F6F8; }
.rb-cal { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; padding: 2px 18px 16px; }
.rb-cal--dow { padding: 0 18px; text-align: center; font-size: 11px; color: #5A6675; font-weight: 600; }
.rb-day { height: 34px; display: flex; align-items: center; justify-content: center; border-radius: 9px;
  font-size: 12.5px; cursor: pointer; color: #2B3845; font-weight: 500; }
.rb-day:hover { background: #EAF3F1; }
.rb-day--on { background: #0E6B5E; color: #fff; font-weight: 700; }
.rb-day--range:not(.rb-day--on) { background: #E8F3F0; color: #0E6B5E; }
.rb-day--void { cursor: default; }
.rb-day--void:hover { background: transparent; }
.rb-date-error { margin: -5px 18px 14px; color: #B91C1C; font-size: 11.5px; font-weight: 700; }

@media (max-width: 700px) {
  .rb-builder-card { padding: 16px; }
  .rb-builder-head { align-items: stretch; flex-direction: column; }
  .rb-builder-actions { margin-inline-start: 0; width: 100%; }
  .rb-builder-actions .rb-btn { width: 100%; }
  .rb-editing-chip { max-width: none; width: 100%; }
  .rb-builder-head .rb-push { margin-inline-start: 0; }
  .rb-report-range-card { padding: 16px; align-items: stretch; flex-direction: column; gap: 14px; }
  .rb-report-range-copy { min-width: 0; }
  .rb-report-range-picker { max-width: none; margin-inline-start: 0; }
  .rb-report-range-picker .rb-date-summary { flex: 1; justify-content: space-between; }
}

@keyframes rb-spin { to { transform: rotate(360deg); } }
@keyframes rb-bar { 0% { transform: translateX(100%); } 100% { transform: translateX(-260%); } }
@keyframes rb-pulse { 0%,100% { opacity: .25; transform: scale(.82); } 50% { opacity: 1; transform: scale(1); } }
@keyframes rb-fade { from { opacity: 0; } to { opacity: 1; } }
</style>

<style>
/* ReportBuilder dark mode — charcoal */
html body.dark .rb,
html #app.dark .rb {
  background: #121316 !important;
  color: #e8eaed !important;
}
html body.dark .rb .rb-card,
html body.dark .rb .rb-modal,
html body.dark .rb .rb-summary,
html body.dark .rb .rb-empty,
html body.dark .rb .rb-overlay,
html #app.dark .rb .rb-card,
html #app.dark .rb .rb-modal,
html #app.dark .rb .rb-summary,
html #app.dark .rb .rb-empty,
html #app.dark .rb .rb-overlay {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 12px 28px rgba(0,0,0,.35) !important;
}
html body.dark .rb .rb-title,
html body.dark .rb .rb-h2,
html body.dark .rb .rb-modaltitle,
html body.dark .rb .rb-loadertitle,
html body.dark .rb .rb-grouphead,
html body.dark .rb .rb-scope-label,
html body.dark .rb .rb-assistant-banner b,
html #app.dark .rb .rb-title,
html #app.dark .rb .rb-h2,
html #app.dark .rb .rb-modaltitle,
html #app.dark .rb .rb-loadertitle,
html #app.dark .rb .rb-grouphead,
html #app.dark .rb .rb-scope-label,
html #app.dark .rb .rb-assistant-banner b {
  color: #f1f3f4 !important;
}
html body.dark .rb .rb-sub,
html body.dark .rb .rb-muted,
html body.dark .rb .rb-dim,
html body.dark .rb .rb-collapse,
html body.dark .rb .rb-text-hint,
html body.dark .rb .rb-label,
html body.dark .rb .rb-showtext,
html body.dark .rb .rb-assistant-banner small,
html body.dark .rb .rb-empty,
html #app.dark .rb .rb-sub,
html #app.dark .rb .rb-muted,
html #app.dark .rb .rb-dim,
html #app.dark .rb .rb-collapse,
html #app.dark .rb .rb-text-hint,
html #app.dark .rb .rb-label,
html #app.dark .rb .rb-showtext,
html #app.dark .rb .rb-assistant-banner small,
html #app.dark .rb .rb-empty {
  color: #9aa0a6 !important;
}
html body.dark .rb .rb-body,
html body.dark .rb .rb-scope-row,
html body.dark .rb .rb-modalhead,
html body.dark .rb .rb-modalfoot,
html body.dark .rb .rb-line,
html body.dark .rb .rb-hr,
html #app.dark .rb .rb-body,
html #app.dark .rb .rb-scope-row,
html #app.dark .rb .rb-modalhead,
html #app.dark .rb .rb-modalfoot,
html #app.dark .rb .rb-line,
html #app.dark .rb .rb-hr {
  border-color: #2c3038 !important;
  background-color: transparent !important;
}
html body.dark .rb .rb-line,
html body.dark .rb .rb-hr,
html #app.dark .rb .rb-line,
html #app.dark .rb .rb-hr {
  background: #2c3038 !important;
}
html body.dark .rb .rb-icon,
html body.dark .rb .rb-badge,
html body.dark .rb .rb-chip,
html body.dark .rb .rb-built-range,
html body.dark .rb .rb-assistant-banner,
html body.dark .rb .rb-display,
html body.dark .rb .rb-report-range-picker,
html #app.dark .rb .rb-icon,
html #app.dark .rb .rb-badge,
html #app.dark .rb .rb-chip,
html #app.dark .rb .rb-built-range,
html #app.dark .rb .rb-assistant-banner,
html #app.dark .rb .rb-display,
html #app.dark .rb .rb-report-range-picker {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .rb .rb-built-range strong,
html body.dark .rb .rb-badge,
html body.dark .rb .rb-chip,
html body.dark .rb .rb-icon,
html #app.dark .rb .rb-built-range strong,
html #app.dark .rb .rb-badge,
html #app.dark .rb .rb-chip,
html #app.dark .rb .rb-icon {
  color: #4f8cff !important;
}
html body.dark .rb .rb-required,
html #app.dark .rb .rb-required {
  background: #3a2426 !important;
  color: #f5a8a0 !important;
}
html body.dark .rb .rb-report-error,
html #app.dark .rb .rb-report-error {
  background: #3a2426 !important;
  border-color: #6b3a3a !important;
  color: #f5a8a0 !important;
}
html body.dark .rb .rb-input,
html body.dark .rb .rb-select,
html body.dark .rb .rb-compare-op,
html body.dark .rb .rb-picker,
html body.dark .rb .rb-minisel,
html body.dark .rb .rb-cal-select,
html body.dark .rb .rb-modalsearch input,
html body.dark .rb input,
html body.dark .rb select,
html body.dark .rb textarea,
html #app.dark .rb .rb-input,
html #app.dark .rb .rb-select,
html #app.dark .rb .rb-compare-op,
html #app.dark .rb .rb-picker,
html #app.dark .rb .rb-minisel,
html #app.dark .rb .rb-cal-select,
html #app.dark .rb .rb-modalsearch input,
html #app.dark .rb .rb-input,
html #app.dark .rb input,
html #app.dark .rb select,
html #app.dark .rb textarea {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  box-shadow: none !important;
  -webkit-text-fill-color: #f1f3f4 !important;
}
html body.dark .rb .rb-picker:hover,
html body.dark .rb .rb-btn--ghost:hover,
html body.dark .rb .rb-btn--ghostTeal:hover,
html body.dark .rb .rb-btn--dashed:hover,
html body.dark .rb .rb-navbtn:hover,
html body.dark .rb .rb-pg:hover,
html body.dark .rb .rb-opt:hover,
html body.dark .rb .rb-day:hover,
html #app.dark .rb .rb-picker:hover,
html #app.dark .rb .rb-btn--ghost:hover,
html #app.dark .rb .rb-btn--ghostTeal:hover,
html #app.dark .rb .rb-btn--dashed:hover,
html #app.dark .rb .rb-navbtn:hover,
html #app.dark .rb .rb-pg:hover,
html #app.dark .rb .rb-opt:hover,
html #app.dark .rb .rb-day:hover {
  background: #2a2f3a !important;
  border-color: #5b6472 !important;
}
html body.dark .rb .rb-btn--ghost,
html body.dark .rb .rb-btn--ghostTeal,
html body.dark .rb .rb-btn--dashed,
html body.dark .rb .rb-navbtn,
html body.dark .rb .rb-pg,
html body.dark .rb .rb-tab,
html body.dark .rb .rb-x,
html body.dark .rb .rb-picker-clear,
html body.dark .rb .rb-preset,
html #app.dark .rb .rb-btn--ghost,
html #app.dark .rb .rb-btn--ghostTeal,
html #app.dark .rb .rb-btn--dashed,
html #app.dark .rb .rb-navbtn,
html #app.dark .rb .rb-pg,
html #app.dark .rb .rb-tab,
html #app.dark .rb .rb-x,
html #app.dark .rb .rb-picker-clear,
html #app.dark .rb .rb-preset {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .rb .rb-preset--on,
html body.dark .rb .rb-pg--on,
html body.dark .rb .rb-tab--on,
html body.dark .rb .rb-day--on,
html body.dark .rb .rb-day--range:not(.rb-day--on),
html body.dark .rb .rb-check--on,
html body.dark .rb .rb-editing-chip,
html #app.dark .rb .rb-preset--on,
html #app.dark .rb .rb-pg--on,
html #app.dark .rb .rb-tab--on,
html #app.dark .rb .rb-day--on,
html #app.dark .rb .rb-day--range:not(.rb-day--on),
html #app.dark .rb .rb-check--on,
html #app.dark .rb .rb-editing-chip {
  background: #2a3a52 !important;
  border-color: #4f8cff !important;
  color: #93c5fd !important;
}
html body.dark .rb .rb-update-note,
html #app.dark .rb .rb-update-note {
  background: #1e2430 !important;
  border-color: #3a3f4a !important;
  color: #c5cad3 !important;
}
html body.dark .rb .rb-editing-cancel,
html #app.dark .rb .rb-editing-cancel {
  background: #121417 !important;
  color: #c5cad3 !important;
}
html body.dark .rb .rb-check,
html #app.dark .rb .rb-check {
  background: #121417 !important;
  border-color: #3a3f4a !important;
}
html body.dark .rb .rb-tablewrap,
html #app.dark .rb .rb-tablewrap {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
}
html body.dark .rb .rb-table th,
html #app.dark .rb .rb-table th {
  background: #22252d !important;
  color: #c5cad3 !important;
  border-color: #2c3038 !important;
}
html body.dark .rb .rb-table td,
html #app.dark .rb .rb-table td {
  background: #1a1c22 !important;
  color: #e8eaed !important;
  border-color: #2c3038 !important;
}
html body.dark .rb .rb-table tbody tr:hover,
html body.dark .rb .rb-table tbody tr:hover td,
html #app.dark .rb .rb-table tbody tr:hover,
html #app.dark .rb .rb-table tbody tr:hover td {
  background: #22252d !important;
}
html body.dark .rb .rb-total-row td,
html #app.dark .rb .rb-total-row td {
  background: #1e2a28 !important;
  border-top-color: #3d6b5f !important;
  color: #86efac !important;
}
html body.dark .rb .rb-pager,
html body.dark .rb .rb-pagesize,
html body.dark .rb .rb-pagenums,
html #app.dark .rb .rb-pager,
html #app.dark .rb .rb-pagesize,
html #app.dark .rb .rb-pagenums {
  color: #9aa0a6 !important;
}
html body.dark .rb .rb-scrim,
html #app.dark .rb .rb-scrim {
  background: rgba(0,0,0,.62) !important;
}
html body.dark .rb .rb-opt,
html body.dark .rb .rb-optlist,
html #app.dark .rb .rb-opt,
html #app.dark .rb .rb-optlist {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .rb .rb-optmeta,
html #app.dark .rb .rb-optmeta {
  color: #9aa0a6 !important;
}
html body.dark .rb .rb-warn,
html #app.dark .rb .rb-warn {
  background: #3a2426 !important;
  color: #f5a8a0 !important;
}
html body.dark .rb .rb-patient-link,
html #app.dark .rb .rb-patient-link {
  color: #4f8cff !important;
}
html body.dark .rb .rb-progress,
html body.dark .rb .rb-loader-track,
html #app.dark .rb .rb-progress,
html #app.dark .rb .rb-loader-track {
  background: #2c3038 !important;
}
html body.dark .rb .rb-progress-fill,
html #app.dark .rb .rb-progress-fill {
  background: #4f8cff !important;
}
</style>
