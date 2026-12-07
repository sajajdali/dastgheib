<template>
  <div class="lp-booking" :class="{ disabled: !lp.bookingEnabled }" :style="{ '--c': p.color || '#2563eb' }">
    <div class="lp-booking__head">
      <span><LIcon name="booking" :size="22" /></span>
      <div>
        <strong>{{ p.title }}</strong>
        <small>{{ lp.bookingEnabled ? p.note : 'ماژول وقت‌دهی آنلاین فعال نیست' }}</small>
      </div>
    </div>
    <div class="lp-booking__fields">
      <input v-model.trim="name" type="text" placeholder="نام و نام خانوادگی" :disabled="!active" autocomplete="name">
      <input v-model.trim="phone" type="tel" inputmode="tel" placeholder="شماره موبایل" :disabled="!active" autocomplete="tel" dir="ltr">
      <input v-model.trim="date" type="text" placeholder="روز و ساعت دلخواه (مثلاً شنبه عصر)" :disabled="!active">
    </div>
    <p v-if="error" class="lp-booking__err">{{ error }}</p>
    <p v-if="done" class="lp-booking__ok"><LIcon name="check" :size="16" /> {{ done }}</p>
    <button v-else type="button" :disabled="!active || sending" @click.stop="submit">{{ sending ? 'در حال ثبت…' : p.buttonText }}</button>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'BookingEl',
  components: { LIcon },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true } },
  data: () => ({ name: '', phone: '', date: '', sending: false, error: '', done: '' }),
  computed: { active() { return this.lp.bookingEnabled && this.lp.mode !== 'edit' } },
  methods: {
    async submit() {
      this.error = ''
      if (!this.name || !this.phone) { this.error = 'نام و شماره موبایل را وارد کنید.'; return }
      const form = new FormData()
      form.append('name', this.name)
      form.append('phone', this.phone)
      form.append('preferred_date', this.date)
      form.append('source', 'booking')
      this.sending = true
      try {
        this.done = await this.lp.submitLead(form)
      } catch (e) {
        this.error = e.message
      } finally {
        this.sending = false
      }
    },
  },
}
</script>

<style scoped>
.lp-booking { display: grid; gap: 12px; padding: 16px; border-radius: 20px; background: #fff; border: 1px solid #e2e8f0; box-shadow: 0 12px 30px rgba(15,23,42,.07); }
.lp-booking.disabled { filter: grayscale(1); opacity: .65; }
.lp-booking__head { display: flex; gap: 12px; align-items: center; }
.lp-booking__head > span { width: 46px; height: 46px; flex: 0 0 46px; border-radius: 14px; display: grid; place-items: center; background: color-mix(in srgb, var(--c) 12%, #fff); color: var(--c); }
.lp-booking__head strong { display: block; font-size: 16px; font-weight: 800; color: #0f172a; }
.lp-booking__head small { display: block; font-size: 12.5px; color: #64748b; line-height: 1.8; }
.lp-booking__fields { display: grid; gap: 8px; }
.lp-booking input { width: 100%; box-sizing: border-box; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px; font: inherit; font-size: 14px; background: #f8fafc; color: #0f172a; text-align: right; }
.lp-booking input:focus { outline: 2px solid color-mix(in srgb, var(--c) 40%, transparent); background: #fff; }
.lp-booking input:disabled { background: #f1f5f9; color: #94a3b8; }
.lp-booking button { border: 0; border-radius: 14px; padding: 14px; background: var(--c); color: #fff; font: inherit; font-weight: 800; cursor: pointer; }
.lp-booking button:disabled { opacity: .55; cursor: default; }
.lp-booking__err { margin: 0; color: #dc2626; font-size: 12.5px; }
.lp-booking__ok { margin: 0; display: flex; gap: 6px; align-items: center; color: #16a34a; font-size: 13.5px; font-weight: 700; line-height: 1.8; }
</style>
