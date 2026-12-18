<template>
  <div class="lp-page" :class="{ 'has-float': floatingButton, motion: motionOn, 'is-mobile-only': mode === 'public' }" :style="pageStyle" dir="rtl">
    <div v-if="settings.bgImage" class="lp-page__bg" :style="{ backgroundImage: `url('${settings.bgImage}')`, opacity: Math.max(5, Math.min(100, Number(settings.bgOpacity ?? 35))) / 100 }"></div>
    <div class="lp-page__inner">
      <section
        v-for="container in containers"
        :key="container.id"
        class="lp-c"
        :class="[`is-${container.layout}`, { bleed: container.fullBleed, stack: container.stackOnMobile !== false, rev: container.mobileOrder === 'end' }]"
        :style="containerStyle(container)"
      >
        <div class="lp-c__grid" :style="gridStyle(container)">
          <div v-for="(column, ci) in visibleColumns(container)" :key="ci" class="lp-col">
            <div v-for="element in column" :key="element.id" class="lp-el" :class="`t-${element.type}`">
              <LandingElement :element="element" />
            </div>
          </div>
        </div>
      </section>

      <section v-if="suggested.length" class="lp-suggest">
        <h3>خدمات پیشنهادی ما</h3>
        <div class="lp-suggest__list">
          <a v-for="item in suggested" :key="item.slug" :href="`/l/${item.slug}`" class="lp-suggest__card">
            <span class="lp-suggest__img" :style="item.cover ? { backgroundImage: `url('${item.cover}')` } : {}"></span>
            <b>{{ item.title }}</b>
            <small v-if="item.description">{{ item.description }}</small>
          </a>
        </div>
      </section>

      <footer v-if="clinic.name" class="lp-foot">
        <img v-if="clinic.logo_url" :src="clinic.logo_url" alt="">
        <span>{{ clinic.name }}</span>
      </footer>
    </div>

    <div v-if="floatingButton" class="lp-float-bar">
      <button type="button" :style="{ background: floatingButton.props.color, color: floatingButton.props.textColor, borderRadius: `${floatingButton.props.radius ?? 14}px` }" @click="runButton(floatingButton.props)">
        <LIcon v-if="floatingButton.props.action === 'call'" name="phone" :size="18" />
        {{ floatingButton.props.text }}
      </button>
    </div>

    <a v-if="callPhone" class="lp-float-call" :class="{ raised: floatingButton }" :href="mode === 'public' ? `tel:${callPhone}` : undefined" aria-label="تماس با مرکز" @click="track('call_click')">
      <LIcon name="phone" :size="24" :stroke="2" />
    </a>

    <LeadSheet :open="sheetOpen" :config="sheetConfig" :submit-lead="submitLead" @close="sheetOpen = false" />
  </div>
</template>

<script>
import LandingElement from './LandingElement.vue'
import LeadSheet from './LeadSheet.vue'
import LIcon from './LIcon.vue'
import { leadPhotoMaxCount, safeHref, toEnDigits, wantsLeadPhoto } from './schema'

/**
 * رندر کامل صفحه برای «پیش‌نمایش» و «صفحهٔ عمومی».
 * api: { track(type), lead(FormData) => message, spin(payload) => result }
 */
