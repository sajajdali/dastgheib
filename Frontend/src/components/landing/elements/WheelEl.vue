<template>
  <div class="lp-wheel" :style="{ '--c': p.color || '#2563eb' }">
    <div class="lp-wheel__head">
      <strong>{{ p.title }}</strong>
      <small v-if="p.subtitle">{{ p.subtitle }}</small>
    </div>

    <div class="lp-wheel__stage">
      <span class="lp-wheel__pointer"></span>
      <svg class="lp-wheel__disc" viewBox="0 0 200 200" :style="{ transform: `rotate(${rotation}deg)`, transition: spinning ? 'transform 5s cubic-bezier(.12,.72,.08,1)' : 'none' }">
        <g v-for="(seg, i) in segments" :key="i">
          <path :d="arc(i)" :fill="seg.color || fallback[i % fallback.length]" stroke="#fff" stroke-width="1.5" />
          <text :transform="labelTransform(i)" text-anchor="middle" dominant-baseline="middle" fill="#fff" :font-size="segments.length > 8 ? 8 : 9.5" font-weight="700" font-family="Vazir, sans-serif">{{ short(seg.label) }}</text>
        </g>
        <circle cx="100" cy="100" r="16" fill="#fff" />
        <circle cx="100" cy="100" r="9" :fill="p.color || '#2563eb'" />
      </svg>
    </div>

    <div v-if="result" class="lp-wheel__result" :class="{ lose: !result.win }">
      <strong>{{ result.already ? 'شما قبلاً شرکت کرده‌اید' : (result.win ? 'تبریک! برنده شدید' : 'این بار پوچ شد') }}</strong>
      <span v-if="result.prize && result.win">جایزه: <b>{{ result.prize }}</b></span>
      <span v-else-if="result.already">نتیجهٔ چرخش قبلی شما پوچ بود.</span>
      <button v-if="result.code && result.win" type="button" class="lp-wheel__code" @click.stop="copy(result.code)">
        کد: <b dir="ltr">{{ result.code }}</b> <small>{{ copied ? 'کپی شد' : 'کپی' }}</small>
      </button>
      <small v-if="result.code && result.win">این کد را هنگام مراجعه به پذیرش اعلام کنید.</small>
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
  </div>
</template>

<script>
export default {
  name: 'WheelEl',
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true }, eid: { type: String, default: '' } },
  data: () => ({
    rotation: 0, spinning: false, asking: false, name: '', phone: '', error: '', result: null, copied: false,
    fallback: ['#2563eb', '#f59e0b', '#16a34a', '#e11d48', '#7c3aed', '#0ea5e9', '#ea580c', '#db2777'],
  }),
  computed: {
    segments() { return (this.p.segments || []).filter((s) => s && String(s.label || '').trim()) },
    step() { return 360 / Math.max(1, this.segments.length) },
  },
  methods: {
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
.lp-wheel__head strong { display: block; font-size: 19px; font-weight: 900; color: #0f172a; }
.lp-wheel__head small { display: block; font-size: 13px; color: #64748b; margin-top: 2px; }
.lp-wheel__stage { position: relative; width: min(300px, 82vw); aspect-ratio: 1; }
.lp-wheel__disc { width: 100%; height: 100%; display: block; border-radius: 50%; box-shadow: 0 0 0 6px var(--c), 0 18px 40px rgba(15,23,42,.18); }
.lp-wheel__pointer { position: absolute; top: -10px; left: 50%; transform: translateX(-50%); z-index: 2; width: 0; height: 0; border-left: 14px solid transparent; border-right: 14px solid transparent; border-top: 24px solid #0f172a; filter: drop-shadow(0 3px 4px rgba(0,0,0,.25)); }
.lp-wheel__form { display: grid; gap: 8px; width: 100%; max-width: 340px; }
.lp-wheel__form input { box-sizing: border-box; width: 100%; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px; font: inherit; font-size: 14px; background: #f8fafc; text-align: right; }
.lp-wheel__spin { width: 100%; max-width: 340px; border: 0; border-radius: 14px; padding: 14px; background: var(--c); color: #fff; font: inherit; font-weight: 800; font-size: 15px; cursor: pointer; box-shadow: 0 12px 24px color-mix(in srgb, var(--c) 30%, transparent); }
.lp-wheel__spin:disabled { opacity: .7; }
.lp-wheel__err { margin: 0; color: #dc2626; font-size: 12.5px; }
.lp-wheel__result { display: grid; gap: 6px; justify-items: center; padding: 14px; width: 100%; max-width: 340px; box-sizing: border-box; border-radius: 16px; background: #f0fdf4; color: #166534; }
.lp-wheel__result.lose { background: #f8fafc; color: #475569; }
.lp-wheel__result strong { font-size: 16px; }
.lp-wheel__code { display: inline-flex; gap: 8px; align-items: center; border: 1.5px dashed currentColor; border-radius: 12px; padding: 8px 14px; background: #fff; color: inherit; font: inherit; cursor: pointer; }
.lp-wheel__code b { font-size: 18px; letter-spacing: 2px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace !important; }
</style>
