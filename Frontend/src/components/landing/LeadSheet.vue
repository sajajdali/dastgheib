<template>
  <Teleport to="body">
    <Transition name="lp-sheet">
      <div v-if="open" class="lp-sheet" dir="rtl" @click.self="$emit('close')">
        <section class="lp-sheet__panel" :style="{ '--c': color }" role="dialog" aria-modal="true">
          <span class="lp-sheet__grip"></span>
          <button type="button" class="lp-sheet__x" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>

          <div v-if="done" class="lp-sheet__done">
            <span><LIcon name="check" :size="30" :stroke="2.6" /></span>
            <p>{{ done }}</p>
            <button type="button" @click="$emit('close')">بستن</button>
          </div>

          <form v-else @submit.prevent="submit">
            <h3>{{ config.formTitle || 'ثبت درخواست' }}</h3>
            <p v-if="config.formNote" class="lp-sheet__note">{{ config.formNote }}</p>
            <label><span>نام و نام خانوادگی</span><input v-model.trim="name" type="text" autocomplete="name" required></label>
            <label><span>شماره موبایل</span><input v-model.trim="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" placeholder="09xxxxxxxxx" required></label>
            <label v-if="config.askMessage"><span>توضیحات</span><textarea v-model.trim="message" rows="3"></textarea></label>
            <div v-if="config.askPhoto" class="lp-sheet__photo">
              <span>عکس (اختیاری)</span>
              <button type="button" @click="pickPhoto">
                <img v-if="preview" :src="preview" alt="">
                <template v-else><LIcon name="camera" :size="22" /><small>انتخاب یا گرفتن عکس</small></template>
              </button>
              <input ref="file" type="file" accept="image/*" hidden @change="onPhoto">
            </div>
            <p v-if="error" class="lp-sheet__err">{{ error }}</p>
            <button type="submit" class="lp-sheet__submit" :disabled="sending">{{ sending ? 'در حال ارسال…' : 'ارسال' }}</button>
          </form>
        </section>
      </div>
    </Transition>
  </Teleport>
</template>

<script>
import LIcon from './LIcon.vue'
import { compressImage } from './media'

export default {
  name: 'LeadSheet',
  components: { LIcon },
  props: { open: Boolean, config: { type: Object, default: () => ({}) }, submitLead: { type: Function, required: true } },
  emits: ['close'],
  data: () => ({ name: '', phone: '', message: '', photo: null, preview: '', sending: false, error: '', done: '' }),
  computed: { color() { return this.config.color || '#2563eb' } },
  watch: {
    open(v) {
      document.documentElement.style.overflow = v ? 'hidden' : ''
      if (v) { this.error = ''; this.done = '' }
    },
  },
  beforeUnmount() { document.documentElement.style.overflow = '' },
  methods: {
    pickPhoto() { this.$refs.file.click() },
    async onPhoto(e) {
      const file = e.target.files?.[0]
      if (!file) return
      try { this.photo = await compressImage(file, 1600, 0.8) } catch { this.photo = file }
      if (this.preview) URL.revokeObjectURL(this.preview)
      this.preview = URL.createObjectURL(this.photo)
    },
    async submit() {
      this.error = ''
      if (!this.name || !this.phone) { this.error = 'نام و شماره موبایل را وارد کنید.'; return }
      const form = new FormData()
      form.append('name', this.name)
      form.append('phone', this.phone)
      if (this.message) form.append('message', this.message)
      if (this.photo) form.append('photo', this.photo)
      this.sending = true
      try {
        this.done = await this.submitLead(form)
        this.name = ''; this.phone = ''; this.message = ''; this.photo = null; this.preview = ''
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
.lp-sheet { position: fixed; inset: 0; z-index: 10040; background: rgba(15, 23, 42, .45); display: flex; align-items: flex-end; justify-content: center; font-family: Vazir, sans-serif; backdrop-filter: blur(2px); }
.lp-sheet__panel { position: relative; width: 100%; max-width: 520px; max-height: 92vh; overflow: auto; box-sizing: border-box; background: #fff; border-radius: 26px 26px 0 0; padding: 12px 18px calc(18px + env(safe-area-inset-bottom)); box-shadow: 0 -20px 50px rgba(15,23,42,.2); }
@media (min-width: 640px) { .lp-sheet { align-items: center; } .lp-sheet__panel { border-radius: 24px; } }
.lp-sheet__grip { display: block; width: 44px; height: 5px; border-radius: 9px; background: #e2e8f0; margin: 0 auto 10px; }
.lp-sheet__x { position: absolute; top: 12px; left: 12px; width: 34px; height: 34px; border: 0; border-radius: 50%; background: #f1f5f9; color: #475569; display: grid; place-items: center; cursor: pointer; }
form { display: grid; gap: 12px; }
h3 { margin: 6px 0 0; font-size: 18px; font-weight: 900; color: #0f172a; }
.lp-sheet__note { margin: -4px 0 2px; font-size: 13px; color: #64748b; line-height: 1.9; }
label { display: grid; gap: 6px; }
label span, .lp-sheet__photo > span { font-size: 12.5px; color: #475569; font-weight: 600; }
input, textarea { box-sizing: border-box; width: 100%; border: 1px solid #e2e8f0; border-radius: 12px; padding: 13px 12px; font: inherit; font-size: 15px; background: #f8fafc; color: #0f172a; text-align: right; }
input:focus, textarea:focus { outline: 2px solid color-mix(in srgb, var(--c) 40%, transparent); background: #fff; }
.lp-sheet__photo { display: grid; gap: 6px; }
.lp-sheet__photo button { height: 110px; border: 1.5px dashed #cbd5e1; border-radius: 14px; background: #f8fafc; color: #64748b; display: grid; place-items: center; align-content: center; gap: 6px; font: inherit; cursor: pointer; overflow: hidden; padding: 0; }
.lp-sheet__photo img { width: 100%; height: 100%; object-fit: cover; }
.lp-sheet__err { margin: 0; color: #dc2626; font-size: 12.5px; }
.lp-sheet__submit { border: 0; border-radius: 14px; padding: 15px; background: var(--c); color: #fff; font: inherit; font-size: 15.5px; font-weight: 800; cursor: pointer; }
.lp-sheet__submit:disabled { opacity: .6; }
.lp-sheet__done { display: grid; justify-items: center; gap: 12px; text-align: center; padding: 18px 6px 6px; }
.lp-sheet__done > span { width: 68px; height: 68px; border-radius: 50%; display: grid; place-items: center; background: #dcfce7; color: #16a34a; }
.lp-sheet__done p { margin: 0; font-size: 15px; line-height: 2; color: #0f172a; white-space: pre-line; }
.lp-sheet__done button { border: 0; border-radius: 12px; padding: 12px 28px; background: #0f172a; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
.lp-sheet-enter-active, .lp-sheet-leave-active { transition: opacity .25s; }
.lp-sheet-enter-active .lp-sheet__panel, .lp-sheet-leave-active .lp-sheet__panel { transition: transform .3s cubic-bezier(.2,.8,.2,1); }
.lp-sheet-enter-from, .lp-sheet-leave-to { opacity: 0; }
.lp-sheet-enter-from .lp-sheet__panel, .lp-sheet-leave-to .lp-sheet__panel { transform: translateY(100%); }
</style>
