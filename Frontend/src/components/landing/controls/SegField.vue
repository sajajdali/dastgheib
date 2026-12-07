<template>
  <div class="lsf" role="radiogroup">
    <button
      v-for="opt in options"
      :key="String(opt.value)"
      type="button"
      role="radio"
      :aria-checked="modelValue === opt.value"
      :class="{ on: modelValue === opt.value }"
      :title="opt.label"
      @click="$emit('update:modelValue', opt.value)"
    >
      <LIcon v-if="opt.icon" :name="opt.icon" :size="16" />
      <span v-if="!opt.iconOnly">{{ opt.label }}</span>
    </button>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'SegField',
  components: { LIcon },
  props: { modelValue: [String, Number, Boolean], options: { type: Array, required: true } },
  emits: ['update:modelValue'],
}
</script>

<style scoped>
.lsf { display: flex; gap: 3px; padding: 3px; border-radius: 12px; background: var(--le-soft, #f1f5f9); }
.lsf button { flex: 1; min-width: 0; display: inline-flex; align-items: center; justify-content: center; gap: 5px; border: 0; border-radius: 9px; padding: 7px 6px; background: transparent; color: var(--le-muted, #475569); font: inherit; font-size: 12px; font-weight: 600; cursor: pointer; white-space: nowrap; }
.lsf button.on { background: var(--le-card, #fff); color: #2563eb; box-shadow: 0 2px 6px rgba(15,23,42,.08); }
</style>
