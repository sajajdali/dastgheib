<template>
  <div class="lp-wheel" :class="[`is-${theme.key}`, { 'is-preview': preview }]" :style="{ '--c': color }">
    <div v-if="!preview" class="lp-wheel__head">
      <strong>{{ p.title }}</strong>
      <small v-if="p.subtitle">{{ p.subtitle }}</small>
    </div>

    <div class="lp-wheel__machine">
      <div class="lp-wheel__stage">
        <span class="lp-wheel__rim" :class="`rim-${theme.rim}`"></span>
        <span
          v-for="b in bulbs"
          :key="b.i"
          class="lp-wheel__bulb"
          :style="{ left: `${b.x}%`, top: `${b.y}%`, '--bulb': theme.bulbColor, animationDelay: `${(b.i % 2) * 0.6}s` }"
        ></span>
        <svg
          class="lp-wheel__disc"
          viewBox="0 0 200 200"
          :style="{ left: `${theme.inset}%`, top: `${theme.inset}%`, width: `${100 - theme.inset * 2}%`, height: `${100 - theme.inset * 2}%`, transform: `rotate(${rotation}deg)`, transition: spinning ? 'transform 5s cubic-bezier(.12,.72,.08,1)' : 'none' }"
        >
          <defs>
            <radialGradient :id="`shade-${uid}`" cx="50%" cy="50%" r="50%">
              <stop offset="55%" stop-color="#fff" stop-opacity="0" />
              <stop offset="100%" stop-color="#000" stop-opacity=".18" />
            </radialGradient>
          </defs>
          <g v-for="(seg, i) in segments" :key="i">
            <path :d="arc(i)" :fill="segColor(seg, i)" :stroke="theme.key === 'neon' ? '#0b0f19' : '#fff'" :stroke-width="theme.key === 'neon' ? 1 : 1.5" />
            <text
              :transform="labelTransform(i)"
              text-anchor="middle"
              dominant-baseline="middle"
              :fill="textColor(i)"
              :font-size="segments.length > 8 ? 8 : 9.5"
              font-weight="800"
              font-family="Vazir, sans-serif"
            >{{ short(seg.label) }}</text>
          </g>
          <circle v-if="theme.shade" cx="100" cy="100" r="96" :fill="`url(#shade-${uid})`" />
          <template v-if="theme.hub === 'classic'">
            <circle cx="100" cy="100" r="16" fill="#fff" />
            <circle cx="100" cy="100" r="9" :fill="color" />
          </template>
        </svg>
        <span v-if="theme.hub !== 'classic'" class="lp-wheel__hub" :class="`hub-${theme.hub}`"></span>
        <span class="lp-wheel__pointer" :class="`ptr-${theme.pointer}`"></span>
      </div>
      <div v-if="theme.stand" class="lp-wheel__stand"><span></span></div>
    </div>

    <template v-if="!preview">
      <div v-if="result" class="lp-wheel__result" :class="{ lose: !result.win, expired: result.win && result.expired }">
        <strong>{{ result.already ? (result.win ? 'شما قبلاً برنده شده‌اید' : 'شما قبلاً شرکت کرده‌اید') : (result.win ? '🎉 تبریک! شما برنده شدید' : 'این بار پوچ شد') }}</strong>
        <span v-if="result.prize && result.win">جایزهٔ شما: <b>{{ result.prize }}</b></span>
        <span v-else-if="result.already">نتیجهٔ چرخش قبلی شما پوچ بود.</span>
        <button v-if="result.code && result.win" type="button" class="lp-wheel__code" @click.stop="copy(result.code)">
          کد تخفیف: <b dir="ltr">{{ result.code }}</b> <small>{{ copied ? 'کپی شد' : 'کپی' }}</small>
        </button>
        <span v-if="result.win && result.expires_at" class="lp-wheel__exp">تاریخ انقضا: <b>{{ jalali(result.expires_at) }}</b></span>
        <small v-if="result.win && result.expired" class="lp-wheel__exp-note">مهلت استفاده از این جایزه تمام شده است.</small>
        <small v-else-if="result.win && result.expires_at">شما تا تاریخ فوق فرصت دارید از جایزهٔ خود استفاده کنید.</small>
        <small v-if="result.code && result.win && !result.expired">این کد را هنگام مراجعه به پذیرش اعلام کنید.</small>
      </div>
      <template v-else>
        <div v-if="asking" class="lp-wheel__form">
          <input v-model.trim="name" type="text" placeholder="نام و نام خانوادگی" autocomplete="name">
          <input v-model.trim="phone" type="tel" inputmode="tel" placeholder="شماره موبایل" autocomplete="tel" dir="ltr">
        </div>
        <p v-if="error" class="lp-wheel__err">{{ error }}</p>
        <button type="button" class="lp-wheel__spin" :disabled="spinning" @click.stop="go">
          {{ spinning ? 'در حال چرخش…' : (asking ? 'ثبت و چرخاندن' : p.buttonText || 'چرخاندن گردونه') }}
        </button>
      </template>
    </template>
  </div>
