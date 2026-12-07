<template>
  <div class="lp-ba-wrap">
    <div
      ref="frame"
      class="lp-ba"
      :class="[`is-${layout}`, { dragging }]"
      :style="{ aspectRatio: p.ratio || '4/5', borderRadius: `${p.radius ?? 14}px` }"
      @pointerdown="start"
    >
      <template v-if="p.before && p.after">
        <img class="lp-ba__img" :src="p.after" alt="بعد" draggable="false" loading="lazy" :style="{ objectFit: p.fit || 'cover' }">
        <div class="lp-ba__clip" :style="clipStyle">
          <img class="lp-ba__img" :src="p.before" alt="قبل" draggable="false" loading="lazy" :style="{ objectFit: p.fit || 'cover' }">
        </div>
        <span class="lp-ba__tag before">{{ p.beforeLabel || 'قبل' }}</span>
        <span class="lp-ba__tag after">{{ p.afterLabel || 'بعد' }}</span>
        <div class="lp-ba__line" :style="lineStyle">
          <span class="lp-ba__knob"><LIcon :name="layout === 'vertical' ? 'up' : 'back'" :size="14" /><LIcon :name="layout === 'vertical' ? 'down' : 'back'" :size="14" :style="layout === 'vertical' ? '' : 'transform: scaleX(-1)'" /></span>
        </div>
        <button v-if="p.zoom !== false && lp.mode !== 'edit'" type="button" class="lp-ba__zoom" aria-label="بزرگ‌نمایی" @pointerdown.stop @click.stop="zoomOpen = true"><LIcon name="zoom" :size="17" /></button>
      </template>
      <div v-else class="lp-ba__empty"><LIcon name="beforeAfter" :size="32" /><span>دو عکس «قبل» و «بعد» را آپلود کنید</span></div>
    </div>

    <Teleport to="body">
      <div v-if="zoomOpen" class="lp-ba-lightbox" dir="rtl" @click.self="zoomOpen = false">
        <div class="lp-ba-lightbox__bar">
          <button type="button" @click="scale = Math.max(1, scale - 0.5)">−</button>
          <b>{{ (scale * 100).toLocaleString('fa-IR') }}٪</b>
          <button type="button" @click="scale = Math.min(4, scale + 0.5)">+</button>
          <button type="button" class="close" @click="zoomOpen = false"><LIcon name="close" :size="18" /></button>
        </div>
        <div class="lp-ba-lightbox__scroll">
          <div class="lp-ba-lightbox__pair" :class="`is-${layout}`" :style="{ width: `${scale * 100}%` }">
            <figure><img :src="p.before" alt="قبل"><figcaption>{{ p.beforeLabel || 'قبل' }}</figcaption></figure>
            <figure><img :src="p.after" alt="بعد"><figcaption>{{ p.afterLabel || 'بعد' }}</figcaption></figure>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'BeforeAfterEl',
  components: { LIcon },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true } },
  data() { return { pos: Number(this.p.start ?? 50), dragging: false, zoomOpen: false, scale: 1 } },
  computed: {
    layout() { return this.p.layout === 'vertical' ? 'vertical' : 'horizontal' },
    // «قبل» سمت راست (RTL) یا بالا نمایش داده می‌شود.
    clipStyle() {
      return this.layout === 'vertical'
        ? { clipPath: `inset(0 0 ${100 - this.pos}% 0)` }
        : { clipPath: `inset(0 0 0 ${100 - this.pos}%)` }
    },
    lineStyle() {
      return this.layout === 'vertical' ? { top: `${this.pos}%` } : { right: `${this.pos}%` }
    },
  },
  watch: { 'p.start'(v) { this.pos = Number(v ?? 50) } },
  methods: {
    start(e) {
      if (!this.p.before || !this.p.after) return
      if (this.lp.mode === 'edit' && !e.target.closest('.lp-ba__line')) return
      this.dragging = true
      this.move(e)
      const move = (ev) => this.move(ev)
      const end = () => {
        this.dragging = false
        window.removeEventListener('pointermove', move)
        window.removeEventListener('pointerup', end)
        window.removeEventListener('pointercancel', end)
      }
      window.addEventListener('pointermove', move)
      window.addEventListener('pointerup', end)
      window.addEventListener('pointercancel', end)
    },
    move(e) {
      const rect = this.$refs.frame.getBoundingClientRect()
      const ratio = this.layout === 'vertical'
        ? (e.clientY - rect.top) / rect.height
        : (rect.right - e.clientX) / rect.width
      this.pos = Math.max(2, Math.min(98, ratio * 100))
    },
  },
}
</script>

