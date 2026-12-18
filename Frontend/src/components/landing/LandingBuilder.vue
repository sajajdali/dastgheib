<template>
  <div class="lb" :class="{ dark }" dir="rtl">
    <!-- ویرایشگر فرم -->
    <FormEditor
      v-if="view === 'editor' && editing && isForm"
      :key="`f${editing.id}`"
      :initial-page="editing"
      :context="context"
      :dark="dark"
      :initial-tab="editorTab"
      @back="closeEditor"
      @saved="onSaved"
      @open-stats="statsPage = $event"
      @open-sms="smsPage = $event"
      @open-qr="qrPage = $event"
    />

    <!-- ویرایشگر -->
    <LandingEditor
      v-else-if="view === 'editor' && editing"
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
        <div class="lb__head-main">
          <button v-if="canCreate" type="button" class="lb__plus" :title="createTitle" :aria-label="createTitle" @click="createPage"><LIcon name="plus" :size="22" /></button>
          <button type="button" class="lb__search-btn" :class="{ on: searchOpen }" title="جست‌وجو و فیلتر" aria-label="جست‌وجو و فیلتر" @click="toggleSearch"><LIcon name="search" :size="19" /></button>
          <div>
            <h1>{{ heading }}</h1>
            <p>{{ quotaText }}</p>
          </div>
        </div>
        <div class="lb__head-actions">
          <button v-if="!isCare && !isForm && can('landing.leads')" type="button" class="lb__pill" @click="view = 'leads'"><LIcon name="users" :size="16" /> پیگیری لندینگ</button>
          <button v-if="!isCare && !isForm" type="button" class="lb__pill" @click="winnersFor = null; winnersOpen = true"><LIcon name="trophy" :size="16" /> برنده‌های گردونه</button>
        </div>
      </header>

      <div v-if="searchOpen" class="lb__filter">
        <div class="lb__filter-q"><LIcon name="search" :size="16" /><input ref="search" v-model.trim="filter.q" type="search" :placeholder="isForm ? 'نام، موضوع یا سازندهٔ فرم' : 'نام یا لینک صفحه'"></div>
        <select v-model="filter.status" aria-label="وضعیت">
          <option value="">همهٔ وضعیت‌ها</option>
          <option value="on">فعال</option>
          <option value="off">خاموش</option>
        </select>
        <select v-if="isForm" v-model="filter.audience" aria-label="مخاطب">
          <option value="">عمومی و داخلی</option>
          <option value="public">عمومی</option>
          <option value="internal">داخلی</option>
        </select>
        <button v-if="filterActive" type="button" class="lb__filter-clear" @click="filter = { q: '', status: '', audience: '' }">پاک کردن</button>
      </div>

      <div v-if="quota.limit !== null && quota.limit !== undefined" class="lb__quota">
        <div class="lb__quota-bar"><i :style="{ width: `${quotaPercent}%` }"></i></div>
        <span>مجاز به طراحی {{ fa(quota.limit) }} صفحه — {{ fa(quota.used) }} صفحه ساخته شده</span>
        <button type="button" @click="$emit('open-store', storeModule)"><LIcon name="sparkle" :size="15" /> ارتقا</button>
      </div>

      <div v-if="loading && !pages.length" class="lb__empty">در حال بارگذاری…</div>
      <div v-else-if="error" class="lb__empty err">{{ error }} <button type="button" @click="load">تلاش دوباره</button></div>
      <div v-else-if="!pages.length" class="lb__empty big">
        <LIcon :name="isForm ? 'pages' : 'desktop'" :size="40" />
        <b>{{ isForm ? 'هنوز فرمی نساخته‌اید' : isCare ? 'هنوز صفحهٔ مراقبتی نساخته‌اید' : 'هنوز لندینگی نساخته‌اید' }}</b>
        <span>{{ isForm ? 'نظرسنجی، فرم پذیرش، ثبت‌نام یا آزمون کارکنان بسازید و با لینک، پیامک یا QR بفرستید.' : isCare ? 'برای هر خدمت یک صفحهٔ مراقبت بعد از درمان بسازید؛ در «خدمات» به خدمت وصلش کنید تا بعد از «انجام شد» پیامک شود.' : 'برای هر خدمت یک صفحهٔ اختصاصی بسازید و لینک کوتاهش را پیامک کنید.' }}</span>
        <button v-if="canCreate" type="button" class="lb__primary" @click="createPage"><LIcon name="plus" :size="17" /> {{ isForm ? 'ساخت اولین فرم' : isCare ? 'ساخت اولین صفحهٔ مراقبتی' : 'ساخت اولین لندینگ' }}</button>
      </div>

      <div v-else-if="!visiblePages.length" class="lb__empty">موردی با این جست‌وجو پیدا نشد.</div>

      <!-- فرم‌ها: بدون تصویر؛ سازنده، دسترسی، پاسخ‌ها -->
      <div v-else-if="isForm" class="lb__grid">
        <article v-for="page in visiblePages" :key="page.id" class="lb__card form" :class="{ off: !page.is_active }">
          <div class="lb__fhead">
            <span class="lb__creator" :title="page.creator ? `سازنده: ${page.creator.name}` : ''">
              <img v-if="page.creator && page.creator.avatar" :src="page.creator.avatar" alt="">
              <i v-else>{{ (page.creator?.name || '؟').slice(0, 1) }}</i>
              <span>{{ page.creator?.name || 'نامشخص' }}</span>
            </span>
            <span class="lb__aud" :class="page.audience">
              <LIcon :name="page.audience === 'internal' ? 'lock' : 'globe'" :size="13" />{{ page.audience === 'internal' ? 'داخلی' : 'عمومی' }}
            </span>
            <button v-if="['owner', 'edit', 'view'].includes(page.my_level)" type="button" class="lb__access" title="دسترسی حساب‌ها به این فرم" @click="accessPage = page"><LIcon name="key" :size="14" /> دسترسی</button>
          </div>
          <div class="lb__info">
            <div class="lb__title-row">
              <strong @click="page.my_level !== 'fill' && openEditor(page)">{{ page.title }}</strong>
              <button
                type="button"
                class="lb__light"
                :class="{ on: page.is_active }"
                :disabled="!['owner', 'edit'].includes(page.my_level)"
                :title="page.is_active ? 'فعال' : 'خاموش — لینک بسته است'"
                @click="toggleActive(page)"
              ><i></i>{{ page.is_active ? 'فعال' : 'خاموش' }}</button>
            </div>
            <small v-if="page.topic" class="lb__topic">{{ page.topic }}</small>
            <button type="button" class="lb__link" @click="copyLink(page)">
              <LIcon name="link" :size="14" />
              <span dir="ltr">{{ shortLink(page.slug) }}</span>
              <small>کپی</small>
            </button>
            <div class="lb__stats">
              <span><LIcon name="eye" :size="14" /> {{ fa(page.views) }} بازدید</span>
              <span><LIcon name="check" :size="14" /> {{ fa(page.responses) }} پاسخ</span>
            </div>
          </div>
          <div v-if="page.my_level === 'fill'" class="lb__actions">
            <a class="main" :href="`/l/${page.slug}`" target="_blank" rel="noopener"><LIcon name="pages" :size="15" /> تکمیل فرم</a>
          </div>
          <div v-else class="lb__actions">
            <button type="button" class="main" @click="openEditor(page)"><LIcon :name="['owner', 'edit'].includes(page.my_level) ? 'gear' : 'eye'" :size="15" /> {{ ['owner', 'edit'].includes(page.my_level) ? 'ویرایش' : 'مشاهده' }}</button>
            <a :href="`/l/${page.slug}`" target="_blank" rel="noopener" title="پیش‌نمایش" aria-label="پیش‌نمایش" :class="{ disabled: !page.is_active }" @click="!page.is_active && previewInactive($event)"><LIcon name="eye" :size="15" /></a>
            <button type="button" title="پاسخ‌ها و گزارش" aria-label="پاسخ‌ها" @click="openEditor(page, 'responses')"><LIcon name="list" :size="15" /></button>
            <button type="button" title="آمار بازدید و تکمیل" aria-label="آمار" @click="statsPage = page"><LIcon name="chart" :size="15" /></button>
            <button type="button" title="ارسال پیامک" aria-label="ارسال پیامک" @click="smsPage = page"><LIcon name="sms" :size="15" /></button>
            <button v-if="['owner', 'edit'].includes(page.my_level) && (page.audience !== 'internal' || page.quiz)" type="button" :class="{ lit: offerOn(page) }" :title="page.audience === 'internal' ? 'ارزش امتیاز در حقوق' : 'ارسال خودکار از نوبت‌دهی و پیگیری'" aria-label="ارسال خودکار" @click="offerPage = page"><LIcon name="bolt" :size="15" /></button>
            <button v-if="page.audience !== 'internal'" type="button" title="QR کد" aria-label="QR کد" @click="qrPage = page"><LIcon name="qr" :size="15" /></button>
            <button v-if="canCreate && ['owner', 'edit'].includes(page.my_level)" type="button" title="ساخت کپی" aria-label="ساخت کپی" @click="duplicate(page)"><LIcon name="copy" :size="15" /></button>
            <button v-if="page.my_level === 'owner'" type="button" class="danger" title="حذف" aria-label="حذف" @click="remove(page)"><LIcon name="trash" :size="15" /></button>
          </div>
        </article>
      </div>

      <div v-else class="lb__grid">
        <article v-for="page in visiblePages" :key="page.id" class="lb__card" :class="{ off: !page.is_active }">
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
            <a :href="`/l/${page.slug}`" target="_blank" rel="noopener" title="پیش‌نمایش" aria-label="پیش‌نمایش" :class="{ disabled: !page.is_active }" @click="!page.is_active && previewInactive($event)"><LIcon name="eye" :size="15" /></a>
            <button v-if="isCare ? can('care.view') : can('landing.report')" type="button" aria-label="گزارش" title="گزارش" @click="statsPage = page"><LIcon name="chart" :size="15" /></button>
            <button type="button" aria-label="ارسال پیامک" title="ارسال پیامک" @click="smsPage = page"><LIcon name="sms" :size="15" /></button>
            <button v-if="canManage && !isCare" type="button" :class="{ lit: offerOn(page) }" aria-label="ارسال خودکار" title="ارسال خودکار از نوبت‌دهی و پیگیری" @click="offerPage = page"><LIcon name="bolt" :size="15" /></button>
            <button type="button" aria-label="QR کد" title="QR کد" @click="qrPage = page"><LIcon name="qr" :size="15" /></button>
            <button v-if="canManage" type="button" aria-label="کپی صفحه" title="ساخت کپی" @click="duplicate(page)"><LIcon name="copy" :size="15" /></button>
            <button v-if="canManage" type="button" class="danger" aria-label="حذف" title="حذف" @click="remove(page)"><LIcon name="trash" :size="15" /></button>
          </div>
        </article>
      </div>
    </template>

    <LandingStats v-if="statsPage" :page="statsPage" :dark="dark" @close="statsPage = null" />
    <PageSmsModal v-if="smsPage" :page="smsPage" :dark="dark" @close="smsPage = null" />
    <QrModal v-if="qrPage" :page="qrPage" :dark="dark" @close="qrPage = null" />
    <PageOfferModal v-if="offerPage" :page="offerPage" :kind="kind" :dark="dark" @close="offerPage = null" @saved="offerSaved" />
    <FormCreateModal v-if="creating" :dark="dark" @close="creating = false" @created="onFormCreated" />
    <FormAccessModal v-if="accessPage" :page="accessPage" :dark="dark" @close="accessPage = null" @saved="load" />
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
import PageSmsModal from './PageSmsModal.vue'
import QrModal from './QrModal.vue'
import PageOfferModal from './PageOfferModal.vue'
import FormEditor from './form/FormEditor.vue'
import FormCreateModal from './form/FormCreateModal.vue'
import FormAccessModal from './form/FormAccessModal.vue'
import { defaultSettings, emptyContent, fa, landingUrl } from './schema'

