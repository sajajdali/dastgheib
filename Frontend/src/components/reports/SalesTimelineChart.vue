<template>
  <div class="stl" :class="{ 'stl--dark': dark }">
    <div class="stl-summary">
      <div class="stl-legend" role="list" aria-label="راهنمای نمودار">
        <span role="listitem"><i class="stl-swatch stl-swatch--revenue"></i>درآمد</span>
        <span role="listitem"><i class="stl-swatch stl-swatch--profit"></i>سود خالص</span>
      </div>
      <div v-if="hasData" class="stl-totals">
        <span>جمع درآمد <b class="rpt-money">{{ money(totals.revenue) }}</b></span>
        <span>جمع سود <b class="rpt-money" :class="{ 'stl-neg': totals.profit < 0 }">{{ money(totals.profit) }}</b></span>
      </div>
    </div>

    <div v-if="!hasData" class="stl-empty">
      <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19V5"/><path d="M4 19h16"/><path d="m7 15 4-4 3 3 5-6"/></svg>
      <span>{{ emptyText }}</span>
    </div>

    <div v-else class="stl-frame" ref="frame">
      <svg class="stl-axis" :width="AXIS_W" :height="H" aria-hidden="true">
        <text v-for="tick in ticks" :key="'yl' + tick" :x="AXIS_W - 6" :y="y(tick) + 4" text-anchor="end">{{ compact(tick) }}</text>
      </svg>

      <div class="stl-scroll" ref="scroll" @mouseleave="hover = -1" @scroll="scrollTick++">
        <svg
          ref="plot"
          class="stl-plot"
          :width="plotW"
          :height="H"
          role="img"
          :aria-label="`نمودار درآمد و سود روزانه از ${dateLabel(rows[0].date)} تا ${dateLabel(rows[rows.length - 1].date)}`"
        >
          <defs>
            <linearGradient :id="gradId" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" :stop-color="colors.revenue" stop-opacity="0.38" />
              <stop offset="100%" :stop-color="colors.revenue" stop-opacity="0.02" />
            </linearGradient>
          </defs>

          <line
            v-for="tick in ticks"
            :key="'g' + tick"
            :x1="0" :x2="plotW" :y1="y(tick)" :y2="y(tick)"
            :class="tick === 0 ? 'stl-zero' : 'stl-grid'"
          />

          <path :d="areaPath" :fill="`url(#${gradId})`" />
          <path :d="linePath('revenue')" class="stl-line" :stroke="colors.revenue" />
          <path :d="linePath('profit')" class="stl-line" :stroke="colors.profit" />

          <line v-if="hover >= 0" class="stl-guide" :x1="x(hover)" :x2="x(hover)" :y1="PAD_T" :y2="H - PAD_B" />

          <template v-for="(row, i) in rows" :key="row.date">
            <circle v-if="showDots || hover === i" :cx="x(i)" :cy="y(row.revenue)" :r="hover === i ? 5.5 : 3.2" :fill="colors.revenue" class="stl-dot" />
            <circle v-if="showDots || hover === i" :cx="x(i)" :cy="y(row.profit)" :r="hover === i ? 5.5 : 3.2" :fill="colors.profit" class="stl-dot" />
          </template>

          <text
            v-for="i in labelIndexes"
            :key="'xl' + i"
            :x="x(i)"
            :y="H - PAD_B + 20"
            text-anchor="middle"
            class="stl-xlabel"
          >{{ shortDate(rows[i].date) }}</text>

          <rect
            v-for="(row, i) in rows"
            :key="'hit' + row.date"
            :x="x(i) - step / 2"
            :y="PAD_T"
            :width="step"
            :height="H - PAD_T - PAD_B + 26"
            class="stl-hit"
            :class="{ 'stl-hit--click': canOpenDay }"
            :tabindex="canOpenDay ? 0 : -1"
            :aria-label="`${dateLabel(row.date)}: درآمد ${money(row.revenue)}، سود ${money(row.profit)}`"
            @mouseenter="hover = i"
            @focus="hover = i"
            @blur="hover = -1"
            @click="openDay(row)"
            @keydown.enter.prevent="openDay(row)"
          />
        </svg>
      </div>

      <div v-if="hover >= 0" class="stl-tip" :style="tipStyle" role="status">
        <strong>{{ dateLabel(rows[hover].date) }}</strong>
        <p><i class="stl-swatch stl-swatch--revenue"></i><span>درآمد</span><b class="rpt-money">{{ money(rows[hover].revenue) }}</b></p>
        <p><i class="stl-swatch stl-swatch--profit"></i><span>سود خالص</span><b class="rpt-money" :class="{ 'stl-neg': rows[hover].profit < 0 }">{{ money(rows[hover].profit) }}</b></p>
        <small>{{ fa(rows[hover].count || 0) }} نوبت انجام‌شده<template v-if="canOpenDay"> · برای گزارش روز کلیک کنید</template></small>
      </div>
    </div>
  </div>
