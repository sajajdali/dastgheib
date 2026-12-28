<template>
  <div class="fr" :class="[`tpl-${tpl}`, { 'in-device': inDevice }]" :style="rootStyle" dir="rtl">
    <div v-if="settings.bgImage" class="fr-bg" :style="{ backgroundImage: `url('${settings.bgImage}')`, opacity: bgOpacity }"></div>

    <div class="fr-inner">
      <!-- بعد از ارسال -->
      <div v-if="done" class="fr-done">
        <span class="fr-done__ic"><LIcon name="check" :size="34" /></span>
        <b>{{ done.message }}</b>
        <div v-if="done.max_score" class="fr-score">
          امتیاز شما: <strong>{{ fa(done.score) }}</strong> از {{ fa(done.max_score) }}
        </div>
        <button v-if="done.review && !reviewOpen" type="button" class="fr-btn ghost" @click="reviewOpen = true">مشاهدهٔ پاسخ‌های درست و غلط</button>
        <div v-if="reviewOpen" class="fr-review">
          <template v-for="pg in pages" :key="pg.id">
            <div v-for="el in pg.elements.filter((e) => isQuestion(e.type))" :key="el.id" class="fr-el">
              <FormField :element="el" :model-value="answers[el.id]" mode="preview" :template="tpl" :review="done.review[el.id] || null" />
            </div>
          </template>
        </div>
      </div>

      <template v-else>
        <div v-if="pages.length > 1" class="fr-steps" aria-hidden="true">
          <i v-for="(pg, i) in pages" :key="pg.id" :class="{ on: i <= step }"></i>
        </div>

        <div class="fr-page">
          <div v-for="el in visibleElements" :key="el.id" class="fr-el" :class="`t-${el.type}`">
            <FormField
              :model-value="answers[el.id]"
              :element="el"
              :mode="mode === 'preview' ? 'preview' : 'public'"
              :template="tpl"
              :error="errors[el.id] || ''"
              @update:model-value="setAnswer(el.id, $event)"
              @commit="onCommit(el)"
            />
          </div>
          <div v-if="auto && !isLast && question" class="fr-auto">
            <button v-if="showConfirm" type="button" class="fr-btn" :style="navStyle()" @click="next">ثبت پاسخ</button>
            <button v-else-if="!question.props?.required && isEmpty(question, answers[question.id])" type="button" class="fr-skip" @click="next">رد کردن این سؤال</button>
          </div>
          <p v-if="!visibleElements.length" class="fr-empty">این صفحه هنوز سؤالی ندارد.</p>
        </div>

        <p v-if="submitError" class="fr-error">{{ submitError }}</p>

        <div class="fr-nav" :style="{ justifyContent: navJustify }">
          <button v-if="step > 0" type="button" class="fr-btn ghost" :style="navStyle(true)" @click="go(-1)">{{ nav.prevText || 'مرحلهٔ قبل' }}</button>
          <button v-if="!isLast && (!auto || !question)" type="button" class="fr-btn" :style="navStyle()" @click="next">{{ nav.nextText || 'مرحلهٔ بعد' }}</button>
          <button v-if="isLast" type="button" class="fr-btn" :style="navStyle()" :disabled="sending" @click="send">{{ sending ? 'در حال ارسال…' : (nav.submitText || 'ارسال') }}</button>
        </div>
      </template>

      <footer v-if="clinic && clinic.name" class="fr-foot">
        <img v-if="clinic.logo_url" :src="clinic.logo_url" alt="">
        <span>{{ clinic.name }}</span>
      </footer>
    </div>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'
import FormField from './FormField.vue'
import { formVars, isQuestion, publishedPages, splitPagesForAutoAdvance } from './formSchema'

/** پاسخ این نوع‌ها با یک انتخاب کامل می‌شود؛ بقیه (چندانتخابی، فایل، امضا، متن بلند…) با «ثبت پاسخ» ثبت می‌شوند. */
const AUTO_DELAY_MS = 380
const instantType = (el) => (el.type === 'choice' && el.props?.mode !== 'checkbox') || ['rating', 'date', 'phone'].includes(el.type)

const SIZES = { sm: { padding: '8px 16px', fontSize: '13px' }, md: { padding: '11px 22px', fontSize: '14px' }, lg: { padding: '14px 30px', fontSize: '16px' } }

