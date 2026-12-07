<template>
  <div class="lp-discount" :class="`t-${p.template || 'card'}`" :style="{ '--c': p.color || '#e11d48' }">
    <span v-if="p.badge" class="lp-discount__badge">{{ p.badge }}</span>
    <div class="lp-discount__main">
      <div class="lp-discount__head">
        <strong>{{ p.title }}</strong>
        <small v-if="p.subtitle">{{ p.subtitle }}</small>
      </div>
      <div class="lp-discount__prices">
        <span v-if="percent > 0" class="lp-discount__percent">٪{{ percent.toLocaleString('fa-IR') }}</span>
        <div>
          <del v-if="Number(p.oldPrice) > 0">{{ money(p.oldPrice) }}</del>
          <b v-if="Number(p.newPrice) > 0">{{ money(p.newPrice) }} <em>{{ p.unit || 'تومان' }}</em></b>
        </div>
      </div>
    </div>
    <div v-if="p.showTimer && p.endsAt && !expired" class="lp-discount__timer">
      <small>زمان باقی‌مانده تا پایان تخفیف</small>
      <LpCountdown :ends-at="p.endsAt" :compact="p.template === 'horizontal'" @expired="expired = true" />
    </div>
    <button v-if="p.ctaText" type="button" class="lp-discount__cta" @click.stop="cta">{{ p.ctaText }}</button>
  </div>
</template>

<script>
import LpCountdown from './Countdown.vue'
import { safeHref } from '../schema'

export default {
  name: 'DiscountEl',
  components: { LpCountdown },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true } },
  data() { return { expired: this.p.endsAt ? Date.parse(this.p.endsAt) <= Date.now() : false } },
  computed: {
    percent() {
      const o = Number(this.p.oldPrice) || 0
      const n = Number(this.p.newPrice) || 0
      return o > 0 && n > 0 && n < o ? Math.round(((o - n) / o) * 100) : 0
    },
  },
  watch: { 'p.endsAt'(v) { this.expired = v ? Date.parse(v) <= Date.now() : false } },
  methods: {
    money(v) { return Number(v || 0).toLocaleString('fa-IR') },
    cta() {
      if (this.lp.mode === 'edit') return
      this.lp.track?.('button_click')
      if (this.p.ctaAction === 'link') {
        const href = safeHref(this.p.ctaLink)
        if (href) window.open(href, '_blank', 'noopener')
      } else if (this.p.ctaAction === 'call') {
        this.lp.call?.()
      } else {
        this.lp.openForm?.({ formTitle: this.p.title, formNote: this.p.subtitle, askPhoto: false, color: this.p.color })
      }
    },
  },
}
</script>

<style scoped>
.lp-discount { position: relative; overflow: hidden; border-radius: 20px; color: #fff; background: var(--c); padding: 22px 18px 18px; display: grid; gap: 14px; text-align: center; box-shadow: 0 16px 36px color-mix(in srgb, var(--c) 30%, transparent); }
.lp-discount__badge { justify-self: center; padding: 4px 12px; border-radius: 99px; background: rgba(255,255,255,.22); font-size: 12px; font-weight: 700; }
.lp-discount__head { display: grid; gap: 4px; }
.lp-discount__head strong { font-size: 20px; font-weight: 900; line-height: 1.5; }
.lp-discount__head small { font-size: 13px; opacity: .9; }
.lp-discount__main { display: grid; gap: 12px; }
.lp-discount__prices { display: flex; align-items: center; justify-content: center; gap: 12px; }
.lp-discount__prices > div { display: grid; gap: 2px; }
.lp-discount__prices del { font-size: 14px; opacity: .75; text-decoration-thickness: 2px; }
.lp-discount__prices b { font-size: 26px; font-weight: 900; }
.lp-discount__prices em { font-style: normal; font-size: 13px; font-weight: 500; }
.lp-discount__percent { min-width: 58px; height: 58px; border-radius: 50%; display: grid; place-items: center; background: #fff; color: var(--c); font-weight: 900; font-size: 17px; box-shadow: 0 8px 18px rgba(0,0,0,.15); }
.lp-discount__timer { display: grid; gap: 8px; }
.lp-discount__timer > small { font-size: 12px; opacity: .9; }
.lp-discount__cta { border: 0; border-radius: 14px; padding: 13px 16px; background: #fff; color: var(--c); font: inherit; font-weight: 800; font-size: 15px; cursor: pointer; }

/* افقی */
.t-horizontal { grid-template-columns: 1fr auto; text-align: right; align-items: center; padding: 16px; }
.t-horizontal .lp-discount__badge { position: absolute; top: 0; left: 16px; border-radius: 0 0 10px 10px; }
.t-horizontal .lp-discount__prices { justify-content: flex-start; }
.t-horizontal .lp-discount__timer, .t-horizontal .lp-discount__cta { grid-column: 1 / -1; }
.t-horizontal .lp-discount__percent { min-width: 48px; height: 48px; font-size: 15px; }

/* روبان */
.t-ribbon { background: #fff; color: #0f172a; border: 2px solid var(--c); box-shadow: 0 12px 30px rgba(15,23,42,.08); }
.t-ribbon .lp-discount__badge { position: absolute; top: 18px; left: -34px; transform: rotate(-45deg); width: 140px; border-radius: 0; background: var(--c); color: #fff; padding: 5px 0; }
.t-ribbon .lp-discount__prices b, .t-ribbon .lp-discount__head strong { color: var(--c); }
.t-ribbon .lp-discount__percent { background: var(--c); color: #fff; }
.t-ribbon .lp-discount__timer .lp-countdown__cell, .t-ribbon :deep(.lp-countdown__cell) { background: color-mix(in srgb, var(--c) 12%, #fff); color: var(--c); }
.t-ribbon .lp-discount__cta { background: var(--c); color: #fff; }

/* بلیت */
.t-ticket { background: #fff; color: #0f172a; border-radius: 18px; border: 1.5px dashed var(--c); box-shadow: 0 12px 30px rgba(15,23,42,.08); }
.t-ticket::before, .t-ticket::after { content: ''; position: absolute; top: 50%; width: 26px; height: 26px; border-radius: 50%; background: var(--lp-page-bg, #f5f7fb); transform: translateY(-50%); border: 1.5px dashed var(--c); }
.t-ticket::before { right: -14px; }
.t-ticket::after { left: -14px; }
.t-ticket .lp-discount__badge { background: color-mix(in srgb, var(--c) 12%, #fff); color: var(--c); }
.t-ticket .lp-discount__prices b, .t-ticket .lp-discount__head strong { color: var(--c); }
.t-ticket .lp-discount__percent { background: var(--c); color: #fff; }
.t-ticket :deep(.lp-countdown__cell) { background: color-mix(in srgb, var(--c) 10%, #fff); color: var(--c); }
.t-ticket .lp-discount__cta { background: var(--c); color: #fff; }

/* گرادیان */
.t-gradient { background: linear-gradient(135deg, var(--c), color-mix(in srgb, var(--c) 45%, #7c3aed)); }
.t-gradient::after { content: ''; position: absolute; width: 180px; height: 180px; border-radius: 50%; background: rgba(255,255,255,.1); top: -70px; left: -50px; pointer-events: none; }
</style>
