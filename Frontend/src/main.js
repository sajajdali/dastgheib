import { createApp } from 'vue'
import axios from 'axios'
import { isWriteMethod, isSilentRequest, isOffline, warnConnectionLost, offlineError } from './utils/connectionStatus'
import { APP_VERSION, APP_VERSION_HEADER, trackWriteStart, trackWriteEnd, handleOutdatedResponse } from './utils/appVersion'

const backendPaths = ['/api', '/central-api', '/csrf-cookie', '/login', '/logout', '/broadcasting/auth']

const isBackendUrl = (url) => {
  const value = String(url || '')
  if (!/^https?:\/\//i.test(value)) {
    return backendPaths.some((path) => value === path || value.startsWith(`${path}/`))
  }

  try {
    const parsed = new URL(value)
    return parsed.origin === window.location.origin
      && backendPaths.some((path) => parsed.pathname === path || parsed.pathname.startsWith(`${path}/`))
  } catch {
    return false
  }
}

const getCookie = (name) => {
  return document.cookie
    .split('; ')
    .find((row) => row.startsWith(`${name}=`))
    ?.split('=')
    .slice(1)
    .join('=')
}

// درخواستِ ثبت/ویرایش/حذف وقتی اینترنت قطع است اصلاً فرستاده نمی‌شود و کاربر فوراً هشدار می‌گیرد.
const shouldGuardWrite = (url, method) => isBackendUrl(url) && isWriteMethod(method) && !isSilentRequest(url)

axios.interceptors.request.use((config) => {
  const url = String(config.url || '')
  if (shouldGuardWrite(url, config.method) && isOffline()) {
    warnConnectionLost('offline')
    return Promise.reject(offlineError(config))
  }
  if (isBackendUrl(url)) {
    config.withCredentials = true
    config.withXSRFToken = true
    config.headers.Accept = 'application/json'
    // سرور با این عدد، ذخیرهٔ برنامهٔ قدیمی را هنگام «به‌روزرسانی اجباری» رد می‌کند.
    config.headers[APP_VERSION_HEADER] = APP_VERSION
    if (isWriteMethod(config.method)) {
      config.__trackedWrite = true
      trackWriteStart()
    }
  }
  return config
})

let authExpiredEventSent = false
const notifyAuthExpired = () => {
  if (window.__intentionalLogout || authExpiredEventSent) return
  authExpiredEventSent = true
  window.dispatchEvent(new CustomEvent('app:auth-expired'))
  window.setTimeout(() => { authExpiredEventSent = false }, 3000)
}

const finishTrackedWrite = (config) => {
  if (config?.__trackedWrite) {
    config.__trackedWrite = false
    trackWriteEnd()
  }
}

axios.interceptors.response.use(
  (response) => {
    finishTrackedWrite(response.config)
    return response
  },
  (error) => {
    finishTrackedWrite(error.config)
    const status = error.response?.status
    const url = String(error.config?.url || '')
    // درخواست ثبت که به سرور نرسید (قطعی وسط ارسال یا سرور در دسترس نیست).
    if (!error.response && !error.isOffline && error.code !== 'ERR_CANCELED' && error.config
      && shouldGuardWrite(url, error.config.method)) {
      warnConnectionLost(isOffline() ? 'offline' : 'server')
    }
    const isAuthCheck = url.includes('/api/auth/user') || url.endsWith('/login') || url.endsWith('/logout')
    if ([401, 419].includes(status) && !isAuthCheck) {
      error.isAuthExpired = true
      notifyAuthExpired()
    }
    if (status === 426 && error.response?.data?.code === 'app_version_outdated') {
      error.isAppOutdated = true
      handleOutdatedResponse(error.response.data)
    }
    if (status === 423 && error.response?.data?.code === 'storage_full') {
      window.dispatchEvent(new CustomEvent('app:storage-full', { detail: { storage: error.response.data.storage } }))
    }
    if (status === 402 && error.response?.data?.code === 'subscription_expired') {
      window.dispatchEvent(new CustomEvent('app:subscription-expired', { detail: { subscription: error.response.data.subscription } }))
    }
    return Promise.reject(error)
  },
)

const nativeFetch = window.fetch.bind(window)
window.fetch = async (input, init = {}) => {
  const url = typeof input === 'string' ? input : input.url
  if (!isBackendUrl(url)) return nativeFetch(input, init)

  const method = String(init.method || (typeof input === 'string' ? 'GET' : input.method) || 'GET').toUpperCase()
  const guarded = shouldGuardWrite(url, method)
  if (guarded && isOffline()) {
    warnConnectionLost('offline')
    throw new TypeError('اینترنت شما قطع می‌باشد و اطلاعات ذخیره نمی‌شود.')
  }
  if (!['GET', 'HEAD', 'OPTIONS'].includes(method) && !getCookie('XSRF-TOKEN')) {
    await nativeFetch('/csrf-cookie', {
      credentials: 'include',
      headers: { Accept: 'application/json' },
    })
  }

  const headers = {
    Accept: 'application/json',
    [APP_VERSION_HEADER]: APP_VERSION,
    ...(init.headers || {}),
  }

  const xsrfToken = getCookie('XSRF-TOKEN')
  if (xsrfToken) {
    headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfToken)
  }

  let response
  const trackedWrite = isWriteMethod(method)
  if (trackedWrite) trackWriteStart()
  try {
    response = await nativeFetch(input, {
      ...init,
      credentials: init.credentials || 'include',
      headers,
    })
  } catch (error) {
    if (guarded && error?.name !== 'AbortError') warnConnectionLost(isOffline() ? 'offline' : 'server')
    throw error
  } finally {
    if (trackedWrite) trackWriteEnd()
  }
  if (response.status === 426) {
    const payload = await response.clone().json().catch(() => null)
    if (payload?.code === 'app_version_outdated') handleOutdatedResponse(payload)
  }
  if ([401, 419].includes(response.status) && !String(url).includes('/api/auth/user')) notifyAuthExpired()
  if (response.status === 423) {
    const payload = await response.clone().json().catch(() => null)
    if (payload?.code === 'storage_full') window.dispatchEvent(new CustomEvent('app:storage-full', { detail: { storage: payload.storage } }))
  }
  if (response.status === 402) {
    const payload = await response.clone().json().catch(() => null)
    if (payload?.code === 'subscription_expired') window.dispatchEvent(new CustomEvent('app:subscription-expired', { detail: { subscription: payload.subscription } }))
  }
  return response
}

// صفحهٔ عمومی لندینگ (/l/{slug}) فقط کد سبک خودش را بارگذاری می‌کند تا در اینترنت موبایل سریع باز شود؛
// کل برنامهٔ کلینیک و استایل‌های آن برای بازدیدکنندهٔ پیامک دانلود نمی‌شود.
const landingSlug = window.location.pathname.match(/^\/l\/([A-Za-z0-9]{3,16})\/?$/)?.[1]

if (landingSlug) {
  document.documentElement.classList.remove('dark-boot')
  document.body.classList.remove('dark')
  document.documentElement.lang = 'fa'
  document.documentElement.dir = 'rtl'
  Promise.all([
    import('./components/landing/LandingPublicPage.vue'),
    import('./components/landing/public.css'),
  ]).then(([{ default: LandingPublicPage }]) => {
    createApp(LandingPublicPage, { slug: landingSlug }).mount('#app-mount')
  })
} else {
  import('./clinicApp.js').then(({ default: App }) => {
    createApp(App).mount('#app-mount')
  })
}