export default {
  name: 'FormRenderer',
  components: { LIcon, FormField },
  provide() {
    return { lp: { mode: this.mode === 'preview' ? 'preview' : 'public', track: () => {}, autoplayOwner: '' } }
  },
  props: {
    content: { type: Object, default: () => ({ pages: [] }) },
    settings: { type: Object, default: () => ({}) },
    mode: { type: String, default: 'public' }, // preview | public
    submit: { type: Function, default: null },
    clinic: { type: Object, default: null },
    inDevice: Boolean,
  },
  data: () => ({ step: 0, answers: {}, errors: {}, sending: false, submitError: '', done: null, reviewOpen: false, revisited: false }),
  computed: {
    auto() { return !!this.settings.autoAdvance },
    pages() {
      const pages = publishedPages(this.content?.pages || [])
      return this.auto ? splitPagesForAutoAdvance(pages) : pages
    },
    question() { return (this.page.elements || []).find((e) => isQuestion(e.type)) || null },
    /** «ثبت پاسخ» فقط وقتی پاسخی هست که با یک انتخاب تمام نمی‌شود، یا کاربر به سؤال پاسخ‌داده برگشته است. */
    showConfirm() {
      return !this.isEmpty(this.question, this.answers[this.question.id]) && (this.revisited || this.question.type === 'phone' || !instantType(this.question))
    },
    page() { return this.pages[this.step] || { elements: [], nav: {} } },
    isLast() { return this.step >= this.pages.length - 1 },
    tpl() { return this.settings.template === 'line' ? 'line' : 'box' },
    nav() { return this.page.nav || {} },
    navJustify() { return { right: 'flex-start', left: 'flex-end', center: 'center' }[this.nav.align || 'center'] },
    bgOpacity() { return Math.max(0, Math.min(100, Number(this.settings.bgOpacity ?? 35))) / 100 },
    rootStyle() { return { ...formVars(this.settings), background: this.settings.bgColor || '#f5f7fb' } },
    /** کاوری که در صفحهٔ اول «تکرار در همهٔ صفحه‌ها» دارد بالای صفحه‌های بعدی هم می‌آید. */
    repeatedCovers() {
      return (this.pages[0]?.elements || []).filter((e) => e.type === 'cover' && e.props?.repeat)
    },
    visibleElements() {
      const own = this.page.elements || []
      return this.step > 0 ? [...this.repeatedCovers, ...own] : own
    },
  },
  beforeUnmount() { clearTimeout(this.advanceTimer) },
  methods: {
    isQuestion,
    fa(v) { return Number(v || 0).toLocaleString('fa-IR', { maximumFractionDigits: 2 }) },
    setAnswer(id, value) {
      const changed = this.answers[id] !== value
      this.answers[id] = value
      if (changed) this.planAdvance(id)
      if (this.errors[id]) {
        const next = { ...this.errors }
        delete next[id]
        this.errors = next
      }
    },
    planAdvance(id) {
      clearTimeout(this.advanceTimer)
      const q = this.question
      if (!this.auto || this.isLast || q?.id !== id || !instantType(q) || this.isEmpty(q, this.answers[id])) return
      // شمارهٔ نیمه‌کاره هنوز پاسخ نیست؛ خطا هم وسط تایپ نشان داده نمی‌شود.
      if (q.type === 'phone' && !/^0\d{10}$/.test(this.digits(this.answers[id]))) return
      const step = this.step
      this.advanceTimer = setTimeout(() => { if (this.step === step) this.next() }, AUTO_DELAY_MS)
    },
    /** Enter در پاسخ یک‌خطی = ثبت همان پاسخ. */
    onCommit(el) {
      if (this.auto && !this.isLast && this.question?.id === el.id && !this.isEmpty(el, this.answers[el.id])) this.next()
    },
    digits(v) { return String(v ?? '').replace(/[۰-۹]/g, (c) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(c)).replace(/\D/g, '') },
    navStyle(ghost = false) {
      const size = SIZES[this.nav.size] || SIZES.md
      const color = this.nav.color || this.settings.accent || '#2563eb'
      return {
        ...size,
        borderRadius: `${Number(this.nav.radius ?? 12)}px`,
        background: ghost ? 'transparent' : color,
        color: ghost ? color : (this.nav.textColor || '#fff'),
        borderColor: color,
      }
    },
    isEmpty(el, v) {
      if (v === null || v === undefined || v === '') return true
      if (Array.isArray(v)) return v.length === 0
      if (typeof v === 'string') return !v.trim()
      return false
    },
    validate(elements) {
      const errors = {}
      for (const el of elements) {
        if (!isQuestion(el.type)) continue
        const v = this.answers[el.id]
        if (el.props?.required && this.isEmpty(el, v)) errors[el.id] = 'پاسخ به این سؤال الزامی است.'
        else if (el.type === 'phone' && !this.isEmpty(el, v)) {
          const d = this.digits(v)
          if (!/^(0|98)?9\d{9}$/.test(d) && !/^0\d{9,10}$/.test(d)) errors[el.id] = 'شماره معتبر نیست.'
        }
      }
      this.errors = errors
      const first = Object.keys(errors)[0]
      if (first) this.scrollToQuestion(first)
      return !first
    },
    scrollToQuestion(id) {
      this.$nextTick(() => this.$el.querySelector(`[data-qid="${id}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }))
    },
    /** ابتدای مرحله: نزدیک‌ترین والدی که واقعاً اسکرول دارد (پیش‌نمایش ویرایشگر) وگرنه خود صفحه. */
    scrollToTop() {
      document.activeElement?.blur?.() // صفحه‌کلید موبایل باز نماند
      this.$nextTick(() => {
        let box = this.$el.parentElement
        while (box && box !== document.body && !(/auto|scroll/.test(getComputedStyle(box).overflowY) && box.scrollHeight > box.clientHeight)) box = box.parentElement
        const scroller = box && box !== document.body ? box : window
        scroller.scrollTo({ top: 0, behavior: 'instant' })
      })
    },
    next() {
      if (!this.validate(this.page.elements || [])) return
      this.go(1)
    },
    go(dir) {
      clearTimeout(this.advanceTimer)
      this.step = Math.max(0, Math.min(this.pages.length - 1, this.step + dir))
      this.submitError = ''
      this.revisited = !!this.question && !this.isEmpty(this.question, this.answers[this.question.id])
      this.scrollToTop()
    },
    async send() {
      const all = this.pages.flatMap((p) => p.elements || [])
      if (!this.validate(this.page.elements || [])) return
      if (!this.validate(all)) {
        // سؤال الزامیِ صفحهٔ قبلی جا مانده
        const missing = Object.keys(this.errors)[0]
        const idx = this.pages.findIndex((p) => (p.elements || []).some((e) => e.id === missing))
        if (idx >= 0) {
          this.step = idx
          this.scrollToQuestion(missing)
        }
        return
      }
      const form = new FormData()
      const plain = {}
      for (const el of all) {
        if (!isQuestion(el.type)) continue
        const v = this.answers[el.id]
        if (this.isEmpty(el, v)) continue
        if (el.type === 'file' || el.type === 'audio') v.forEach((file) => form.append(`files[${el.id}][]`, file, file.name))
        else plain[el.id] = v
      }
      form.append('answers', JSON.stringify(plain))
      this.sending = true
      this.submitError = ''
      try {
        const res = this.submit ? await this.submit(form) : { message: this.settings.thankYou || 'پاسخ شما ثبت شد.' }
        if (res?.after === 'redirect' && res.redirect_url && this.mode === 'public') {
          window.location.href = res.redirect_url
          return
        }
        this.done = res || {}
        this.scrollToTop()
      } catch (e) {
        this.submitError = e.message || 'ارسال انجام نشد.'
      } finally {
        this.sending = false
      }
    },
  },
}
</script>

<style scoped>
.fr { position: relative; min-height: 100%; box-sizing: border-box; padding: 20px 14px 40px; -webkit-font-smoothing: antialiased; }
.fr :deep(*) { font-family: inherit; }
.fr-bg { position: fixed; inset: 0; z-index: 0; background: center/cover no-repeat; pointer-events: none; }
.fr.in-device .fr-bg { position: fixed; }
.fr-inner { position: relative; z-index: 1; max-width: 640px; margin: 0 auto; display: grid; gap: 14px; }
.fr-steps { display: flex; gap: 5px; }
.fr-steps i { flex: 1; height: 5px; border-radius: 99px; background: rgba(148,163,184,.35); }
.fr-steps i.on { background: var(--f-accent); }
.fr-page { display: grid; gap: 18px; padding: 20px 18px; border-radius: 20px; background: var(--f-card, #fff); box-shadow: 0 12px 34px rgba(15,23,42,.08); }
.fr-el.t-cover { margin: -20px -18px 0; overflow: hidden; border-radius: 20px 20px 0 0; }
.fr-empty { margin: 0; text-align: center; opacity: .55; font-size: 13px; padding: 20px 0; }
.fr-nav { display: flex; flex-wrap: wrap; gap: 8px; }
.fr-auto { display: flex; justify-content: center; }
.fr-auto:empty { display: none; }
.fr-skip { border: 0; background: transparent; color: inherit; opacity: .65; font: inherit; font-size: 13px; text-decoration: underline; text-underline-offset: 4px; padding: 10px 14px; cursor: pointer; }
.fr-btn { border: 1.5px solid var(--f-accent); background: var(--f-accent); color: #fff; padding: 11px 22px; border-radius: 12px; font: inherit; font-weight: 800; cursor: pointer; box-shadow: 0 8px 18px rgba(15,23,42,.12); }
.fr-btn.ghost { background: transparent; color: var(--f-accent); box-shadow: none; }
.fr-btn:disabled { opacity: .6; cursor: default; }
.fr-error { margin: 0; color: #dc2626; font-size: 13px; font-weight: 700; text-align: center; }
.fr-done { display: grid; justify-items: center; gap: 12px; padding: 34px 20px; border-radius: 22px; background: rgba(255,255,255,.92); text-align: center; box-shadow: 0 12px 34px rgba(15,23,42,.08); }
.fr-done__ic { width: 66px; height: 66px; border-radius: 50%; display: grid; place-items: center; background: #dcfce7; color: #16a34a; }
.fr-done b { font-size: 16px; line-height: 1.9; white-space: pre-line; }
.fr-score { font-size: 14px; padding: 8px 14px; border-radius: 12px; background: #f5f3ff; color: #5b21b6; }
.fr-score strong { font-size: 18px; }
.fr-review { width: 100%; display: grid; gap: 16px; text-align: right; }
.fr-foot { display: flex; align-items: center; justify-content: center; gap: 8px; font-size: 12px; opacity: .6; padding-top: 8px; }
.fr-foot img { width: 22px; height: 22px; border-radius: 6px; object-fit: contain; }
</style>
