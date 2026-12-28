<template>
  <Teleport to="body">
    <div class="lmod" dir="rtl">
      <section class="lmod__panel" :class="{ dark }" role="dialog" aria-modal="true" :aria-label="title">
        <div class="lmod__head">
          <b>{{ title }}</b>
          <button type="button" class="lmod__x" aria-label="بستن" @click="$emit('cancel')"><LIcon name="close" :size="18" /></button>
        </div>
        <div
          ref="stage"
          class="lcrop"
          :style="{ aspectRatio: ratio, '--r': ratioValue }"
          @pointerdown.prevent="down"
          @pointermove="move"
          @pointerup="up"
          @pointercancel="up"
          @wheel.prevent="zoomTo(zoom * ($event.deltaY < 0 ? 1.06 : 0.94))"
        >
          <img v-if="src" ref="image" :src="src" alt="" draggable="false" :style="imageStyle" @load="ready" @error="$emit('failed')">
          <i aria-hidden="true"></i>
        </div>
        <div class="lcrop__bar">
          <button type="button" class="lmod__x" aria-label="کوچک‌نمایی" :disabled="zoom <= minZoom" @click="zoomTo(zoom - 0.1)">−</button>
          <input type="range" :min="minZoom" :max="MAX_ZOOM" step="0.01" :value="zoom" aria-label="اندازهٔ عکس" @input="zoomTo(Number($event.target.value))">
          <button type="button" class="lmod__x" aria-label="بزرگ‌نمایی" :disabled="zoom >= MAX_ZOOM" @click="zoomTo(zoom + 0.1)">+</button>
          <button type="button" class="lmod__btn" @click="reset">بازنشانی</button>
        </div>
        <p class="lcrop__hint">عکس را با انگشت یا ماوس جابه‌جا کنید. همین قاب در صفحه نمایش داده می‌شود.</p>
        <p v-if="error" class="lmod__err" role="alert">{{ error }}</p>
        <div class="lmod__actions">
          <button type="button" class="lmod__btn" @click="$emit('cancel')">انصراف</button>
          <button type="button" class="lmod__btn primary" :disabled="!size.w || saving" @click="save">ثبت عکس</button>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script>
import LIcon from '../LIcon.vue'
import { coverScale, clampOffset, cropOutput } from './cropMath'
import '../modal.css'

const MAX_ZOOM = 4

