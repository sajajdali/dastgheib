<template>
  <Teleport to="body">
    <div class="lmod" dir="rtl" @click.self="$emit('close')">
      <section class="lmod__panel" :class="{ dark }">
        <div class="lmod__head">
          <b>ارسال پیامک «{{ page.title }}»</b>
          <button type="button" class="lmod__x" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>
        </div>
        <div class="lmod__cards">
          <button type="button" class="lmod__card" :class="{ on: mode === 'single' }" @click="mode = 'single'"><b><LIcon name="phone" :size="16" /> تکی</b><small>یک شماره و نام گیرنده</small></button>
          <button type="button" class="lmod__card" :class="{ on: mode === 'bulk' }" @click="mode = 'bulk'"><b><LIcon name="users" :size="16" /> گروهی</b><small>چند شماره؛ هر خط یک شماره</small></button>
        </div>
        <template v-if="mode === 'single'">
          <label class="lmod__f"><span>شمارهٔ موبایل</span><input v-model.trim="phone" class="lmod__in" type="tel" dir="ltr" inputmode="tel" placeholder="09xxxxxxxxx"></label>
          <label class="lmod__f"><span>نام گیرنده (اختیاری)</span><input v-model.trim="name" class="lmod__in" type="text" maxlength="120"></label>
        </template>
        <label v-else class="lmod__f">
          <span>شماره‌ها</span>
          <textarea v-model="bulk" class="lmod__in" rows="7" dir="ltr" placeholder="09121234567&#10;09351234567"></textarea>
          <small>{{ fa(bulkList.length) }} شماره — با Enter، ویرگول یا فاصله جدا کنید (حداکثر ۵۰۰).</small>
        </label>
        <small class="lmod__f"><small>لینک کوتاه صفحه با الگوی پیامک «لندینگ» از تنظیمات پیامک ارسال می‌شود.</small></small>
        <p v-if="error" class="lmod__err">{{ error }}</p>
        <p v-if="result" class="lmod__ok">{{ result }}</p>
        <div class="lmod__actions">
          <button type="button" class="lmod__btn" @click="$emit('close')">بستن</button>
          <button type="button" class="lmod__btn primary" :disabled="sending || !targets.length" @click="send"><LIcon name="sms" :size="16" /> {{ sending ? 'در حال ارسال…' : `ارسال به ${fa(targets.length)} شماره` }}</button>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios'
import LIcon from './LIcon.vue'
import './modal.css'

export default {
  name: 'PageSmsModal',
  components: { LIcon },
  props: { page: { type: Object, required: true }, dark: Boolean },
  emits: ['close'],
  data: () => ({ mode: 'single', phone: '', name: '', bulk: '', sending: false, error: '', result: '' }),
  computed: {
    bulkList() { return this.bulk.split(/[\s,،;]+/).map((x) => x.trim()).filter(Boolean) },
    targets() { return this.mode === 'single' ? (this.phone ? [this.phone] : []) : this.bulkList.slice(0, 500) },
  },
  methods: {
    fa(v) { return Number(v || 0).toLocaleString('fa-IR') },
    async send() {
      this.sending = true
      this.error = ''
      this.result = ''
      try {
        const { data } = await axios.post(`/api/landing-pages/${this.page.id}/sms`, { phones: this.targets, name: this.mode === 'single' ? this.name : '' })
        this.result = `${this.fa(data.sent)} پیامک ارسال شد${data.failed?.length ? ` — ${this.fa(data.failed.length)} ناموفق` : ''}${data.invalid ? ` — ${this.fa(data.invalid)} شمارهٔ نامعتبر` : ''}.`
        if (this.mode === 'single') { this.phone = ''; this.name = '' }
      } catch (e) {
        const d = e.response?.data
        this.error = d?.failed?.[0]?.message || d?.message || 'ارسال انجام نشد.'
      } finally {
        this.sending = false
      }
    },
  },
}
</script>
