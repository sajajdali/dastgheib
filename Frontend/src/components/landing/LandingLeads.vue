<template>
  <section class="ll" :class="{ embedded, dark }" dir="rtl">
    <header class="ll__head">
      <div>
        <h2>پیگیری لندینگ</h2>
        <p>{{ fa(leads.length) }} مورد — فقط صفحه‌های فعال؛ {{ fa(newCount) }} مورد جدید</p>
      </div>
      <button v-if="!embedded" type="button" class="ll__back" @click="$emit('back')"><LIcon name="back" :size="18" /> بازگشت</button>
    </header>

    <div class="ll__filters">
      <div class="ll__search"><LIcon name="search" :size="16" /><input v-model.trim="q" type="search" placeholder="نام یا شماره…" @input="debounced"></div>
      <div class="ll__chips">
        <button v-for="s in statusFilters" :key="s.value" type="button" :class="{ on: status === s.value }" @click="status = s.value; load()">
          <i :style="{ background: s.color }"></i>{{ s.label }}
        </button>
        <button type="button" :class="{ on: withPhoto }" @click="withPhoto = !withPhoto; load()"><i style="background: #16a34a"></i>دارای عکس</button>
      </div>
      <select v-if="pages.length > 1" v-model="pageId" class="ll__select" @change="load">
        <option :value="null">همهٔ لندینگ‌ها</option>
        <option v-for="p in pages.filter((x) => x.is_active)" :key="p.id" :value="p.id">{{ p.title }}</option>
      </select>
    </div>

    <div v-if="loading && !leads.length" class="ll__empty">در حال بارگذاری…</div>
    <div v-else-if="error" class="ll__empty err">{{ error }}</div>
    <div v-else-if="!leads.length" class="ll__empty">لیدی برای نمایش نیست.</div>

    <div v-else class="ll__grid">
      <article v-for="lead in leads" :key="lead.id" class="ll__card" :class="`st-${lead.status}`">
        <div class="ll__top">
          <button type="button" class="ll__photo" :class="{ has: leadPhotos(lead).length }" :disabled="!leadPhotos(lead).length" :title="leadPhotos(lead).length ? 'مشاهدهٔ عکس' : 'بدون عکس'" @click="openPhotos(lead)">
            <i></i><LIcon name="camera" :size="16" />
            <small v-if="leadPhotos(lead).length > 1">{{ fa(leadPhotos(lead).length) }}</small>
          </button>
          <div class="ll__who">
            <strong>{{ lead.name || 'بدون نام' }}</strong>
            <a :href="`tel:${lead.phone}`" dir="ltr">{{ lead.phone }}</a>
          </div>
          <span class="ll__src">{{ sourceLabel(lead.source) }}</span>
        </div>
        <div class="ll__meta">
          <span class="ll__tag">{{ lead.landing_page?.title }}</span>
          <span>{{ date(lead.created_at) }}</span>
          <span v-if="lead.preferred_date">زمان دلخواه: {{ lead.preferred_date }}</span>
        </div>
        <p v-if="lead.message" class="ll__msg">{{ lead.message }}</p>
        <div class="ll__row">
          <label>
            <span>مشاور</span>
            <select :value="lead.consultant || ''" @change="update(lead, { consultant: $event.target.value || null })">
              <option value="">بدون مشاور</option>
              <option v-for="s in staff" :key="s.id" :value="s.name">{{ s.name }}</option>
            </select>
          </label>
          <label>
            <span>وضعیت</span>
            <select :value="lead.status" @change="update(lead, { status: $event.target.value })">
              <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
          </label>
        </div>
        <textarea class="ll__note" :value="lead.note || ''" rows="1" placeholder="یادداشت پیگیری…" @change="update(lead, { note: $event.target.value })"></textarea>
        <div class="ll__actions">
          <a :href="`tel:${lead.phone}`" class="call"><LIcon name="phone" :size="15" /> تماس</a>
          <a :href="`sms:${lead.phone}`"><LIcon name="email" :size="15" /> پیامک</a>
          <button v-if="canDelete" type="button" class="danger" aria-label="حذف" @click="remove(lead)"><LIcon name="trash" :size="15" /></button>
        </div>
      </article>
    </div>

    <Teleport to="body">
      <div v-if="photos.length" class="ll__lightbox" @click="closePhotos">
        <img :src="photos[photoIndex]" alt="عکس ارسالی مشتری" @click.stop>
        <div v-if="photos.length > 1" class="ll__lightbox-nav" @click.stop>
          <button type="button" :disabled="photoIndex === 0" @click="photoIndex -= 1">قبلی</button>
          <span>{{ fa(photoIndex + 1) }} / {{ fa(photos.length) }}</span>
          <button type="button" :disabled="photoIndex === photos.length - 1" @click="photoIndex += 1">بعدی</button>
        </div>
      </div>
    </Teleport>
  </section>
</template>