<style scoped>
.lp-ba { position: relative; overflow: hidden; background: #e2e8f0; user-select: none; -webkit-user-select: none; box-shadow: 0 10px 30px rgba(15, 23, 42, .12); }
.lp-ba.is-horizontal { touch-action: pan-y; }
.lp-ba.is-vertical { touch-action: pan-x; }
.lp-ba__img { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
.lp-ba__clip { position: absolute; inset: 0; }
.lp-ba__line { position: absolute; z-index: 2; background: #fff; box-shadow: 0 0 10px rgba(0,0,0,.35); cursor: grab; }
.is-horizontal .lp-ba__line { top: 0; bottom: 0; width: 3px; transform: translateX(50%); }
.is-vertical .lp-ba__line { left: 0; right: 0; height: 3px; transform: translateY(-50%); }
.lp-ba__knob { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 42px; height: 42px; border-radius: 50%; background: #fff; color: #0f172a; display: flex; align-items: center; justify-content: center; box-shadow: 0 6px 16px rgba(0,0,0,.25); }
.is-vertical .lp-ba__knob { flex-direction: column; }
.lp-ba__tag { position: absolute; z-index: 1; padding: 4px 10px; border-radius: 99px; background: rgba(15, 23, 42, .62); color: #fff; font-size: 11.5px; backdrop-filter: blur(4px); }
.is-horizontal .before { top: 12px; right: 12px; }
.is-horizontal .after { top: 12px; left: 12px; }
.is-vertical .before { top: 12px; right: 12px; }
.is-vertical .after { bottom: 12px; right: 12px; }
.lp-ba__zoom { position: absolute; z-index: 3; bottom: 12px; left: 12px; width: 36px; height: 36px; border: 0; border-radius: 50%; display: grid; place-items: center; background: rgba(255,255,255,.92); color: #0f172a; cursor: pointer; }
.lp-ba__empty { position: absolute; inset: 0; display: grid; place-items: center; align-content: center; gap: 8px; color: #94a3b8; font-size: 13px; text-align: center; padding: 12px; }
.lp-ba-lightbox { position: fixed; inset: 0; z-index: 10050; background: rgba(2, 6, 23, .92); display: flex; flex-direction: column; font-family: Vazir, sans-serif; }
.lp-ba-lightbox__bar { display: flex; align-items: center; justify-content: center; gap: 12px; padding: 12px; color: #fff; }
.lp-ba-lightbox__bar button { width: 38px; height: 38px; border: 0; border-radius: 12px; background: rgba(255,255,255,.12); color: #fff; font-size: 20px; cursor: pointer; display: grid; place-items: center; }
.lp-ba-lightbox__bar .close { position: absolute; left: 12px; }
.lp-ba-lightbox__scroll { flex: 1; overflow: auto; padding: 12px; -webkit-overflow-scrolling: touch; }
.lp-ba-lightbox__pair { display: grid; gap: 10px; margin: 0 auto; max-width: none; min-width: 100%; transition: width .2s; }
.lp-ba-lightbox__pair.is-horizontal { grid-template-columns: 1fr 1fr; }
.lp-ba-lightbox__pair figure { margin: 0; position: relative; }
.lp-ba-lightbox__pair img { width: 100%; display: block; border-radius: 10px; }
.lp-ba-lightbox__pair figcaption { position: absolute; top: 8px; right: 8px; padding: 3px 10px; border-radius: 99px; background: rgba(0,0,0,.55); color: #fff; font-size: 12px; }
</style>
