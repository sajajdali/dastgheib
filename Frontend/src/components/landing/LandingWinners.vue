<template>
  <Teleport to="body">
    <div class="lw" dir="rtl" @click.self="$emit('close')">
      <section class="lw__panel" :class="{ dark }">
        <header class="lw__head">
          <div>
            <small>گردونهٔ جایزه</small>
            <h3>لیست برنده‌ها</h3>
          </div>
          <button type="button" class="lw__x" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>
        </header>

        <div class="lw__search">
          <LIcon name="search" :size="17" />
          <input v-model.trim="q" type="search" placeholder="جست‌وجوی کد تخفیف، نام یا شماره…" @input="debouncedLoad">
        </div>
        <div v-if="pages.length > 1" class="lw__filter">
          <button type="button" :class="{ on: !pageId }" @click="pageId = null; load()">همهٔ صفحات</button>
          <button v-for="p in pages" :key="p.id" type="button" :class="{ on: pageId === p.id }" @click="pageId = p.id; load()">{{ p.title }}</button>
        </div>

        <div v-if="exact" class="lw__exact" :class="{ used: exact.redeemed_at, lose: isLose(exact) }">
          <b>{{ isLose(exact) ? 'این کد مربوط به یک چرخش پوچ است' : (exact.redeemed_at ? 'این کد قبلاً استفاده شده است' : 'کد معتبر و استفاده‌نشده است') }}</b>
          <span>{{ exact.name }} — {{ exact.prize }}</span>
        </div>

        <div v-if="loading" class="lw__empty">در حال بارگذاری…</div>
        <div v-else-if="!spins.length" class="lw__empty">موردی پیدا نشد.</div>
        <div v-else class="lw__list">
          <article v-for="s in spins" :key="s.id" class="lw__item" :class="{ lose: isLose(s), used: s.redeemed_at }">
            <div class="lw__main">
              <strong>{{ s.name || 'بدون نام' }}</strong>
              <a :href="`tel:${s.phone}`" dir="ltr">{{ s.phone }}</a>
            </div>
            <div class="lw__prize">
              <span>{{ s.prize }}</span>
              <code v-if="!isLose(s)" dir="ltr">{{ s.code }}</code>
            </div>
            <div class="lw__meta">
              <span>{{ weekday(s.created_at) }} {{ date(s.created_at) }}</span>
              <span v-if="s.landing_page">{{ s.landing_page.title }}</span>
            </div>
            <button v-if="!isLose(s)" type="button" class="lw__redeem" :class="{ on: s.redeemed_at }" @click="toggleRedeem(s)">
              <LIcon :name="s.redeemed_at ? 'check' : 'gift'" :size="15" />
              {{ s.redeemed_at ? 'استفاده شد' : 'ثبت استفاده' }}
            </button>
          </article>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios'
import LIcon from './LIcon.vue'
import { hideAppChrome, showAppChrome } from './chrome'

export default {
  name: 'LandingWinners',
  components: { LIcon },
  props: { initialPageId: { type: Number, default: null }, pages: { type: Array, default: () => [] }, dark: Boolean },
  emits: ['close'],
  data() { return { q: '', pageId: this.initialPageId, spins: [], loading: true, timer: null } },
  computed: {
    exact() {
      const code = this.q.toUpperCase()
      return code.length >= 5 ? this.spins.find((s) => s.code === code || s.code === `X${code}`) || null : null
    },
  },
  mounted() { hideAppChrome(); this.load() },
  beforeUnmount() { showAppChrome() },
  methods: {
    isLose(s) { return typeof s.is_win === 'boolean' ? !s.is_win : /^X.{6}$/.test(String(s.code || '')) },
    date(v) { return v ? new Date(v).toLocaleDateString('fa-IR') : '' },
    weekday(v) { return v ? new Date(v).toLocaleDateString('fa-IR', { weekday: 'long' }) : '' },
    debouncedLoad() { clearTimeout(this.timer); this.timer = setTimeout(this.load, 300) },
    async load() {
      this.loading = true
      try {
        const { data } = await axios.get('/api/landing-pages/spins', { params: { q: this.q || undefined, landing_page_id: this.pageId || undefined } })
        this.spins = data.spins
      } finally {
        this.loading = false
      }
    },
    async toggleRedeem(s) {
      const { data } = await axios.patch(`/api/landing-pages/spins/${s.id}`, { redeemed: !s.redeemed_at })
      s.redeemed_at = data.spin.redeemed_at
    },
  },
}
</script>

