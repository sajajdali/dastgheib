<template>
  <svg class="l-icon" :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" :stroke-width="stroke" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" v-html="svg"></svg>
</template>

<script>
import { icon } from './icons'

// فقط رشته‌های ثابت icons.js در v-html می‌روند؛ ورودی کاربر هرگز اینجا نمی‌آید.
export default {
  name: 'LIcon',
  props: {
    name: { type: String, required: true },
    size: { type: [Number, String], default: 18 },
    stroke: { type: [Number, String], default: 1.9 },
  },
  computed: {
    svg() { return icon(this.name) },
  },
}
</script>

<style scoped>
.l-icon { flex: 0 0 auto; display: inline-block; vertical-align: middle; }
</style>
