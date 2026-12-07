<template>
  <component :is="href ? 'a' : 'div'" :href="href || undefined" target="_blank" rel="noopener" class="lp-image" :class="{ shadow: p.shadow }" :style="frameStyle" @click="onClick">
    <img v-if="p.url" :src="p.url" :alt="p.alt || ''" loading="lazy" decoding="async" :style="{ objectFit: p.fit || 'cover', height: p.ratio === 'auto' ? 'auto' : '100%' }">
    <div v-else class="lp-image__empty"><LIcon name="image" :size="30" /><span>عکس را آپلود کنید</span></div>
  </component>
</template>

<script>
import LIcon from '../LIcon.vue'
import { safeHref } from '../schema'

export default {
  name: 'ImageEl',
  components: { LIcon },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true } },
  computed: {
    href() { return this.lp.mode === 'edit' ? '' : safeHref(this.p.link) },
    frameStyle() {
      return {
        borderRadius: `${Number(this.p.radius ?? 14)}px`,
        aspectRatio: this.p.ratio && this.p.ratio !== 'auto' ? this.p.ratio : undefined,
      }
    },
  },
  methods: {
    onClick() { if (this.href) this.lp.track?.('button_click') },
  },
}
</script>

<style scoped>
.lp-image { display: block; overflow: hidden; background: #e2e8f0; line-height: 0; }
.lp-image.shadow { box-shadow: 0 10px 30px rgba(15, 23, 42, .12); }
.lp-image img { width: 100%; display: block; }
.lp-image__empty { aspect-ratio: 4/3; display: grid; place-items: center; align-content: center; gap: 8px; color: #94a3b8; font-size: 13px; line-height: 1.6; }
</style>