export default {
  name: 'LandingRenderer',
  components: { LandingElement, LeadSheet, LIcon },
  provide() {
    const vm = this
    // getterها روی پراپ‌های واکنشی vm هستند تا تغییرشان به المان‌ها برسد.
    return {
      lp: {
        get mode() { return vm.mode },
        get bookingEnabled() { return vm.bookingEnabled },
        get autoplayOwner() { return vm.autoplayOwner },
        track: (type) => vm.track(type),
        submitLead: (form) => vm.submitLead(form),
        spin: (payload) => vm.api.spin(payload),
        openForm: (config) => vm.openForm(config),
        runButton: (props) => vm.runButton(props),
        call: () => vm.call(),
      },
    }
  },
  props: {
    content: { type: Object, default: () => ({ containers: [] }) },
    settings: { type: Object, default: () => ({}) },
    mode: { type: String, default: 'public' },
    api: { type: Object, required: true },
    bookingEnabled: Boolean,
    clinic: { type: Object, default: () => ({}) },
    suggested: { type: Array, default: () => [] },
  },
  data: () => ({ sheetOpen: false, sheetConfig: {}, observer: null }),
  computed: {
    containers() { return this.content?.containers || [] },
    allElements() { return this.containers.flatMap((c) => (c.columns || []).flat()) },
    floatingButton() { return this.allElements.find((e) => e.type === 'button' && e.props?.floating) || null },
    // اگر ویدیو و صدا هر دو پخش خودکار داشته باشند، فقط اولین المان در صفحه خودکار پخش می‌شود.
    autoplayOwner() {
      const first = this.allElements.find((e) => ['video', 'audio'].includes(e.type) && e.props?.autoplay)
      return first?.id || ''
    },
    callPhone() {
      if (!this.settings.floatingCall) return ''
      return toEnDigits(this.settings.callPhone || this.clinic.phone || '').replace(/[^\d+]/g, '')
    },
    motionOn() { return this.settings.motion !== false },
    pageStyle() {
      return {
        '--lp-page-bg': this.settings.bgColor || '#f5f7fb',
        background: this.settings.bgColor || '#f5f7fb',
        color: this.settings.textColor || '#1e293b',
        fontFamily: `${this.settings.font || 'Vazir'}, Vazir, sans-serif !important`,
      }
    },
  },
  mounted() { this.setupReveal() },
  updated() { this.observeNew() },
  beforeUnmount() { this.observer?.disconnect() },
  methods: {
    visibleColumns(container) {
      return container.layout === 'split' ? (container.columns || [[], []]).slice(0, 2) : [(container.columns || [[]])[0] || []]
    },
    containerStyle(c) {
      return {
        marginTop: `${Number(c.gapTop ?? 16)}px`,
        background: c.bg || 'transparent',
        padding: `${Number(c.padding ?? 16)}px`,
        borderRadius: c.fullBleed ? 0 : `${Number(c.radius || 0)}px`,
      }
    },
    gridStyle(c) {
      if (c.layout !== 'split') return {}
      const r = Math.max(25, Math.min(75, Number(c.ratio || 50)))
      return { '--cols': `${r}fr ${100 - r}fr` }
    },
    setupReveal() {
      if (!this.motionOn || !('IntersectionObserver' in window)) {
        this.$el.querySelectorAll?.('.lp-el').forEach((el) => el.classList.add('in'))
        return
      }
      this.observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) { entry.target.classList.add('in'); this.observer.unobserve(entry.target) }
        })
      }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 })
      this.observeNew()
    },
    observeNew() {
      if (!this.observer) {
        this.$el.querySelectorAll?.('.lp-el:not(.in)').forEach((el) => el.classList.add('in'))
        return
      }
      this.$el.querySelectorAll('.lp-el:not(.in):not([data-obs])').forEach((el) => { el.dataset.obs = '1'; this.observer.observe(el) })
    },
    track(type) { if (this.mode === 'public') this.api.track?.(type) },
    async submitLead(form) { return this.api.lead(form) },
    openForm(config = {}) {
      // askPhoto پیش‌فرض روشن است مگر صریحاً false؛ تعداد عکس پیش‌فرض ۳ است.
      const askPhoto = wantsLeadPhoto(config)
      this.sheetConfig = { ...config, askPhoto, photoMaxCount: askPhoto ? leadPhotoMaxCount(config) : 0 }
      this.sheetOpen = true
    },
    call() {
      const phone = toEnDigits(this.settings.callPhone || this.clinic.phone || '').replace(/[^\d+]/g, '')
      if (phone && this.mode === 'public') window.location.href = `tel:${phone}`
    },
    runButton(props) {
      this.track('button_click')
      if (props.action === 'link') {
        const href = safeHref(props.link)
        if (href && this.mode === 'public') window.open(href, href.startsWith('tel:') ? '_self' : '_blank', 'noopener')
      } else if (props.action === 'call') {
        this.track('call_click')
        this.call()
      } else {
        this.openForm(props)
      }
    },
  },
}
</script>

<style>
/* فونت انتخابی صفحه/المان باید بر قانون سراسری font-family برنامه غلبه کند */
.lp-page *, .le-frame * { font-family: inherit !important; }
</style>