</template>

<script>
import { wheelTheme } from './wheelThemes.js'

let uidSeq = 0

export default {
  name: 'WheelEl',
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true }, eid: { type: String, default: '' }, preview: Boolean },
  data: () => ({
    uid: `w${++uidSeq}`,
    rotation: 0, spinning: false, asking: false, name: '', phone: '', error: '', result: null, copied: false,
    fallback: ['#2563eb', '#f59e0b', '#16a34a', '#e11d48', '#7c3aed', '#0ea5e9', '#ea580c', '#db2777'],
  }),
  computed: {
    segments() { return (this.p.segments || []).filter((s) => s && String(s.label || '').trim()) },
    step() { return 360 / Math.max(1, this.segments.length) },
    theme() { return wheelTheme(this.p.theme) },
    color() { return this.p.color || this.theme.color },
    bulbs() {
      const n = this.theme.bulbs || 0
      const r = 50 - this.theme.inset / 2
      return Array.from({ length: n }, (_, i) => {
        const a = (i / n) * Math.PI * 2
        return { i, x: 50 + r * Math.sin(a), y: 50 - r * Math.cos(a) }
      })
    },
  },
  methods: {
    segColor(seg, i) {
      if (this.theme.duotone) return i % 2 ? '#fff' : this.color
      return seg.color || this.fallback[i % this.fallback.length]
    },
    textColor(i) {
      if (this.theme.duotone) return i % 2 ? this.color : '#fff'
      return this.theme.text
    },
    jalali(iso) {
      const d = new Date(iso)
      return Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString('fa-IR-u-ca-persian', { year: 'numeric', month: '2-digit', day: '2-digit' })
    },
    arc(i) {
      const a0 = (i * this.step - 90) * Math.PI / 180
      const a1 = ((i + 1) * this.step - 90) * Math.PI / 180
      const r = 96
      const x0 = 100 + r * Math.cos(a0); const y0 = 100 + r * Math.sin(a0)
      const x1 = 100 + r * Math.cos(a1); const y1 = 100 + r * Math.sin(a1)
      const large = this.step > 180 ? 1 : 0
      return `M100 100 L${x0.toFixed(2)} ${y0.toFixed(2)} A${r} ${r} 0 ${large} 1 ${x1.toFixed(2)} ${y1.toFixed(2)} Z`
    },
    labelTransform(i) {
      const mid = i * this.step + this.step / 2
      return `rotate(${mid} 100 100) translate(100 38) rotate(90)`
    },
    short(text) { const t = String(text || ''); return t.length > 14 ? `${t.slice(0, 13)}…` : t },
    async go() {
      this.error = ''
      if (this.lp.mode === 'edit') return
      if (this.segments.length < 2) { this.error = 'گردونه هنوز تنظیم نشده است.'; return }
      if (!this.asking) { this.asking = true; return }
      if (!this.name || !this.phone) { this.error = 'برای شرکت در گردونه نام و شماره موبایل لازم است.'; return }
      this.spinning = true
      try {
        const res = await this.lp.spin({ element_id: this.eid, name: this.name, phone: this.phone })
        const target = 360 - (res.index * this.step + this.step / 2)
        const base = this.rotation - (this.rotation % 360)
        this.rotation = base + 360 * 6 + target
        setTimeout(() => {
          this.spinning = false
          // فقط وقتی کد نشان داده می‌شود که سرور صراحتاً برنده اعلام کرده باشد
          const win = res.win === true && !!res.code
          this.result = { ...res, win, code: win ? res.code : null }
        }, 5100)
      } catch (e) {
        this.spinning = false
        this.error = e.message
      }
    },
    async copy(code) {
      try { await navigator.clipboard.writeText(code); this.copied = true; setTimeout(() => { this.copied = false }, 1800) } catch { /* ignore */ }
    },
  },
}
</script>