<script>
import axios from 'axios'
import Swal from 'sweetalert2'
import LIcon from './LIcon.vue'
import { fa } from './schema'
import { hideAppChrome, showAppChrome } from './chrome'

export default {
  name: 'LandingLeads',
  components: { LIcon },
  props: { embedded: Boolean, dark: Boolean, canDelete: Boolean, initialPageId: { type: Number, default: null } },
  emits: ['back', 'count'],
  data() {
    return {
      leads: [], pages: [], staff: [], newCount: 0, loading: true, error: '',
      q: '', status: '', withPhoto: false, pageId: this.initialPageId, photos: [], photoIndex: 0, timer: null,
    }
  },
  computed: {
    statuses() {
      return [
        { value: 'new', label: 'جدید', color: '#2563eb' },
        { value: 'contacted', label: 'تماس گرفته شد', color: '#f59e0b' },
        { value: 'booked', label: 'نوبت گرفت', color: '#16a34a' },
        { value: 'not_interested', label: 'منصرف شد', color: '#94a3b8' },
      ]
    },
    statusFilters() { return [{ value: '', label: 'همه', color: '#0f172a' }, ...this.statuses] },
  },
  watch: {
    photos(v, old) { if (v.length && !old.length) hideAppChrome(); else if (!v.length && old.length) showAppChrome() },
  },
  beforeUnmount() { if (this.photos.length) showAppChrome() },
  mounted() {
    this.load()
    axios.get('/api/staff').then(({ data }) => { this.staff = Array.isArray(data) ? data : [] }).catch(() => {})
  },
  methods: {
    fa,
    date(v) { return v ? new Date(v).toLocaleString('fa-IR', { dateStyle: 'short', timeStyle: 'short' }) : '' },
    sourceLabel(s) { return { form: 'فرم', booking: 'درخواست نوبت', wheel: 'گردونه' }[s] || 'فرم' },
    leadPhotos(lead) {
      if (Array.isArray(lead?.photo_urls) && lead.photo_urls.length) return lead.photo_urls
      return lead?.photo_url ? [lead.photo_url] : []
    },
    openPhotos(lead) {
      this.photos = this.leadPhotos(lead)
      this.photoIndex = 0
    },
    closePhotos() { this.photos = []; this.photoIndex = 0 },
    debounced() { clearTimeout(this.timer); this.timer = setTimeout(this.load, 300) },
    async load() {
      this.loading = true
      this.error = ''
      try {
        const { data } = await axios.get('/api/landing-pages/leads', {
          params: { q: this.q || undefined, status: this.status || undefined, with_photo: this.withPhoto ? 1 : undefined, landing_page_id: this.pageId || undefined },
        })
        this.leads = data.leads
        this.pages = data.pages
        this.newCount = data.new_count
        this.$emit('count', data.new_count)
      } catch (e) {
        this.error = e.response?.status === 403 ? 'دسترسی به پیگیری لندینگ ندارید.' : 'لیست بارگذاری نشد.'
      } finally {
        this.loading = false
      }
    },
    async update(lead, patch) {
      const before = { ...lead }
      Object.assign(lead, patch)
      try {
        const { data } = await axios.patch(`/api/landing-pages/leads/${lead.id}`, patch)
        Object.assign(lead, data.lead)
        if ('status' in patch) {
          this.newCount += (before.status === 'new' ? -1 : 0) + (patch.status === 'new' ? 1 : 0)
          this.$emit('count', this.newCount)
        }
      } catch {
        Object.assign(lead, before)
        Swal.fire({ icon: 'error', text: 'ذخیره نشد.', confirmButtonText: 'باشه' })
      }
    },
    async remove(lead) {
      const res = await Swal.fire({ icon: 'warning', title: 'حذف لید', text: `${lead.name} حذف شود؟`, showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'انصراف', confirmButtonColor: '#dc2626', reverseButtons: true })
      if (!res.isConfirmed) return
      await axios.delete(`/api/landing-pages/leads/${lead.id}`)
      this.leads = this.leads.filter((l) => l.id !== lead.id)
    },
  },
}
</script>

<style>
#app.dark .ll { --bg: #1a1c22; --soft: #22252d; --border: #2c3038; --text: #e8eaed; --muted: #a3aab5; }
</style>

