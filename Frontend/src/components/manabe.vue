<template>
  <div class="manabe-container">
    <!-- تب‌ها -->
    <div class="tabs">
      <button :class="{ active: activeTab === 'doctor' }" @click="activeTab = 'doctor'">پزشک</button>
      <button :class="{ active: activeTab === 'staff' }" @click="activeTab = 'staff'">پرسنل</button>
      <button :class="{ active: activeTab === 'offices' }" @click="activeTab = 'offices'">مطب‌ها</button>
      <button :class="{ active: activeTab === 'channels' }" @click="activeTab = 'channels'">کانال‌ها</button>
    </div>

    <!-- تب پزشک -->
    <div v-if="activeTab === 'doctor'" class="tab-content doctor-content">
      <div class="doctor-table-heading">
        <h2>مدیریت پزشکان</h2>
        <p>ردیف‌های این فهرست موجودیت پزشک در منابع هستند (نوبت‌دهی و پورسانت). حساب ورود جدا در تنظیمات ← تعریف کاربر ساخته می‌شود؛ در صورت نیاز همان کاربر را از لیست زیر به ردیف وصل کنید.</p>
      </div>
      <table>
        <thead>
          <tr>
            <th>عکس</th>
            <th>نام</th>
            <th>مطب</th>
            <th>تنظیمات حقوق و پرسنل</th>
            <th>قالب گزارش شخصی</th>
            <th>روزهای حضور</th>
            <th>حذف / اضافه</th>
          </tr>
        </thead>
        <tbody>
  <tr v-for="(row, index) in doctorRows" :key="index" :data-resource-key="`doctor-${row.id}`" :class="{ 'resource-row--highlight': highlightedResourceKey === `doctor-${row.id}` }">
    <td class="resource-photo-cell" data-label="عکس">
      <label class="resource-avatar">
        <img v-if="resourceAvatar(row)" :src="resourceAvatar(row)" alt="" />
        <span v-else>{{ resourceInitial(row) }}</span>
        <input type="file" accept="image/*" @change="uploadResourcePhoto('doctor', row, index, $event)" />
      </label>
    </td>

    <td data-label="نام پزشک">
      <input
        v-if="!row.user_id"
        v-model.trim="row.name"
        class="resource-name-input"
        type="text"
        placeholder="نام پزشک"
      >
      <select v-model="row.user_id" class="resource-user-select" @change="syncResourceUser(row, 'doctor')">
        <option value="">{{ row.name && !row.user_id ? 'اتصال به حساب ورود (اختیاری)' : 'انتخاب پزشک از رول پزشک' }}</option>
        <option v-for="user in doctorUserOptions" :key="user.id" :value="user.id">
          {{ user.user }}
        </option>
        <option v-if="!doctorUserOptions.length" value="" disabled>کاربری با رول پزشک پیدا نشد</option>
      </select>
      <small v-if="row.name && row.user_id" class="legacy-resource-name">نام منابع: {{ row.name }}</small>
    </td>

    <td data-label="مطب">
      <select v-model="row.office_id" class="resource-user-select" title="مطب متصل به این پزشک">
        <option value="">بدون مطب</option>
        <option v-for="office in namedOffices" :key="office.id" :value="office.id">{{ office.name }}</option>
        <option v-if="!namedOffices.length" value="" disabled>ابتدا در تب مطب‌ها تعریف کنید</option>
      </select>
    </td>

    <td class="doctor-settings-cell" data-label="تنظیمات حقوق و پرسنل">
      <button type="button" class="doctor-settings-btn" @click="openDoctorSettings(index)">
        <span class="doctor-settings-icon">٪</span>
        <span>
          <strong>تنظیمات حقوق و خدمات</strong>
          <small>{{ doctorSettingsSummary(row) }}</small>
        </span>
        <b>{{ resourcePercentBadge(row) }}</b>
      </button>
    </td>

    <td class="report-template-cell" data-label="قالب گزارش شخصی">
      <button
        type="button"
        class="report-template-btn"
        :disabled="!row.id"
        :title="row.id ? 'تنظیم ستون‌های گزارش شخصی' : 'ابتدا پزشک را ذخیره کنید'"
        @click="openReportTemplate('doctor', index)"
      >
        تنظیم ستون‌ها
      </button>
    </td>

    <!-- روزهای کاری -->
    <td class="days-cell" data-label="روزهای حضور">

      <label
        v-for="day in weekDays"
        :key="day"
        class="day-check"
        :class="{ selected: row.available_days.includes(day) }"
      >
        <input
          type="checkbox"
          :value="day"
          v-model="row.available_days"
        />
        {{ day }}
      </label>

    </td>

    <td class="actions-cell" data-label="عملیات">
      <button v-if="index === doctorRows.length - 1" class="btn-add" type="button" title="اضافه کردن پزشک" @click="addDoctorRow">
        <span>+</span><small>اضافه</small>
      </button>

      <button 
        class="btn-remove" 
        type="button"
        title="حذف پزشک"
        @click="removeDoctorRow(index)" 
        v-if="doctorRows.length > 1"
      >
        <span>−</span><small>حذف</small>
      </button>
    </td>

  </tr>
</tbody>
      </table>
      <div class="doctor-table-toolbar">
        <span :class="{ dirty: doctorsDirty, success: doctorsSaveMessage && !doctorsSaveError, error: doctorsSaveError }">
          {{ doctorsSaveMessage || (doctorsDirty ? 'تغییرات ذخیره‌نشده دارید.' : 'اطلاعات پزشکان به‌روز است.') }}
        </span>
        <button type="button" :disabled="savingDoctors || !doctorsDirty" @click="saveDoctorsManually">
          {{ savingDoctors ? 'در حال ذخیره...' : 'ذخیره تغییرات پزشکان' }}
        </button>
      </div>
    </div>

    <div
      v-if="activeDoctorIndex !== null && activeDoctor"
      class="resource-modal-backdrop"
      @click.self="closeDoctorSettings"
    >
      <section class="doctor-settings-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-settings-title">
        <header class="doctor-settings-modal-head">
          <div>
            <span class="modal-eyebrow">تنظیمات پزشک</span>
            <h3 id="doctor-settings-title">مطب، بخش‌ها و پورسانت {{ activeDoctor.name || 'پزشک' }}</h3>
            <p>هر پزشک به حساب/نام خودش، یک مطب نام‌دار، و بخش‌های خدمات وصل می‌شود؛ حقوق و پورسانت هم همین‌جاست.</p>
          </div>
          <button type="button" class="resource-modal-close" aria-label="بستن" @click="closeDoctorSettings">×</button>
        </header>

        <div class="doctor-settings-modal-body">
          <section class="doctor-link-panel">
            <div class="modal-section-title">
              <div>
                <h4>اتصال پزشک</h4>
                <small>پزشک (این ردیف) + مطب نام‌دار + بخش‌های خدمات زیر.</small>
              </div>
            </div>
            <div class="doctor-link-fields">
              <label class="doctor-link-field">
                <span>پزشک</span>
                <strong>{{ activeDoctor.name || 'بدون نام' }}</strong>
              </label>
              <label class="doctor-link-field">
                <span>مطب</span>
                <select v-model="activeDoctor.office_id" class="resource-user-select" title="مطب متصل به این پزشک">
                  <option value="">بدون مطب</option>
                  <option v-for="office in namedOffices" :key="office.id" :value="office.id">{{ office.name }}</option>
                  <option v-if="!namedOffices.length" value="" disabled>ابتدا در تب مطب‌ها تعریف کنید</option>
                </select>
              </label>
              <label class="doctor-link-field">
                <span>بخش‌های خدمات</span>
                <strong>{{ doctorServiceSummary(activeDoctor) }}</strong>
              </label>
            </div>
          </section>

          <section class="doctor-services-panel">
            <div class="modal-section-title doctor-services-head">
              <div>
                <h4>بخش‌ها و خدمات قابل ارائه</h4>
                <small v-if="doctorServicesAllSelected(activeDoctor)">همهٔ خدمات فعال است؛ تیک هر بخش یا زیربخشی را که این پزشک انجام نمی‌دهد بردارید.</small>
                <small v-else>{{ doctorSelectedServiceCount(activeDoctor).toLocaleString('fa-IR') }} از {{ doctorServiceNodeCount.toLocaleString('fa-IR') }} بخش و زیربخش فعال است.</small>
              </div>
              <div v-if="doctorServiceGroups.length" class="doctor-services-tools">
                <input v-if="doctorServiceNodeCount > 8" v-model.trim="doctorServiceSearch" type="search" class="doctor-services-search" placeholder="جست‌وجوی خدمت...">
                <button type="button" class="doctor-services-all-btn" :disabled="doctorServicesAllSelected(activeDoctor)" @click="selectAllDoctorServices(activeDoctor)">انتخاب همه</button>
              </div>
            </div>
            <p v-if="doctorServiceHint" class="doctor-services-hint" role="status">{{ doctorServiceHint }}</p>
            <div v-if="doctorServiceGroups.length" class="doctor-services-groups">
              <article
                v-for="group in visibleDoctorServiceGroups"
                :key="group.root.id"
                class="doctor-service-group"
                :class="`is-${doctorServiceNodeState(activeDoctor, group.root)}`"
              >
                <label class="doctor-service-group-head">
                  <input
                    type="checkbox"
                    :checked="doctorServiceNodeState(activeDoctor, group.root) === 'checked'"
                    :indeterminate.prop="doctorServiceNodeState(activeDoctor, group.root) === 'partial'"
                    @change="toggleDoctorServiceNode(activeDoctor, group.root, $event)"
                  >
                  <span class="service-option-check" aria-hidden="true"></span>
                  <strong :title="group.root.name">{{ group.root.name || 'بدون نام' }}</strong>
                  <small v-if="group.items.length">{{ doctorServiceGroupCount(activeDoctor, group).toLocaleString('fa-IR') }} از {{ group.items.length.toLocaleString('fa-IR') }}</small>
                </label>
                <div v-if="group.items.length" class="doctor-service-children">
                  <label
                    v-for="item in group.items"
                    :key="item.id"
                    class="doctor-service-child"
                    :class="`is-${doctorServiceNodeState(activeDoctor, item)}`"
                    :style="{ '--service-depth': Math.min(item.level - 2, 4) }"
                  >
                    <input
                      type="checkbox"
                      :checked="doctorServiceNodeState(activeDoctor, item) === 'checked'"
                      :indeterminate.prop="doctorServiceNodeState(activeDoctor, item) === 'partial'"
                      @change="toggleDoctorServiceNode(activeDoctor, item, $event)"
                    >
                    <span class="service-option-check" aria-hidden="true"></span>
                    <span class="doctor-service-child-name" :title="item.name">{{ item.name || 'بدون نام' }}</span>
                  </label>
                </div>
              </article>
              <div v-if="!visibleDoctorServiceGroups.length" class="doctor-services-empty">خدمتی با این نام پیدا نشد.</div>
            </div>
            <div v-else class="doctor-services-empty">ابتدا گروه‌بندی خدمات را در بخش انبار ثبت کنید.</div>
          </section>

          <CommissionRules v-model="doctorRows[activeDoctorIndex]" />
        </div>

        <footer class="doctor-settings-modal-actions">
          <span>تغییرات به‌صورت خودکار ذخیره می‌شوند.</span>
          <button type="button" :disabled="savingDoctors" @click="saveDoctorSettingsAndClose">
            {{ savingDoctors ? 'در حال ذخیره...' : 'تأیید و ذخیره' }}
          </button>
        </footer>
      </section>
    </div>

