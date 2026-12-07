<template>
  <div v-if="remaining > 0" class="lp-countdown" :class="{ compact }">
    <div v-for="part in parts" :key="part.label" class="lp-countdown__cell">
      <b>{{ part.value }}</b>
      <small>{{ part.label }}</small>
    </div>
  </div>
</template>

<script>
// تایمر شمارش معکوس؛ با رسیدن به صفر خودش را پنهان می‌کند و رویداد expired می‌فرستد.
export default {
  name: 'LpCountdown',
  props: { endsAt: { type: String, default: '' }, compact: Boolean },
  emits: ['expired'],
  data: () => ({ now: Date.now(), timer: null }),
  computed: {
    end() { const t = Date.parse(this.endsAt); return Number.isFinite(t) ? t : 0 },
    remaining() { return Math.max(0, this.end - this.now) },
    parts() {
      const s = Math.floor(this.remaining / 1000)
      const pad = (n) => String(n).padStart(2, '0').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d])
      const list = [
        { label: 'روز', value: pad(Math.floor(s / 86400)) },
        { label: 'ساعت', value: pad(Math.floor((s % 86400) / 3600)) },
        { label: 'دقیقه', value: pad(Math.floor((s % 3600) / 60)) },
        { label: 'ثانیه', value: pad(s % 60) },
      ]
      return Math.floor(s / 86400) ? list : list.slice(1)
    },
  },
  watch: {
    remaining(v, old) { if (old > 0 && v === 0) this.$emit('expired') },
  },
  mounted() { this.timer = setInterval(() => { this.now = Date.now() }, 1000) },
  beforeUnmount() { clearInterval(this.timer) },
}
</script>

<style scoped>
.lp-countdown { display: flex; gap: 6px; justify-content: center; direction: rtl; }
.lp-countdown__cell { min-width: 52px; padding: 7px 4px; border-radius: 12px; background: rgba(255,255,255,.18); display: grid; gap: 1px; text-align: center; backdrop-filter: blur(4px); }
.lp-countdown__cell b { font-size: 20px; font-weight: 900; line-height: 1.2; font-variant-numeric: tabular-nums; }
.lp-countdown__cell small { font-size: 10.5px; opacity: .85; }
.compact .lp-countdown__cell { min-width: 42px; padding: 5px 3px; }
.compact .lp-countdown__cell b { font-size: 16px; }
</style>