</template>

<script>
import moment from 'moment-jalaali'

const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند']
const WEEKDAYS = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه']
let gradSeq = 0

export default {
  name: 'SalesTimelineChart',
  props: {
    rows: { type: Array, default: () => [] },
    dark: { type: Boolean, default: false },
    canOpenDay: { type: Boolean, default: false },
    emptyText: { type: String, default: 'در این بازه فروشی ثبت نشده است.' },
  },
  emits: ['open-day'],
  data() {
    return {
      H: 300,
      AXIS_W: 78,
      PAD_T: 16,
      PAD_B: 40,
      PAD_X: 22,
      MIN_STEP: 22,
      frameW: 900,
      hover: -1,
      scrollTick: 0,
      gradId: `stl-grad-${++gradSeq}`,
    }
  },
  computed: {
    hasData() {
      return this.rows.length > 0
    },
    colors() {
      return this.dark
        ? { revenue: '#7dd3fc', profit: '#60a5fa' }
        : { revenue: '#7cc4fa', profit: '#1d4ed8' }
    },
    totals() {
      return this.rows.reduce((sum, row) => ({
        revenue: sum.revenue + Number(row.revenue || 0),
        profit: sum.profit + Number(row.profit || 0),
      }), { revenue: 0, profit: 0 })
    },
    available() {
      return Math.max(200, this.frameW - this.AXIS_W)
    },
    step() {
      const n = this.rows.length
      if (n <= 1) return this.available - this.PAD_X * 2
      return Math.max(this.MIN_STEP, (this.available - this.PAD_X * 2) / (n - 1))
    },
    plotW() {
      const n = this.rows.length
      return n <= 1 ? this.available : Math.max(this.available, this.step * (n - 1) + this.PAD_X * 2)
    },
    showDots() {
      return this.step >= 14
    },
    // مقیاس «گرد» برای محور مبالغ؛ سود منفی هم زیر خط صفر دیده می‌شود.
    scale() {
      const values = this.rows.flatMap(row => [Number(row.revenue || 0), Number(row.profit || 0)])
      let min = Math.min(0, ...values)
      let max = Math.max(0, ...values)
      if (min === max) max = min + 1000000
      const raw = (max - min) / 4
      const mag = 10 ** Math.floor(Math.log10(raw))
      const step = [1, 2, 2.5, 5, 10].map(m => m * mag).find(s => s >= raw) || raw
      min = Math.floor(min / step) * step
      max = Math.ceil(max / step) * step
      return { min, max, step }
    },
    ticks() {
      const { min, max, step } = this.scale
      const out = []
      for (let v = min; v <= max + step / 2; v += step) out.push(Math.round(v))
      return out
    },
    labelIndexes() {
      const n = this.rows.length
      const every = Math.max(1, Math.ceil(64 / this.step))
      const out = []
      for (let i = 0; i < n; i += every) out.push(i)
      if (n > 1 && out[out.length - 1] !== n - 1 && (n - 1 - out[out.length - 1]) * this.step > 48) out.push(n - 1)
      return out
    },
    areaPath() {
      if (!this.rows.length) return ''
      const base = this.y(Math.max(this.scale.min, 0))
      const pts = this.rows.map((row, i) => `${this.x(i)},${this.y(row.revenue)}`)
      return `M${this.x(0)},${base} L${pts.join(' L')} L${this.x(this.rows.length - 1)},${base} Z`
    },
    tipStyle() {
      void this.scrollTick
      const frame = this.$refs.frame
      const plot = this.$refs.plot
      if (!frame || !plot || this.hover < 0) return {}
      const left = plot.getBoundingClientRect().left - frame.getBoundingClientRect().left + this.x(this.hover)
      const half = 115
      return { left: `${Math.min(Math.max(left, half), frame.clientWidth - half)}px` }
    },
  },
  watch: {
    rows() {
      this.hover = -1
      this.$nextTick(this.measure)
    },
  },
  mounted() {
    this.measure()
    if (typeof ResizeObserver !== 'undefined') {
      this._ro = new ResizeObserver(() => this.measure())
      this._ro.observe(this.$el)
    }
  },
  beforeUnmount() {
    this._ro?.disconnect()
  },
  methods: {
    measure() {
      const width = this.$el?.clientWidth
      if (width) this.frameW = width
    },
    // راست‌به‌چپ: اولین روز بازه در سمت راست نمودار (کنار محور مبالغ) است.
    x(i) {
      return this.plotW - this.PAD_X - i * (this.rows.length <= 1 ? 0 : this.step) - (this.rows.length <= 1 ? (this.plotW - this.PAD_X * 2) / 2 : 0)
    },
    y(value) {
      const { min, max } = this.scale
      const h = this.H - this.PAD_T - this.PAD_B
      return this.PAD_T + (1 - (Number(value || 0) - min) / (max - min)) * h
    },
    linePath(key) {
      return this.rows.map((row, i) => `${i ? 'L' : 'M'}${this.x(i)},${this.y(row[key])}`).join(' ')
    },
    fa(value) {
      return Math.round(Number(value || 0)).toLocaleString('fa-IR')
    },
    money(value) {
      return `${this.fa(value)} تومان`
    },
    compact(value) {
      const abs = Math.abs(value)
      const sign = value < 0 ? '−' : ''
      const fmt = n => Number(n.toFixed(n >= 10 ? 0 : 1)).toLocaleString('fa-IR')
      if (abs >= 1e9) return `${sign}${fmt(abs / 1e9)} میلیارد`
      if (abs >= 1e6) return `${sign}${fmt(abs / 1e6)} میلیون`
      if (abs >= 1e3) return `${sign}${fmt(abs / 1e3)} هزار`
      return `${sign}${fmt(abs)}`
    },
    parts(date) {
      const [y, m, d] = String(date || '').split('-').map(Number)
      return { y, m, d }
    },
    shortDate(date) {
      const { m, d } = this.parts(date)
      return `${(d || 0).toLocaleString('fa-IR')} ${MONTHS[m - 1] || ''}`
    },
    dateLabel(date) {
      const { y, m, d } = this.parts(date)
      const parsed = moment(`${y}/${m}/${d}`, 'jYYYY/jM/jD')
      const weekday = parsed.isValid() ? WEEKDAYS[parsed.day()] + ' ' : ''
      return `${weekday}${(d || 0).toLocaleString('fa-IR')} ${MONTHS[m - 1] || ''} ${String(y || '').replace(/\d/g, c => '۰۱۲۳۴۵۶۷۸۹'[c])}`
    },
    openDay(row) {
      if (this.canOpenDay) this.$emit('open-day', row.date)
    },
  },
}
</script>

