<template>
  <component :is="tag" class="lp-text" :class="`is-${p.variant || 'p'}`" :style="style">{{ p.text }}</component>
</template>

<script>
export default {
  name: 'TextEl',
  props: { p: { type: Object, required: true } },
  computed: {
    tag() { return ['h1', 'h2', 'h3'].includes(this.p.variant) ? this.p.variant : 'p' },
    style() {
      return {
        textAlign: this.p.align || 'right',
        fontSize: `${this.p.size || 15}px`,
        color: this.p.color || 'inherit',
        fontWeight: this.p.weight || (this.tag === 'p' ? 400 : 800),
        fontFamily: `${this.p.font || 'Vazir'}, Vazir, sans-serif !important`,
        textAlignLast: this.p.align === 'justify' ? 'right' : undefined,
      }
    },
  },
}
</script>

<style scoped>
.lp-text { margin: 0; white-space: pre-line; overflow-wrap: anywhere; line-height: 2; }
.lp-text.is-h1, .lp-text.is-h2, .lp-text.is-h3 { line-height: 1.6; }
</style>
