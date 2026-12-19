<template>
  <Teleport to="body">
    <div class="fpr-overlay" dir="rtl">
      <form class="fpr" role="dialog" aria-modal="true" aria-labelledby="fpr-name" @submit.prevent="save">
        <button type="button" class="fpr-close" title="بستن بدون ثبت پیگیری" aria-label="بستن بدون ثبت پیگیری" :disabled="saving" @click="$emit('close')">×</button>
        <header>
          <PatientAvatar :src="row.profileThumbnailUrl || ''" :patient="{ first_name: row.lastname }" :level="row.customerLevel || 'silver'" :size="56" />
          <strong id="fpr-name">{{ row.lastname || 'بدون نام' }}</strong>
        </header>
        <label>
          <span>تاریخ پیگیری بعدی</span>
          <DatePicker v-model="date" format="YYYY-MM-DD" display-format="jYYYY/jMM/jDD" :min="today" :disable="isDisabledDay" :editable="false" auto-submit append-to="body" popover-class="fpr-calendar" input-class="fpr-date" placeholder="انتخاب تاریخ" @open="raiseCalendar" />
        </label>
        <label>
          <span>توضیحات پیگیری</span>
          <textarea v-model="note" rows="4" maxlength="2000" placeholder="در جدول پیگیری نوبت‌ها نمایش داده می‌شود"></textarea>
        </label>
        <p v-if="error" class="fpr-error" role="alert">{{ error }}</p>
        <button type="submit" class="fpr-save" :disabled="saving">{{ saving ? 'در حال ثبت…' : 'ثبت در پیگیری‌ها' }}</button>
        <button v-if="canSendCancelSms" type="button" class="fpr-sms" :disabled="saving" @click="$emit('cancel-sms')">ارسال پیامک کنسلی</button>
      </form>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios';
import moment from 'moment-jalaali';
import DatePicker from 'vue3-persian-datetime-picker';
import PatientAvatar from '../PatientAvatar.vue';

// پنجرهٔ ثبت پیگیری در وقت‌دهی جدولی. بستن با ضربدر فقط پیگیری را ثبت نمی‌کند؛ وضعیت انتخاب‌شده می‌ماند.
export default {
  name: 'FollowupPrompt',
  components: { DatePicker, PatientAvatar },
  props: {
    row: { type: Object, required: true },
    reason: { type: String, required: true },
    defaultDate: { type: String, default: '' },
    isActiveDay: { type: Function, default: () => true },
    canSendCancelSms: { type: Boolean, default: false },
  },
  emits: ['close', 'saved', 'cancel-sms'],
  data() { return { date: this.defaultDate, note: '', saving: false, error: '', today: moment().format('YYYY-MM-DD') }; },
  mounted() { window.addEventListener('keydown', this.onKey); },
  beforeUnmount() { window.removeEventListener('keydown', this.onKey); },
  methods: {
    onKey(event) { if (event.key === 'Escape' && !this.saving && !document.querySelector('.vpd-wrapper')) this.$emit('close'); },
    isDisabledDay(value) { return !this.isActiveDay(moment(value)); },
    raiseCalendar(picker) {
      this.$nextTick(() => { (picker?.$refs?.picker || document.querySelector('body > .vpd-wrapper'))?.style.setProperty('z-index', '2147483640', 'important'); });
    },
    async save() {
      if (!this.date) { this.error = 'تاریخ پیگیری بعدی را انتخاب کنید.'; return; }
      this.saving = true; this.error = '';
      try {
        await axios.post(`/api/appointments/${this.row.appointmentId}/followups`, { due_date: this.date, reason: this.reason, note: this.note.trim() || null });
        this.$emit('saved', this.date);
      } catch (error) {
        this.error = Object.values(error.response?.data?.errors || {})[0]?.[0] || error.response?.data?.message || 'ثبت پیگیری انجام نشد؛ دوباره تلاش کنید.';
      } finally { this.saving = false; }
    },
  },
};
</script>

<style scoped>
.fpr-overlay{position:fixed;inset:0;z-index:2147483600;display:grid;place-items:center;padding:16px;background:rgba(15,23,42,.5)}
.fpr{position:relative;display:grid;gap:14px;width:min(400px,100%);padding:20px;border-radius:16px;background:#fff;color:#0f172a;font-family:Vazir,sans-serif}
.fpr header{display:flex;align-items:center;gap:12px;padding-left:44px}
.fpr header strong{font-size:17px;overflow-wrap:anywhere}
.fpr-close{position:absolute;top:14px;left:14px;width:36px;height:36px;border:0;border-radius:10px;background:#dc2626;color:#fff;font-size:22px;line-height:1;cursor:pointer}
.fpr-close:hover{background:#b91c1c}
.fpr label{display:grid;gap:6px;font-size:13px;font-weight:700}
.fpr textarea,.fpr :deep(.fpr-date){width:100%;box-sizing:border-box;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#0f172a;font-family:inherit;font-size:14px}
.fpr textarea{padding:10px 12px;resize:vertical;line-height:1.8}.fpr :deep(.fpr-date){height:42px;text-align:center}
.fpr textarea:focus-visible{outline:2px solid #2563eb;outline-offset:1px}
.fpr-error{margin:0;color:#b91c1c;font-size:13px}
.fpr-save{height:46px;border:0;border-radius:10px;background:#2563eb;color:#fff;font-family:inherit;font-size:14px;font-weight:800;cursor:pointer}
.fpr-save:hover{background:#1d4ed8}.fpr-save:disabled{opacity:.6;cursor:wait}
.fpr-sms{justify-self:center;border:0;background:none;color:#475569;font-family:inherit;font-size:12px;text-decoration:underline;cursor:pointer}
</style>

<style>
body.dark .fpr,body.dark .fpr textarea,body.dark .fpr .fpr-date{background:#1b2436;color:#e8edf6;border-color:#3a465c}
body.dark .fpr-error{color:#fca5a5}body.dark .fpr-sms{color:#b6c2d6}
</style>