<style scoped>
.stl{display:flex;flex-direction:column;gap:12px;min-width:0}
.stl-summary{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.stl-legend{display:flex;gap:16px;font-size:12px;font-weight:700;color:#475569}
.stl-legend span{display:flex;align-items:center;gap:6px}
.stl-swatch{display:inline-block;width:14px;height:4px;border-radius:999px;flex-shrink:0}
.stl-swatch--revenue{background:#7cc4fa}
.stl-swatch--profit{background:#1d4ed8}
.stl-totals{display:flex;gap:10px;flex-wrap:wrap;font-size:11.5px;color:#64748b}
.stl-totals span{display:flex;align-items:center;gap:6px;background:#f8fafc;border:1px solid #eef2f7;border-radius:10px;padding:6px 10px}
.stl-totals b{color:#0f172a;font-size:12.5px}
.stl-neg{color:#dc2626 !important}
.stl-empty{min-height:220px;display:grid;place-items:center;align-content:center;gap:10px;color:#94a3b8;font-size:13px;font-weight:600;background:#f8fafc;border:1px dashed #e2e8f0;border-radius:14px;text-align:center;padding:20px}
.stl-frame{position:relative;display:flex;min-width:0;background:linear-gradient(180deg,#fbfdff,#f6f9fe);border:1px solid #eef2f7;border-radius:14px;padding:6px 0 0}
.stl-axis{flex-shrink:0;display:block}
.stl-axis text{font-size:10.5px;font-weight:600;fill:#94a3b8;font-family:inherit}
.stl-scroll{flex:1;min-width:0;overflow-x:auto;overflow-y:hidden;scrollbar-width:thin}
.stl-plot{display:block}
.stl-grid{stroke:#e2e8f0;stroke-dasharray:3 5;stroke-width:1}
.stl-zero{stroke:#cbd5e1;stroke-width:1.2}
.stl-line{fill:none;stroke-width:2.6;stroke-linecap:round;stroke-linejoin:round}
.stl-dot{stroke:#fff;stroke-width:1.6;pointer-events:none;transition:r .12s ease}
.stl-guide{stroke:#94a3b8;stroke-width:1;stroke-dasharray:4 4;pointer-events:none}
.stl-xlabel{font-size:10.5px;font-weight:600;fill:#64748b;font-family:inherit}
.stl-hit{fill:transparent;outline:none}
.stl-hit--click{cursor:pointer}
.stl-hit:focus-visible{fill:rgba(37,99,235,.06)}
.stl-tip{position:absolute;top:10px;transform:translateX(-50%);z-index:5;min-width:210px;padding:10px 12px;border-radius:12px;background:rgba(15,23,42,.94);color:#f8fafc;box-shadow:0 12px 28px rgba(15,23,42,.28);pointer-events:none;display:grid;gap:6px;font-size:11.5px}
.stl-tip strong{font-size:12px;font-weight:800}
.stl-tip p{margin:0;display:flex;align-items:center;gap:7px}
.stl-tip p span{flex:1;color:#cbd5e1}
.stl-tip b{font-weight:800;color:#fff}
.stl-tip .stl-neg{color:#fca5a5 !important}
.stl-tip small{color:#94a3b8;font-size:10px}

.stl--dark .stl-legend{color:#c5cad3}
.stl--dark .stl-swatch--revenue{background:#7dd3fc}
.stl--dark .stl-swatch--profit{background:#60a5fa}
.stl--dark .stl-totals span{background:#22252d;border-color:#2c3038;color:#9aa0a6}
.stl--dark .stl-totals b{color:#f1f3f4}
.stl--dark .stl-empty{background:#1f2128;border-color:#2c3038;color:#9aa0a6}
.stl--dark .stl-frame{background:#1f2128;border-color:#2c3038}
.stl--dark .stl-axis text,.stl--dark .stl-xlabel{fill:#9aa0a6}
.stl--dark .stl-grid{stroke:#30343d}
.stl--dark .stl-zero{stroke:#4b5160}
.stl--dark .stl-dot{stroke:#1f2128}
.stl--dark .stl-tip{background:#0b0c0f;border:1px solid #2c3038}
</style>
