<template>
  <section class="lp-cover" :style="wrapStyle">
    <div v-if="!slides.length" class="lp-cover__empty">
      <LIcon name="cover" :size="34" />
      <span>تصویر کاور را از پنل تنظیمات آپلود کنید</span>
    </div>
    <img
      v-for="(slide, i) in slides"
      :key="slide.url + i"
      :src="slide.url"
      class="lp-cover__img"
      :class="{ on: i === index }"
      :style="imgStyle"
      :loading="i === 0 ? 'eager' : 'lazy'"
      :fetchpriority="i === 0 ? 'high' : 'auto'"
      alt=""
    >
    <div class="lp-cover__shade" :style="{ background: `linear-gradient(180deg, rgba(0,0,0,${overlay * 0.35}) 0%, rgba(0,0,0,${overlay}) 100%)` }"></div>
    <div class="lp-cover__text" :class="[`v-${p.vAlign || 'end'}`]" :style="{ textAlign: p.align, fontFamily: font }">
      <h1 v-if="p.title" class="lp-reveal" :style="{ color: p.titleColor, fontSize: `clamp(20px, ${p.titleSize / 16 * 4.4}vw, ${p.titleSize * 1.5}px)` }">{{ p.title }}</h1>
      <p v-if="p.subtitle" class="lp-reveal" :style="{ color: p.titleColor }">{{ p.subtitle }}</p>
    </div>
    <div v-if="slides.length > 1" class="lp-cover__dots">
      <button v-for="(s, i) in slides" :key="i" type="button" :class="{ on: i === index }" :aria-label="`اسلاید ${i + 1}`" @click.stop="go(i)"></button>
    </div>
  </section>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'CoverEl',
  components: { LIcon },
  props: { p: { type: Object, required: true } },
  data: () => ({ index: 0, timer: null }),
  computed: {
    slides() { return (this.p.slides || []).filter((s) => s && s.url) },
    overlay() { return Math.max(0, Math.min(0.85, Number(this.p.overlay ?? 0.3))) },
    font() { return `${this.p.font || 'Vazir'}, Vazir, sans-serif !important` },
    zoom() { return Math.max(1, Math.min(2.2, Number(this.p.zoom || 100) / 100)) },
    imgStyle() {
      return {
        objectFit: this.p.fit || 'cover',
        objectPosition: `${Number(this.p.focusX ?? 50)}% ${Number(this.p.focusY ?? 50)}%`,
        '--zoom': String(this.zoom),
      }
    },
    wrapStyle() {
      const h = Number(this.p.height || 420)
      return {
        height: `min(${h}px, 78vh)`,
        minHeight: `${Math.min(h, 220)}px`,
        borderBottomLeftRadius: `${this.p.bottomRadius || 0}px`,
        borderBottomRightRadius: `${this.p.bottomRadius || 0}px`,
      }
    },
  },
  watch: {
    'p.interval'() { this.restart() },
    slides() { if (this.index >= this.slides.length) this.index = 0; this.restart() },
  },
  mounted() { this.restart() },
  beforeUnmount() { clearInterval(this.timer) },
  methods: {
    restart() {
      clearInterval(this.timer)
      if (this.slides.length < 2) return
      const ms = Math.max(2, Number(this.p.interval || 4)) * 1000
      this.timer = setInterval(() => { this.index = (this.index + 1) % this.slides.length }, ms)
    },
    go(i) { this.index = i; this.restart() },
  },
}
</script>

<style scoped>
.lp-cover { position: relative; overflow: hidden; background: #0f172a; isolation: isolate; }
.lp-cover__img { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; transform: scale(calc(var(--zoom, 1) * 1.04)); transition: opacity .9s ease, transform 6s ease; }
.lp-cover__img.on { opacity: 1; transform: scale(var(--zoom, 1)); }
.lp-cover__shade { position: absolute; inset: 0; z-index: 1; }
.lp-cover__empty { position: absolute; inset: 0; display: grid; place-items: center; align-content: center; gap: 10px; color: #94a3b8; font-size: 13px; background: repeating-linear-gradient(135deg, #1e293b 0 14px, #172033 14px 28px); }
.lp-cover__text { position: absolute; inset: 0; z-index: 2; display: flex; flex-direction: column; gap: 8px; padding: 28px 22px 34px; }
.lp-cover__text.v-start { justify-content: flex-start; }
.lp-cover__text.v-center { justify-content: center; }
.lp-cover__text.v-end { justify-content: flex-end; }
.lp-cover__text h1 { margin: 0; font-weight: 900; line-height: 1.35; text-shadow: 0 2px 18px rgba(0,0,0,.35); }
.lp-cover__text p { margin: 0; font-size: 15px; line-height: 1.9; opacity: .92; text-shadow: 0 1px 10px rgba(0,0,0,.35); }
.lp-cover__dots { position: absolute; z-index: 3; bottom: 12px; left: 50%; transform: translateX(-50%); display: flex; gap: 6px; }
.lp-cover__dots button { width: 7px; height: 7px; padding: 0; border: 0; border-radius: 99px; background: rgba(255,255,255,.5); transition: width .3s; cursor: pointer; }
.lp-cover__dots button.on { width: 20px; background: #fff; }
</style>
