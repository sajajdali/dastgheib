<template>
  <section class="no-visit" dir="rtl">
    <div class="no-visit-head">
      <div>
        <strong>پیامک به مشتریانی که مراجعه نکرده‌اند</strong>
        <small>وقتی از آخرین مراجعهٔ مشتری تعداد روز تعیین‌شده بگذرد، پیام شما خودکار برایش ارسال می‌شود.</small>
      </div>
      <label class="no-visit-switch">
        <input v-model="form.enabled" type="checkbox" :disabled="!ready || !editable">
        <span class="no-visit-track" aria-hidden="true"></span>
        <b>{{ form.enabled ? 'فعال' : 'غیرفعال' }}</b>
      </label>
    </div>

    <p v-if="loadError" class="no-visit-error" role="alert">{{ loadError }} <button type="button" @click="load">تلاش دوباره</button></p>

    <fieldset v-else :disabled="!ready || !editable">
      <div class="no-visit-field">
        <label for="no-visit-days">تعداد روز از آخرین مراجعه</label>
        <div class="no-visit-days">
          <span class="no-visit-days-input"><input id="no-visit-days" v-model.number="form.days" type="number" inputmode="numeric" min="1" max="3650"><b>روز</b></span>
          <button v-for="day in [90, 120, 180]" :key="day" type="button" :class="{ active: form.days === day }" @click="form.days = day">{{ fa(day) }} روز</button>
        </div>
      </div>

      <div class="no-visit-field">
        <label for="no-visit-message">متن پیام</label>
        <textarea id="no-visit-message" ref="message" v-model="form.message" rows="5" maxlength="600" placeholder="مثلاً: {نام} عزیز، مدتی است شما را در {کلینیک} ندیده‌ایم. خوشحال می‌شویم دوباره میزبان شما باشیم."></textarea>
        <div class="no-visit-tools">
          <span>درج در متن:</span>
          <button type="button" @click="insert('{نام}')">نام مشتری</button>
          <button type="button" @click="insert('{کلینیک}')">نام کلینیک</button>
          <small>{{ fa(form.message.length) }} از ۶۰۰ نویسه</small>
        </div>
        <div v-if="form.message.trim()" class="no-visit-preview"><small>نمونهٔ پیام</small><p>{{ sample }}</p></div>
      </div>

      <div class="no-visit-field">
        <span class="no-visit-label">برای چه کسانی ارسال شود؟</span>
        <label class="no-visit-option" :class="{ active: form.audience === 'all' }">
          <input v-model="form.audience" type="radio" value="all" name="no-visit-audience">
          <span><b>همهٔ کسانی که از این مدت گذشته‌اند</b><small>{{ countText }}</small></span>
        </label>
        <label class="no-visit-option" :class="{ active: form.audience === 'new' }">
          <input v-model="form.audience" type="radio" value="new" name="no-visit-audience">
          <span><b>فقط کسانی که از امروز به بعد به این مدت می‌رسند</b><small>به مشتریان قدیمی‌تر پیامی فرستاده نمی‌شود.</small></span>
        </label>
      </div>

      <p class="no-visit-note">
        برای هر مراجعه فقط یک پیام ارسال می‌شود و با مراجعهٔ تازه، شمارش از نو شروع می‌شود. مشتریانی که نوبت آینده دارند پیام نمی‌گیرند.
        ارسال هر روز از ۱۰:۳۰ تا ۱۸:۳۰ و هر ساعت تا ۲۰۰ پیام است.
        <template v-if="stats.sent">تاکنون {{ fa(stats.sent) }} پیام ارسال شده؛ آخرین بار {{ faDate(stats.last_sent_at) }}.</template>
      </p>

      <button v-if="editable" type="button" class="no-visit-save" :disabled="saving || !dirty" @click="save()">{{ saving ? 'در حال ذخیره…' : 'ذخیرهٔ پیامک عدم مراجعه' }}</button>
    </fieldset>
  </section>
</template>

<script>
import axios from 'axios'
import Swal from 'sweetalert2'

const API = '/api/settings/no-visit-sms'