<style scoped>
.ll { --bg: #fff; --soft: #f1f5f9; --border: #e5e9f0; --text: #0f172a; --muted: #64748b; color: var(--text); font-family: Vazir, sans-serif; display: grid; gap: 14px; }
.ll.dark { --bg: #1a1c22; --soft: #22252d; --border: #2c3038; --text: #e8eaed; --muted: #a3aab5; }
.ll__head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
.ll__head h2 { margin: 0; font-size: 22px; font-weight: 900; }
.ll.embedded .ll__head h2 { font-size: 17px; }
.ll__head p { margin: 4px 0 0; font-size: 12.5px; color: var(--muted); }
.ll__back { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--border); border-radius: 12px; padding: 8px 12px; background: var(--bg); color: var(--text); font: inherit; font-size: 13px; cursor: pointer; }
.ll__filters { display: grid; gap: 8px; }
.ll__search { display: flex; align-items: center; gap: 8px; padding: 0 12px; border-radius: 14px; background: var(--bg); border: 1px solid var(--border); color: var(--muted); }
.ll__search input { flex: 1; border: 0; background: transparent; padding: 11px 0; font: inherit; font-size: 14px; color: var(--text); outline: none; min-width: 0; }
.ll__chips { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 2px; }
.ll__chips button { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--border); border-radius: 99px; padding: 7px 13px; background: var(--bg); color: var(--text); font: inherit; font-size: 12.5px; font-weight: 600; white-space: nowrap; cursor: pointer; }
.ll__chips button i { width: 7px; height: 7px; border-radius: 50%; }
.ll__chips button.on { background: #2563eb; border-color: #2563eb; color: #fff; }
.ll__select { border: 1px solid var(--border); border-radius: 12px; padding: 10px; background: var(--bg); color: var(--text); font: inherit; font-size: 13px; }
.ll__grid { display: grid; gap: 10px; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); }
.ll__card { display: grid; gap: 10px; padding: 14px; border-radius: 16px; background: var(--bg); border: 1px solid var(--border); border-right: 4px solid #2563eb; box-shadow: 0 6px 18px rgba(15,23,42,.04); }
.ll__card.st-contacted { border-right-color: #f59e0b; }
.ll__card.st-booked { border-right-color: #16a34a; }
.ll__card.st-not_interested { border-right-color: #cbd5e1; opacity: .8; }
.ll__top { display: flex; align-items: center; gap: 10px; }
.ll__photo { position: relative; width: 40px; height: 40px; flex: 0 0 40px; border: 0; border-radius: 12px; background: var(--soft); color: var(--muted); display: grid; place-items: center; cursor: default; }
.ll__photo i { position: absolute; top: -2px; left: -2px; width: 11px; height: 11px; border-radius: 50%; background: #cbd5e1; border: 2px solid var(--bg); }
.ll__photo.has { cursor: pointer; color: #16a34a; background: #f0fdf4; }
.ll__photo.has i { background: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,.25); }
.ll__photo small { position: absolute; bottom: -4px; left: -4px; min-width: 16px; height: 16px; padding: 0 4px; border-radius: 99px; background: #16a34a; color: #fff; font-size: 10px; font-weight: 800; line-height: 16px; }
.ll__who { flex: 1; min-width: 0; }
.ll__who strong { display: block; font-size: 14.5px; }
.ll__who a { font-size: 12.5px; color: var(--muted); text-decoration: none; }
.ll__src { font-size: 11px; padding: 3px 9px; border-radius: 99px; background: #eff6ff; color: #1d4ed8; white-space: nowrap; }
.ll__meta { display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: 11.5px; color: var(--muted); }
.ll__tag { padding: 2px 8px; border-radius: 8px; background: var(--soft); color: var(--text); font-weight: 600; }
.ll__msg { margin: 0; font-size: 12.5px; line-height: 1.9; color: var(--muted); padding: 8px 10px; border-radius: 10px; background: var(--soft); white-space: pre-line; }
.ll__row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.ll__row label { display: grid; gap: 4px; font-size: 11px; color: var(--muted); }
.ll__row select, .ll__note { box-sizing: border-box; width: 100%; border: 1px solid var(--border); border-radius: 10px; padding: 8px; background: var(--bg); color: var(--text); font: inherit; font-size: 12.5px; }
.ll__note { resize: vertical; min-height: 36px; }
.ll__actions { display: flex; gap: 6px; }
.ll__actions a, .ll__actions button { flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 5px; border: 1px solid var(--border); border-radius: 10px; padding: 8px; background: var(--bg); color: var(--text); font: inherit; font-size: 12.5px; font-weight: 700; text-decoration: none; cursor: pointer; }
.ll__actions .call { background: #16a34a; border-color: #16a34a; color: #fff; }
.ll__actions .danger { flex: 0 0 40px; color: #dc2626; }
.ll__empty { padding: 30px; text-align: center; color: var(--muted); font-size: 13px; border-radius: 16px; background: var(--bg); border: 1px dashed var(--border); }
.ll__empty.err { color: #dc2626; }
.ll__lightbox { position: fixed; inset: 0; z-index: 10060; background: rgba(2,6,23,.9); display: grid; place-items: center; align-content: center; gap: 12px; padding: 16px; cursor: zoom-out; }
.ll__lightbox img { max-width: 100%; max-height: calc(100% - 48px); border-radius: 12px; }
.ll__lightbox-nav { display: flex; align-items: center; gap: 12px; color: #fff; font-size: 13px; }
.ll__lightbox-nav button { border: 0; border-radius: 10px; padding: 8px 14px; background: #fff; color: #0f172a; font: inherit; font-weight: 700; cursor: pointer; }
.ll__lightbox-nav button:disabled { opacity: .4; cursor: default; }
</style>
