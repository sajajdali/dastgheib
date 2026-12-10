<template>
  <label class="ltf" :class="{ disabled }">
    <span class="ltf__text">
      <b>{{ label }}</b>
      <small v-if="hint">{{ hint }}</small>
    </span>
    <input type="checkbox" :checked="!!modelValue" :disabled="disabled" @change="$emit('update:modelValue', $event.target.checked)">
    <i class="ltf__sw" aria-hidden="true"></i>
  </label>
</template>

<script>
export default {
  name: 'ToggleField',
  // Boolean خالص undefined را false می‌کند و کلیدهای اختیاری مثل askPhoto را اشتباه نشان می‌دهد.
  props: { modelValue: { type: [Boolean, Number, String, null], default: false }, label: String, hint: String, disabled: Boolean },
  emits: ['update:modelValue'],
}
</script>

<style scoped>
.ltf { display: flex; align-items: center; gap: 10px; cursor: pointer; padding: 4px 0; }
.ltf.disabled { opacity: .5; cursor: not-allowed; }
.ltf__text { flex: 1; display: grid; gap: 2px; min-width: 0; }
.ltf__text b { font-size: 13px; font-weight: 700; color: var(--le-text, #0f172a); }
.ltf__text small { font-size: 11.5px; color: var(--le-muted, #64748b); line-height: 1.7; }
.ltf input { position: absolute; opacity: 0; pointer-events: none; }
.ltf__sw { position: relative; width: 40px; height: 23px; flex: 0 0 40px; border-radius: 99px; background: #cbd5e1; transition: background .2s; }
.ltf__sw::after { content: ''; position: absolute; top: 3px; right: 3px; width: 17px; height: 17px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.2); transition: transform .2s; }
.ltf input:checked + .ltf__sw { background: #2563eb; }
.ltf input:checked + .ltf__sw::after { transform: translateX(-17px); }
.ltf input:focus-visible + .ltf__sw { outline: 2px solid #93c5fd; outline-offset: 2px; }
</style>
