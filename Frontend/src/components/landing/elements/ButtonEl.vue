<template>
  <div v-if="p.floating && lp.mode !== 'edit'" class="lp-btn-slot"></div>
  <div v-else class="lp-btn-wrap" :class="{ floating: p.floating }">
    <span v-if="p.floating" class="lp-btn-note"><LIcon name="info" :size="13" /> در صفحهٔ اصلی، پایین صفحه شناور است</span>
    <button type="button" class="lp-btn" :class="[`s-${p.size || 'lg'}`, { full: p.full }]" :style="btnStyle" @click.stop="run">
      <LIcon v-if="p.action === 'call'" name="phone" :size="17" />
      <span>{{ p.text || 'دکمه' }}</span>
    </button>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'ButtonEl',
  components: { LIcon },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true } },
  computed: {
    btnStyle() {
      return { background: this.p.color || '#2563eb', color: this.p.textColor || '#fff', borderRadius: `${this.p.radius ?? 14}px`, '--c': this.p.color || '#2563eb' }
    },
  },
  methods: {
    run() { if (this.lp.mode !== 'edit') this.lp.runButton?.(this.p) },
  },
}
</script>

<style scoped>
.lp-btn-slot { display: none; }
.lp-btn-wrap { display: grid; justify-items: center; gap: 6px; }
.lp-btn-note { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; color: #64748b; }
.lp-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 0; font: inherit; font-weight: 800; cursor: pointer; box-shadow: 0 12px 26px color-mix(in srgb, var(--c) 32%, transparent); transition: transform .15s, filter .15s; }
.lp-btn:active { transform: scale(.98); }
.lp-btn:hover { filter: brightness(1.05); }
.lp-btn.full { width: 100%; }
.s-sm { padding: 9px 16px; font-size: 13px; }
.s-md { padding: 12px 20px; font-size: 14px; }
.s-lg { padding: 15px 22px; font-size: 15.5px; }
</style>
