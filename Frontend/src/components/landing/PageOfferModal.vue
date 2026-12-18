<template>
  <Teleport to="body">
    <div class="lmod" dir="rtl" @click.self="$emit('close')">
      <section class="lmod__panel po" :class="{ dark }">
        <div class="lmod__head">
          <b>ارسال خودکار «{{ page.title }}»</b>
          <button type="button" class="lmod__x" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>
        </div>
        <p class="po__hint">هر جا تیک بزنید، همان لحظه در نوبت‌دهی یا پیگیری پیشنهاد ارسال لینک این {{ isForm ? 'فرم' : 'صفحه' }} به مراجعه‌کننده نمایش داده می‌شود (با تأیید کاربر ارسال می‌شود).</p>
        <p v-if="internal" class="lmod__err">این فرم داخلی است و برای مراجعه‌کننده ارسال نمی‌شود؛ برای ارسال، مخاطب فرم را «عمومی» کنید.</p>

        <div class="po__group">
          <b><LIcon name="calendar" :size="15" /> نوبت‌دهی — ستون «وضعیت»</b>
          <div class="po__chips">
            <button v-for="o in statuses" :key="o" type="button" :class="{ on: offer.status.includes(o) }" @click="toggle('status', o)">{{ o }}</button>
          </div>
        </div>
        <div class="po__group">
          <b><LIcon name="check" :size="15" /> نوبت‌دهی — ستون «انجام کار»</b>
          <div class="po__chips">
            <button v-for="o in dones" :key="o" type="button" :class="{ on: offer.done.includes(o) }" @click="toggle('done', o)">{{ o }}</button>
          </div>
        </div>
        <div class="po__group">
          <b><LIcon name="users" :size="15" /> پیگیری</b>
          <label class="po__check"><input v-model="offer.followup" type="checkbox"> نمایش در پنجرهٔ «پیامک اتوماتیک» ردیف پیگیری</label>
        </div>

        <div v-if="isForm && page.quiz" class="po__group">
          <b><LIcon name="trophy" :size="15" /> امتیاز آزمون در حقوق و دستمزد</b>
          <label class="lmod__f">
            <span>ارزش هر امتیاز (تومان)</span>
            <input v-model="scoreValue" class="lmod__in" type="text" inputmode="numeric" dir="ltr" placeholder="0">
            <small>امتیاز هر پاسخ‌دهندهٔ دارای حساب (فرم داخلی) × این مبلغ، در «حقوق و دستمزد» همان ماه حساب می‌شود؛ منفی هم کسر می‌شود. ۰ یعنی بی‌اثر.</small>
          </label>
        </div>

        <p v-if="error" class="lmod__err">{{ error }}</p>
        <div class="lmod__actions">
          <button type="button" class="lmod__btn" @click="$emit('close')">انصراف</button>
          <button type="button" class="lmod__btn primary" :disabled="saving" @click="save"><LIcon name="save" :size="16" /> {{ saving ? 'در حال ذخیره…' : 'ذخیره' }}</button>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios'
import LIcon from './LIcon.vue'
import './modal.css'

export const OFFER_STATUSES = ['آمد', 'وقت داده شد', 'در انتظار وقت', 'کنسل شد', 'پاسخ نداد', 'پیگیری']
export const OFFER_DONE = ['انجام شد', 'انجام نشد', 'ترمیم', 'انتقال', 'مشاوره']

const digits = (v) => String(v ?? '').replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[^\d]/g, '')

export default {
  name: 'PageOfferModal',
  components: { LIcon },
  props: { page: { type: Object, required: true }, kind: { type: String, default: 'landing' }, dark: Boolean },
  emits: ['close', 'saved'],
  data() {
    const o = this.page.offer || {}
    return {
      statuses: OFFER_STATUSES,
      dones: OFFER_DONE,
      offer: { status: [...(o.status || [])], done: [...(o.done || [])], followup: !!o.followup },
      scoreValue: Number(this.page.score_value || 0) ? Number(this.page.score_value).toLocaleString('en-US') : '',
      saving: false,
      error: '',
    }
  },
  computed: {
    isForm() { return this.kind === 'form' },
    internal() { return this.isForm && this.page.audience === 'internal' },
  },
  watch: {
    scoreValue(v) {
      const n = digits(v)
      const formatted = n ? Number(n).toLocaleString('en-US') : ''
      if (formatted !== v) this.scoreValue = formatted
    },
  },
  methods: {
    toggle(key, value) {
      const list = this.offer[key]
      this.offer[key] = list.includes(value) ? list.filter((x) => x !== value) : [...list, value]
    },
    async save() {
      this.saving = true
      this.error = ''
      try {
        const payload = { offer: this.offer }
        if (this.isForm && this.page.quiz) payload.score_value = Number(digits(this.scoreValue) || 0)
        const { data } = await axios.put(`/api/landing-pages/${this.page.id}/offer`, payload)
        this.$emit('saved', { id: this.page.id, offer: data.offer, score_value: data.score_value })
        this.$emit('close')
      } catch (e) {
        this.error = e.response?.data?.message || 'ذخیره انجام نشد.'
      } finally {
        this.saving = false
      }
    },
  },
}
</script>

<style scoped>
.po { max-width: 520px; }
.po__hint { margin: 0 0 12px; font-size: 12.5px; line-height: 1.9; color: #64748b; }
.po__group { border: 1px solid #e2e8f0; border-radius: 14px; padding: 12px; margin-bottom: 10px; }
.po__group > b { display: flex; align-items: center; gap: 6px; font-size: 13px; margin-bottom: 10px; }
.po__chips { display: flex; flex-wrap: wrap; gap: 6px; }
.po__chips button { border: 1px solid #cbd5e1; background: #fff; color: #334155; border-radius: 999px; padding: 6px 12px; font: inherit; font-size: 12.5px; cursor: pointer; }
.po__chips button.on { background: #2563eb; border-color: #2563eb; color: #fff; }
.po__check { display: flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer; }
.po__check input { width: 17px; height: 17px; accent-color: #2563eb; }
.dark .po__group { border-color: #334155; }
.dark .po__chips button { background: #0f172a; border-color: #334155; color: #e2e8f0; }
.dark .po__chips button.on { background: #2563eb; border-color: #2563eb; color: #fff; }
.dark .po__hint { color: #94a3b8; }
</style>