// انتخاب قاب عکس پیش از آپلود؛ خروجی دقیقاً همان چیزی است که در کادر دیده می‌شود.
export default {
  name: 'ImageCropModal',
  components: { LIcon },
  props: { src: { type: String, required: true }, ratio: { type: String, default: '4/5' }, title: { type: String, default: 'تنظیم قاب عکس' }, dark: Boolean },
  emits: ['done', 'cancel', 'failed'],
  data: () => ({ MAX_ZOOM, zoom: 1, x: 0, y: 0, size: { w: 0, h: 0 }, frame: { w: 0, h: 0 }, saving: false, error: '' }),
  computed: {
    ratioValue() {
      const [w, h] = this.ratio.split('/').map(Number)
      return w && h ? w / h : 0.8
    },
    base() { return coverScale(this.size, this.frame) },
    // کوچک‌ترین حالت: کل عکس داخل قاب
    minZoom() {
      if (!this.size.w) return 1
      return Math.min(1, Math.min(this.frame.w / this.size.w, this.frame.h / this.size.h) / this.base)
    },
    imageStyle() {
      const scale = this.base * this.zoom
      return {
        width: `${this.size.w * scale}px`,
        height: `${this.size.h * scale}px`,
        transform: `translate(calc(-50% + ${this.x}px), calc(-50% + ${this.y}px))`,
        visibility: this.size.w ? 'visible' : 'hidden',
      }
    },
  },
  created() { this.pointers = new Map() },
  mounted() {
    window.addEventListener('resize', this.measure)
    window.addEventListener('keydown', this.onKey)
  },
  beforeUnmount() {
    window.removeEventListener('resize', this.measure)
    window.removeEventListener('keydown', this.onKey)
  },
  methods: {
    onKey(event) { if (event.key === 'Escape') this.$emit('cancel') },
    ready() {
      const img = this.$refs.image
      this.size = { w: img.naturalWidth, h: img.naturalHeight }
      this.measure()
    },
    measure() {
      const stage = this.$refs.stage
      if (!stage) return
      const old = this.frame.w
      this.frame = { w: stage.clientWidth, h: stage.clientHeight }
      if (old) { this.x *= this.frame.w / old; this.y *= this.frame.w / old }
      this.clamp()
    },
    clamp() {
      const scale = this.base * this.zoom
      this.x = clampOffset(this.x, this.size.w * scale, this.frame.w)
      this.y = clampOffset(this.y, this.size.h * scale, this.frame.h)
    },
    zoomTo(value) {
      const next = Math.min(MAX_ZOOM, Math.max(this.minZoom, value))
      this.x *= next / this.zoom
      this.y *= next / this.zoom
      this.zoom = next
      this.clamp()
    },
    reset() { this.zoom = 1; this.x = 0; this.y = 0 },
    down(event) {
      event.currentTarget.setPointerCapture?.(event.pointerId)
      this.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
    },
    move(event) {
      const last = this.pointers.get(event.pointerId)
      if (!last) return
      const next = { x: event.clientX, y: event.clientY }
      const other = [...this.pointers].find(([id]) => id !== event.pointerId)?.[1]
      this.pointers.set(event.pointerId, next)
      if (other) {
        const before = Math.hypot(last.x - other.x, last.y - other.y)
        const after = Math.hypot(next.x - other.x, next.y - other.y)
        if (before > 0) this.zoomTo(this.zoom * (after / before))
        return
      }
      this.x += next.x - last.x
      this.y += next.y - last.y
      this.clamp()
    },
    up(event) { this.pointers.delete(event.pointerId) },
    async save() {
      this.saving = true
      this.error = ''
      try {
        const out = cropOutput({ size: this.size, frame: this.frame, scale: this.base * this.zoom, x: this.x, y: this.y })
        const canvas = document.createElement('canvas')
        canvas.width = out.width
        canvas.height = out.height
        const ctx = canvas.getContext('2d')
        ctx.fillStyle = '#fff'
        ctx.fillRect(0, 0, out.width, out.height)
        ctx.imageSmoothingQuality = 'high'
        ctx.drawImage(this.$refs.image, out.dx, out.dy, out.dw, out.dh)
        const encode = (type) => new Promise((resolve) => canvas.toBlob(resolve, type, 0.86))
        let blob = await encode('image/webp')
        if (blob?.type !== 'image/webp') blob = await encode('image/jpeg')
        if (!blob) throw new Error('encode')
        this.$emit('done', new File([blob], `crop.${blob.type === 'image/webp' ? 'webp' : 'jpg'}`, { type: blob.type }))
      } catch {
        this.error = 'آماده‌سازی عکس انجام نشد. عکس دیگری انتخاب کنید.'
      } finally {
        this.saving = false
      }
    },
  },
}
</script>

<style scoped>
.lcrop { position: relative; justify-self: center; width: min(100%, calc(56vh * var(--r))); overflow: hidden; border-radius: 14px; background: #fff; box-shadow: 0 0 0 1px var(--border); touch-action: none; cursor: grab; user-select: none; -webkit-user-select: none; }
.lcrop:active { cursor: grabbing; }
.lcrop img { position: absolute; top: 50%; left: 50%; max-width: none; pointer-events: none; }
.lcrop i { position: absolute; inset: 0; pointer-events: none; opacity: .5; background: linear-gradient(#fff, #fff) 33.33% 0/1px 100% no-repeat, linear-gradient(#fff, #fff) 66.66% 0/1px 100% no-repeat, linear-gradient(#fff, #fff) 0 33.33%/100% 1px no-repeat, linear-gradient(#fff, #fff) 0 66.66%/100% 1px no-repeat; mix-blend-mode: difference; }
.lcrop__bar { display: flex; align-items: center; gap: 8px; }
.lcrop__bar input { flex: 1; min-width: 0; accent-color: #2563eb; }
.lcrop__bar .lmod__x { flex: none; width: 40px; height: 40px; font-size: 20px; }
.lcrop__bar .lmod__x:disabled { opacity: .45; cursor: default; }
.lcrop__hint { margin: 0; color: var(--muted); font-size: 12.5px; line-height: 1.9; }
</style>