<style scoped>
.lw { position: fixed; inset: 0; z-index: 10020; background: rgba(15,23,42,.45); display: flex; align-items: flex-end; justify-content: center; font-family: Vazir, sans-serif; }
.lw__panel { --bg: #fff; --soft: #f1f5f9; --border: #e5e9f0; --text: #0f172a; --muted: #64748b;
  width: 100%; max-width: 640px; height: 88vh; display: flex; flex-direction: column; gap: 10px; box-sizing: border-box; background: var(--bg); color: var(--text); border-radius: 24px 24px 0 0; padding: 16px 16px 0; }
.lw__panel.dark { --bg: #1a1c22; --soft: #22252d; --border: #2c3038; --text: #e8eaed; --muted: #a3aab5; }
@media (min-width: 700px) { .lw { align-items: center; } .lw__panel { border-radius: 24px; height: 80vh; } }
.lw__head { display: flex; justify-content: space-between; align-items: flex-start; }
.lw__head small { color: var(--muted); font-size: 12px; }
.lw__head h3 { margin: 2px 0 0; font-size: 18px; }
.lw__x { width: 36px; height: 36px; border: 0; border-radius: 50%; background: var(--soft); color: var(--muted); display: grid; place-items: center; cursor: pointer; }
.lw__search { display: flex; align-items: center; gap: 8px; padding: 0 12px; border-radius: 14px; background: var(--soft); color: var(--muted); }
.lw__search input { flex: 1; border: 0; background: transparent; padding: 12px 0; font: inherit; font-size: 14px; color: var(--text); outline: none; }
.lw__filter { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 2px; }
.lw__filter button { border: 1px solid var(--border); border-radius: 99px; padding: 6px 12px; background: var(--bg); color: var(--muted); font: inherit; font-size: 12px; white-space: nowrap; cursor: pointer; }
.lw__filter button.on { background: #2563eb; color: #fff; border-color: #2563eb; }
.lw__exact { display: grid; gap: 2px; padding: 12px; border-radius: 14px; background: #f0fdf4; color: #166534; font-size: 13px; }
.lw__exact.used { background: #fff7ed; color: #9a3412; }
.lw__exact.lose { background: var(--soft); color: var(--muted); }
.lw__list { flex: 1; overflow-y: auto; display: grid; gap: 8px; align-content: start; padding-bottom: calc(16px + env(safe-area-inset-bottom)); }
.lw__item { display: grid; grid-template-columns: 1fr auto; gap: 6px 10px; padding: 12px; border-radius: 16px; border: 1px solid var(--border); border-right: 4px solid #16a34a; }
.lw__item.lose { border-right-color: #cbd5e1; opacity: .75; }
.lw__item.used { border-right-color: #f59e0b; }
.lw__main strong { display: block; font-size: 14px; }
.lw__main a { font-size: 12.5px; color: var(--muted); text-decoration: none; }
.lw__prize { text-align: left; display: grid; gap: 4px; justify-items: end; }
.lw__prize span { font-size: 12.5px; font-weight: 700; }
.lw__prize code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace !important; font-size: 13px; font-weight: 800; letter-spacing: 1.5px; padding: 2px 8px; border-radius: 8px; background: var(--soft); }
.lw__meta { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 11.5px; color: var(--muted); }
.lw__redeem { grid-column: 1 / -1; display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid var(--border); border-radius: 10px; padding: 8px; background: var(--bg); color: var(--text); font: inherit; font-size: 12.5px; font-weight: 700; cursor: pointer; }
.lw__redeem.on { background: #fff7ed; color: #9a3412; border-color: #fed7aa; }
.lw__empty { text-align: center; color: var(--muted); font-size: 13px; padding: 30px; }
</style>
