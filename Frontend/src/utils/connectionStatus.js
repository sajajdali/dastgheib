import { reactive } from 'vue'
import Swal from 'sweetalert2'

// وضعیت اتصال در یک‌جا نگه داشته می‌شود: App.vue آن را به‌روز می‌کند، منو چراغ را نشان می‌دهد
// و main.js قبل از هر درخواست ثبت/ویرایش/حذف آن را می‌سنجد.
export const connectionState = reactive({
  status: typeof navigator !== 'undefined' && navigator.onLine === false ? 'offline' : 'checking',
})

export const CONNECTION_TEXT = {
  online: 'اینترنت وصل است',
  offline: 'اینترنت قطع است؛ اطلاعات ثبت نمی‌شود',
  server: 'ارتباط با سرور برقرار نیست',
  checking: 'در حال بررسی اتصال',
}

export const connectionText = (status) => CONNECTION_TEXT[status] || 'وضعیت اتصال نامشخص است'

const READ_METHODS = ['GET', 'HEAD', 'OPTIONS']
// درخواست‌های پس‌زمینه که نباید هنگام قطعی پیام بدهند.
const SILENT_PATHS = ['/api/connectivity', '/broadcasting/auth', '/csrf-cookie']

export const isWriteMethod = (method) => !READ_METHODS.includes(String(method || 'GET').toUpperCase())

const pathOf = (url) => {
  try { return new URL(String(url || ''), window.location.origin).pathname } catch { return String(url || '') }
}

export const isSilentRequest = (url) => SILENT_PATHS.some((path) => pathOf(url).startsWith(path))

export const isOffline = () => (typeof navigator !== 'undefined' && navigator.onLine === false)
  || connectionState.status === 'offline'

// فقط وقتی کاربر همین الان کاری کرده (کلیک، تایپ، انتخاب) هشدار می‌دهیم تا ذخیره‌های
// خودکار پس‌زمینه پشت‌سرهم پیام باز نکنند.
let lastInteractionAt = 0
const USER_ACTION_WINDOW = 6000
if (typeof window !== 'undefined') {
  const mark = () => { lastInteractionAt = Date.now() }
  ;['pointerdown', 'keydown', 'change', 'input'].forEach((type) => window.addEventListener(type, mark, true))
}
export const fromUserAction = () => Date.now() - lastInteractionAt < USER_ACTION_WINDOW

let lastWarningAt = 0
export function warnConnectionLost(kind = 'offline') {
  if (!fromUserAction()) return
  const now = Date.now()
  if (now - lastWarningAt < 4000) return
  lastWarningAt = now
  const offline = kind === 'offline'
  // با کمی تأخیر باز می‌شود تا پیام خطای خودِ صفحه (که هم‌زمان می‌آید) جای آن را نگیرد.
  window.setTimeout(() => {
    Swal.fire({
      icon: 'error',
      title: offline ? 'اینترنت شما قطع می‌باشد' : 'ارتباط با سرور برقرار نیست',
      html: offline
        ? '<div class="connection-lost-text">اطلاعاتی که الان ثبت یا ویرایش کردید <b>ذخیره نمی‌شود</b>.<br>لطفاً اتصال اینترنت را بررسی کنید و بعد از وصل شدن (چراغ سبز کنار منو) دوباره ثبت کنید.</div>'
        : '<div class="connection-lost-text">اطلاعات <b>ذخیره نشد</b>. چند لحظه بعد دوباره امتحان کنید.</div>',
      confirmButtonText: 'متوجه شدم',
      confirmButtonColor: offline ? '#dc2626' : '#d97706',
      customClass: { popup: 'connection-lost-popup' },
      allowOutsideClick: true,
    })
  }, 150)
}

export function offlineError(config) {
  const error = new Error('اینترنت شما قطع می‌باشد و اطلاعات ذخیره نمی‌شود.')
  error.code = 'ERR_OFFLINE'
  error.isOffline = true
  error.config = config
  error.response = undefined
  return error
}