<style scoped>
.lp-page { min-height: 100%; box-sizing: border-box; container-type: inline-size; padding-bottom: 32px; -webkit-font-smoothing: antialiased; }
.lp-page.has-float { padding-bottom: 104px; }
.lp-page__inner { position: relative; z-index: 1; max-width: 1040px; margin: 0 auto; }
.lp-page { position: relative; }
.lp-page__bg { position: fixed; inset: 0; z-index: 0; background: center/cover no-repeat; pointer-events: none; }
/* صفحهٔ عمومی همیشه ستون موبایل (بازدیدکننده‌ها عمدتاً موبایلی‌اند؛ دسکتاپ هم همان چیدمان) */
.lp-page.is-mobile-only .lp-page__inner { max-width: 430px; width: 100%; }
.lp-page.is-mobile-only .is-split.stack .lp-c__grid { grid-template-columns: 1fr; }
.lp-page.is-mobile-only .is-split.stack.rev .lp-col:first-child { order: 2; }
.lp-c { box-sizing: border-box; }
.lp-c:first-child { margin-top: 0 !important; }
.lp-c__grid { display: grid; gap: 14px; }
.is-split .lp-c__grid { grid-template-columns: var(--cols, 1fr 1fr); align-items: center; }
.lp-col { display: grid; gap: 12px; min-width: 0; align-content: start; }
.lp-el { min-width: 0; }

/* موشن ملایم ظاهر شدن با اسکرول */
.motion .lp-el { opacity: 0; transform: translateY(18px); transition: opacity .7s ease, transform .7s cubic-bezier(.2,.7,.2,1); }
.motion .lp-el.in { opacity: 1; transform: none; }
.motion .lp-el.t-cover { opacity: 1; transform: none; }
@media (prefers-reduced-motion: reduce) { .motion .lp-el { opacity: 1; transform: none; transition: none; } }

@container (max-width: 640px) {
  .is-split.stack .lp-c__grid { grid-template-columns: 1fr; }
  .is-split.stack.rev .lp-col:first-child { order: 2; }
}
@container (min-width: 900px) {
  .lp-page:not(.is-mobile-only) .lp-c:not(.bleed) { margin-inline: 16px; }
}

.lp-suggest { padding: 28px 16px 0; }
.lp-suggest h3 { margin: 0 0 12px; font-size: 18px; font-weight: 800; }
.lp-suggest__list { display: flex; gap: 10px; overflow-x: auto; scroll-snap-type: x mandatory; padding-bottom: 6px; }
.lp-suggest__card { flex: 0 0 min(220px, 64%); scroll-snap-align: start; display: grid; gap: 6px; padding: 8px 8px 12px; border-radius: 18px; background: #fff; border: 1px solid #e2e8f0; text-decoration: none; color: #0f172a; }
.lp-suggest__img { aspect-ratio: 16/10; border-radius: 12px; background: linear-gradient(135deg, #dbeafe, #ede9fe) center/cover no-repeat; }
.lp-suggest__card b { font-size: 14px; padding: 0 4px; }
.lp-suggest__card small { font-size: 12px; color: #64748b; padding: 0 4px; line-height: 1.8; }

.lp-foot { display: flex; align-items: center; justify-content: center; gap: 8px; padding: 28px 16px 8px; color: #94a3b8; font-size: 12.5px; }
.lp-foot img { width: 28px; height: 28px; object-fit: contain; border-radius: 8px; }

.lp-float-bar { position: fixed; z-index: 40; left: 0; right: 0; bottom: 0; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); background: linear-gradient(180deg, transparent, rgba(255,255,255,.92) 35%); display: flex; justify-content: center; }
.lp-float-bar button { width: 100%; max-width: 520px; display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 0; padding: 15px 18px; font: inherit; font-size: 15.5px; font-weight: 800; cursor: pointer; box-shadow: 0 14px 30px rgba(15,23,42,.22); animation: lpFloatIn .5s cubic-bezier(.2,.8,.2,1) both; }
@keyframes lpFloatIn { from { transform: translateY(120%); } to { transform: none; } }

.lp-float-call { position: fixed; z-index: 41; right: 16px; bottom: calc(18px + env(safe-area-inset-bottom)); width: 56px; height: 56px; border-radius: 50%; display: grid; place-items: center; background: #16a34a; color: #fff; box-shadow: 0 12px 26px rgba(22,163,74,.4); text-decoration: none; animation: lpRing 2.6s infinite; }
.lp-float-call.raised { bottom: calc(90px + env(safe-area-inset-bottom)); }
@keyframes lpRing { 0%, 100% { box-shadow: 0 12px 26px rgba(22,163,74,.4), 0 0 0 0 rgba(22,163,74,.45); } 50% { box-shadow: 0 12px 26px rgba(22,163,74,.4), 0 0 0 12px rgba(22,163,74,0); } }
</style>