export default {
  name: 'NoVisitSmsSettings',
  props: {
    editable: { type: Boolean, default: false },
    clinicName: { type: String, default: '' },
  },
  data() {
    return {
      form: { enabled: false, days: 90, message: '', audience: 'all' },
      saved: { enabled: false, days: 90, message: '', audience: 'all' },
      stats: { sent: 0, last_sent_at: null },
      ready: false,
      saving: false,
      loadError: '',
      count: null,
      countTimer: null,
    }
  },
  computed: {
    dirty() { return this.ready && JSON.stringify(this.form) !== JSON.stringify(this.saved) },
    daysValid() { return Number.isInteger(this.form.days) && this.form.days >= 1 && this.form.days <= 3650 },
    countText() {
      if (!this.daysValid) return 'تعداد روز را وارد کنید.'
      return this.count === null ? 'در حال شمارش…' : `الان ${this.fa(this.count)} مشتری مشمول این پیام است.`
    },
    sample() { return this.form.message.replaceAll('{نام}', 'سارا محمدی').replaceAll('{کلینیک}', this.clinicName || 'کلینیک') },
  },
  watch: { 'form.days'() { this.scheduleCount() } },
  mounted() { this.load() },
  beforeUnmount() { clearTimeout(this.countTimer) },
  methods: {
    fa(value) { return Number(value || 0).toLocaleString('fa-IR') },
    faDate(value) { return String(value || '').replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]) },
    apply(data) {
      this.saved = { ...data.settings }
      this.form = { ...data.settings }
      this.stats = data.stats
      this.ready = true
    },
    async load() {
      this.loadError = ''
      try {
        this.apply((await axios.get(API)).data)
        this.scheduleCount()
      } catch (error) {
        this.loadError = error.response?.data?.message || 'دریافت تنظیمات انجام نشد.'
      }
    },
    scheduleCount() {
      clearTimeout(this.countTimer)
      this.count = null
      if (this.daysValid) this.countTimer = setTimeout(this.loadCount, 400)
    },
    async loadCount() {
      const days = this.form.days
      try {
        const { data } = await axios.get(`${API}/preview`, { params: { days } })
        if (days === this.form.days) this.count = data.count
        return data.count
      } catch {
        return null
      }
    },
    insert(token) {
      const field = this.$refs.message
      const start = field.selectionStart ?? this.form.message.length
      const next = this.form.message.slice(0, start) + token + this.form.message.slice(field.selectionEnd ?? start)
      if (next.length > 600) return
      this.form.message = next
      this.$nextTick(() => { field.focus(); field.setSelectionRange(start + token.length, start + token.length) })
    },
    async save() {
      if (this.saving) return false
      const warn = text => Swal.fire({ icon: 'warning', title: 'پیامک عدم مراجعه', text, confirmButtonText: 'باشه' })
      if (!this.daysValid) { await warn('تعداد روز باید عددی بین ۱ تا ۳۶۵۰ باشد.'); return false }
      if (this.form.enabled && !this.form.message.trim()) { await warn('متن پیام را بنویسید.'); return false }

      this.saving = true
      try {
        if (this.form.enabled && this.form.audience === 'all') {
          const count = await this.loadCount()
          if (count !== 0) {
            const { isConfirmed } = await Swal.fire({
              icon: 'question',
              title: 'ارسال خودکار فعال شود؟',
              text: count === null
                ? 'تعداد مشتریان مشمول مشخص نشد. با تأیید، پیام برای همهٔ کسانی که از این مدت گذشته‌اند ارسال می‌شود.'
                : `الان ${this.fa(count)} مشتری مشمول هستند و از اولین نوبت ارسال برایشان پیام فرستاده می‌شود. هزینهٔ پیامک از حساب SHSMS شما کم می‌شود.`,
              showCancelButton: true,
              confirmButtonText: 'تأیید و ذخیره',
              cancelButtonText: 'انصراف',
              reverseButtons: true,
            })
            if (!isConfirmed) return false
          }
        }
        this.apply((await axios.put(API, this.form)).data)
        Swal.fire({ icon: 'success', title: 'ذخیره شد', timer: 1500, showConfirmButton: false })
        return true
      } catch (error) {
        const data = error.response?.data
        await Swal.fire({ icon: 'error', title: 'ذخیره نشد', text: Object.values(data?.errors || {}).flat()[0] || data?.message || 'دوباره تلاش کنید.', confirmButtonText: 'باشه' })
        return false
      } finally {
        this.saving = false
      }
    },
  },
}
</script>

