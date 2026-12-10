<template>
  <div class="lp-feat" :style="{ '--c': p.color || '#2563eb' }">
    <h3 v-if="p.title">{{ p.title }}</h3>
    <div class="lp-feat__grid" :style="{ gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))` }">
      <div v-for="item in items" :key="item.key" class="lp-feat__item">
        <span><LIcon :name="item.key" :size="20" /></span>
        <b>{{ item.text }}</b>
      </div>
    </div>
    <p v-if="!items.length" class="lp-feat__empty">از پنل تنظیمات یک آیکن انتخاب کنید و متن کنارش را بنویسید</p>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'FeaturesEl',
  components: { LIcon },
  props: { p: { type: Object, required: true } },
  computed: {
    items() { return (this.p.items || []).filter((x) => x.enabled) },
    cols() { return Math.max(1, Math.min(4, Number(this.p.columns || 2))) },
  },
}
</script>

<style scoped>
.lp-feat h3 { margin: 0 0 10px; font-size: 18px; font-weight: 800; }
.lp-feat__grid { display: grid; gap: 8px; }
.lp-feat__item { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 14px; background: #fff; border: 1px solid #e2e8f0; min-width: 0; }
.lp-feat__item span { width: 38px; height: 38px; flex: 0 0 38px; border-radius: 12px; display: grid; place-items: center; background: color-mix(in srgb, var(--c) 10%, #fff); color: var(--c); }
.lp-feat__item b { font-size: 13px; font-weight: 600; color: #334155; line-height: 1.6; overflow-wrap: anywhere; }
.lp-feat__empty { margin: 0; color: #94a3b8; font-size: 13px; text-align: center; }
</style>
