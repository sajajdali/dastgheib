<template>
  <div class="lcf">
    <button
      v-for="c in palette"
      :key="c"
      type="button"
      class="lcf__sw"
      :class="{ on: norm(modelValue) === norm(c), light: c === '#ffffff' }"
      :style="{ background: c }"
      :aria-label="c"
      @click="$emit('update:modelValue', c)"
    ></button>
    <label class="lcf__custom" :style="{ background: modelValue || 'conic-gradient(red, yellow, lime, cyan, blue, magenta, red)' }" title="رنگ دلخواه">
      <input type="color" :value="modelValue || '#2563eb'" @input="$emit('update:modelValue', $event.target.value)">
    </label>
    <button v-if="allowEmpty" type="button" class="lcf__none" :class="{ on: !modelValue }" @click="$emit('update:modelValue', '')">بدون رنگ</button>
  </div>
</template>

<script>
import { PALETTE } from '../schema'

export default {
  name: 'ColorField',
  props: { modelValue: { type: String, default: '' }, allowEmpty: Boolean, colors: Array },
  emits: ['update:modelValue'],
  computed: { palette() { return this.colors || PALETTE } },
  methods: { norm(v) { return String(v || '').toLowerCase() } },
}
</script>

<style scoped>
.lcf { display: flex; flex-wrap: wrap; gap: 7px; align-items: center; }
.lcf__sw, .lcf__custom { width: 28px; height: 28px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px #e2e8f0; cursor: pointer; padding: 0; position: relative; }
.lcf__sw.light { box-shadow: 0 0 0 1px #cbd5e1; }
.lcf__sw.on { box-shadow: 0 0 0 2px #0f172a; }
.lcf__custom input { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer; }
.lcf__none { border: 1px dashed #cbd5e1; background: transparent; border-radius: 99px; padding: 4px 10px; font: inherit; font-size: 11.5px; color: #64748b; cursor: pointer; }
.lcf__none.on { border-style: solid; border-color: #0f172a; color: #0f172a; }
</style>
