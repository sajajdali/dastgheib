<template>
  <div class="lrf">
    <input type="range" :min="min" :max="max" :step="step" :value="modelValue" @input="emit($event.target.value)">
    <div class="lrf__num">
      <input type="number" inputmode="numeric" :min="min" :max="max" :step="step" :value="modelValue" @change="emit($event.target.value)">
      <small v-if="unit">{{ unit }}</small>
    </div>
  </div>
</template>

<script>
export default {
  name: 'RangeField',
  props: { modelValue: { type: [Number, String], default: 0 }, min: { type: Number, default: 0 }, max: { type: Number, default: 100 }, step: { type: Number, default: 1 }, unit: String },
  emits: ['update:modelValue'],
  methods: {
    emit(v) {
      const n = Math.max(this.min, Math.min(this.max, Number(v)))
      this.$emit('update:modelValue', Number.isFinite(n) ? n : this.min)
    },
  },
}
</script>

<style scoped>
.lrf { display: grid; grid-template-columns: 1fr 86px; gap: 10px; align-items: center; }
.lrf input[type=range] { width: 100%; accent-color: #2563eb; direction: ltr; }
.lrf__num { display: flex; align-items: center; gap: 4px; border: 1px solid var(--le-border, #e2e8f0); border-radius: 10px; padding: 0 8px; background: var(--le-input, #fff); }
.lrf__num input { width: 100%; min-width: 0; border: 0; background: transparent; padding: 7px 0; font: inherit; font-size: 13px; text-align: center; color: inherit; outline: none; }
.lrf__num small { font-size: 10.5px; color: #94a3b8; }
</style>