<style scoped>
.lp-wheel { display: grid; gap: 14px; justify-items: center; padding: 18px 14px; border-radius: 22px; background: #fff; border: 1px solid #e2e8f0; box-shadow: 0 14px 34px rgba(15,23,42,.08); text-align: center; }
.lp-wheel.is-preview { padding: 0; border: 0; box-shadow: none; background: transparent; gap: 0; }
.lp-wheel__head strong { display: block; font-size: 19px; font-weight: 900; color: #0f172a; }
.lp-wheel__head small { display: block; font-size: 13px; color: #64748b; margin-top: 2px; }
.lp-wheel__machine { display: grid; justify-items: center; width: min(300px, 82vw); }
.is-preview .lp-wheel__machine { width: 100%; }
.lp-wheel__stage { position: relative; width: 100%; aspect-ratio: 1; }
.lp-wheel__disc { position: absolute; display: block; border-radius: 50%; }
.lp-wheel__rim { position: absolute; inset: 0; border-radius: 50%; pointer-events: none; }

/* قاب‌ها */
.rim-classic { box-shadow: 0 0 0 6px var(--c), 0 18px 40px rgba(15,23,42,.18); }
.rim-solid { background: radial-gradient(circle, color-mix(in srgb, var(--c) 70%, #000) 0 85%, var(--c) 86% 100%); box-shadow: inset 0 0 0 3px color-mix(in srgb, var(--c) 60%, #fff), 0 18px 40px rgba(15,23,42,.25); }
.rim-neon { background: radial-gradient(circle, #0b0f19 0 86%, transparent 87%), conic-gradient(#f43f5e, #f59e0b, #facc15, #22c55e, #06b6d4, #6366f1, #d946ef, #f43f5e); box-shadow: 0 18px 40px rgba(15,23,42,.3); }
.rim-thin { background: #1f2937; box-shadow: 0 0 0 2px #475569, 0 22px 40px rgba(15,23,42,.28); }
.rim-soft { background: #fff; box-shadow: 0 0 0 3px color-mix(in srgb, var(--c) 45%, #fff), 0 16px 34px color-mix(in srgb, var(--c) 22%, transparent); }

/* چراغ‌ها */
.lp-wheel__bulb { position: absolute; width: 4.2%; aspect-ratio: 1; border-radius: 50%; transform: translate(-50%, -50%); background: radial-gradient(circle at 35% 35%, #fff, var(--bulb) 60%); box-shadow: 0 0 6px var(--bulb); animation: lp-bulb 1.2s ease-in-out infinite alternate; }
.is-pastel .lp-wheel__bulb { background: color-mix(in srgb, var(--c) 55%, #fff); box-shadow: none; animation: none; width: 3.4%; }
@keyframes lp-bulb { from { opacity: 1; } to { opacity: .45; } }

/* مرکز */
.lp-wheel__hub { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); border-radius: 50%; z-index: 2; pointer-events: none; }
.hub-gold { width: 15%; aspect-ratio: 1; background: radial-gradient(circle at 35% 30%, #fff7d6, #f5c451 45%, #b7791f); box-shadow: 0 3px 8px rgba(0,0,0,.35); }
.hub-dark { width: 12%; aspect-ratio: 1; background: radial-gradient(circle at 35% 30%, #475569, #0f172a 70%); border: 3px solid #e2e8f0; box-shadow: 0 3px 8px rgba(0,0,0,.4); }
.hub-dome { width: 26%; aspect-ratio: 1; background: radial-gradient(circle at 35% 30%, #fca5a5, #ef4444 45%, #991b1b); box-shadow: 0 6px 14px rgba(0,0,0,.35); }
.hub-soft { width: 14%; aspect-ratio: 1; background: #fff; border: 4px solid var(--c); box-shadow: 0 3px 10px rgba(15,23,42,.18); }

/* نشانگر */
.lp-wheel__pointer { position: absolute; left: 50%; z-index: 3; pointer-events: none; }
.ptr-triangle { top: -10px; transform: translateX(-50%); width: 0; height: 0; border-left: 14px solid transparent; border-right: 14px solid transparent; border-top: 24px solid #0f172a; filter: drop-shadow(0 3px 4px rgba(0,0,0,.25)); }
.is-pastel .ptr-triangle { border-top-color: var(--c); }
.ptr-pin { top: -3%; width: 9%; aspect-ratio: 1; transform: translateX(-50%) rotate(-45deg); border-radius: 50% 50% 50% 0; background: linear-gradient(135deg, #fff3c4, #f5b301 55%, #b7791f); box-shadow: 0 3px 6px rgba(0,0,0,.35); }
.ptr-bar { top: -2%; width: 4%; height: 14%; transform: translateX(-50%); border-radius: 0 0 99px 99px; background: linear-gradient(#fde68a, #f59e0b); box-shadow: 0 0 10px rgba(245,158,11,.7); }
.ptr-drop { top: -9%; transform: translateX(-50%); width: 0; height: 0; border-left: 12px solid transparent; border-right: 12px solid transparent; border-top: 20px solid #dc2626; filter: drop-shadow(0 2px 3px rgba(0,0,0,.3)); }
.is-preview .ptr-triangle { top: -6px; border-left-width: 9px; border-right-width: 9px; border-top-width: 15px; }
.is-preview .ptr-drop { border-left-width: 8px; border-right-width: 8px; border-top-width: 13px; }

/* پایه */
.lp-wheel__stand { position: relative; width: 52%; height: 0; padding-bottom: 22%; margin-top: -4%; }
.lp-wheel__stand::before { content: ''; position: absolute; inset: 0 8% 18% 8%; background: linear-gradient(color-mix(in srgb, var(--c) 85%, #fff), color-mix(in srgb, var(--c) 75%, #000)); clip-path: polygon(22% 0, 78% 0, 100% 100%, 0 100%); }
.lp-wheel__stand span { position: absolute; left: 0; right: 0; bottom: 0; height: 22%; border-radius: 4px; background: color-mix(in srgb, var(--c) 70%, #000); box-shadow: 0 6px 12px rgba(0,0,0,.25); }

.lp-wheel__form { display: grid; gap: 8px; width: 100%; max-width: 340px; }
.lp-wheel__form input { box-sizing: border-box; width: 100%; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px; font: inherit; font-size: 14px; background: #f8fafc; text-align: right; }
.lp-wheel__spin { width: 100%; max-width: 340px; border: 0; border-radius: 14px; padding: 14px; background: var(--c); color: #fff; font: inherit; font-weight: 800; font-size: 15px; cursor: pointer; box-shadow: 0 12px 24px color-mix(in srgb, var(--c) 30%, transparent); }
.lp-wheel__spin:disabled { opacity: .7; }
.lp-wheel__err { margin: 0; color: #dc2626; font-size: 12.5px; }
.lp-wheel__result { display: grid; gap: 6px; justify-items: center; padding: 14px; width: 100%; max-width: 340px; box-sizing: border-box; border-radius: 16px; background: #f0fdf4; color: #166534; }
.lp-wheel__result.lose { background: #f8fafc; color: #475569; }
.lp-wheel__result.expired { background: #fef2f2; color: #991b1b; }
.lp-wheel__result strong { font-size: 16px; }
.lp-wheel__code { display: inline-flex; gap: 8px; align-items: center; border: 1.5px dashed currentColor; border-radius: 12px; padding: 8px 14px; background: #fff; color: inherit; font: inherit; cursor: pointer; }
.lp-wheel__code b { font-size: 18px; letter-spacing: 2px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace !important; }
.lp-wheel__exp b { font-size: 15px; }
.lp-wheel__exp-note { font-weight: 800; }
</style>
