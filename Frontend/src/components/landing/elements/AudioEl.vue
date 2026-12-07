<template>
  <div class="lp-audio" :style="{ '--c': p.color || '#2563eb' }">
    <button type="button" class="lp-audio__btn" :class="{ pulse: waiting }" :disabled="!p.url" :aria-label="playing ? 'توقف' : 'پخش'" @click.stop="toggle">
      <LIcon :name="playing ? 'pause' : 'play'" :size="20" :stroke="0" style="fill: currentColor" />
    </button>
    <div class="lp-audio__body">
      <strong>{{ p.title || 'فایل صوتی' }}</strong>
      <small v-if="waiting">برای شنیدن توضیحات، صفحه را لمس کنید</small>
      <small v-else-if="!p.url">فایل صوتی را آپلود کنید</small>
      <small v-else-if="p.subtitle">{{ p.subtitle }}</small>
      <div class="lp-audio__bar" @click.stop="seek">
        <i :style="{ width: `${progress}%` }"></i>
      </div>
    </div>
    <span class="lp-audio__time">{{ timeLabel }}</span>
    <audio v-if="p.url" ref="audio" :src="p.url" preload="metadata" @timeupdate="onTime" @loadedmetadata="onTime" @play="onPlay" @pause="playing = false" @ended="playing = false"></audio>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'AudioEl',
  components: { LIcon },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true }, eid: { type: String, default: '' } },
  data: () => ({ playing: false, progress: 0, current: 0, duration: 0, waiting: false, tracked: false }),
  computed: {
    timeLabel() {
      const t = this.playing || this.current ? this.current : this.duration
      const m = Math.floor(t / 60)
      const s = Math.floor(t % 60)
      return `${m.toLocaleString('fa-IR')}:${String(s).padStart(2, '0').replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d])}`
    },
  },
  mounted() {
    window.addEventListener('lp-media-play', this.onOtherPlay)
    if (this.lp.mode !== 'edit' && this.p.autoplay && this.p.url && this.lp.autoplayOwner === this.eid) {
      this.$nextTick(() => {
        this.$refs.audio?.play().catch(() => {
          // مرورگر پخش صدا را بدون لمس کاربر اجازه نمی‌دهد؛ با اولین لمس صفحه پخش می‌شود.
          this.waiting = true
          const start = () => { this.waiting = false; this.$refs.audio?.play().catch(() => {}) }
          document.addEventListener('pointerdown', start, { once: true, capture: true })
        })
      })
    }
  },
  beforeUnmount() { window.removeEventListener('lp-media-play', this.onOtherPlay) },
  methods: {
    toggle() {
      const a = this.$refs.audio
      if (!a) return
      if (a.paused) a.play().catch(() => {})
      else a.pause()
    },
    onPlay() {
      this.playing = true
      this.waiting = false
      window.dispatchEvent(new CustomEvent('lp-media-play', { detail: this.eid }))
      if (!this.tracked && this.lp.mode === 'public') { this.tracked = true; this.lp.track?.('audio_play') }
    },
    onOtherPlay(e) { if (e.detail !== this.eid && this.$refs.audio && !this.$refs.audio.paused) this.$refs.audio.pause() },
    onTime() {
      const a = this.$refs.audio
      if (!a) return
      this.current = a.currentTime || 0
      this.duration = Number.isFinite(a.duration) ? a.duration : 0
      this.progress = this.duration ? (this.current / this.duration) * 100 : 0
    },
    seek(e) {
      const a = this.$refs.audio
      if (!a || !this.duration) return
      const rect = e.currentTarget.getBoundingClientRect()
      const ratio = (rect.right - e.clientX) / rect.width // RTL: نوار از راست پر می‌شود
      a.currentTime = Math.max(0, Math.min(1, ratio)) * this.duration
    },
  },
}
</script>

<style scoped>
.lp-audio { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 18px; background: #fff; border: 1px solid #e2e8f0; box-shadow: 0 8px 24px rgba(15, 23, 42, .06); }
.lp-audio__btn { width: 48px; height: 48px; flex: 0 0 48px; display: grid; place-items: center; border: 0; border-radius: 50%; background: var(--c); color: #fff; cursor: pointer; box-shadow: 0 8px 18px color-mix(in srgb, var(--c) 35%, transparent); }
.lp-audio__btn:disabled { opacity: .45; cursor: default; }
.lp-audio__btn.pulse { animation: lpPulse 1.4s infinite; }
@keyframes lpPulse { 0% { box-shadow: 0 0 0 0 color-mix(in srgb, var(--c) 55%, transparent); } 100% { box-shadow: 0 0 0 16px transparent; } }
.lp-audio__body { flex: 1; min-width: 0; display: grid; gap: 4px; }
.lp-audio__body strong { font-size: 14px; color: #0f172a; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.lp-audio__body small { font-size: 11.5px; color: #64748b; }
.lp-audio__bar { height: 6px; border-radius: 99px; background: #e2e8f0; overflow: hidden; cursor: pointer; display: flex; }
.lp-audio__bar i { display: block; height: 100%; background: var(--c); border-radius: 99px; transition: width .2s linear; }
.lp-audio__time { font-size: 12px; color: #64748b; font-variant-numeric: tabular-nums; }
</style>
