<template>
  <div class="lf" :class="{ inline }">
    <div v-if="label" class="lf__label">
      <span>{{ label }}</span>
      <button v-if="hint" type="button" class="lf__hint" :class="{ on: showHint }" :aria-label="hint" @click="showHint = !showHint"><LIcon name="info" :size="14" /></button>
    </div>
    <p v-if="hint && showHint" class="lf__hint-text">{{ hint }}</p>
    <div class="lf__body"><slot /></div>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'

export default {
  name: 'LField',
  components: { LIcon },
  props: { label: String, hint: String, inline: Boolean },
  data: () => ({ showHint: false }),
}
</script>

<style scoped>
.lf { display: grid; gap: 7px; }
.lf.inline { grid-template-columns: 1fr auto; align-items: center; }
.lf.inline .lf__hint-text { grid-column: 1 / -1; order: 3; }
.lf__label { display: flex; align-items: center; gap: 4px; font-size: 12.5px; font-weight: 700; color: var(--le-muted, #475569); }
.lf__hint { width: 22px; height: 22px; border: 0; border-radius: 50%; background: transparent; color: #94a3b8; display: grid; place-items: center; cursor: pointer; padding: 0; }
.lf__hint.on { color: #2563eb; background: #eff6ff; }
.lf__hint-text { margin: -2px 0 0; padding: 8px 10px; border-radius: 10px; background: var(--le-soft, #f1f5f9); color: var(--le-muted, #475569); font-size: 12px; line-height: 1.9; }
.lf__body { min-width: 0; }
</style>
