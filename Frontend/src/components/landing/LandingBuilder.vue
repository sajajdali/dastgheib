<template>
  <div class="lb" :class="{ dark }" dir="rtl">
    <!-- ویرایشگر -->
    <LandingEditor
      v-if="view === 'editor' && editing"
      :key="editing.id"
      :initial-page="editing"
      :context="context"
      :dark="dark"
      :can-report="isCare ? can('care.view') : can('landing.report')"
      @back="closeEditor"
      @saved="onSaved"
      @open-stats="statsPage = $event"
      @open-winners="winnersFor = $event.id || null; winnersOpen = true"
      @open-store="$emit('open-store', $event)"
    />

    <LandingLeads v-else-if="view === 'leads' && !isCare" :dark="dark" :can-delete="canManage" @back="view = 'list'" />

    <!-- لیست لندینگ‌ها -->
    <template v-else>
      <header class="lb__head">
        <div>
          <h1>{{ isCare ? 'مراقبت‌ها' : 'لندینگ‌ها' }}</h1>
          <p>{{ quotaText }}</p>
        </div>
        <div class="lb__head-actions">
          <button v-if="!isCare && can('landing.leads')" type="button" class="lb__pill" @click="view = 'leads'"><LIcon name="users" :size="16" /> پیگیری لندینگ</button>
          <button v-if="!isCare" type="button" class="lb__pill" @click="winnersFor = null; winnersOpen = true"><LIcon name="trophy" :size="16" /> برنده‌های گردونه</button>
          <button v-if="canManage" type="button" class="lb__primary" @click="createPage"><LIcon name="plus" :size="17" /> صفحهٔ جدید</button>
        </div>
      </header>

      <div v-if="quota.limit !== null && quota.limit !== undefined" class="lb__quota">
        <div class="lb__quota-bar"><i :style="{ width: `${quotaPercent}%` }"></i></div>
        <span>مجاز به طراحی {{ fa(quota.limit) }} صفحه — {{ fa(quota.used) }} صفحه ساخته شده</span>
        <button type="button" @click="$emit('open-store', storeModule)"><LIcon name="sparkle" :size="15" /> ارتقا</button>
      </div>

      <div v-if="loading && !pages.length" class="lb__empty">در حال بارگذاری…</div>
      <div v-else-if="error" class="lb__empty err">{{ error }} <button type="button" @click="load">تلاش دوباره</button></div>
      <div v-else-if="!pages.length" class="lb__empty big">
        <LIcon name="desktop" :size="40" />
        <b>{{ isCare ? 'هنوز صفحهٔ مراقبتی نساخته‌اید' : 'هنوز لندینگی نساخته‌اید' }}</b>
        <span>{{ isCare ? 'برای هر خدمت یک صفحهٔ مراقبت بعد از درمان بسازید؛ در «خدمات» به خدمت وصلش کنید تا بعد از «انجام شد» پیامک شود.' : 'برای هر خدمت یک صفحهٔ اختصاصی بسازید و لینک کوتاهش را پیامک کنید.' }}</span>
        <button v-if="canManage" type="button" class="lb__primary" @click="createPage"><LIcon name="plus" :size="17" /> {{ isCare ? 'ساخت اولین صفحهٔ مراقبتی' : 'ساخت اولین لندینگ' }}</button>
      </div>

      <div v-else class="lb__grid">
        <article v-for="page in pages" :key="page.id" class="lb__card" :class="{ off: !page.is_active }">
          <button type="button" class="lb__thumb" :style="thumbStyle(page)" :aria-label="`ویرایش ${page.title}`" @click="openEditor(page)">
            <LIcon v-if="!page.cover" name="desktop" :size="30" />
          </button>
          <div class="lb__info">
            <div class="lb__title-row">
              <strong @click="openEditor(page)">{{ page.title }}</strong>
              <button
                type="button"
                class="lb__light"
                :class="{ on: page.is_active }"
                :disabled="!canManage"
                :title="page.is_active ? 'فعال — در پیگیری دیده می‌شود' : 'غیرفعال — لینک بسته است'"
                @click="toggleActive(page)"
              ><i></i>{{ page.is_active ? 'فعال' : 'خاموش' }}</button>
            </div>
            <button type="button" class="lb__link" @click="copyLink(page)">
              <LIcon name="link" :size="14" />
              <span dir="ltr">{{ shortLink(page.slug) }}</span>
              <small>کپی</small>
            </button>
            <div class="lb__stats">
              <span><LIcon name="eye" :size="14" /> {{ fa(page.views) }} بازدید</span>
              <span v-if="!isCare"><LIcon name="users" :size="14" /> {{ fa(page.leads) }} لید</span>
              <span v-if="page.is_suggested && !isCare" class="sug"><LIcon name="star" :size="13" /> پیشنهادی</span>
            </div>
          </div>
          <div class="lb__actions">
            <button v-if="canManage" type="button" class="main" @click="openEditor(page)"><LIcon name="gear" :size="15" /> ویرایش</button>
            <a :href="`/l/${page.slug}`" target="_blank" rel="noopener" :class="{ disabled: !page.is_active }" @click="!page.is_active && previewInactive($event)"><LIcon name="eye" :size="15" /> پیش‌نمایش</a>
            <button v-if="isCare ? can('care.view') : can('landing.report')" type="button" aria-label="گزارش" title="گزارش" @click="statsPage = page"><LIcon name="chart" :size="15" /></button>
            <button v-if="canManage" type="button" aria-label="کپی صفحه" title="ساخت کپی" @click="duplicate(page)"><LIcon name="copy" :size="15" /></button>
            <button v-if="canManage" type="button" class="danger" aria-label="حذف" title="حذف" @click="remove(page)"><LIcon name="trash" :size="15" /></button>
          </div>
        </article>
      </div>
    </template>

    <LandingStats v-if="statsPage" :page="statsPage" :dark="dark" @close="statsPage = null" />
    <LandingWinners v-if="winnersOpen && !isCare" :initial-page-id="winnersFor" :pages="pages" :dark="dark" @close="winnersOpen = false" />
  </div>