<!-- تب پرسنل -->
    <div v-if="activeTab === 'staff'" class="tab-content resource-content staff-content">
      <div class="doctor-table-heading">
        <h2>مدیریت پرسنل</h2>
        <p>ردیف‌های این فهرست موجودیت پرسنل/منشی در منابع هستند (مشاور نوبت و پورسانت). حساب ورود جدا در تنظیمات ← تعریف کاربر است؛ در صورت نیاز همان کاربر را از لیست زیر وصل کنید.</p>
      </div>
      <table>
        <thead><tr><th>عکس</th><th>نام</th><th>تنظیمات حقوق و پرسنل</th><th>قالب گزارش شخصی</th><th>حذف / اضافه</th></tr></thead>
        <tbody>
          <tr v-for="(row, index) in staffRows" :key="row._staffKey" :data-resource-key="`staff-${row.id}`" :class="{ 'resource-row--highlight': highlightedResourceKey === `staff-${row.id}` }">
            <td class="resource-photo-cell" data-label="عکس">
              <label class="resource-avatar">
                <img v-if="resourceAvatar(row)" :src="resourceAvatar(row)" alt="" />
                <span v-else>{{ resourceInitial(row) }}</span>
                <input type="file" accept="image/*" @change="uploadResourcePhoto('staff', row, index, $event)" />
              </label>
            </td>
            <td data-label="نام پرسنل">
              <input
                v-if="!row.user_id"
                v-model.trim="row.name"
                class="resource-name-input"
                type="text"
                placeholder="نام پرسنل"
              >
              <select v-model="row.user_id" class="resource-user-select" @change="syncResourceUser(row, 'staff')">
                <option value="">{{ row.name && !row.user_id ? 'اتصال به حساب ورود (اختیاری)' : 'انتخاب کاربر برای پرسنل' }}</option>
                <option v-for="user in staffUserOptions" :key="user.id" :value="user.id">{{ user.user }}</option>
                <option v-if="!staffUserOptions.length" value="" disabled>کاربر غیر پزشک و غیر مدیر کل پیدا نشد</option>
              </select>
              <small v-if="row.name && row.user_id" class="legacy-resource-name">نام منابع: {{ row.name }}</small>
            </td>
            <td class="doctor-settings-cell" data-label="تنظیمات حقوق و پرسنل">
              <button type="button" class="doctor-settings-btn" @click="openStaffSettings(index)">
                <span class="doctor-settings-icon">٪</span>
                <span><strong>تنظیمات حقوق و پورسانت</strong><small>{{ staffSettingsSummary(row) }}</small></span>
                <b>{{ resourcePercentBadge(row) }}</b>
              </button>
            </td>
            <td class="report-template-cell" data-label="قالب گزارش شخصی">
              <button
                type="button"
                class="report-template-btn"
                :disabled="!row.id"
                :title="row.id ? 'تنظیم ستون‌های گزارش شخصی' : 'ابتدا پرسنل را ذخیره کنید'"
                @click="openReportTemplate('staff', index)"
              >
                تنظیم ستون‌ها
              </button>
            </td>
            <td class="actions-cell" data-label="عملیات">
              <button v-if="index === staffRows.length - 1" class="btn-add" type="button" title="اضافه کردن پرسنل" @click="addStaffRow"><span>+</span><small>اضافه</small></button>
              <button v-if="staffRows.length > 1" class="btn-remove" type="button" title="حذف پرسنل" @click="removeStaffRow(index)"><span>−</span><small>حذف</small></button>
            </td>
          </tr>
        </tbody>
      </table>
      <div class="doctor-table-toolbar">
        <span role="status" :class="{ error: staffSaveError, success: staffSaveMessage && !staffSaveError }">{{ savingStaff ? 'در حال ذخیره...' : staffSaveMessage }}</span>
        <button type="button" :disabled="savingStaff" @click="autoSaveStaff">{{ savingStaff ? 'در حال ذخیره...' : 'ذخیره پرسنل' }}</button>
      </div>
    </div>

    <div v-if="activeStaffIndex !== null && activeStaff" class="resource-modal-backdrop" @click.self="closeStaffSettings">
      <section class="doctor-settings-modal" role="dialog" aria-modal="true" aria-labelledby="staff-settings-title">
        <header class="doctor-settings-modal-head">
          <div><span class="modal-eyebrow">تنظیمات پرسنل</span><h3 id="staff-settings-title">حقوق و پورسانت {{ activeStaff.name || 'پرسنل' }}</h3><p>حقوق ثابت، نرخ حضور، درصد پایه، نوع مشتری، کسر مواد و پاداش پلکانی را اینجا مدیریت کنید.</p></div>
          <button type="button" class="resource-modal-close" title="بستن" aria-label="بستن" @click="closeStaffSettings">×</button>
        </header>
        <div class="doctor-settings-modal-body">
          <CommissionRules v-model="staffRows[activeStaffIndex]" />
        </div>
        <footer class="doctor-settings-modal-actions"><span role="status">{{ staffSaveError ? staffSaveMessage : 'تغییرات به‌صورت خودکار ذخیره می‌شوند.' }}</span><button type="button" :disabled="savingStaff" @click="closeStaffSettings">{{ savingStaff ? 'در حال ذخیره...' : 'تأیید و بستن' }}</button></footer>
      </section>
    </div>

    <div v-if="activeReportTemplate && reportTemplateResource" class="resource-modal-backdrop" @click.self="closeReportTemplate">
      <section class="doctor-settings-modal report-template-modal" role="dialog" aria-modal="true" aria-labelledby="report-template-title">
        <header class="doctor-settings-modal-head">
          <div>
            <span class="modal-eyebrow">قالب گزارش شخصی</span>
            <h3 id="report-template-title">ستون‌های گزارش {{ reportTemplateResource.name || (activeReportTemplate.type === 'doctor' ? 'پزشک' : 'پرسنل') }}</h3>
            <p>ستون‌ها، ترتیب، پیش‌فرض و اعمال چندنفره را از اینجا مدیریت کنید.</p>
          </div>
          <button type="button" class="resource-modal-close" aria-label="بستن" @click="closeReportTemplate">×</button>
        </header>
        <div class="doctor-settings-modal-body">
          <PersonalReportColumns
            :key="`${activeReportTemplate.type}-${reportTemplateResource.id}`"
            start-open
            :resource-type="activeReportTemplate.type"
            :resource-id="Number(reportTemplateResource.id)"
            :resource-name="reportTemplateResource.name"
            :current-columns="reportTemplateResource.personal_report_columns || []"
            @saved="onReportTemplateSaved"
          />
        </div>
        <footer class="doctor-settings-modal-actions">
          <span>پس از ذخیره قالب می‌توانید ببندید.</span>
          <button type="button" @click="closeReportTemplate">بستن</button>
        </footer>
      </section>
    </div>

    <!-- تب کانال‌ها -->
    <div v-if="activeTab === 'offices'" class="tab-content resource-content offices-content">
      <div class="doctor-table-heading">
        <h2>مدیریت مطب‌ها</h2>
        <p>اتاق‌ها / مطب‌های فیزیکی کلینیک را با نام تعریف کنید؛ سپس در تب پزشک هر پزشک را به بخش‌های خدمات و یک مطب وصل کنید.</p>
      </div>
      <table>
        <thead><tr><th>نام مطب</th><th>حذف / اضافه</th></tr></thead>
        <tbody>
          <tr v-for="(row, index) in officeRows" :key="row.id || `office-${index}`">
            <td data-label="نام مطب">
              <input v-model.trim="row.name" class="resource-name-input" type="text" placeholder="مثلاً مطب ۱ یا اتاق لیزر">
            </td>
            <td class="actions-cell" data-label="عملیات">
              <button v-if="index === officeRows.length - 1" class="btn-add" type="button" title="اضافه کردن مطب" @click="addOfficeRow"><span>+</span><small>اضافه</small></button>
              <button v-if="officeRows.length > 1" class="btn-remove" type="button" title="حذف مطب" @click="requestOfficeRemoval(index)"><span>−</span><small>حذف</small></button>
            </td>
          </tr>
        </tbody>
      </table>
      <div class="doctor-table-toolbar">
        <span :class="{ dirty: officesDirty, success: officesSaveMessage && !officesSaveError, error: officesSaveError }">
          {{ officesSaveMessage || (officesDirty ? 'تغییرات ذخیره‌نشده دارید.' : 'فهرست مطب‌ها به‌روز است.') }}
        </span>
        <button type="button" :disabled="savingOffices || !officesDirty" @click="saveOfficesManually">
          {{ savingOffices ? 'در حال ذخیره...' : 'ذخیره مطب‌ها' }}
        </button>
      </div>
    </div>

    <div v-if="pendingOfficeRemoval" class="resource-modal-backdrop channel-delete-backdrop" @click.self="cancelOfficeRemoval">
      <section class="channel-delete-modal" role="alertdialog" aria-modal="true" aria-labelledby="office-delete-title" aria-describedby="office-delete-description">
        <div class="channel-delete-icon">!</div>
        <span class="modal-eyebrow">حذف مطب</span>
        <h3 id="office-delete-title">از حذف مطمئن هستید؟</h3>
        <p id="office-delete-description">مطب <b>«{{ pendingOfficeRemoval.office.name || 'بدون نام' }}»</b> حذف می‌شود. پزشکان متصل فقط از این مطب جدا می‌شوند و حذف نمی‌شوند.</p>
        <div class="channel-delete-actions">
          <button type="button" class="channel-delete-cancel" @click="cancelOfficeRemoval">انصراف</button>
          <button type="button" class="channel-delete-confirm" @click="confirmOfficeRemoval">بله، حذف کن</button>
        </div>
      </section>
    </div>

    <div v-if="activeTab === 'channels'" class="tab-content resource-content channels-content">
      <div class="doctor-table-heading"><h2>مدیریت کانال‌ها</h2><p>کانال‌های تبلیغاتی و آیکون نمایشی آن‌ها را مدیریت کنید.</p></div>
      <table>
        <thead><tr><th>آیکون</th><th>نام کانال</th><th>تنظیمات</th><th>حذف / اضافه</th></tr></thead>
        <tbody>
          <tr v-for="(row, index) in channelRows" :key="row.id || index">
            <td data-label="آیکون"><span class="channel-card-icon"><img v-if="channelImageUrl(row)" :src="channelImageUrl(row)" alt=""><template v-else>{{ channelDisplayGlyph(row.icon, row.name) }}</template></span></td>
            <td data-label="نام کانال"><strong class="channel-card-name">{{ row.name || 'کانال جدید' }}</strong></td>
            <td class="doctor-settings-cell" data-label="تنظیمات">
              <button type="button" class="doctor-settings-btn channel-settings-btn" @click="openChannelSettings(index)"><span class="doctor-settings-icon">✎</span><span><strong>تنظیم کانال</strong><small>{{ channelCommissionSummary(row) }}</small></span><b :class="{ 'commission-blocked': channelHasCommissionExclusion(row) }">{{ channelHasCommissionExclusion(row) ? 'محدود شده' : 'فعال' }}</b></button>
            </td>
            <td class="actions-cell" data-label="عملیات"><button v-if="index === channelRows.length - 1" class="btn-add" type="button" title="اضافه کردن کانال" @click="addChannelRow"><span>+</span><small>اضافه</small></button><button v-if="channelRows.length > 1" class="btn-remove" type="button" title="حذف کانال" @click="requestChannelRemoval(index)"><span>−</span><small>حذف</small></button></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="activeChannelIndex !== null && activeChannel" class="resource-modal-backdrop" @click.self="closeChannelSettings">
      <section class="doctor-settings-modal channel-settings-modal" role="dialog" aria-modal="true" aria-labelledby="channel-settings-title">
        <header class="doctor-settings-modal-head"><div><span class="modal-eyebrow">تنظیمات کانال</span><h3 id="channel-settings-title">{{ activeChannel.name || 'کانال جدید' }}</h3><p>نام و آیکون نمایشی کانال تبلیغاتی را تعیین کنید.</p></div><button type="button" class="resource-modal-close" title="بستن" aria-label="بستن" @click="closeChannelSettings">×</button></header>
        <div class="doctor-settings-modal-body">
          <section class="channel-modal-form">
            <label><span>نام کانال</span><input v-model.trim="activeChannel.name" type="text" placeholder="نام کانال تبلیغات"></label>
            <label><span>آیکون نمایشی</span><select :value="channelGlyph(activeChannel.icon)" @change="activeChannel.icon = $event.target.value"><option value="">آیکون پیش‌فرض</option><option v-for="icon in channelIconOptions" :key="icon" :value="icon">{{ icon }}</option></select></label>
            <p class="channel-commission-note">به‌صورت پیش‌فرض پورسانت پزشک، پرسنل و پاداش معرف محاسبه می‌شود. برای حذف هر مورد، تیک آن را بزنید. تغییرات فقط برای نوبت‌های بعدی است و مبلغ نوبت را عوض نمی‌کند.</p>
            <label class="channel-commission-rule" :class="{ active: activeChannel.exclude_doctor_commission }"><input v-model="activeChannel.exclude_doctor_commission" type="checkbox"><span><b>پورسانت پزشک محاسبه نشود</b><small>پورسانت خدمات و پاداش فروش پزشک برای نوبت‌های این کانال محاسبه نمی‌شود.</small></span></label>
            <label class="channel-commission-rule" :class="{ active: activeChannel.exclude_staff_commission }"><input v-model="activeChannel.exclude_staff_commission" type="checkbox"><span><b>پورسانت پرسنل محاسبه نشود</b><small>پورسانت خدمات و پاداش فروش پرسنل برای نوبت‌های این کانال محاسبه نمی‌شود.</small></span></label>
            <label class="channel-commission-rule" :class="{ active: activeChannel.exclude_referral_reward }"><input v-model="activeChannel.exclude_referral_reward" type="checkbox"><span><b>پاداش معرف پرداخت نشود</b><small>اگر نوبت معرف داشته باشد، برای این کانال پاداشی به کیف پول معرف واریز نمی‌شود.</small></span></label>
            <label class="channel-image-upload"><span>تصویر اختصاصی <small>اختیاری</small></span><input type="file" accept="image/png,image/jpeg,image/webp" @change="uploadChannelIcon"><b>انتخاب و بارگذاری تصویر</b><em>PNG، JPG یا WEBP تا ۲ مگابایت</em></label>
            <div class="channel-modal-preview"><span><img v-if="channelImageUrl(activeChannel)" :src="channelImageUrl(activeChannel)" alt=""><template v-else>{{ channelDisplayGlyph(activeChannel.icon, activeChannel.name) }}</template></span><strong>{{ activeChannel.name || 'پیش‌نمایش کانال' }}</strong></div>
          </section>
        </div>
        <footer class="doctor-settings-modal-actions"><span>تغییرات پس از بستن به‌صورت خودکار ذخیره می‌شوند.</span><button type="button" @click="closeChannelSettings">تأیید و بستن</button></footer>
      </section>
    </div>

    <div v-if="pendingChannelRemoval" class="resource-modal-backdrop channel-delete-backdrop" @click.self="cancelChannelRemoval">
      <section class="channel-delete-modal" role="alertdialog" aria-modal="true" aria-labelledby="channel-delete-title" aria-describedby="channel-delete-description">
        <div class="channel-delete-icon">!</div>
        <span class="modal-eyebrow">حذف کانال تبلیغاتی</span>
        <h3 id="channel-delete-title">از حذف مطمئن هستید؟</h3>
        <p id="channel-delete-description">کانال <b>«{{ pendingChannelRemoval.channel.name || 'بدون نام' }}»</b> حذف می‌شود. این کار قابل بازگشت نیست.</p>
        <div class="channel-delete-actions">
          <button type="button" class="channel-delete-cancel" @click="cancelChannelRemoval">انصراف</button>
          <button type="button" class="channel-delete-confirm" @click="confirmChannelRemoval">بله، حذف کن</button>
        </div>
      </section>
    </div>

  </div>
</template>

<script>
import { avatarInitial, avatarUrl } from '@/utils/avatar'
import { channelDisplayGlyph, channelGlyph } from '../utils/channelIcons'
import CommissionRules from './CommissionRules.vue'
import PersonalReportColumns from './PersonalReportColumns.vue'

let staffRowSequence = 0;
const staffSaves = new WeakMap();