<style scoped>
.no-visit { --nv-text: #17243b; --nv-muted: #61718b; --nv-line: #dce5f0; --nv-bg: #fff; --nv-soft: #f5f8fd; --nv-accent: #4967d5; color: var(--nv-text); }
:global(body.dark .no-visit) { --nv-text: #e8eefb; --nv-muted: #a3b1c9; --nv-line: #34435c; --nv-bg: #18233a; --nv-soft: #1f2c46; --nv-accent: #7c97f5; }
.no-visit-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
.no-visit-head > div { display: grid; gap: 4px; }
.no-visit strong { font-size: 16px; }
.no-visit small { color: var(--nv-muted); font-size: 12px; line-height: 1.8; }
.no-visit fieldset { display: grid; gap: 20px; min-width: 0; margin: 0; padding: 0; border: 0; }
.no-visit-switch { display: inline-flex; align-items: center; gap: 8px; flex: 0 0 auto; min-height: 44px; cursor: pointer; font-size: 12px; }
.no-visit-switch input { position: absolute; width: 1px; height: 1px; opacity: 0; }
.no-visit-track { position: relative; width: 42px; height: 24px; border-radius: 99px; background: #aab7ca; transition: background .2s; }
.no-visit-track::after { content: ''; position: absolute; top: 3px; right: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; transition: transform .2s; }
.no-visit-switch input:checked + .no-visit-track { background: #359a78; }
.no-visit-switch input:checked + .no-visit-track::after { transform: translateX(-18px); }
.no-visit-switch input:focus-visible + .no-visit-track { outline: 3px solid #a9c7ff; outline-offset: 2px; }
.no-visit-field { display: grid; gap: 9px; min-width: 0; }
.no-visit-field > label:not(.no-visit-option), .no-visit-label { font-size: 13px; font-weight: 800; }
.no-visit-days, .no-visit-tools { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 12px; }
.no-visit-days-input { display: inline-flex; align-items: center; gap: 8px; margin-left: 6px; }
.no-visit-days-input input { width: 96px; height: 44px; box-sizing: border-box; padding: 0 8px; border: 1px solid var(--nv-line); border-radius: 11px; background: var(--nv-bg); color: var(--nv-text); text-align: center; font-size: 16px; font-weight: 800; }
.no-visit-days button, .no-visit-tools button { min-height: 38px; padding: 0 13px; border: 1px solid var(--nv-line); border-radius: 10px; background: var(--nv-bg); color: var(--nv-text); font-size: 12px; cursor: pointer; }
.no-visit-days button.active { border-color: var(--nv-accent); color: var(--nv-accent); font-weight: 800; }
.no-visit-tools small { margin-right: auto; }
.no-visit textarea { width: 100%; box-sizing: border-box; min-height: 130px; padding: 13px 14px; border: 1px solid var(--nv-line); border-radius: 13px; background: var(--nv-bg); color: var(--nv-text); font-size: 14px; line-height: 2; resize: vertical; }
.no-visit textarea:focus, .no-visit-days-input input:focus { outline: 2px solid var(--nv-accent); outline-offset: 1px; }
.no-visit-preview { max-width: 420px; padding: 11px 14px; border-radius: 14px 14px 14px 4px; background: var(--nv-soft); }
.no-visit-preview p { margin: 3px 0 0; white-space: pre-line; overflow-wrap: anywhere; font-size: 13px; line-height: 2; }
.no-visit-option { display: flex; align-items: flex-start; gap: 11px; padding: 13px 15px; border: 1px solid var(--nv-line); border-radius: 13px; background: var(--nv-bg); cursor: pointer; }
.no-visit-option.active { border-color: var(--nv-accent); background: var(--nv-soft); }
.no-visit-option input { flex: 0 0 auto; width: 17px; height: 17px; margin: 4px 0 0; accent-color: var(--nv-accent); }
.no-visit-option span { display: grid; gap: 2px; min-width: 0; }
.no-visit-option b { font-size: 13px; line-height: 1.8; }
.no-visit-note { margin: 0; padding: 12px 14px; border-radius: 12px; background: var(--nv-soft); color: var(--nv-muted); font-size: 12px; line-height: 2; }
.no-visit-error { padding: 12px 14px; border-radius: 12px; background: #fdecec; color: #a12626; font-size: 13px; }
.no-visit-save { justify-self: start; min-height: 46px; padding: 0 22px; border: 0; border-radius: 12px; background: #4967d5; color: #fff; font-size: 13px; font-weight: 800; cursor: pointer; }
.no-visit button:disabled { opacity: .55; cursor: default; }
@media (max-width: 600px) {
  .no-visit-head { flex-direction: column; align-items: flex-start; gap: 8px; }
  .no-visit-save { width: 100%; }
  .no-visit-tools small { width: 100%; }
}
</style>