</template>

<script>
import axios from 'axios'
import Swal from 'sweetalert2'
import LIcon from './LIcon.vue'
import LandingEditor from './LandingEditor.vue'
import LandingLeads from './LandingLeads.vue'
import LandingStats from './LandingStats.vue'
import LandingWinners from './LandingWinners.vue'
import { defaultSettings, emptyContent, fa, landingUrl } from './schema'

export default {
  name: 'LandingBuilder',
  components: { LIcon, LandingEditor, LandingLeads, LandingStats, LandingWinners },
  props: {
    permissions: { type: Array, default: () => [] },
    // «care» = ماژول مراقبت‌ها روی همین لندینگ‌ساز؛ فهرست، دسترسی و ابزارهایش جداست.
    kind: { type: String, default: 'landing' },
    dark: Boolean,
    initialView: { type: String, default: 'list' },
  },
  emits: ['open-store'],
  data() {
    return {
      view: this.initialView,
      pages: [],
      quota: {},
      context: {},
      editing: null,
      loading: true,
      error: '',
      statsPage: null,
      winnersOpen: false,
      winnersFor: null,
    }
  },
  computed: {
    isCare() { return this.kind === 'care' },
    urlParam() { return this.isCare ? 'care' : 'landing' },
    canManage() { return this.can(this.isCare ? 'care.manage' : 'landing.manage') },
    storeModule() { return this.isCare ? 'care_sms' : 'service_landing' },
    quotaPercent() { return this.quota.limit ? Math.min(100, Math.round((this.quota.used * 100) / this.quota.limit)) : 0 },
    quotaText() {
      if (this.quota.limit === null || this.quota.limit === undefined) return `${fa(this.pages.length)} صفحه`
      return `${fa(this.quota.used)} از ${fa(this.quota.limit)} صفحهٔ مجاز`
    },
  },
  mounted() {
    this.load()
    const id = Number(new URLSearchParams(window.location.search).get(this.urlParam) || 0)
    if (id) this.openEditor({ id })
  },
  methods: {
    fa,
    can(permission) { return this.permissions.includes(permission) },
    shortLink(slug) { return landingUrl(slug).replace(/^https?:\/\//, '') },
    thumbStyle(page) {
      return page.cover
        ? { backgroundImage: `url('${page.cover}')` }
        : { background: page.bg_color && page.bg_color !== '#f5f7fb' ? page.bg_color : 'linear-gradient(135deg, #dbeafe, #ede9fe)' }
    },
    async load() {
      this.loading = true
      this.error = ''
      try {
        const { data } = await axios.get('/api/landing-pages', { params: { kind: this.kind } })
        this.pages = data.pages
        this.quota = data.quota
      } catch (e) {
        const msg = e.response?.data?.message
        this.error = e.response?.status === 403
          ? (msg || (this.isCare ? 'دسترسی به مراقبت‌ها ندارید.' : 'دسترسی به لندینگ‌ها ندارید.'))
          : (this.isCare ? 'لیست صفحه‌های مراقبتی بارگذاری نشد.' : 'لیست لندینگ‌ها بارگذاری نشد.')
      } finally {
        this.loading = false
      }
    },
    async createPage() {
      if (this.quota.limit !== null && this.quota.limit !== undefined && this.quota.used >= this.quota.limit) {
        this.limitReached()
        return
      }
      const { value: title } = await Swal.fire({
        title: this.isCare ? 'صفحهٔ مراقبتی جدید' : 'لندینگ جدید',
        input: 'text',
        inputLabel: this.isCare ? 'نام صفحه (مثلاً: مراقبت بعد از بوتاکس)' : 'نام صفحه (مثلاً: لیزر موهای زائد)',
        inputPlaceholder: 'نام خدمت یا کمپین',
        showCancelButton: true,
        confirmButtonText: 'ساخت صفحه',
        cancelButtonText: 'انصراف',
        confirmButtonColor: '#2563eb',
        reverseButtons: true,
        inputValidator: (v) => (!v?.trim() ? 'نام صفحه را وارد کنید.' : undefined),
      })
      if (!title) return
      try {
        const { data } = await axios.post('/api/landing-pages', {
          kind: this.kind,
          title: title.trim(),
          content: emptyContent(),
          settings: defaultSettings(this.context),
        })
        this.quota = data.quota
        this.openEditor(data.page)
        this.load()
      } catch (e) {
        if (e.response?.data?.code === 'landing_limit') { this.quota = e.response.data.quota; this.limitReached(); return }
        Swal.fire({ icon: 'error', text: e.response?.data?.message || 'صفحه ساخته نشد.', confirmButtonText: 'باشه' })
      }
    },
    async limitReached() {
      const res = await Swal.fire({
        icon: 'info',
        title: 'سقف صفحات پر شده است',
        html: `شما مجاز به طراحی <b>${fa(this.quota.limit)} صفحه</b> هستید. با خرید هر واحد ماژول «لندینگ خدمات»، ${fa(this.quota.per_unit || 4)} صفحهٔ دیگر اضافه می‌شود.`,
        showCancelButton: true,
        confirmButtonText: 'ارتقا و خرید صفحات بیشتر',
        cancelButtonText: 'بستن',
        confirmButtonColor: '#2563eb',
        reverseButtons: true,
      })
      if (res.isConfirmed) this.$emit('open-store', this.storeModule)
    },
    async openEditor(page) {
      try {
        const { data } = await axios.get(`/api/landing-pages/${page.id}`)
        this.context = data.context
        this.quota = data.quota
        this.editing = data.page
        this.view = 'editor'
        this.syncUrl(page.id)
      } catch (e) {
        Swal.fire({ icon: 'error', text: e.response?.data?.message || 'صفحه باز نشد.', confirmButtonText: 'باشه' })
      }
    },
    closeEditor() {
      this.view = 'list'
      this.editing = null
      this.syncUrl(null)
      this.load()
    },
    syncUrl(id) {
      const url = new URL(window.location.href)
      if (id) url.searchParams.set(this.urlParam, id)
      else url.searchParams.delete(this.urlParam)
      window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}${url.hash}`)
    },
    onSaved(page) {
      const item = this.pages.find((p) => p.id === page.id)
      if (item) Object.assign(item, { title: page.title, is_active: page.is_active, is_suggested: page.is_suggested })
    },
    async toggleActive(page) {
      if (!page.is_active) {
        // روشن کردن بدون پرسش
      } else {
        const res = await Swal.fire({
          icon: 'question', title: 'خاموش کردن صفحه',
          text: this.isCare
            ? 'لینک صفحه برای مراجعه‌کننده‌ها بسته می‌شود و بعد از «انجام شد» هم پیامک نمی‌شود.'
            : 'لینک صفحه برای مشتری‌ها بسته می‌شود و لیدهای آن در «پیگیری لندینگ» دیده نمی‌شود.',
          showCancelButton: true, confirmButtonText: 'خاموش کن', cancelButtonText: 'انصراف', confirmButtonColor: '#2563eb', reverseButtons: true,
        })
        if (!res.isConfirmed) return
      }
      page.is_active = !page.is_active
      try {
        await axios.put(`/api/landing-pages/${page.id}`, { is_active: page.is_active })
      } catch {
        page.is_active = !page.is_active
      }
    },
    async copyLink(page) {
      const url = landingUrl(page.slug)
      try {
        await navigator.clipboard.writeText(url)
        Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'لینک کپی شد', showConfirmButton: false, timer: 1600 })
      } catch {
        window.prompt('لینک صفحه:', url)
      }
    },
    previewInactive(e) {
      e.preventDefault()
      Swal.fire({ icon: 'info', text: 'این صفحه خاموش است؛ برای دیدن نسخهٔ عمومی آن را روشن کنید یا از دکمهٔ پیش‌نمایش داخل ویرایشگر استفاده کنید.', confirmButtonText: 'باشه' })
    },
    async duplicate(page) {
      try {
        const { data } = await axios.post(`/api/landing-pages/${page.id}/duplicate`)
        this.quota = data.quota
        await this.load()
        Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'کپی صفحه ساخته شد (خاموش)', showConfirmButton: false, timer: 1800 })
      } catch (e) {
        if (e.response?.data?.code === 'landing_limit') { this.quota = e.response.data.quota; this.limitReached(); return }
        Swal.fire({ icon: 'error', text: e.response?.data?.message || 'کپی انجام نشد.', confirmButtonText: 'باشه' })
      }
    },
    async remove(page) {
      const res = await Swal.fire({
        icon: 'warning', title: `حذف «${page.title}»`,
        html: this.isCare
          ? 'صفحه، رسانه‌ها و آمار آن <b>برای همیشه</b> حذف می‌شوند، لینک کوتاه دیگر کار نمی‌کند و از خدمت‌هایی که به آن وصل بودند جدا می‌شود.'
          : 'صفحه، رسانه‌ها، لیدها، آمار و برنده‌های گردونهٔ آن <b>برای همیشه</b> حذف می‌شوند و لینک کوتاه دیگر کار نمی‌کند.',
        input: 'text', inputPlaceholder: 'برای تأیید «حذف» را بنویسید',
        showCancelButton: true, confirmButtonText: 'حذف دائمی', cancelButtonText: 'انصراف', confirmButtonColor: '#dc2626', reverseButtons: true,
        inputValidator: (v) => (v?.trim() !== 'حذف' ? 'برای حذف، کلمهٔ «حذف» را بنویسید.' : undefined),
      })
      if (!res.isConfirmed) return
      const { data } = await axios.delete(`/api/landing-pages/${page.id}`)
      this.quota = data.quota
      this.pages = this.pages.filter((p) => p.id !== page.id)
    },
  },
}
</script>

<style scoped>
.lb { --bg: #fff; --soft: #f1f5f9; --border: #e8edf3; --text: #0f172a; --muted: #64748b;
  max-width: 1240px; margin: 0 auto; padding: 24px 16px 100px; color: var(--text); font-family: Vazir, sans-serif; display: grid; gap: 16px; }
.lb.dark { --bg: #1a1c22; --soft: #22252d; --border: #2c3038; --text: #e8eaed; --muted: #a3aab5; }
.lb__head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px; }
.lb__head h1 { margin: 0; font-size: 26px; font-weight: 900; }
.lb__head p { margin: 6px 0 0; font-size: 13px; color: var(--muted); }
.lb__head-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.lb__pill { display: inline-flex; align-items: center; gap: 6px; height: 42px; padding: 0 16px; border: 1px solid var(--border); border-radius: 99px; background: var(--bg); color: var(--text); font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(15,23,42,.04); }
.lb__primary { display: inline-flex; align-items: center; gap: 6px; height: 42px; padding: 0 18px; border: 0; border-radius: 99px; background: #2563eb; color: #fff; font: inherit; font-size: 13.5px; font-weight: 800; cursor: pointer; box-shadow: 0 8px 18px rgba(37,99,235,.25); }
.lb__quota { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 16px; background: var(--bg); border: 1px solid var(--border); font-size: 12.5px; color: var(--muted); }
.lb__quota-bar { flex: 1 1 140px; height: 7px; border-radius: 99px; background: var(--soft); overflow: hidden; }
.lb__quota-bar i { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #2563eb, #7c3aed); }
.lb__quota button { display: inline-flex; align-items: center; gap: 5px; border: 0; border-radius: 99px; padding: 7px 14px; background: #eff6ff; color: #1d4ed8; font: inherit; font-size: 12.5px; font-weight: 800; cursor: pointer; }
.lb__grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); }
.lb__card { display: grid; grid-template-columns: 92px 1fr; gap: 12px; padding: 12px; border-radius: 18px; background: var(--bg); border: 1px solid var(--border); border-right: 4px solid #2563eb; box-shadow: 0 6px 20px rgba(15,23,42,.04); }
.lb__card.off { border-right-color: #cbd5e1; }
.lb__card.off .lb__thumb { filter: grayscale(.9); opacity: .7; }
.lb__thumb { width: 92px; height: 92px; border: 0; border-radius: 14px; background: center/cover no-repeat; display: grid; place-items: center; color: #6366f1; cursor: pointer; padding: 0; }
.lb__info { min-width: 0; display: grid; gap: 6px; align-content: start; }
.lb__title-row { display: flex; align-items: center; gap: 8px; }
.lb__title-row strong { flex: 1; min-width: 0; font-size: 15px; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; cursor: pointer; }
.lb__light { display: inline-flex; align-items: center; gap: 5px; border: 1px solid var(--border); border-radius: 99px; padding: 3px 9px; background: var(--bg); color: var(--muted); font: inherit; font-size: 11px; font-weight: 700; cursor: pointer; }
.lb__light i { width: 8px; height: 8px; border-radius: 50%; background: #cbd5e1; }
.lb__light.on { color: #15803d; border-color: #bbf7d0; background: #f0fdf4; }
.lb__light.on i { background: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,.25); }
.lb__light:disabled { cursor: default; }
.lb__link { display: flex; align-items: center; gap: 6px; max-width: 100%; border: 0; border-radius: 10px; padding: 6px 9px; background: var(--soft); color: var(--muted); font: inherit; font-size: 12px; cursor: pointer; }
.lb__link span { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace !important; flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left; color: var(--text); }
.lb__link small { color: #2563eb; font-weight: 700; }
.lb__stats { display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 11.5px; color: var(--muted); }
.lb__stats span { display: inline-flex; align-items: center; gap: 4px; }
.lb__stats .sug { color: #b45309; }
.lb__actions { grid-column: 1 / -1; display: flex; gap: 6px; }
.lb__actions button, .lb__actions a { display: inline-flex; align-items: center; justify-content: center; gap: 5px; min-width: 40px; height: 38px; padding: 0 10px; border: 1px solid var(--border); border-radius: 11px; background: var(--bg); color: var(--text); font: inherit; font-size: 12.5px; font-weight: 700; text-decoration: none; cursor: pointer; }
.lb__actions .main { flex: 1; background: #2563eb; border-color: #2563eb; color: #fff; }
.lb__actions a { flex: 1; }
.lb__actions a.disabled { opacity: .5; }
.lb__actions .danger { color: #dc2626; }
.lb__empty { padding: 34px 16px; text-align: center; color: var(--muted); font-size: 13px; border-radius: 18px; background: var(--bg); border: 1px dashed var(--border); }
.lb__empty.err { color: #dc2626; }
.lb__empty.big { display: grid; justify-items: center; gap: 10px; padding: 48px 16px; }
.lb__empty.big > svg { color: #6366f1; }
.lb__empty.big b { font-size: 17px; color: var(--text); }
@media (max-width: 640px) {
  .lb { padding-top: 16px; }
  .lb__head h1 { font-size: 22px; }
  .lb__head-actions { width: 100%; }
  .lb__head-actions .lb__primary { order: -1; flex: 1 1 100%; justify-content: center; }
  .lb__pill { flex: 1; justify-content: center; padding: 0 10px; font-size: 12.5px; }
  .lb__card { grid-template-columns: 76px 1fr; }
  .lb__thumb { width: 76px; height: 76px; }
}
</style>