export default {
  components: { CommissionRules, PersonalReportColumns },
  props: {
    initialTab: { type: String, default: 'doctor' },
    highlightResource: { type: Object, default: null },
  },
  data() {
  return {
    activeTab: ['doctor', 'staff', 'offices', 'channels'].includes(this.initialTab) ? this.initialTab : 'doctor',
    activeDoctorIndex: null,
    highlightedResourceKey: '',
    activeStaffIndex: null,
    activeReportTemplate: null,
    activeChannelIndex: null,
    pendingChannelRemoval: null,
    pendingOfficeRemoval: null,
    savingOffices: false,
    officesDirty: false,
    officesSaveMessage: '',
    officesSaveError: false,
    savedOfficesPayload: '[]',

    weekDays: [
      "شنبه",
      "یکشنبه",
      "دوشنبه",
      "سه شنبه",
      "چهارشنبه",
      "پنجشنبه",
      "جمعه"
    ],

    doctorRows: [{
      user_id: '',
      office_id: '',
      name: '',
      bonus: 0,
      commission_customer_scope: 'both',
      new_customer_bonus: null,
      existing_customer_bonus: null,
      commission_after_materials: false,
      sales_bonus_enabled: false,
      sales_bonus_tiers: [],
      hourly_rate: 0, overtime_hourly_rate: 0, shortage_hourly_deduction: 0, absence_deduction: 0, allowed_shortage_hours: 0,
      salary: '',
      available_days: [],
      service_section_ids: [],
      profile_photo_path: null,
      profile_thumbnail_path: null,
      profile_photo_url: null,
      profile_thumbnail_url: null,
      avatar_url: null
    }],

    officeRows: [{ name: '', sort_order: 0 }],

    staffRows: [{
      _staffKey: `staff-${++staffRowSequence}`,
      user_id: '',
      name: '',
      bonus: 0,
      commission_customer_scope: 'both',
      new_customer_bonus: null,
      existing_customer_bonus: null,
      commission_after_materials: false,
      sales_bonus_enabled: false,
      sales_bonus_tiers: [],
      hourly_rate: 0, overtime_hourly_rate: 0, shortage_hourly_deduction: 0, absence_deduction: 0, allowed_shortage_hours: 0,
      salary: '',
      profile_photo_path: null,
      profile_thumbnail_path: null,
      profile_photo_url: null,
      profile_thumbnail_url: null,
      avatar_url: null
    }],

    channelRows: [{
      name: '', icon: '', exclude_doctor_commission: false, exclude_staff_commission: false, exclude_referral_reward: false
    }],
    channelIconOptions: ['📷','🌐','🤝','☎️','📱','🔍','📣','👥','💬','✉️','🎯','⭐','📍','🎬','▶️','🟢'],
    users: [],
    roles: [],
    inventorySections: [],
    doctorServiceSearch: '',
    doctorServiceHint: '',

    saveTimeout: null,
    channelSaveTimeout: null,
    isSyncingResourceRows: false,
    isSyncingChannelRows: false,
    isSyncingOfficeRows: false,
    doctorRowsRevision: 0,
    staffRowsRevision: 0,
    staffLoadToken: 0,
    savedDoctorPayloads: {},
    savedStaffPayloads: {},
    deletedDoctorIds: [],
    deletedStaffIds: [],
    isSyncingStaffRows: false,
    savingStaff: false,
    staffSaveMessage: "",
    staffSaveError: false,
    channelRowsRevision: 0,
    doctorsDirty: false,
    savingDoctors: false,
    doctorsSaveMessage: '',
    doctorsSaveError: false,
  };
},

  mounted() {
    this.fetchData().then(() => this.applyResourceHighlight());
  },

  watch: {
    initialTab(tab) {
      if (['doctor', 'staff', 'channels'].includes(tab)) this.activeTab = tab;
    },
    highlightResource() {
      this.applyResourceHighlight();
    },
    doctorRows: {
      handler() {
        if (this.isSyncingResourceRows) return;
        this.doctorRowsRevision += 1;
        this.doctorsDirty = true;
        this.doctorsSaveMessage = '';
        this.doctorsSaveError = false;
      },
      deep: true
    },
    staffRows: {
      handler() {
        if (this.isSyncingStaffRows) return;
        this.staffSaveMessage = 'تغییرات ذخیره‌نشده دارید.';
        this.staffRowsRevision += 1;
        clearTimeout(this.saveTimeout);
        // هنگام ویرایش داخل مودال، پاسخ ذخیرهٔ خودکار نباید مدل زنده را
        // جایگزین کند؛ چون باعث بسته‌شدن لحظه‌ای بخش پله‌های فروش می‌شود.
        // بستن مودال خودش آخرین تغییرات را ذخیره می‌کند.
        if (this.activeStaffIndex !== null) return;
        this.saveTimeout = setTimeout(() => {
          this.autoSaveStaff();
        }, 1000);
      },
      deep: true
    },
    channelRows: {
      handler() {
        if (this.isSyncingChannelRows) return;
        // پاسخ یک ذخیرهٔ قدیمی نباید ردیف تازه‌ای را که کاربر اضافه کرده
        // از لیست حذف کند.
        this.channelRowsRevision += 1;
        clearTimeout(this.channelSaveTimeout);
        this.channelSaveTimeout = setTimeout(() => {
          this.autoSaveChannels();
        }, 1000);
      },
      deep: true
    },
    officeRows: {
      handler() {
        if (this.isSyncingOfficeRows) return;
        this.officesDirty = this.officesPayload() !== this.savedOfficesPayload;
        this.officesSaveMessage = '';
        this.officesSaveError = false;
      },
      deep: true
    },
  },

  computed: {
    activeDoctor() {
      return this.activeDoctorIndex === null ? null : this.doctorRows[this.activeDoctorIndex];
    },
    namedOffices() {
      return this.officeRows.filter(row => row.id && String(row.name || '').trim());
    },
    // درخت بخش‌های خدمات به همان ترتیب صفحهٔ خدمات: هر بخش اصلی با زیربخش‌هایش.
    doctorServiceTree() {
      const byParent = new Map();
      this.inventorySections.forEach(section => {
        const parent = String(section.parent_id || '');
        if (!byParent.has(parent)) byParent.set(parent, []);
        byParent.get(parent).push(section);
      });
      byParent.forEach(list => list.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id)));
      const nodes = new Map();
      const build = (section, level, parentId, seen) => {
        const id = String(section.id);
        if (seen.has(id)) return null;
        seen.add(id);
        const node = { id, name: String(section.name || '').trim(), level, parentId, children: [] };
        nodes.set(id, node);
        node.children = (byParent.get(id) || []).map(child => build(child, level + 1, id, seen)).filter(Boolean);
        return node;
      };
      const seen = new Set();
      const roots = (byParent.get('') || []).map(section => build(section, 1, '', seen)).filter(Boolean);
      // بخشی که والدش حذف شده، به‌عنوان بخش اصلی نمایش داده می‌شود.
      this.inventorySections.forEach(section => {
        if (!seen.has(String(section.id))) roots.push(build(section, 1, '', seen));
      });
      return { roots: roots.filter(Boolean), nodes };
    },
    doctorServiceGroups() {
      const flatten = node => node.children.flatMap(child => [child, ...flatten(child)]);
      return this.doctorServiceTree.roots.map(root => ({ root, items: flatten(root) }));
    },
    doctorServiceNodeCount() {
      return this.doctorServiceTree.nodes.size;
    },
    visibleDoctorServiceGroups() {
      const query = String(this.doctorServiceSearch || '').trim();
      if (!query) return this.doctorServiceGroups;
      return this.doctorServiceGroups
        .map(group => group.root.name.includes(query)
          ? group
          : { ...group, items: group.items.filter(item => item.name.includes(query)) })
        .filter(group => group.root.name.includes(query) || group.items.length);
    },
    activeStaff() {
      return this.activeStaffIndex === null ? null : this.staffRows[this.activeStaffIndex];
    },
    reportTemplateResource() {
      if (!this.activeReportTemplate) return null;
      const rows = this.activeReportTemplate.type === 'doctor' ? this.doctorRows : this.staffRows;
      return rows[this.activeReportTemplate.index] || null;
    },
    activeChannel() {
      return this.activeChannelIndex === null ? null : this.channelRows[this.activeChannelIndex];
    },
    doctorRoleIds() {
      return this.roles
        .filter(role => String(role.name || '').includes('پزشک'))
        .map(role => role.id);
    },

    excludedStaffRoleIds() {
      return this.roles
        .filter(role => {
          const name = String(role.name || '').trim().toLowerCase();
          return name.includes('پزشک')
            || name.includes('مدیر کل')
            || name === 'super admin'
            || name === 'super-admin';
        })
        .map(role => role.id);
    },

    doctorUserOptions() {
      return this.users.filter(user => this.userHasAnyRole(user, this.doctorRoleIds));
    },

    staffUserOptions() {
      return this.users.filter(user => !this.userHasAnyRole(user, this.excludedStaffRoleIds));
    },

  },

  methods: {
    async saveDoctorsManually() {
      if (this.savingDoctors) return;
      const hasIncompleteRow = this.doctorRows.some(row => !row.user_id && !String(row.name || '').trim());
      if (hasIncompleteRow) {
        this.doctorsSaveError = true;
        this.doctorsSaveMessage = 'برای ردیف جدید، ابتدا پزشک را انتخاب کنید.';
        return;
      }
      this.savingDoctors = true;
      this.doctorsSaveMessage = '';
      this.doctorsSaveError = false;
      try {
        const result = await this.autoSaveDoctors();
        if (!result) throw new Error('ذخیره پزشکان انجام نشد.');
        this.doctorsDirty = false;
        this.doctorsSaveMessage = 'تغییرات پزشکان با موفقیت ذخیره شد.';
      } catch (error) {
        this.doctorsSaveError = true;
        this.doctorsSaveMessage = error.message || 'ذخیره اطلاعات پزشکان انجام نشد.';
      } finally {
        this.savingDoctors = false;
      }
    },

    openDoctorSettings(index) {
      this.doctorServiceSearch = '';
      this.doctorServiceHint = '';
      this.activeDoctorIndex = index;
    },

    closeDoctorSettings() {
      this.activeDoctorIndex = null;
    },

    async saveDoctorSettingsAndClose() {
      if (this.savingDoctors) return;

      this.savingDoctors = true;
      this.doctorsSaveMessage = '';
      this.doctorsSaveError = false;

      try {
        const savedDoctors = await this.autoSaveDoctors();
        if (!savedDoctors) throw new Error('ذخیره خدمات پزشک انجام نشد.');

        this.doctorsDirty = false;
        this.doctorsSaveMessage = 'خدمات پزشک با موفقیت ذخیره شد.';
        this.closeDoctorSettings();
      } catch (error) {
        this.doctorsSaveError = true;
        this.doctorsSaveMessage = error.message || 'ذخیره خدمات پزشک انجام نشد.';
      } finally {
        this.savingDoctors = false;
      }
    },
    openStaffSettings(index) {
      clearTimeout(this.saveTimeout);
      this.saveTimeout = null;
      this.activeStaffIndex = index;
    },

    async closeStaffSettings() {
      if (await this.autoSaveStaff()) this.activeStaffIndex = null;
    },

    openReportTemplate(type, index) {
      const rows = type === 'doctor' ? this.doctorRows : this.staffRows;
      if (!rows[index]?.id) return;
      this.activeReportTemplate = { type, index };
    },

    closeReportTemplate() {
      this.activeReportTemplate = null;
    },

    onReportTemplateSaved(columns) {
      if (this.reportTemplateResource) {
        this.reportTemplateResource.personal_report_columns = columns;
      }
    },

    openChannelSettings(index) {
      this.activeChannelIndex = index;
    },

    closeChannelSettings() {
      this.activeChannelIndex = null;
      this.autoSaveChannels();
    },

    resourceCommissionSummary(row) {
      const scope = this.customerPercentParts(row).join('، ') || 'بدون پورسانت مشتری';
      const basis = row?.commission_after_materials ? 'پس از کسر مواد' : 'از مبلغ خدمت';
      const tiers = row?.sales_bonus_enabled ? `${(row.sales_bonus_tiers || []).length.toLocaleString('fa-IR')} پله فروش` : 'بدون پاداش پلکانی';
      return `${scope}، ${basis}، ${tiers}`;
    },

    salarySummary(row) {
      const digits = String(row?.salary ?? '').replace(/[^\d]/g, '');
      if (!digits || Number(digits) === 0) return 'بدون حقوق ثابت';
      return `حقوق ${Number(digits).toLocaleString('fa-IR')} تومان`;
    },

    doctorOfficeName(row) {
      const id = row?.office_id;
      if (!id) return 'بدون مطب';
      const office = this.namedOffices.find(item => String(item.id) === String(id));
      return office?.name || 'مطب انتخاب‌شده';
    },

    doctorSettingsSummary(row) {
      return `${this.doctorOfficeName(row)} · ${this.salarySummary(row)} · ${this.doctorServiceSummary(row)}`;
    },

    staffSettingsSummary(row) {
      return `${this.salarySummary(row)} · ${this.resourceCommissionSummary(row)}`;
    },

    // null یعنی برای آن نوع مشتری پورسانتی تعریف نشده است.
    customerPercentParts(row) {
      const percent = value => `${Number(value || 0).toLocaleString('fa-IR')}٪`;
      return [
        row?.new_customer_bonus != null && `جدید ${percent(row.new_customer_bonus)}`,
        row?.existing_customer_bonus != null && `قدیمی ${percent(row.existing_customer_bonus)}`,
      ].filter(Boolean);
    },

    resourcePercentBadge(row) {
      const { new_customer_bonus: newBonus, existing_customer_bonus: existingBonus } = row || {};
      if (newBonus != null && existingBonus != null && Number(newBonus) === Number(existingBonus)) {
        return `${Number(newBonus).toLocaleString('fa-IR')}٪`;
      }
      return this.customerPercentParts(row).join(' · ') || 'بدون پورسانت';
    },

    // ردیف‌های ذخیره‌شده با نسخهٔ قبلی فقط درصد پایه و «پورسانت برای» دارند.
    customerPercentFields(row = {}) {
      if ('new_customer_bonus' in row || 'existing_customer_bonus' in row) {
        const percent = value => (value === null || value === undefined || value === '' ? null : Number(value) || 0);
        return { new_customer_bonus: percent(row.new_customer_bonus), existing_customer_bonus: percent(row.existing_customer_bonus) };
      }
      const scope = row.commission_customer_scope || 'both';
      const bonus = Number(row.bonus || 0);
      return {
        new_customer_bonus: ['new', 'both'].includes(scope) ? bonus : null,
        existing_customer_bonus: ['existing', 'both'].includes(scope) ? bonus : null,
      };
    },

    channelCommissionSummary(row) {
      const blocked = [
        row?.exclude_doctor_commission && 'پزشک',
        row?.exclude_staff_commission && 'پرسنل',
        row?.exclude_referral_reward && 'معرف',
      ].filter(Boolean);
      return blocked.length ? `بدون پورسانت: ${blocked.join('، ')}` : 'پورسانت پزشک، پرسنل و معرف فعال است';
    },

    channelHasCommissionExclusion(row) {
      return Boolean(row?.exclude_doctor_commission || row?.exclude_staff_commission || row?.exclude_referral_reward);
    },

    doctorServiceSummary(row) {
      const selectedIds = Array.isArray(row?.service_section_ids) ? row.service_section_ids : [];
      const names = this.inventorySections
        .filter(section => selectedIds.some(id => String(id) === String(section.id)))
        .map(section => section.name);
      if (!selectedIds.length) return 'همهٔ خدمات';
      if (!names.length) return 'خدمتی انتخاب نشده';
      if (names.length <= 2) return names.join('، ');
      return `${names.slice(0, 2).join('، ')} و ${names.length - 2} مورد دیگر`;
    },

    // لیست خالی یعنی پزشک محدودیت ندارد و همهٔ خدمات را انجام می‌دهد
    // (نوبت‌دهی هم همین را می‌فهمد)؛ پس «همه تیک‌خورده» همان لیست خالی است.
    doctorSelectedServiceIds(row) {
      const nodes = this.doctorServiceTree.nodes;
      const ids = Array.isArray(row?.service_section_ids) ? row.service_section_ids.map(String) : [];
      if (!ids.length) return new Set(nodes.keys());
      const selected = new Set();
      const addBranch = node => {
        selected.add(node.id);
        node.children.forEach(addBranch);
      };
      ids.forEach(id => { const node = nodes.get(id); if (node) addBranch(node); });
      return selected;
    },
    doctorServicesAllSelected(row) {
      return !(Array.isArray(row?.service_section_ids) && row.service_section_ids.length);
    },
    doctorSelectedServiceCount(row) {
      return this.doctorSelectedServiceIds(row).size;
    },
    doctorServiceGroupCount(row, group) {
      const selected = this.doctorSelectedServiceIds(row);
      return group.items.filter(item => selected.has(item.id)).length;
    },
    doctorServiceNodeState(row, node) {
      const selected = this.doctorSelectedServiceIds(row);
      if (!node.children.length) return selected.has(node.id) ? 'checked' : 'unchecked';
      const leaves = [];
      const collect = item => { if (item.children.length) item.children.forEach(collect); else leaves.push(item.id); };
      collect(node);
      const count = leaves.filter(id => selected.has(id)).length;
      if (count === leaves.length) return 'checked';
      return count ? 'partial' : 'unchecked';
    },
    toggleDoctorServiceNode(row, node, event) {
      if (!row) return;
      const nodes = this.doctorServiceTree.nodes;
      const selected = this.doctorSelectedServiceIds(row);
      const turnOn = this.doctorServiceNodeState(row, node) !== 'checked';
      const branch = item => [item.id, ...item.children.flatMap(branch)];
      branch(node).forEach(id => (turnOn ? selected.add(id) : selected.delete(id)));
      // هر بخش اصلی فقط وقتی تیک دارد که همهٔ زیربخش‌هایش تیک داشته باشند.
      const settle = item => {
        if (!item.children.length) return selected.has(item.id);
        const allOn = item.children.map(settle).every(Boolean);
        if (allOn) selected.add(item.id); else selected.delete(item.id);
        return allOn;
      };
      this.doctorServiceTree.roots.forEach(settle);

      const leafIds = [...nodes.values()].filter(item => !item.children.length).map(item => item.id);
      if (!leafIds.some(id => selected.has(id))) {
        this.doctorServiceHint = 'حداقل یک خدمت باید برای پزشک فعال بماند.';
        if (event?.target) event.target.checked = true;
        return;
      }
      this.doctorServiceHint = '';
      row.service_section_ids = selected.size >= nodes.size
        ? []
        : [...nodes.keys()].filter(id => selected.has(id)).map(Number);
    },
    selectAllDoctorServices(row) {
      if (!row) return;
      this.doctorServiceHint = '';
      row.service_section_ids = [];
    },

    doctorHasService(row, sectionId) {
      return (row?.service_section_ids || []).some(id => String(id) === String(sectionId));
    },

    userHasAnyRole(user, roleIds) {
      if (!roleIds.length) return false;
      const userRoleIds = (user.role_ids || []).map(id => Number(id));
      return roleIds.some(id => userRoleIds.includes(Number(id)));
    },

    // پورسانت معرفی مشتری: درصدی یا مبلغ ثابت؛ مقدار خالی یعنی برای این شخص پورسانت معرفی محاسبه نمی‌شود.
    referralCommissionFields(row = {}) {
      const value = row.referral_commission_value;
      return {
        referral_commission_type: row.referral_commission_type === 'fixed' ? 'fixed' : 'percent',
        referral_commission_value: value === null || value === undefined || value === '' ? null : Number(value),
      };
    },

    normalizeDoctorRow(row = {}) {
      return {
        ...row,
        user_id: row.user_id || '',
        office_id: row.office_id || '',
        commission_customer_scope: row.commission_customer_scope || 'both',
        ...this.customerPercentFields(row),
        commission_after_materials: Boolean(row.commission_after_materials),
        sales_bonus_enabled: Boolean(row.sales_bonus_enabled),
        sales_bonus_tiers: Array.isArray(row.sales_bonus_tiers) ? row.sales_bonus_tiers : [],
        ...this.referralCommissionFields(row),
        hourly_rate: Number(row.hourly_rate || 0), overtime_hourly_rate: Number(row.overtime_hourly_rate || 0), shortage_hourly_deduction: Number(row.shortage_hourly_deduction || 0), absence_deduction: Number(row.absence_deduction || 0), allowed_shortage_hours: Number(row.allowed_shortage_hours || 0),
        available_days: Array.isArray(row.available_days) ? row.available_days : [],
        service_section_ids: Array.isArray(row.service_section_ids) ? row.service_section_ids : []
      };
    },

    normalizeStaffRow(row = {}) {
      return {
        ...row,
        _staffKey: row._staffKey || `staff-${++staffRowSequence}`,
        user_id: row.user_id || '',
        commission_customer_scope: row.commission_customer_scope || 'both',
        ...this.customerPercentFields(row),
        commission_after_materials: Boolean(row.commission_after_materials),
        sales_bonus_enabled: Boolean(row.sales_bonus_enabled),
        sales_bonus_tiers: Array.isArray(row.sales_bonus_tiers) ? row.sales_bonus_tiers : [],
        ...this.referralCommissionFields(row)
        ,hourly_rate: Number(row.hourly_rate || 0), overtime_hourly_rate: Number(row.overtime_hourly_rate || 0), shortage_hourly_deduction: Number(row.shortage_hourly_deduction || 0), absence_deduction: Number(row.absence_deduction || 0), allowed_shortage_hours: Number(row.allowed_shortage_hours || 0)
      };
    },

    resourcePayload(type, row) {
      // درصد پایه و «پورسانت برای» در سرور از این دو مقدار ساخته می‌شوند.
      const fields = ['id', 'updated_at', 'save_version', 'user_id', 'name', 'new_customer_bonus', 'existing_customer_bonus',
        'commission_after_materials', 'sales_bonus_enabled', 'sales_bonus_tiers', 'referral_commission_type', 'referral_commission_value', 'salary',
        'hourly_rate', 'overtime_hourly_rate', 'shortage_hourly_deduction', 'absence_deduction',
        'allowed_shortage_hours', 'profile_photo_path', 'profile_thumbnail_path'];
      if (type === 'doctor') fields.push('available_days', 'service_section_ids', 'office_id');
      const payload = Object.fromEntries(fields.filter(field => row[field] !== undefined).map(field => [field, row[field]]));
      if (type === 'doctor' && (payload.office_id === '' || payload.office_id === undefined)) {
        payload.office_id = null;
      }
      return payload;
    },

    syncResourceUser(row, type) {
      const options = type === 'doctor' ? this.doctorUserOptions : this.staffUserOptions;
      const selected = options.find(user => String(user.id) === String(row.user_id));
      // Keep existing resource name when unlinking a login user; only overwrite when linking.
      if (selected?.user) row.name = selected.user;
    },

    async fetchResourceOptions() {
      const [settingsResponse, inventoryResponse] = await Promise.all([
        fetch('/api/settings', { headers: { 'Accept': 'application/json' } }),
        fetch('/api/inventory/context', { headers: { 'Accept': 'application/json' } })
      ]);

      if (settingsResponse.ok) {
        const settingsData = await settingsResponse.json();
        this.users = Array.isArray(settingsData.users) ? settingsData.users : [];
        this.roles = Array.isArray(settingsData.roles) ? settingsData.roles : [];
      }

      if (inventoryResponse.ok) {
        const inventoryData = await inventoryResponse.json();
        this.inventorySections = Array.isArray(inventoryData.sections) ? inventoryData.sections : [];
      }
    },

    // پروندهٔ پزشک/پرسنلی که دستیار باز کرده: ردیفش جلوی چشم و چند ثانیه برجسته می‌شود.
    applyResourceHighlight() {
      const target = this.highlightResource;
      if (!target?.id) return;
      const type = target.type === 'staff' ? 'staff' : 'doctor';
      const rows = type === 'staff' ? this.staffRows : this.doctorRows;
      if (!rows.some(row => String(row.id) === String(target.id))) return;
      this.activeTab = type;
      const key = `${type}-${target.id}`;
      this.highlightedResourceKey = key;
      this.$nextTick(() => this.$el?.querySelector?.(`[data-resource-key="${key}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
      clearTimeout(this.highlightTimer);
      this.highlightTimer = setTimeout(() => { this.highlightedResourceKey = ''; }, 5000);
    },

    staffRowsMatch(local, saved) {
      if (!local || !saved) return false;
      if (local.id && saved.id) return String(local.id) === String(saved.id);
      if (local.user_id && saved.user_id && String(local.user_id) === String(saved.user_id)) return true;
      const localName = String(local.name || '').trim();
      const savedName = String(saved.name || '').trim();
      return Boolean(!local.id && localName && localName === savedName);
    },

    localStaffFor(sent) {
      const byKey = this.staffRows.find(row => sent?._staffKey && row._staffKey === sent._staffKey);
      return byKey || this.staffRows.find(row => this.staffRowsMatch(row, sent));
    },

    savedStaffFor(sent, staff) {
      return (Array.isArray(staff) ? staff : []).find(row => sent?.id
        ? String(row.id) === String(sent.id)
        : sent?.user_id ? String(row.user_id) === String(sent.user_id)
          : String(row.name || '').trim() === String(sent.name || '').trim());
    },

    rememberStaffPayload(row) {
      if (!row?.id) return;
      const normalized = this.normalizeStaffRow(row);
      this.savedStaffPayloads[String(normalized.id)] = JSON.stringify(this.resourcePayload('staff', normalized));
    },

    addMissingStaffRows(staffData) {
      const missing = (Array.isArray(staffData) ? staffData : []).filter(row => !this.staffRows.some(local => this.staffRowsMatch(local, row)));
      if (!missing.length) return;
      this.isSyncingStaffRows = true;
      missing.forEach(row => {
        const normalized = this.normalizeStaffRow(row);
        this.staffRows.push(normalized);
        this.rememberStaffPayload(normalized);
      });
      this.$nextTick(() => { this.isSyncingStaffRows = false; });
    },

    async fetchData() {
      // شمارهٔ ویرایش از همین ابتدا سنجیده می‌شود. اگر کاربر پیش از رسیدن
      // پاسخ، پرسنل را ویرایش یا ذخیره کند، فهرست قدیمی نباید فرم را پاک کند.
      const doctorRevision = this.doctorRowsRevision;
      const staffRevision = this.staffRowsRevision;
      const staffLoadToken = this.staffLoadToken;
      try {
        await this.fetchResourceOptions();

        // بارگذاری پزشکان
        const doctorsResponse = await fetch('/api/doctors');
        const doctorsData = await doctorsResponse.json();
        if (Array.isArray(doctorsData) && doctorsData.length > 0 && doctorRevision === this.doctorRowsRevision && !this.savingDoctors) {
          this.isSyncingResourceRows = true;
          this.doctorRows = doctorsData.map(this.normalizeDoctorRow);
          this.savedDoctorPayloads = Object.fromEntries(this.doctorRows.map(row => [String(row.id), JSON.stringify(this.resourcePayload('doctor', row))]));
          this.$nextTick(() => {
            this.isSyncingResourceRows = false;
            this.doctorsDirty = false;
          });
        } else if (Array.isArray(doctorsData) && doctorsData.length > 0) {
          const missing = doctorsData.filter(row => !this.doctorRows.some(local =>
            (local.id && row.id && String(local.id) === String(row.id))
            || (local.user_id && row.user_id && String(local.user_id) === String(row.user_id))
          ));
          if (missing.length) {
            this.isSyncingResourceRows = true;
            missing.forEach(row => {
              const normalized = this.normalizeDoctorRow(row);
              this.doctorRows.push(normalized);
              if (normalized.id) this.savedDoctorPayloads[String(normalized.id)] = JSON.stringify(this.resourcePayload('doctor', normalized));
            });
            this.$nextTick(() => { this.isSyncingResourceRows = false; });
          }
        }

        // بارگذاری پرسنل
        const staffResponse = await fetch('/api/staff');
        const staffData = await staffResponse.json();
        const staffStale = staffRevision !== this.staffRowsRevision
          || staffLoadToken !== this.staffLoadToken
          || staffSaves.has(this);
        if (Array.isArray(staffData) && staffData.length > 0 && !staffStale) {
          const previous = this.staffRows;
          this.isSyncingStaffRows = true;
          this.staffRows = staffData.map(row => {
            const existing = previous.find(local => this.staffRowsMatch(local, row));
            return this.normalizeStaffRow({ ...row, _staffKey: existing?._staffKey });
          });
          this.savedStaffPayloads = Object.fromEntries(this.staffRows.map(row => [String(row.id), JSON.stringify(this.resourcePayload('staff', row))]));
          await this.$nextTick();
          this.isSyncingStaffRows = false;
        } else if (Array.isArray(staffData) && staffData.length > 0) {
          this.addMissingStaffRows(staffData);
        }

        // بارگذاری کانال‌ها
        const channelsResponse = await fetch('/api/channels');
        const channelsData = await channelsResponse.json();
        if (channelsData.length > 0) {
          this.channelRows = channelsData.map(row => ({
            ...row,
            exclude_doctor_commission: Boolean(row.exclude_doctor_commission),
            exclude_staff_commission: Boolean(row.exclude_staff_commission),
            exclude_referral_reward: Boolean(row.exclude_referral_reward),
          }));
        }

        const officesResponse = await fetch('/api/offices', { headers: { Accept: 'application/json' } });
        if (officesResponse.ok) {
          const officesData = await officesResponse.json();
          this.isSyncingOfficeRows = true;
          this.officeRows = Array.isArray(officesData) && officesData.length
            ? officesData.map(row => ({ ...row, name: row.name || '', sort_order: Number(row.sort_order || 0) }))
            : [{ name: '', sort_order: 0 }];
          this.savedOfficesPayload = this.officesPayload();
          this.officesDirty = false;
          await this.$nextTick();
          this.isSyncingOfficeRows = false;
        }

      } catch (error) {
        console.error('خطا در بارگذاری اولیه اطلاعات:', error);
      }
    },

    addDoctorRow() {
      this.doctorRows.push({
        user_id: '',
        office_id: '',
        name: '',
        bonus: 0,
        commission_customer_scope: 'both', new_customer_bonus: null, existing_customer_bonus: null, commission_after_materials: false, sales_bonus_enabled: false, sales_bonus_tiers: [],
        hourly_rate: 0, overtime_hourly_rate: 0, shortage_hourly_deduction: 0, absence_deduction: 0, allowed_shortage_hours: 0,
        salary: '',
        available_days: [],
        service_section_ids: [],
        profile_photo_path: null,
        profile_thumbnail_path: null,
        profile_photo_url: null,
        profile_thumbnail_url: null,
        avatar_url: null
      });
    },
    removeDoctorRow(index) {
      const id = this.doctorRows[index]?.id;
      if (id && !this.deletedDoctorIds.includes(Number(id))) this.deletedDoctorIds.push(Number(id));
      this.doctorRows.splice(index, 1);
    },

    addStaffRow() {
      this.staffRows.push(this.normalizeStaffRow({
        user_id: '',
        name: '',
        bonus: 0,
        commission_customer_scope: 'both', new_customer_bonus: null, existing_customer_bonus: null, commission_after_materials: false, sales_bonus_enabled: false, sales_bonus_tiers: [],
        hourly_rate: 0, overtime_hourly_rate: 0, shortage_hourly_deduction: 0, absence_deduction: 0, allowed_shortage_hours: 0,
        salary: '',
        profile_photo_path: null,
        profile_thumbnail_path: null,
        profile_photo_url: null,
        profile_thumbnail_url: null,
        avatar_url: null
      }));
    },
    removeStaffRow(index) {
      const id = this.staffRows[index]?.id;
      if (id && !this.deletedStaffIds.includes(Number(id))) this.deletedStaffIds.push(Number(id));
      this.staffRows.splice(index, 1);
      if (this.activeStaffIndex === index) this.activeStaffIndex = null;
      else if (this.activeStaffIndex > index) this.activeStaffIndex -= 1;
    },

    addOfficeRow() {
      this.officeRows.push({ name: '', sort_order: this.officeRows.length });
    },
    requestOfficeRemoval(index) {
      const office = this.officeRows[index];
      if (!office) return;
      this.pendingOfficeRemoval = { office, index };
    },
    cancelOfficeRemoval() {
      this.pendingOfficeRemoval = null;
    },
    async confirmOfficeRemoval() {
      const pending = this.pendingOfficeRemoval;
      if (!pending) return;
      this.pendingOfficeRemoval = null;
      const index = this.officeRows.indexOf(pending.office);
      if (index >= 0) await this.removeOfficeRow(index);
    },
    async removeOfficeRow(index) {
      const office = this.officeRows[index];
      if (!office) return;
      this.officeRows.splice(index, 1);
      if (!office.id) return;
      try {
        const response = await fetch(`/api/offices/${office.id}`, {
          method: 'DELETE',
          headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error('حذف مطب انجام نشد.');
        this.doctorRows.forEach((row) => {
          if (String(row.office_id) === String(office.id)) row.office_id = '';
        });
        this.savedOfficesPayload = this.officesPayload();
        this.officesDirty = false;
      } catch (error) {
        this.isSyncingOfficeRows = true;
        this.officeRows.splice(index, 0, office);
        this.$nextTick(() => { this.isSyncingOfficeRows = false; });
        alert(error.message || 'حذف مطب انجام نشد.');
      }
    },
    officesPayload() {
      return JSON.stringify(
        this.officeRows
          .filter(row => String(row.name || '').trim())
          .map((row, index) => ({
            id: row.id || null,
            name: String(row.name || '').trim(),
            sort_order: Number(row.sort_order ?? index),
          }))
      );
    },
    async saveOfficesManually() {
      const valid = this.officeRows.filter(row => String(row.name || '').trim());
      if (!valid.length) {
        this.officesSaveError = true;
        this.officesSaveMessage = 'حداقل یک مطب با نام وارد کنید.';
        return [];
      }
      this.savingOffices = true;
      this.officesSaveError = false;
      this.officesSaveMessage = '';
      try {
        const response = await fetch('/api/offices', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify(valid.map((row, index) => ({
            id: row.id || null,
            name: String(row.name || '').trim(),
            sort_order: Number(row.sort_order ?? index),
          }))),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || data.error || 'ذخیره مطب‌ها انجام نشد.');
        this.isSyncingOfficeRows = true;
        const unsaved = this.officeRows.filter(row => !row.id && !String(row.name || '').trim());
        this.officeRows = [
          ...(Array.isArray(data) ? data : []),
          ...unsaved,
        ];
        if (!this.officeRows.length) this.officeRows = [{ name: '', sort_order: 0 }];
        this.savedOfficesPayload = this.officesPayload();
        this.officesDirty = false;
        this.officesSaveMessage = 'مطب‌ها ذخیره شد.';
        this.$nextTick(() => { this.isSyncingOfficeRows = false; });
        return this.officeRows;
      } catch (error) {
        this.officesSaveError = true;
        this.officesSaveMessage = error.message || 'ذخیره مطب‌ها انجام نشد.';
        return [];
      } finally {
        this.savingOffices = false;
      }
    },

    addChannelRow() {
      this.channelRows.push({ name: '', icon: '', exclude_doctor_commission: false, exclude_staff_commission: false, exclude_referral_reward: false });
    },
    requestChannelRemoval(index) {
      const channel = this.channelRows[index];
      if (!channel) return;
      this.pendingChannelRemoval = { channel, index };
    },
    cancelChannelRemoval() {
      this.pendingChannelRemoval = null;
    },
    async confirmChannelRemoval() {
      const pending = this.pendingChannelRemoval;
      if (!pending) return;
      this.pendingChannelRemoval = null;
      const index = this.channelRows.indexOf(pending.channel);
      if (index >= 0) await this.removeChannelRow(index);
    },
    async removeChannelRow(index) {
      const channel = this.channelRows[index];
      if (!channel) return;

      this.channelRows.splice(index, 1);

      // حذف را جدا از ذخیرهٔ گروهی انجام می‌دهیم. در غیر این صورت یک درخواست
      // قدیمیِ ذخیره می‌تواند کانالی را که هم‌زمان تازه اضافه شده است حذف کند.
      if (!channel.id) return;

      try {
        const response = await fetch(`/api/channels/${channel.id}`, {
          method: 'DELETE',
          headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error('حذف کانال انجام نشد.');
      } catch (error) {
        this.isSyncingChannelRows = true;
        this.channelRows.splice(index, 0, channel);
        this.$nextTick(() => { this.isSyncingChannelRows = false; });
        alert(error.message || 'حذف کانال انجام نشد.');
      }
    },

    resourceAvatar(row) {
      return avatarUrl(row);
    },

    resourceInitial(row) {
      return avatarInitial(row);
    },

    channelGlyph,
    channelDisplayGlyph,
    channelImageUrl(row) {
      return String(row?.icon_image_url || row?.iconImageUrl || '').trim();
    },

    async makeSquareWebp(file, size, quality, fileName) {
      const imageUrl = URL.createObjectURL(file);
      const image = new Image();
      image.src = imageUrl;
      await new Promise((resolve, reject) => {
        image.onload = resolve;
        image.onerror = reject;
      });

      const canvas = document.createElement('canvas');
      canvas.width = size;
      canvas.height = size;
      const context = canvas.getContext('2d');
      const side = Math.min(image.width, image.height);
      const sourceX = (image.width - side) / 2;
      const sourceY = (image.height - side) / 2;
      context.drawImage(image, sourceX, sourceY, side, side, 0, 0, size, size);
      URL.revokeObjectURL(imageUrl);

      const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', quality));
      return new File([blob], fileName, { type: 'image/webp' });
    },

    async uploadResourcePhoto(type, row, index, event) {
      const file = event.target.files?.[0];
      event.target.value = '';
      if (!file) return;

      if (!row.name || !row.name.trim()) {
        alert('اول نام را وارد کنید، بعد عکس را اضافه کنید.');
        return;
      }

      const rowsAfterSave = type === 'doctor'
        ? await this.autoSaveDoctors()
        : await this.autoSaveStaff();
      row = (rowsAfterSave || (type === 'doctor' ? this.doctorRows : this.staffRows))[index];

      if (!row?.id) {
        alert('ذخیره اولیه انجام نشد. دوباره تلاش کنید.');
        return;
      }

      const formData = new FormData();
      formData.append('photo', await this.makeSquareWebp(file, 512, 0.72, 'photo.webp'));
      formData.append('thumbnail', await this.makeSquareWebp(file, 50, 0.48, 'thumbnail.webp'));

      const endpoint = type === 'doctor'
        ? `/api/doctors/${row.id}/photo`
        : `/api/staff/${row.id}/photo`;

      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: formData
      });

      if (!response.ok) {
        alert('ذخیره عکس انجام نشد.');
        return;
      }

      const data = await response.json();
      if (data.resource) {
        const rows = type === 'doctor' ? this.doctorRows : this.staffRows;
        if (type === 'staff') Object.assign(row, data.resource);
        else rows.splice(index, 1, data.resource);
      }
    },

    async autoSaveDoctors() {
      const requestRevision = this.doctorRowsRevision;
      const deletedIds = [...this.deletedDoctorIds];
      const submittedDoctors = this.doctorRows
        .filter(row => row.user_id || String(row.name || '').trim())
        .map(local => ({ local, payload: this.resourcePayload('doctor', this.normalizeDoctorRow(local)) }))
        .filter(({ payload }) => !payload.id || this.savedDoctorPayloads[String(payload.id)] !== JSON.stringify(payload));
      const validDoctors = submittedDoctors.map(({ payload }) => payload);
      if (validDoctors.length === 0 && !this.deletedDoctorIds.length) return this.doctorRows;

      try {
        const response = await fetch('/api/doctors', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
          },
          body: JSON.stringify({ items: validDoctors, deleted_ids: deletedIds })
        });
        const data = await response.json();
        if (!response.ok) {
          const validationMessage = data.errors
            ? Object.values(data.errors).flat()[0]
            : data.message;
          throw new Error(validationMessage || 'ذخیره پزشکان انجام نشد.');
        }
        if (data.doctors) {
          this.deletedDoctorIds = this.deletedDoctorIds.filter(id => !deletedIds.includes(id));
          if (requestRevision !== this.doctorRowsRevision) {
            submittedDoctors.forEach(({ local, payload }) => {
              const saved = data.doctors.find(row => payload.id
                ? String(row.id) === String(payload.id)
                : payload.user_id ? String(row.user_id) === String(payload.user_id)
                  : String(row.name || '').trim() === String(payload.name || '').trim());
              if (!saved || !this.doctorRows.includes(local)) return;
              local.id = saved.id;
              local.save_version = saved.save_version;
              local.updated_at = saved.updated_at;
              this.savedDoctorPayloads[String(saved.id)] = JSON.stringify(this.resourcePayload('doctor', this.normalizeDoctorRow(saved)));
            });
            return this.autoSaveDoctors();
          }

          const serverDoctors = data.doctors.map(this.normalizeDoctorRow);
          const unsavedDoctors = this.doctorRows
            .filter(row => !row.id)
            .filter(row => !serverDoctors.some(serverRow => {
              if (row.user_id && serverRow.user_id) {
                return String(row.user_id) === String(serverRow.user_id);
              }
              const rowName = String(row.name || '').trim();
              const serverName = String(serverRow.name || '').trim();
              return rowName && serverName && rowName === serverName;
            }))
            .map(this.normalizeDoctorRow);

          this.isSyncingResourceRows = true;
          this.doctorRows = [
            ...serverDoctors,
            ...unsavedDoctors
          ];
          this.savedDoctorPayloads = Object.fromEntries(serverDoctors.map(row => [String(row.id), JSON.stringify(this.resourcePayload('doctor', row))]));
          this.$nextTick(() => { this.isSyncingResourceRows = false; });
        }
        console.log('پزشکان با موفقیت ذخیره شدند:', data);
        return this.doctorRows;
      } catch (error) {
        console.error('خطا در ذخیره اطلاعات پزشکان:', error);
        return null;
      }
    },

    autoSaveStaff() {
      clearTimeout(this.saveTimeout);
      if (staffSaves.has(this)) return staffSaves.get(this);
      const pending = this.saveStaffChanges().finally(() => staffSaves.delete(this));
      staffSaves.set(this, pending);
      return pending;
    },

    async saveStaffChanges() {
      this.savingStaff = true;
      this.staffSaveError = false;
      try {
        let changedDuringSave;
        do {
          clearTimeout(this.saveTimeout);
          const revision = this.staffRowsRevision;
          const submitted = this.staffRows.map(this.normalizeStaffRow)
            .filter(row => row.user_id || String(row.name || '').trim())
            .map(row => ({ ...this.resourcePayload('staff', row), _staffKey: row._staffKey }))
            .filter(row => !row.id || this.savedStaffPayloads[String(row.id)] !== JSON.stringify(this.resourcePayload('staff', row)));
          if (!submitted.length && !this.deletedStaffIds.length) {
            this.staffSaveMessage = 'اطلاعات پرسنل ذخیره شده است.';
            return this.staffRows;
          }
          const deletedIds = [...this.deletedStaffIds];
          const response = await fetch('/api/staff', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ items: submitted.map(({ _staffKey, ...row }) => row), deleted_ids: deletedIds }),
          });
          const data = await response.json();
          if (!response.ok || !Array.isArray(data.staff)) {
            const message = data.errors ? Object.values(data.errors).flat()[0] : data.message;
            throw new Error(message || 'ذخیره پرسنل انجام نشد.');
          }
          changedDuringSave = revision !== this.staffRowsRevision;
          // فهرستِ در راه از بارگذاری اول، قدیمی‌تر از این ذخیره است.
          this.staffLoadToken += 1;
          this.deletedStaffIds = this.deletedStaffIds.filter(id => !deletedIds.includes(id));
          submitted.forEach(sent => {
            const saved = this.savedStaffFor(sent, data.staff);
            if (saved) this.rememberStaffPayload(saved);
          });
          this.isSyncingStaffRows = true;
          try {
            submitted.forEach(sent => {
              const local = this.localStaffFor(sent);
              const saved = this.savedStaffFor(sent, data.staff);
              if (!local || !saved) return;
              // ردیف، ترتیب و کلید DOM ثابت می‌مانند. اگر کاربر وسط درخواست
              // باز هم ویرایش کرده، فقط شناسه و نسخهٔ ذخیره عوض می‌شود تا
              // درخواست بعدی با نسخهٔ تازه پذیرفته شود و مقدار جدید پاک نشود.
              if (!changedDuringSave) {
                Object.assign(local, this.normalizeStaffRow({ ...saved, _staffKey: local._staffKey }));
              } else {
                local.id = saved.id;
                if (saved.save_version) local.save_version = saved.save_version;
                if (saved.updated_at) local.updated_at = saved.updated_at;
              }
            });
            this.addMissingStaffRows(data.staff);
            await this.$nextTick();
          } finally {
            this.isSyncingStaffRows = false;
          }
        } while (changedDuringSave);
        this.staffSaveMessage = 'اطلاعات پرسنل با موفقیت ذخیره شد.';
        return this.staffRows;
      } catch (error) {
        this.staffSaveError = true;
        this.staffSaveMessage = error.message || 'ذخیره پرسنل انجام نشد. دوباره تلاش کنید.';
        return null;
      } finally {
        this.savingStaff = false;
      }
    },

    async autoSaveChannels() {
      const requestRevision = this.channelRowsRevision;
      const validChannels = this.channelRows.filter(row => row.name && row.name.trim() !== '');
      if (validChannels.length === 0) return [];

      try {
        const response = await fetch('/api/channels', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
          },
          body: JSON.stringify(validChannels)
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || data.error || 'ذخیره کانال‌ها انجام نشد.');
        if (Array.isArray(data)) {
          // در فاصلهٔ ارسال تا پاسخ، ممکن است کانال دوم اضافه یا ویرایش شده باشد.
          // در آن صورت فقط پاسخ جدیدتر اجازهٔ جایگزینی لیست را دارد.
          if (requestRevision !== this.channelRowsRevision) {
            return this.channelRows;
          }

          // پاسخ API فقط کانال‌های دارای نام را برمی‌گرداند. ردیف خالی‌ای که
          // کاربر با دکمهٔ «اضافه» ساخته نیز باید تا زمان وارد شدن نام حفظ شود.
          const unsavedChannels = this.channelRows.filter(row => {
            if (row.id) return false;
            const name = String(row.name || '').trim();
            return !name || !data.some(saved => String(saved.name || '').trim() === name);
          });

          this.isSyncingChannelRows = true;
          this.channelRows = [...data, ...unsavedChannels];
          this.$nextTick(() => { this.isSyncingChannelRows = false; });
        }
        console.log('کانال‌ها با موفقیت ذخیره شدند:', data);
        return data;
      } catch (error) {
        console.error('خطا در ذخیره اطلاعات کانال‌ها:', error);
        return [];
      }
    },

    async uploadChannelIcon(event) {
      const input = event.target;
      const file = input.files?.[0];
      input.value = '';
      if (!file || !this.activeChannel) return;
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
        alert('تصویر باید از نوع PNG، JPG یا WEBP و حداکثر ۲ مگابایت باشد.');
        return;
      }
      if (!String(this.activeChannel.name || '').trim()) {
        alert('ابتدا نام کانال را وارد کنید.');
        return;
      }

      const saved = await this.autoSaveChannels();
      const channel = this.channelRows[this.activeChannelIndex];
      if (!saved.length || !channel?.id) {
        alert('ابتدا کانال ذخیره نشد؛ دوباره تلاش کنید.');
        return;
      }

      const formData = new FormData();
      formData.append('image', file);
      try {
        const response = await fetch(`/api/channels/${channel.id}/icon`, {
          method: 'POST',
          headers: { Accept: 'application/json' },
          body: formData,
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'بارگذاری تصویر انجام نشد.');
        this.isSyncingChannelRows = true;
        Object.assign(channel, data.channel);
        this.$nextTick(() => { this.isSyncingChannelRows = false; });
      } catch (error) {
        alert(error.message || 'بارگذاری تصویر کانال انجام نشد.');
      }
    },

  }
};
</script>


<style scoped>
@import '@/scss/main.scss';

@font-face {
  font-family: "Vazir";
  src: url("@/assets/fonts/vazir/Vazir-Medium-FD.woff") format("woff");
}

.manabe-container {
  direction: rtl;
  font-family: "Vazir", Tahoma, sans-serif !important;
  width: 100%;
  max-width: 1500px;
  min-width: 0;
  margin: 0 auto;
  padding: 24px;
  box-sizing: border-box;
  overflow: visible;
  border: 1px solid #e6edf7;
  border-radius: 26px;
  background: linear-gradient(145deg, #f8fafc, #f1f5f9);
  text-align: right;
}

.manabe-container * {
  font-family: "Vazir", Tahoma, sans-serif !important;
  box-sizing: border-box;
}

.tabs {
  display: flex;
  gap: 8px;
  width: fit-content;
  margin-bottom: 25px;
  padding: 6px;
  position: relative;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 6px 18px rgba(15, 23, 42, .05);
}

.tabs button {
  position: relative;
  background: transparent;
  border: none;
  padding: 10px 22px;
  cursor: pointer;
  font-weight: 600;
  font-size: 16px;
  color: #444;
  border-radius: 11px;
  z-index: 1;
  transition: color 0.3s ease;
}

.tabs button.active {
  background: #2563eb;
  color: white;
  box-shadow: 0 7px 16px rgba(37, 99, 235, .22);
}

.tabs button.active::after {
  display: none;
}

.tab-content {
  margin-bottom: 40px;
}

.tab-content.doctor-content {
  margin-bottom: 40px;
}

.tab-content.staff-content {
  margin-top: 30px;
}

table {
  width: 820px;
  border-collapse: collapse;
  background: white;
  box-shadow: 0 2px 8px rgba(0,0,0,0.08);
  border-radius: 8px;
}

th,
td {
  border: 1px solid #eee;
  padding: 10px;
  text-align: center;
}

th {
  background: #f8f9fa;
}

.narrow-col,
.doctor-content table th:nth-child(3),
.doctor-content table td:nth-child(3),
.staff-content table th:nth-child(3),
.staff-content table td:nth-child(3) {
  width: 80px;
}

input {
  width: 90%;
  padding: 6px;
  border: 1px solid #ddd;
  border-radius: 4px;
  text-align: center;
}

.salary-input {
  font-variant-numeric: tabular-nums;
  letter-spacing: .2px;
  direction: ltr;
}

select {
  width: 90%;
  padding: 6px;
  border: 1px solid #ddd;
  border-radius: 4px;
  background: #fff;
  text-align: center;
}

.resource-user-select {
  min-width: 180px;
}

.legacy-resource-name {
  display: block;
  margin-top: 5px;
  color: #777;
  font-size: 11px;
}

.resource-name-input {
  display: block;
  width: 100%;
  min-width: 160px;
  margin-bottom: 6px;
  padding: 8px 10px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #fff;
  color: #0f172a;
  font: inherit;
}

.service-sections-cell {
  min-width: 230px;
  text-align: right;
}

.doctor-content {
  width: 100%;
  overflow: visible;
  padding: 4px 4px 18px;
}

.doctor-table-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  margin-top: 14px;
  padding: 16px 18px;
  border: 1px solid #dbeafe;
  border-radius: 17px;
  background: #fff;
  box-shadow: 0 7px 20px rgba(15, 23, 42, .05);
}

.doctor-table-heading {
  margin-bottom: 14px;
  padding: 4px 3px;
}

.doctor-table-heading h2 {
  margin: 0 0 5px;
  color: #1e293b;
  font-size: 17px;
}

.doctor-table-heading p {
  margin: 0;
  color: #64748b;
  font-size: 11px;
}

.doctor-table-toolbar span {
  color: #64748b;
  font-size: 10px;
  font-weight: 800;
}

.doctor-table-toolbar span.dirty { color: #b45309; }
.doctor-table-toolbar span.success { color: #15803d; }
.doctor-table-toolbar span.error { color: #dc2626; }

.doctor-table-toolbar button {
  min-width: 190px;
  height: 43px;
  padding: 0 17px;
  border: 0;
  border-radius: 12px;
  background: #2563eb;
  color: #fff;
  font-family: inherit;
  font-weight: 900;
  cursor: pointer;
  box-shadow: 0 8px 18px rgba(37, 99, 235, .2);
}

.doctor-table-toolbar button:disabled {
  cursor: not-allowed;
  opacity: .45;
  box-shadow: none;
}

.doctor-content table {
  width: 100%;
  min-width: 980px;
  border-collapse: separate;
  border-spacing: 0 10px;
  background: transparent;
  box-shadow: none;
}

.doctor-content thead th {
  padding: 8px 14px;
  border: 0;
  background: transparent;
  color: #64748b;
  font-size: 12px;
  font-weight: 900;
  white-space: nowrap;
}

.doctor-content tbody tr {
  background: #fff;
  box-shadow: 0 8px 24px rgba(15, 23, 42, .06);
}

.doctor-content tbody td {
  padding: 14px;
  border-color: #eef2f7;
}

.doctor-content tbody td:first-child {
  border-radius: 0 16px 16px 0;
}

.doctor-content tbody td:last-child {
  border-radius: 16px 0 0 16px;
}

.doctor-content table th:nth-child(3),
.doctor-content table td:nth-child(3) {
  width: 310px;
  min-width: 310px;
}

.doctor-content table th:nth-child(4),
.doctor-content table td:nth-child(4) {
  width: 220px;
  min-width: 220px;
}

.doctor-content table th:nth-child(5),
.doctor-content table td:nth-child(5),
.staff-content table th:nth-child(5),
.staff-content table td:nth-child(5) {
  width: 170px;
  min-width: 170px;
}

.staff-content table {
  width: 100%;
  min-width: 1040px;
}

.staff-content table th:nth-child(4),
.staff-content table td:nth-child(4) {
  width: 230px;
  min-width: 230px;
}

.staff-content table td:nth-child(4) input {
  width: 100%;
  min-width: 190px;
  height: 42px;
  padding: 0 12px;
  color: #1e293b;
  font-size: 13px;
  font-weight: 900;
  text-align: right;
  direction: ltr;
}

.report-template-cell {
  vertical-align: middle;
}

.report-template-btn {
  width: 100%;
  min-height: 42px;
  padding: 0 12px;
  border: 1px solid #bfdbfe;
  border-radius: 12px;
  background: #eff6ff;
  color: #1d4ed8;
  font: inherit;
  font-size: 12px;
  font-weight: 900;
  cursor: pointer;
}

.report-template-btn:disabled {
  cursor: not-allowed;
  opacity: .45;
}

.report-template-modal .prc {
  border: 0;
  background: transparent;
  padding: 0;
}

.doctor-settings-cell {
  text-align: right;
}

.doctor-settings-btn {
  width: 100%;
  min-height: 62px;
  display: grid;
  grid-template-columns: 42px minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  padding: 9px 10px;
  border: 1px solid #dbeafe;
  border-radius: 14px;
  background: linear-gradient(135deg, #f8fbff, #eff6ff);
  color: #1e3a8a;
  font-family: inherit;
  text-align: right;
  cursor: pointer;
  transition: .2s ease;
}

.doctor-settings-btn:hover {
  border-color: #60a5fa;
  transform: translateY(-1px);
  box-shadow: 0 8px 18px rgba(37, 99, 235, .12);
}

.doctor-settings-icon {
  width: 42px;
  height: 42px;
  display: grid;
  place-items: center;
  border-radius: 12px;
  background: #2563eb;
  color: #fff;
  font-size: 19px;
  font-weight: 900;
}

.doctor-settings-btn > span:nth-child(2) {
  min-width: 0;
  display: grid;
  gap: 4px;
}

.doctor-settings-btn strong {
  color: #1e293b;
  font-size: 12px;
}

.doctor-settings-btn small {
  overflow: hidden;
  color: #64748b;
  font-size: 10px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.doctor-settings-btn > b {
  padding: 5px 8px;
  border-radius: 999px;
  background: #dcfce7;
  color: #15803d;
  font-size: 12px;
  white-space: nowrap;
}

.salary-field {
  width: 100%;
  min-width: 215px;
  height: 48px;
  display: grid;
  grid-template-columns: 34px minmax(0, 1fr) auto;
  align-items: center;
  overflow: hidden;
  border: 1px solid #dbe3ed;
  border-radius: 13px;
  background: #fff;
  box-shadow: inset 0 1px 2px rgba(15, 23, 42, .03);
  transition: .2s ease;
}

.salary-field:focus-within {
  border-color: #34d399;
  box-shadow: 0 0 0 4px rgba(52, 211, 153, .13);
}

.salary-field-icon {
  width: 30px;
  height: 30px;
  display: grid;
  place-items: center;
  margin-right: 3px;
  border-radius: 9px;
  background: #ecfdf5;
  color: #059669;
  font-size: 13px;
  font-weight: 900;
}

.salary-field input {
  width: 100%;
  min-width: 0;
  height: 46px;
  padding: 0 8px;
  border: 0;
  outline: 0;
  background: transparent;
  color: #1e293b;
  font-size: 13px;
  font-weight: 900;
  text-align: right;
  direction: ltr;
}

.salary-field small {
  padding: 0 11px;
  color: #64748b;
  font-size: 10px;
  white-space: nowrap;
}

/* منوی بالا، دکمهٔ منو و دکمهٔ دستیار z-index تا 2147483007 دارند؛ پنجره‌های
   این صفحه باید بالای آن‌ها باشند ولی زیر تماس ورودی و پیام‌های Swal بمانند. */
.resource-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 2147483008;
  display: grid;
  place-items: center;
  padding: 22px;
  background: rgba(15, 23, 42, .62);
  backdrop-filter: blur(6px);
}

.channel-delete-backdrop {
  z-index: 2147483009;
}

.channel-delete-modal {
  width: min(430px, 100%);
  padding: 31px 30px 26px;
  border: 1px solid rgba(255, 255, 255, .8);
  border-radius: 26px;
  background: linear-gradient(145deg, #fff, #fff7f7);
  box-shadow: 0 30px 90px rgba(15, 23, 42, .34);
  direction: rtl;
  text-align: center;
}

.channel-delete-icon {
  display: grid;
  place-items: center;
  width: 58px;
  height: 58px;
  margin: 0 auto 14px;
  border: 7px solid #fee2e2;
  border-radius: 50%;
  background: #fff1f2;
  color: #dc2626;
  font: 900 30px/1 Arial, sans-serif;
  box-shadow: 0 8px 20px rgba(220, 38, 38, .14);
}

.channel-delete-modal h3 {
  margin: 7px 0 9px;
  color: #0f172a;
  font-size: 21px;
}

.channel-delete-modal p {
  margin: 0;
  color: #64748b;
  font-size: 13px;
  line-height: 2;
}

.channel-delete-modal p b { color: #b91c1c; }

.channel-delete-actions {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  margin-top: 24px;
}

.channel-delete-actions button {
  min-height: 44px;
  border-radius: 13px;
  font: 800 13px inherit;
  cursor: pointer;
  transition: transform .15s, box-shadow .15s;
}

.channel-delete-actions button:hover { transform: translateY(-1px); }

.channel-delete-cancel {
  border: 1px solid #dbe3ee;
  background: #fff;
  color: #475569;
}

.channel-delete-confirm {
  border: 1px solid #dc2626;
  background: linear-gradient(135deg, #ef4444, #dc2626);
  color: #fff;
  box-shadow: 0 9px 18px rgba(220, 38, 38, .24);
}

.doctor-settings-modal {
  width: min(850px, 100%);
  max-height: calc(100vh - 44px);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid rgba(255, 255, 255, .65);
  border-radius: 24px;
  background: #fff;
  box-shadow: 0 28px 80px rgba(15, 23, 42, .3);
  direction: rtl;
}

.doctor-settings-modal-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 18px;
  padding: 22px 24px 18px;
  border-bottom: 1px solid #e2e8f0;
  background: linear-gradient(135deg, #eff6ff, #f8fafc);
}

.modal-eyebrow {
  color: #2563eb;
  font-size: 11px;
  font-weight: 900;
}

.doctor-settings-modal-head h3 {
  margin: 5px 0;
  color: #0f172a;
  font-size: 20px;
}

.doctor-settings-modal-head p {
  margin: 0;
  color: #64748b;
  font-size: 12px;
}

.resource-modal-close {
  width: 38px;
  height: 38px;
  flex: 0 0 38px;
  border: 0;
  border-radius: 12px;
  background: #fff;
  color: #64748b;
  box-shadow: 0 4px 12px rgba(15, 23, 42, .08);
  font-size: 25px;
  cursor: pointer;
}

.doctor-settings-modal-body {
  overflow-y: auto;
  padding: 20px 24px 24px;
}

.doctor-link-panel,
.doctor-services-panel {
  padding: 16px;
  border: 1px solid #e2e8f0;
  border-radius: 18px;
  background: #f8fafc;
}

.doctor-link-panel {
  margin-bottom: 14px;
}

.doctor-link-fields {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}

.doctor-link-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}

.doctor-link-field > span {
  color: #64748b;
  font-size: 12px;
}

.doctor-link-field > strong {
  color: #0f172a;
  font-size: 14px;
  font-weight: 700;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.modal-section-title {
  display: flex;
  justify-content: space-between;
  margin-bottom: 13px;
}

.modal-section-title h4 {
  margin: 0 0 3px;
  color: #1e293b;
}

.modal-section-title small {
  color: #64748b;
}

.doctor-services-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 9px;
}

.doctor-service-option {
  min-height: 48px;
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 10px;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  background: #fff;
  color: #475569;
  font-size: 12px;
  cursor: pointer;
  transition: .18s ease;
}

.doctor-service-option input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}

.service-option-check {
  width: 24px;
  height: 24px;
  flex: 0 0 24px;
  display: grid;
  place-items: center;
  border: 2px solid #cbd5e1;
  border-radius: 8px;
  color: transparent;
  font-weight: 900;
}

.doctor-service-option.selected {
  border-color: #60a5fa;
  background: #eff6ff;
  color: #1d4ed8;
}

.doctor-service-option.selected .service-option-check {
  border-color: #2563eb;
  background: #2563eb;
  color: #fff;
}

/* خدمات پزشک: هر بخش اصلی یک کارت با زیربخش‌هایش به ترتیب صفحهٔ خدمات. */
.doctor-services-head { align-items: flex-start; gap: 12px; }
.doctor-services-head small { display: block; line-height: 1.8; }
.doctor-services-tools { display: flex; align-items: center; gap: 8px; flex: 0 0 auto; }
.doctor-services-search { width: 170px; height: 36px; padding: 0 11px; border: 1px solid #dbe4ef; border-radius: 10px; background: #fff; font-size: 12px; outline: none; }
.doctor-services-search:focus { border-color: #60a5fa; box-shadow: 0 0 0 3px rgba(37, 99, 235, .12); }
.doctor-services-all-btn { height: 36px; padding: 0 13px; border: 1px solid #bfdbfe; border-radius: 10px; background: #eff6ff; color: #1d4ed8; font-size: 12px; font-weight: 900; cursor: pointer; white-space: nowrap; }
.doctor-services-all-btn:disabled { border-color: #e2e8f0; background: #f1f5f9; color: #94a3b8; cursor: default; }
.doctor-services-hint { margin: -4px 0 11px; padding: 8px 11px; border-radius: 10px; background: #fef3c7; color: #92400e; font-size: 11px; font-weight: 800; }
.doctor-services-groups { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 10px; align-items: start; }
.doctor-service-group { overflow: hidden; border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; transition: border-color .16s ease, box-shadow .16s ease; }
.doctor-service-group.is-checked, .doctor-service-group.is-partial { border-color: #bfdbfe; box-shadow: 0 6px 16px rgba(37, 99, 235, .07); }
.doctor-service-group-head, .doctor-service-child { position: relative; display: flex; align-items: center; gap: 9px; cursor: pointer; user-select: none; }
.doctor-service-group-head input, .doctor-service-child input { position: absolute; opacity: 0; pointer-events: none; }
.doctor-service-group-head { min-height: 46px; padding: 9px 11px; background: #f8fafc; }
.doctor-service-group.is-checked .doctor-service-group-head, .doctor-service-group.is-partial .doctor-service-group-head { background: #eff6ff; }
.doctor-service-group-head strong { min-width: 0; flex: 1 1 auto; overflow: hidden; color: #1e293b; font-size: 13px; text-overflow: ellipsis; white-space: nowrap; }
.doctor-service-group-head small { flex: 0 0 auto; padding: 2px 8px; border-radius: 999px; background: #e2e8f0; color: #475569; font-size: 10px; font-weight: 900; }
.doctor-service-group.is-checked .doctor-service-group-head small { background: #2563eb; color: #fff; }
.doctor-service-group.is-partial .doctor-service-group-head small { background: #dbeafe; color: #1d4ed8; }
.doctor-service-children { display: grid; gap: 2px; padding: 6px; border-top: 1px solid #eef2f7; }
.doctor-service-child { min-height: 34px; padding: 5px 7px; padding-right: calc(7px + var(--service-depth, 0) * 16px); border-radius: 9px; color: #64748b; font-size: 12px; transition: background-color .14s ease, color .14s ease; }
.doctor-service-child:hover, .doctor-service-group-head:hover { background: #f1f5f9; }
.doctor-service-child.is-checked { color: #1e3a8a; font-weight: 800; }
.doctor-service-child-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.doctor-service-group .service-option-check { position: relative; width: 20px; height: 20px; flex: 0 0 20px; border-width: 2px; border-radius: 6px; background: #fff; transition: .14s ease; }
.doctor-service-group .is-checked > .service-option-check, .doctor-service-group.is-checked > .doctor-service-group-head > .service-option-check { border-color: #2563eb; background: #2563eb; }
.doctor-service-group .is-checked > .service-option-check::after, .doctor-service-group.is-checked > .doctor-service-group-head > .service-option-check::after { content: ""; position: absolute; top: 2px; right: 5px; width: 5px; height: 9px; border: solid #fff; border-width: 0 2px 2px 0; transform: rotate(45deg); }
.doctor-service-group .is-partial > .service-option-check, .doctor-service-group.is-partial > .doctor-service-group-head > .service-option-check { border-color: #2563eb; background: #dbeafe; }
.doctor-service-group .is-partial > .service-option-check::after, .doctor-service-group.is-partial > .doctor-service-group-head > .service-option-check::after { content: ""; position: absolute; top: 7px; right: 3px; left: 3px; height: 2px; border-radius: 2px; background: #2563eb; }
.doctor-service-group-head input:focus-visible + .service-option-check, .doctor-service-child input:focus-visible + .service-option-check { box-shadow: 0 0 0 3px rgba(37, 99, 235, .25); }
@media (max-width: 640px) {
  .doctor-services-head { flex-direction: column; }
  .doctor-services-tools { width: 100%; }
  .doctor-services-search { flex: 1; width: auto; }
}

.doctor-services-empty {
  padding: 18px;
  border: 1px dashed #cbd5e1;
  border-radius: 12px;
  color: #64748b;
  text-align: center;
}

.doctor-settings-modal-actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 15px 24px;
  border-top: 1px solid #e2e8f0;
  background: #fff;
}

.doctor-settings-modal-actions span {
  color: #64748b;
  font-size: 11px;
}

.doctor-settings-modal-actions button {
  padding: 10px 18px;
  border: 0;
  border-radius: 11px;
  background: #2563eb;
  color: #fff;
  font-family: inherit;
  font-weight: 900;
  cursor: pointer;
}

@media (max-width: 720px) {
  .resource-modal-backdrop { padding: 0; align-items: end; }
  .doctor-settings-modal { max-height: 94vh; border-radius: 22px 22px 0 0; }
  .doctor-settings-modal-head,
  .doctor-settings-modal-body { padding-right: 16px; padding-left: 16px; }
  .doctor-link-fields { grid-template-columns: 1fr; }
  .doctor-services-grid { grid-template-columns: 1fr 1fr; }
  .doctor-settings-modal-actions { padding: 13px 16px; }
  .doctor-settings-modal-actions span { display: none; }
  .doctor-settings-modal-actions button { width: 100%; }
}

@media (max-width: 460px) {
  .doctor-services-grid { grid-template-columns: 1fr; }
}

@media (max-width: 1100px) {
  .manabe-container { padding: 18px; }
  .doctor-content table,
  .doctor-content tbody {
    display: block;
    width: 100%;
    min-width: 0;
  }
  .doctor-content thead { display: none; }
  .doctor-content tbody tr {
    display: grid;
    grid-template-columns: 110px minmax(0, 1fr);
    width: 100%;
    margin-bottom: 16px;
    overflow: hidden;
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    box-shadow: 0 10px 28px rgba(15, 23, 42, .07);
  }
  .doctor-content tbody td,
  .doctor-content table td:nth-child(3) {
    width: auto;
    min-width: 0;
    display: grid;
    grid-template-columns: 105px minmax(0, 1fr);
    align-items: center;
    gap: 12px;
    padding: 13px 16px;
    border: 0;
    border-bottom: 1px solid #eef2f7;
    border-radius: 0;
    text-align: right;
  }
  .doctor-content tbody td::before {
    content: attr(data-label);
    color: #64748b;
    font-size: 11px;
    font-weight: 900;
  }
  .doctor-content tbody .resource-photo-cell {
    grid-row: 1 / span 2;
    display: grid;
    grid-template-columns: 1fr;
    place-items: center;
    padding: 16px;
    border-left: 1px solid #eef2f7;
    background: #f8fafc;
  }
  .doctor-content tbody .resource-photo-cell::before { display: none; }
  .doctor-content tbody td:nth-child(2) { grid-column: 2; }
  .doctor-content tbody td:nth-child(n+3) { grid-column: 1 / -1; }
  .doctor-content tbody td:last-child { border-bottom: 0; }
  .doctor-content .resource-user-select { width: 100%; min-width: 0; }
  .doctor-content .days-cell { min-width: 0; }
  .doctor-content .actions-cell {
    display: grid;
    grid-template-columns: 105px 1fr;
    justify-content: initial;
  }
  .doctor-content .actions-cell::after {
    content: "";
    grid-column: 2;
  }
}

@media (max-width: 600px) {
  .manabe-container { padding: 12px; border-radius: 18px; }
  .doctor-table-toolbar { align-items: stretch; flex-direction: column; }
  .doctor-table-toolbar button { width: 100%; }
  .tabs { width: 100%; overflow-x: auto; }
  .tabs button { flex: 1 0 auto; padding: 9px 16px; font-size: 13px; }
  .doctor-content tbody tr { grid-template-columns: 82px minmax(0, 1fr); }
  .doctor-content tbody td,
  .doctor-content table td:nth-child(3) {
    grid-template-columns: 1fr;
    gap: 7px;
  }
  .doctor-content tbody .resource-photo-cell { padding: 10px; }
  .doctor-settings-btn { grid-template-columns: 38px minmax(0, 1fr); }
  .doctor-settings-btn > b { grid-column: 2; justify-self: start; }
  .doctor-content .actions-cell { grid-template-columns: 1fr auto; }
}

.section-check {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin: 4px;
  font-size: 12px;
}

.section-check input {
  width: auto;
}

.resource-photo-cell {
  width: 72px;
}

.resource-avatar {
  width: 52px;
  height: 52px;
  margin: 0 auto;
  border-radius: 12px;
  border: 1px solid #dbeafe;
  background: #eef5ff;
  color: #2563eb;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 800;
  cursor: pointer;
  overflow: hidden;
}

.resource-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.resource-avatar input {
  display: none;
}

.payment-resource-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(260px, 1fr));
  gap: 18px;
  align-items: start;
}

.payment-resource-grid h3 {
  margin: 0 0 10px;
  color: #1f2937;
  font-size: 15px;
}
.channel-icon-picker{display:flex;align-items:center;justify-content:center;gap:8px}.channel-icon-picker select{min-width:105px;padding:7px;border:1px solid #ddd;border-radius:7px;background:#fff;font-family:inherit}.channel-icon-preview{font-size:23px;line-height:1}.channel-icon-picker small{color:#94a3b8;white-space:nowrap}

input:focus {
  border-color: #007bff;
}

.actions-cell {
  display: flex;
  justify-content: center;
  gap: 12px;
}

.btn-add,
.btn-remove {
  width: 32px;
  height: 32px;
  border-radius: 6px;
  font-size: 20px;
  font-weight: bold;
  border: none;
  color: white;
  cursor: pointer;
  line-height: 0;
  user-select: none;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: background-color 0.3s ease;
}

.btn-add {
  background-color: #28a745;
}

.btn-add:hover {
  background-color: #218838;
}

.btn-remove {
  background-color: #dc3545;
}

.btn-remove:hover {
  background-color: #c82333;
}

.doctor-content .actions-cell {
  flex-wrap: wrap;
}

.doctor-content .btn-add,
.doctor-content .btn-remove {
  width: auto;
  min-width: 70px;
  height: 38px;
  gap: 5px;
  padding: 0 11px;
  border-radius: 11px;
  line-height: 1;
  box-shadow: 0 6px 14px rgba(15, 23, 42, .1);
}

.doctor-content .btn-add span,
.doctor-content .btn-remove span {
  font-size: 19px;
  line-height: 1;
}

.doctor-content .btn-add small,
.doctor-content .btn-remove small {
  color: inherit;
  font-size: 10px;
  font-weight: 900;
}

/* Unified resource actions */
.tabs {
  gap: 8px;
  margin: 0 0 18px;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  box-shadow: none;
}

.tabs button {
  height: var(--ui-action-height);
  min-height: var(--ui-action-height);
  padding: 0 15px;
  border: 1px solid var(--ui-action-primary-border);
  border-radius: var(--ui-action-radius);
  background: var(--ui-action-primary-soft);
  color: var(--ui-action-primary);
  font-size: var(--ui-action-font-size);
  font-weight: 900;
  transition: transform 160ms ease, background-color 160ms ease, border-color 160ms ease, box-shadow 160ms ease;
}

.tabs button:hover {
  transform: translateY(-1px);
}

.tabs button.active {
  border-color: var(--ui-action-primary);
  background: var(--ui-action-primary);
  color: #fff;
  box-shadow: var(--ui-action-shadow);
}

.doctor-table-toolbar button,
.doctor-settings-modal-actions button {
  height: var(--ui-action-height);
  min-height: var(--ui-action-height);
  padding: 0 16px;
  border: 1px solid var(--ui-action-primary);
  border-radius: var(--ui-action-radius);
  background: var(--ui-action-primary);
  color: #fff;
  font-size: var(--ui-action-font-size);
  font-weight: 900;
  box-shadow: var(--ui-action-shadow);
  transition: transform 160ms ease, background-color 160ms ease, box-shadow 160ms ease;
}

.doctor-table-toolbar button:not(:disabled):hover,
.doctor-settings-modal-actions button:not(:disabled):hover {
  background: var(--ui-action-primary-hover);
  transform: translateY(-1px);
}

.btn-add,
.btn-remove {
  width: var(--ui-action-height);
  height: var(--ui-action-height);
  border-radius: var(--ui-action-radius);
  font-size: 20px;
  transition: transform 160ms ease, background-color 160ms ease, box-shadow 160ms ease;
}

.btn-add {
  background: var(--ui-action-primary);
}

.btn-add:hover {
  background: var(--ui-action-primary-hover);
  transform: translateY(-1px);
}

.btn-remove {
  background: var(--ui-action-danger);
}

.btn-remove:hover {
  background: #b91c1c;
  transform: translateY(-1px);
}

/* روزهای کاری پزشک */
.days-cell {
  min-width: 250px;
  text-align: right;
}

.day-check {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 62px;
  min-height: 32px;
  gap: 4px;
  margin: 3px;
  padding: 5px 9px;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  background: #f8fafc;
  color: #64748b;
  font-size: 10px;
  font-weight: 800;
  cursor: pointer;
  transition: .18s ease;
}

.day-check:hover {
  border-color: #93c5fd;
  background: #eff6ff;
  color: #2563eb;
}

.day-check.selected {
  border-color: #60a5fa;
  background: #2563eb;
  color: #fff;
  box-shadow: 0 5px 12px rgba(37, 99, 235, .18);
}

.day-check input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

@media (max-width: 1100px) {
  .doctor-content .actions-cell {
    display: grid;
    grid-template-columns: 105px minmax(0, 1fr);
    justify-content: initial;
  }
  .doctor-content .actions-cell::before { grid-column: 1; }
  .doctor-content .actions-cell .btn-add {
    grid-column: 2;
    justify-self: start;
  }
  .doctor-content .actions-cell .btn-remove {
    grid-column: 2;
    justify-self: start;
  }
  .doctor-content .days-cell {
    min-width: 0;
  }
  .doctor-content .salary-field {
    max-width: 280px;
  }
}

@media (max-width: 600px) {
  .doctor-content .actions-cell {
    grid-template-columns: 1fr;
  }
  .doctor-content .actions-cell::before,
  .doctor-content .actions-cell .btn-add,
  .doctor-content .actions-cell .btn-remove {
    grid-column: 1;
  }
  .doctor-content .actions-cell .btn-add,
  .doctor-content .actions-cell .btn-remove {
    justify-self: stretch;
  }
  .doctor-content .salary-field {
    min-width: 0;
    max-width: none;
  }
  .day-check {
    min-width: 56px;
  }
}

/* Shared resource presentation: doctor, staff and channels */
.resource-content{width:100%;overflow:visible;padding:4px 4px 18px;margin-top:0!important}
.resource-content table{width:100%;min-width:900px;border-collapse:separate;border-spacing:0 10px;background:transparent;box-shadow:none}
.resource-content thead th{padding:8px 14px;border:0;background:transparent;color:#64748b;font-size:12px;font-weight:900;white-space:nowrap}
.resource-content tbody tr{background:#fff;box-shadow:0 8px 24px rgba(15,23,42,.06)}
.resource-content tbody td{padding:14px;border-color:#eef2f7}
.resource-content tbody td:first-child{border-radius:0 16px 16px 0}
.resource-content tbody td:last-child{border-radius:16px 0 0 16px}
.staff-content table th:nth-child(3),.staff-content table td:nth-child(3){width:360px;min-width:360px}
.staff-content table th:nth-child(6),.staff-content table td:nth-child(6),
.doctor-content table th:nth-child(7),.doctor-content table td:nth-child(7){width:190px;min-width:190px}
.doctor-content table th:nth-child(6),.doctor-content table td:nth-child(6){width:220px;min-width:220px}
.staff-content .actions-cell,.doctor-content .actions-cell{min-height:58px;display:flex;align-items:center;justify-content:center;gap:10px;flex-wrap:nowrap}
.staff-content .btn-add,.staff-content .btn-remove,
.doctor-content .btn-add,.doctor-content .btn-remove{width:auto;min-width:78px;height:40px;padding:0 12px;display:inline-flex;align-items:center;justify-content:center;gap:6px;border-radius:11px;line-height:1;white-space:nowrap;box-shadow:0 7px 16px rgba(15,23,42,.1)}
.staff-content .btn-add span,.staff-content .btn-remove span,
.doctor-content .btn-add span,.doctor-content .btn-remove span{font-size:18px;line-height:1}
.staff-content .btn-add small,.staff-content .btn-remove small,
.doctor-content .btn-add small,.doctor-content .btn-remove small{display:block;color:inherit;font-size:10px;font-weight:900;line-height:1}
.channels-content{max-width:100%;overflow:visible}
.channels-content table{width:100%;min-width:0;table-layout:fixed;border-spacing:0 12px}
.channels-content table th:nth-child(1),.channels-content table td:nth-child(1){width:130px}
.channels-content table th:nth-child(2),.channels-content table td:nth-child(2){width:auto;text-align:right}
.channels-content table th:nth-child(3),.channels-content table td:nth-child(3){width:360px;min-width:0}
.channels-content table th:nth-child(4),.channels-content table td:nth-child(4){width:190px}
.channels-content tbody td{vertical-align:middle}
.channels-content .actions-cell{min-height:58px;align-items:center;justify-content:center;gap:8px;flex-wrap:nowrap}
.channels-content .btn-add,.channels-content .btn-remove{width:auto;min-width:74px;height:38px;padding:0 12px;gap:6px;border-radius:11px;line-height:1;box-shadow:0 7px 16px rgba(15,23,42,.1)}
.channels-content .btn-add span,.channels-content .btn-remove span{font-size:18px;line-height:1}
.channels-content .btn-add small,.channels-content .btn-remove small{display:block;color:inherit;font-size:10px;font-weight:900;line-height:1}
.channel-card-icon{width:48px;height:48px;display:grid;place-items:center;overflow:hidden;margin:auto;border:1px solid #dbeafe;border-radius:14px;background:#eff6ff;font-size:23px}.channel-card-icon img{width:100%;height:100%;object-fit:cover}
.channel-card-name{display:block;min-width:0;overflow:hidden;color:#1e293b;font-size:13px;text-align:right;text-overflow:ellipsis;white-space:nowrap}
.channels-content .doctor-settings-btn{width:100%;min-height:54px;display:grid;grid-template-columns:42px minmax(0,1fr) auto;align-items:center;gap:10px;padding:8px 10px}
.channels-content .doctor-settings-btn>span:nth-child(2){min-width:0;text-align:right}
.channels-content .doctor-settings-btn strong,.channels-content .doctor-settings-btn small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.channel-settings-btn .doctor-settings-icon{background:#7c3aed}
.channel-settings-btn>b{background:#ede9fe;color:#6d28d9}
.channel-settings-btn>b.commission-blocked{background:#fee2e2;color:#b91c1c}
.channel-settings-modal{width:min(650px,100%)}
.channel-modal-form{display:grid;grid-template-columns:1fr 180px;gap:14px}
.channel-modal-form label{display:grid;gap:7px;color:#334155;font-size:11px;font-weight:900}
.channel-modal-form input,.channel-modal-form select{width:100%;height:42px;padding:0 12px;border:1px solid #dbe3ed;border-radius:11px;background:#fff;font-family:inherit;text-align:right}
.channel-commission-note{grid-column:1/-1;margin:0;color:#475569;font-size:11px;line-height:1.9}
.channel-commission-rule{grid-column:1/-1!important;display:flex!important;align-items:flex-start;gap:11px;padding:13px 14px;border:1px solid #e2e8f0;border-radius:13px;background:#f8fafc;cursor:pointer}.channel-commission-rule.active{border-color:#fca5a5;background:#fef2f2;box-shadow:0 0 0 3px rgba(239,68,68,.08)}.channel-commission-rule input{width:18px!important;height:18px!important;min-height:18px;margin-top:2px;padding:0;accent-color:#dc2626}.channel-commission-rule span{display:grid;gap:4px}.channel-commission-rule b{color:#334155;font-size:12px}.channel-commission-rule small{color:#64748b;font-size:10px;font-weight:700;line-height:1.9}
.channel-modal-preview{grid-column:1/-1;display:flex;align-items:center;gap:12px;padding:14px;border:1px solid #ddd6fe;border-radius:14px;background:#faf5ff}
.channel-image-upload{grid-column:1/-1;padding:11px 12px;border:1px dashed #a78bfa;border-radius:12px;background:#faf5ff;cursor:pointer}.channel-image-upload>span{display:block;color:#5b21b6;font-size:11px;font-weight:900}.channel-image-upload small{color:#8b5cf6;font-weight:600}.channel-image-upload input{display:none}.channel-image-upload b{display:block;margin-top:7px;color:#6d28d9;font-size:12px}.channel-image-upload em{display:block;margin-top:3px;color:#8b5cf6;font-size:9px;font-style:normal;font-weight:700}.channel-modal-preview span{width:48px;height:48px;display:grid;place-items:center;overflow:hidden;border-radius:13px;background:#7c3aed;color:#fff;font-size:23px}.channel-modal-preview span img{width:100%;height:100%;object-fit:cover}
.channel-modal-preview strong{color:#4c1d95;font-size:13px}
@media(max-width:760px){.channel-modal-form{grid-template-columns:1fr}.resource-content{overflow-x:auto}.staff-content table th:nth-child(3),.staff-content table td:nth-child(3){width:300px;min-width:300px}.staff-content table th:nth-child(5),.staff-content table td:nth-child(5),.doctor-content table th:nth-child(5),.doctor-content table td:nth-child(5){width:150px;min-width:150px}.staff-content table th:nth-child(6),.staff-content table td:nth-child(6),.doctor-content table th:nth-child(7),.doctor-content table td:nth-child(7){width:180px;min-width:180px}.channels-content table{min-width:720px}.channels-content table th:nth-child(3),.channels-content table td:nth-child(3){width:280px}}.resource-row--highlight td { background: #fff7d6 !important; transition: background .4s ease; }
.resource-row--highlight td:first-child { box-shadow: inset -4px 0 0 #f59e0b; }

body.dark .manabe-container,#app.dark .manabe-container{background:linear-gradient(145deg,#0f172a,#172033);border-color:#334155;color:#e2e8f0}
body.dark .doctor-table-heading h2,body.dark .payment-resource-grid h3,#app.dark .doctor-table-heading h2,#app.dark .payment-resource-grid h3{color:#f8fafc}
body.dark .doctor-table-toolbar,#app.dark .doctor-table-toolbar{background:#172033;border-color:#334155;box-shadow:0 7px 20px rgba(0,0,0,.25)}
body.dark .doctor-table-toolbar span,#app.dark .doctor-table-toolbar span{color:#94a3b8}
body.dark table,#app.dark table{background:transparent;box-shadow:none}
body.dark th,#app.dark th{background:#1e293b;border-color:#334155;color:#94a3b8}
body.dark td,#app.dark td{border-color:#334155;color:#e2e8f0}
body.dark .doctor-content tbody tr,body.dark .resource-content tbody tr,#app.dark .doctor-content tbody tr,#app.dark .resource-content tbody tr{background:#172033;box-shadow:0 8px 24px rgba(0,0,0,.2)}
body.dark input,body.dark select,#app.dark input,#app.dark select{background:#1e293b;border-color:#334155;color:#e2e8f0}
body.dark .legacy-resource-name,#app.dark .legacy-resource-name{color:#64748b}
body.dark .tabs button:not(.active),#app.dark .tabs button:not(.active){background:#1e293b;border-color:#334155;color:#94a3b8}
body.dark .salary-field,#app.dark .salary-field{background:#1e293b;border-color:#334155}
body.dark .salary-field input,#app.dark .salary-field input{color:#f8fafc}
body.dark .salary-field-icon,#app.dark .salary-field-icon{background:#052e16;color:#4ade80}
body.dark .doctor-settings-btn,#app.dark .doctor-settings-btn{background:linear-gradient(135deg,#1e293b,#172033);border-color:#334155;color:#93c5fd}
body.dark .doctor-settings-btn strong,#app.dark .doctor-settings-btn strong{color:#f8fafc}
body.dark .doctor-settings-btn>b,#app.dark .doctor-settings-btn>b{background:#052e16;color:#4ade80}
body.dark .resource-avatar,#app.dark .resource-avatar{background:#1e3a5f;border-color:#334155;color:#93c5fd}
body.dark .day-check,#app.dark .day-check{background:#1e293b;border-color:#334155;color:#94a3b8}
body.dark .day-check.selected,#app.dark .day-check.selected{background:#2563eb;color:#fff}
body.dark .doctor-settings-modal,body.dark .channel-delete-modal,#app.dark .doctor-settings-modal,#app.dark .channel-delete-modal{background:#172033;border-color:#334155;color:#e2e8f0;box-shadow:0 28px 80px rgba(0,0,0,.45)}
body.dark .doctor-settings-modal-head,#app.dark .doctor-settings-modal-head{background:linear-gradient(135deg,#1e293b,#172033);border-color:#334155}
body.dark .doctor-settings-modal-head h3,body.dark .channel-delete-modal h3,#app.dark .doctor-settings-modal-head h3,#app.dark .channel-delete-modal h3{color:#f8fafc}
body.dark .resource-modal-close,#app.dark .resource-modal-close{background:#1e293b;color:#94a3b8;box-shadow:none}
body.dark .doctor-services-panel,#app.dark .doctor-services-panel{background:#1e293b;border-color:#334155}
body.dark .modal-section-title h4,#app.dark .modal-section-title h4{color:#f8fafc}
body.dark .doctor-service-option,body.dark .doctor-service-group,#app.dark .doctor-service-option,#app.dark .doctor-service-group{background:#172033;border-color:#334155;color:#cbd5e1}
body.dark .doctor-service-option.selected,body.dark .doctor-service-group.is-checked,#app.dark .doctor-service-option.selected,#app.dark .doctor-service-group.is-checked{background:#1e3a5f;border-color:#3b82f6;color:#93c5fd}
body.dark .doctor-service-group-head,#app.dark .doctor-service-group-head{background:#1e293b}
body.dark .doctor-service-group-head strong,#app.dark .doctor-service-group-head strong{color:#e2e8f0}
body.dark .doctor-services-search,#app.dark .doctor-services-search{background:#1e293b;border-color:#334155;color:#e2e8f0}
body.dark .doctor-services-all-btn,#app.dark .doctor-services-all-btn{background:#1e3a5f;border-color:#334155;color:#93c5fd}
body.dark .doctor-services-hint,#app.dark .doctor-services-hint{background:#422006;color:#fbbf24}
body.dark .doctor-settings-modal-actions,#app.dark .doctor-settings-modal-actions{background:#172033;border-color:#334155}
body.dark .channel-delete-cancel,#app.dark .channel-delete-cancel{background:#1e293b;border-color:#334155;color:#94a3b8}
body.dark .channel-modal-form input,body.dark .channel-modal-form select,#app.dark .channel-modal-form input,#app.dark .channel-modal-form select{background:#1e293b;border-color:#334155;color:#e2e8f0}
body.dark .channel-commission-rule,#app.dark .channel-commission-rule{background:#1e293b;border-color:#334155}
body.dark .channel-commission-rule.active,#app.dark .channel-commission-rule.active{background:#450a0a;border-color:#7f1d1d}
body.dark .channel-modal-preview,body.dark .channel-image-upload,#app.dark .channel-modal-preview,#app.dark .channel-image-upload{background:#1e293b;border-color:#4c1d95}
body.dark .channel-card-icon,#app.dark .channel-card-icon{background:#1e3a5f;border-color:#334155}
body.dark .channel-card-name,#app.dark .channel-card-name{color:#f8fafc}
body.dark .channel-icon-picker select,#app.dark .channel-icon-picker select{background:#1e293b;border-color:#334155;color:#e2e8f0}
body.dark .resource-row--highlight td,#app.dark .resource-row--highlight td{background:#422006!important}
body.dark .doctor-content tbody .resource-photo-cell,#app.dark .doctor-content tbody .resource-photo-cell{background:#1e293b;border-color:#334155}
@media(max-width:1100px){body.dark .doctor-content tbody tr,#app.dark .doctor-content tbody tr{border-color:#334155}}
</style>
