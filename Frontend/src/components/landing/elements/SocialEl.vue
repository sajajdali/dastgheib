<template>
  <div class="lp-social" :class="`s-${p.style || 'grid'}`">
    <h3 v-if="p.title">{{ p.title }}</h3>
    <div class="lp-social__list">
      <a
        v-for="item in items"
        :key="item.key"
        :href="lp.mode === 'edit' ? undefined : item.href"
        :target="item.external ? '_blank' : undefined"
        rel="noopener"
        :style="{ '--c': item.color }"
        @click="lp.mode !== 'edit' && lp.track?.(item.key === 'phone' ? 'call_click' : 'social_click')"
      >
        <span><LIcon :name="item.key" :size="20" /></span>
        <b>{{ item.label }}</b>
      </a>
    </div>
    <p v-if="!items.length" class="lp-social__empty">آیکن‌ها را از پنل تنظیمات فعال و لینک‌شان را وارد کنید</p>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'
import { SOCIALS, socialHref } from '../schema'

export default {
  name: 'SocialEl',
  components: { LIcon },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true } },
  computed: {
    items() {
      const conf = this.p.items || {}
      return SOCIALS
        .filter((s) => conf[s.key]?.enabled && (conf[s.key]?.link || this.lp.mode === 'edit'))
        .map((s) => {
          const href = socialHref(s.key, conf[s.key]?.link)
          return { ...s, href, external: /^https?:/i.test(href) }
        })
    },
  },
}
</script>

<style scoped>
.lp-social h3 { margin: 0 0 10px; font-size: 18px; font-weight: 800; text-align: center; }
.lp-social__list { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 8px; }
.lp-social__list a { display: grid; justify-items: center; gap: 6px; padding: 12px 6px; border-radius: 16px; background: #fff; border: 1px solid #e2e8f0; text-decoration: none; color: #334155; transition: transform .15s; }
.lp-social__list a:active { transform: scale(.97); }
.lp-social__list span { width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; background: color-mix(in srgb, var(--c) 12%, #fff); color: var(--c); }
.lp-social__list b { font-size: 12px; font-weight: 600; text-align: center; }
.s-row .lp-social__list { display: flex; justify-content: center; flex-wrap: wrap; gap: 10px; }
.s-row .lp-social__list a { padding: 0; border: 0; background: transparent; }
.s-row .lp-social__list b { display: none; }
.s-row .lp-social__list span { width: 48px; height: 48px; border-radius: 50%; background: var(--c); color: #fff; }
.lp-social__empty { margin: 0; color: #94a3b8; font-size: 13px; text-align: center; }
</style>
