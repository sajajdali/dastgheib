<template>
  <div class="lpp" dir="rtl">
    <div v-if="loading" class="lpp__state">
      <span class="lpp__spin"></span>
    </div>
    <div v-else-if="error" class="lpp__state">
      <b>{{ error }}</b>
      <small>{{ errorHint }}</small>
      <a v-if="needLogin" class="lpp__btn" :href="loginUrl">ورود به حساب کاربری</a>
    </div>
    <div v-else-if="locked" class="lpp__gate">
      <div class="lpp__gate-card">
        <b class="lpp__gate-title">{{ page?.title || 'صفحهٔ محافظت‌شده' }}</b>
        <p class="lpp__gate-hint">برای مشاهدهٔ این صفحه، رمز عبوری که در استوری یا کمپین اعلام شده را وارد کنید.</p>
        <form class="lpp__gate-form" @submit.prevent="unlock">
          <label class="lpp__gate-label">
            <span>رمز عبور</span>
            <input
              v-model="gatePassword"
              class="lpp__gate-input"
              type="password"
              maxlength="120"
              dir="ltr"
              autocomplete="current-password"
              placeholder="••••••••"
              :disabled="unlocking"
            >
          </label>
          <p v-if="gateError" class="lpp__gate-error">{{ gateError }}</p>
          <button class="lpp__btn lpp__gate-submit" type="submit" :disabled="unlocking || !gatePassword.trim()">
            {{ unlocking ? 'در حال بررسی…' : 'ورود به صفحه' }}
          </button>
        </form>
        <small v-if="clinic.name" class="lpp__gate-clinic">{{ clinic.name }}</small>
      </div>
    </div>
    <FormRenderer
      v-else-if="isForm"
      :content="page.content"
      :settings="page.settings"
      mode="public"
      :submit="submitForm"
      :clinic="clinic"
    />
    <LandingRenderer
      v-else
      :content="page.content"
      :settings="page.settings"
      mode="public"
      :api="api"
      :booking-enabled="bookingEnabled"
      :clinic="clinic"
      :suggested="suggested"
    />
  </div>
</template>

<script>
import axios from 'axios'
import LandingRenderer from './LandingRenderer.vue'
import FormRenderer from './form/FormRenderer.vue'
import { visitorId } from './schema'

export default {
  name: 'LandingPublicPage',
  components: { LandingRenderer, FormRenderer },
  props: { slug: { type: String, required: true } },
  data: () => ({
    loading: true,
    error: '',
    errorHint: 'ممکن است این صفحه غیرفعال شده باشد.',
    needLogin: false,
    internal: false,
    locked: false,
    gatePassword: '',
    gateError: '',
    unlocking: false,
    page: null,
    clinic: {},
    bookingEnabled: false,
    suggested: [],
    visitor: '',
    csrfReady: null,
  }),
  computed: {
    base() { return `/api/public/landing/${this.slug}` },
    isForm() { return this.page?.kind === 'form' },
    loginUrl() { return '/' },
    api() {
      return {
        track: (type) => this.track(type),
        lead: (form) => this.lead(form),
        spin: (payload) => this.spin(payload),
      }
    },
  },
  async mounted() {
    this.visitor = visitorId()
    document.documentElement.classList.add('lpp-root')
    try {
      const { data } = await axios.get(this.base)
      this.clinic = data.clinic || {}
      if (data.locked) {
        this.locked = true
        this.page = data.page
        document.title = data.page?.title || 'صفحهٔ محافظت‌شده'
        return
      }
      await this.applyUnlocked(data)
    } catch (e) {
      if (!this.error) this.error = e.response?.status === 404 ? 'صفحه پیدا نشد' : 'بارگذاری صفحه انجام نشد'
      document.title = this.error
    } finally {
      this.loading = false
    }
  },
  beforeUnmount() { document.documentElement.classList.remove('lpp-root') },
  methods: {
    async applyUnlocked(data) {
      this.locked = false
      this.page = data.page
      if (data.page?.kind === 'form' && data.page.internal) await this.loadInternal()
      this.clinic = data.clinic || {}
      this.bookingEnabled = !!data.booking_enabled
      this.suggested = data.suggested || []
      this.applyMeta()
      this.track('view')
    },
    applyMeta() {
      document.title = this.clinic.name ? `${this.page.title} | ${this.clinic.name}` : this.page.title
      const bg = this.page.settings?.bgColor || '#f5f7fb'
      document.body.style.background = bg
      let meta = document.querySelector('meta[name="theme-color"]')
      if (!meta) { meta = document.createElement('meta'); meta.name = 'theme-color'; document.head.appendChild(meta) }
      meta.content = bg
      const description = this.page.settings?.description
      if (description) {
        let d = document.querySelector('meta[name="description"]')
        if (!d) { d = document.createElement('meta'); d.name = 'description'; document.head.appendChild(d) }
        d.content = description
      }
    },
    /** فرم داخلی: سؤال‌ها فقط با حساب کاربری واردشده و دسترسی «تکمیل» می‌آیند. */
    async loadInternal() {
      this.internal = true
      try {
        const { data } = await axios.get(`/api/forms/fill/${this.slug}`)
        this.page = data.page
        if (data.already_submitted) {
          this.error = 'شما قبلاً این فرم را تکمیل کرده‌اید.'
          this.errorHint = 'هر حساب فقط یک‌بار می‌تواند فرم داخلی را پر کند.'
          throw new Error('done')
        }
      } catch (e) {
        if (e.message === 'done') throw e
        const status = e.response?.status
        if (status === 401 || status === 419) {
          this.error = 'این فرم داخلی است'
          this.errorHint = 'برای تکمیل، ابتدا با حساب کاربری خود وارد شوید و دوباره همین لینک را باز کنید.'
          this.needLogin = true
        } else if (status === 403) {
          this.error = 'برای تکمیل این فرم دسترسی ندارید'
          this.errorHint = 'از مدیر بخواهید در «دسترسی» فرم، حساب شما را اضافه کند.'
        }
        throw e
      }
    },
    async unlock() {
      if (this.unlocking) return
      this.gateError = ''
      this.unlocking = true
      try {
        await this.ensureCsrf()
        const { data } = await axios.post(`${this.base}/unlock`, { password: this.gatePassword })
        this.gatePassword = ''
        await this.applyUnlocked(data)
      } catch (e) {
        this.gateError = this.message(e, 'رمز عبور نادرست است.')
      } finally {
        this.unlocking = false
      }
    },
    async submitForm(form) {
      await this.ensureCsrf()
      form.append('visitor', this.visitor)
      const ref = new URLSearchParams(window.location.search).get('p')
      if (ref) form.append('ref', ref.slice(0, 40))
      try {
        const url = this.internal ? `/api/forms/fill/${this.slug}` : `${this.base}/submit`
        const { data } = await axios.post(url, form)
        return data
      } catch (e) {
        throw new Error(this.message(e, 'ارسال انجام نشد. دوباره تلاش کنید.'))
      }
    },
    ensureCsrf() {
      if (!this.csrfReady) this.csrfReady = axios.get('/csrf-cookie').catch(() => {})
      return this.csrfReady
    },
    async track(type) {
      try {
        await this.ensureCsrf()
        await axios.post(`${this.base}/track`, { type, visitor: this.visitor })
      } catch { /* آمار نباید صفحه را خراب کند */ }
    },
    async lead(form) {
      await this.ensureCsrf()
      form.append('visitor', this.visitor)
      try {
        const { data } = await axios.post(`${this.base}/lead`, form)
        return data.message
      } catch (e) {
        throw new Error(this.message(e, 'ارسال انجام نشد. دوباره تلاش کنید.'))
      }
    },
    async spin(payload) {
      await this.ensureCsrf()
      try {
        const { data } = await axios.post(`${this.base}/spin`, { ...payload, visitor: this.visitor })
        return data
      } catch (e) {
        throw new Error(this.message(e, 'چرخش انجام نشد.'))
      }
    },
    message(e, fallback) {
      if (e.response?.status === 429) return 'تعداد درخواست‌ها زیاد است؛ کمی بعد دوباره تلاش کنید.'
      const errors = e.response?.data?.errors
      return (errors && Object.values(errors)[0]?.[0]) || e.response?.data?.message || fallback
    },
  },
}
</script>

