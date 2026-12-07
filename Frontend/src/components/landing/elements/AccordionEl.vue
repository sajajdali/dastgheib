<template>
  <div class="lp-acc" :style="{ '--c': p.color || '#2563eb' }">
    <h3 v-if="p.title" class="lp-acc__title">{{ p.title }}</h3>
    <div v-for="(item, i) in items" :key="i" class="lp-acc__item" :class="{ open: open === i }">
      <button type="button" class="lp-acc__q" :aria-expanded="open === i" @click.stop="open = open === i ? -1 : i">
        <span>{{ item.q || 'سؤال' }}</span>
        <i><LIcon name="down" :size="16" /></i>
      </button>
      <div class="lp-acc__a" :style="{ gridTemplateRows: open === i ? '1fr' : '0fr' }">
        <div><p>{{ item.a }}</p></div>
      </div>
    </div>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'AccordionEl',
  components: { LIcon },
  props: { p: { type: Object, required: true } },
  data() { return { open: this.p.firstOpen ? 0 : -1 } },
  computed: { items() { return (this.p.items || []).filter((x) => x && (x.q || x.a)) } },
}
</script>

<style scoped>
.lp-acc { display: grid; gap: 8px; }
.lp-acc__title { margin: 0 0 4px; font-size: 18px; font-weight: 800; color: inherit; }
.lp-acc__item { border-radius: 16px; background: #fff; border: 1px solid #e2e8f0; overflow: hidden; transition: border-color .2s, box-shadow .2s; }
.lp-acc__item.open { border-color: color-mix(in srgb, var(--c) 45%, #e2e8f0); box-shadow: 0 10px 24px color-mix(in srgb, var(--c) 12%, transparent); }
.lp-acc__q { width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 16px; border: 0; background: transparent; font: inherit; font-size: 14.5px; font-weight: 700; color: #0f172a; text-align: right; cursor: pointer; }
.lp-acc__q i { width: 28px; height: 28px; flex: 0 0 28px; border-radius: 50%; display: grid; place-items: center; background: color-mix(in srgb, var(--c) 10%, #fff); color: var(--c); transition: transform .25s; }
.open .lp-acc__q i { transform: rotate(180deg); background: var(--c); color: #fff; }
.lp-acc__a { display: grid; transition: grid-template-rows .3s ease; }
.lp-acc__a > div { overflow: hidden; }
.lp-acc__a p { margin: 0; padding: 0 16px 14px; font-size: 14px; line-height: 2; color: #475569; white-space: pre-line; }
</style>