export default {
  name: 'LandingBuilder',
  components: { LIcon, LandingEditor, LandingLeads, LandingStats, LandingWinners, PageSmsModal, QrModal, PageOfferModal, FormEditor, FormCreateModal, FormAccessModal },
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
      smsPage: null,
      qrPage: null,
      offerPage: null,
      accessPage: null,
      creating: false,
      editorTab: 'design',
      searchOpen: false,
      filter: { q: '', status: '', audience: '' },
    }
  },
  computed: {
    isCare() { return this.kind === 'care' },
    isForm() { return this.kind === 'form' },
    urlParam() { return this.isForm ? 'form' : this.isCare ? 'care' : 'landing' },
    canManage() { return this.can(this.isForm ? 'forms.manage' : this.isCare ? 'care.manage' : 'landing.manage') },
    canCreate() { return this.canManage },
    heading() { return this.isForm ? 'فرم‌ساز' : this.isCare ? 'مراقبت‌ها' : 'لندینگ‌ها' },
    createTitle() { return this.isForm ? 'فرم جدید' : this.isCare ? 'صفحهٔ مراقبتی جدید' : 'لندینگ جدید' },
    storeModule() { return this.isCare ? 'care_sms' : 'service_landing' },
    filterActive() { return !!(this.filter.q || this.filter.status || this.filter.audience) },
    visiblePages() {
      const term = this.filter.q.toLowerCase()
      return this.pages.filter((p) => {
        if (this.filter.status === 'on' && !p.is_active) return false
        if (this.filter.status === 'off' && p.is_active) return false
        if (this.filter.audience && (p.audience || 'public') !== this.filter.audience) return false
        if (!term) return true
        return [p.title, p.slug, p.topic, p.description, p.creator?.name].some((v) => String(v || '').toLowerCase().includes(term))
      })
    },
    quotaPercent() { return this.quota.limit ? Math.min(100, Math.round((this.quota.used * 100) / this.quota.limit)) : 0 },
    quotaText() {
      if (this.isForm) return `${fa(this.pages.length)} فرم`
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
    offerOn(page) {
      const o = page.offer || {}
      return !!((o.status || []).length || (o.done || []).length || o.followup || Number(page.score_value || 0))
    },
    offerSaved({ id, offer, score_value }) {
      const page = this.pages.find((p) => p.id === id)
      if (page) Object.assign(page, { offer, score_value })
    },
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
          ? (msg || (this.isForm ? 'دسترسی به فرم‌ساز ندارید.' : this.isCare ? 'دسترسی به مراقبت‌ها ندارید.' : 'دسترسی به لندینگ‌ها ندارید.'))
          : (this.isCare ? 'لیست صفحه‌های مراقبتی بارگذاری نشد.' : 'لیست لندینگ‌ها بارگذاری نشد.')
      } finally {
        this.loading = false
      }
    },
    toggleSearch() {
      this.searchOpen = !this.searchOpen
      if (this.searchOpen) this.$nextTick(() => this.$refs.search?.focus())
      else this.filter = { q: '', status: '', audience: '' }
    },
    onFormCreated(page) {
      this.creating = false
      this.openEditor(page)
      this.load()
    },
    async createPage() {
      if (this.isForm) { this.creating = true; return }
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
    async openEditor(page, tab = 'design') {
      this.editorTab = tab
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
          text: this.isForm
            ? 'لینک فرم بسته می‌شود و پاسخ جدیدی ثبت نمی‌شود.'
            : this.isCare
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
        html: this.isForm
          ? 'فرم، همهٔ پاسخ‌ها و فایل‌های ارسالی، آمار و دسترسی‌های آن <b>برای همیشه</b> حذف می‌شوند و لینک دیگر کار نمی‌کند.'
          : this.isCare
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
.lb__head-main { display: flex; align-items: center; gap: 10px; }
.lb__plus { width: 48px; height: 48px; flex: 0 0 48px; border: 0; border-radius: 16px; background: #2563eb; color: #fff; display: grid; place-items: center; cursor: pointer; box-shadow: 0 8px 18px rgba(37,99,235,.28); transition: transform .15s; }
.lb__plus:hover { transform: scale(1.06); }
.lb__search-btn { width: 42px; height: 42px; flex: 0 0 42px; border: 1px solid var(--border); border-radius: 14px; background: var(--bg); color: var(--muted); display: grid; place-items: center; cursor: pointer; }
.lb__search-btn.on { color: #2563eb; border-color: #bfdbfe; background: #eff6ff; }
.lb__filter { display: flex; flex-wrap: wrap; gap: 8px; padding: 10px; border-radius: 16px; background: var(--bg); border: 1px solid var(--border); }
.lb__filter-q { flex: 1 1 220px; display: flex; align-items: center; gap: 6px; padding: 0 10px; border: 1px solid var(--border); border-radius: 11px; color: var(--muted); }
.lb__filter-q input { flex: 1; height: 38px; border: 0; background: transparent; font: inherit; color: var(--text); outline: none; }
.lb__filter select { height: 40px; border: 1px solid var(--border); border-radius: 11px; padding: 0 10px; background: var(--bg); color: var(--text); font: inherit; font-size: 13px; }
.lb__filter-clear { border: 0; background: transparent; color: #dc2626; font: inherit; font-size: 12.5px; font-weight: 700; cursor: pointer; }
.lb__card.form { grid-template-columns: 1fr; border-right-color: #7c3aed; }
.lb__fhead { display: flex; align-items: center; gap: 8px; }
.lb__creator { flex: 1; min-width: 0; display: inline-flex; align-items: center; gap: 7px; font-size: 12px; color: var(--muted); }
.lb__creator img, .lb__creator i { width: 30px; height: 30px; flex: 0 0 30px; border-radius: 50%; object-fit: cover; }
.lb__creator i { display: grid; place-items: center; font-style: normal; font-weight: 800; background: #ede9fe; color: #6d28d9; }
.lb__creator span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.lb__aud { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 99px; font-size: 11px; font-weight: 700; background: #ecfeff; color: #0e7490; }
.lb__aud.internal { background: #fef3c7; color: #92400e; }
.lb__access { display: inline-flex; align-items: center; gap: 4px; border: 1px solid var(--border); border-radius: 99px; padding: 4px 10px; background: var(--bg); color: var(--text); font: inherit; font-size: 11.5px; font-weight: 700; cursor: pointer; }
.lb__topic { font-size: 11.5px; color: #7c3aed; }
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
.lb__actions button, .lb__actions a { flex: 0 0 auto; box-sizing: border-box; white-space: nowrap; display: inline-flex; align-items: center; justify-content: center; gap: 5px; min-width: 40px; height: 38px; padding: 0 10px; border: 1px solid var(--border); border-radius: 11px; background: var(--bg); color: var(--text); font: inherit; font-size: 12.5px; font-weight: 700; text-decoration: none; cursor: pointer; }
.lb__actions .lit { color: #d97706; border-color: #fcd34d; background: #fffbeb; }
.lb__actions .main { flex: 1 0 auto; background: #2563eb; border-color: #2563eb; color: #fff; }
.lb__card.form .lb__actions a { flex: 0 0 auto; }
.lb__card.form .lb__actions a.main { flex: 1; }
.lb__actions { flex-wrap: wrap; }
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