<style>
html.lpp-root, html.lpp-root body { margin: 0; padding: 0; min-height: 100%; }
</style>

<style scoped>
.lpp { min-height: 100vh; min-height: 100dvh; font-family: Vazir, sans-serif; }
.lpp__state { min-height: 100vh; display: grid; place-items: center; align-content: center; gap: 8px; text-align: center; color: #475569; padding: 24px; }
.lpp__state b { font-size: 18px; color: #0f172a; }
.lpp__state small { font-size: 13px; max-width: 360px; line-height: 1.9; }
.lpp__btn { margin-top: 8px; padding: 10px 20px; border-radius: 12px; background: #2563eb; color: #fff; text-decoration: none; font-weight: 800; font-size: 14px; border: 0; cursor: pointer; font: inherit; }
.lpp__btn:disabled { opacity: .55; cursor: not-allowed; }
.lpp__spin { width: 34px; height: 34px; border-radius: 50%; border: 3px solid #e2e8f0; border-top-color: #2563eb; animation: lppSpin .8s linear infinite; }
@keyframes lppSpin { to { transform: rotate(360deg); } }

.lpp__gate {
  min-height: 100vh; min-height: 100dvh; display: grid; place-items: center; padding: 24px;
  background:
    radial-gradient(1200px 500px at 80% -10%, rgba(37, 99, 235, .14), transparent 60%),
    radial-gradient(900px 420px at 10% 110%, rgba(14, 165, 233, .12), transparent 55%),
    linear-gradient(180deg, #f8fafc 0%, #eef2ff 100%);
}
.lpp__gate-card {
  width: min(100%, 400px); display: grid; gap: 14px; padding: 28px 24px 22px;
  border-radius: 22px; background: rgba(255, 255, 255, .92); box-shadow: 0 18px 50px rgba(15, 23, 42, .1);
  border: 1px solid rgba(148, 163, 184, .25); backdrop-filter: blur(8px);
}
.lpp__gate-title { font-size: 20px; color: #0f172a; line-height: 1.5; }
.lpp__gate-hint { margin: 0; font-size: 13.5px; line-height: 1.9; color: #64748b; }
.lpp__gate-form { display: grid; gap: 10px; }
.lpp__gate-label { display: grid; gap: 6px; font-size: 12.5px; font-weight: 700; color: #334155; }
.lpp__gate-input {
  box-sizing: border-box; width: 100%; border: 1px solid #cbd5e1; border-radius: 12px;
  padding: 12px 14px; font: inherit; font-size: 16px; background: #fff; color: #0f172a;
}
.lpp__gate-input:focus { outline: 2px solid #bfdbfe; border-color: #93c5fd; }
.lpp__gate-error { margin: 0; color: #dc2626; font-size: 13px; font-weight: 700; }
.lpp__gate-submit { width: 100%; margin-top: 4px; padding: 12px 16px; }
.lpp__gate-clinic { text-align: center; color: #94a3b8; font-size: 12px; }
</style>
