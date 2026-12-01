import Swal from 'sweetalert2'

// نسخه و زمان build هنگام ساخت از package.json تزریق می‌شود (vite.config.js).
/* global __APP_VERSION__, __APP_BUILD_TIME__ */
export const APP_VERSION = typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : '0.0.0'
export const APP_BUILD_TIME = typeof __APP_BUILD_TIME__ !== 'undefined' ? __APP_BUILD_TIME__ : ''

const toPersianDigits = (value) => String(value ?? '').replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[digit])

export const appVersionLabel = (version = APP_VERSION) => toPersianDigits(version)

export function appBuildDateLabel(buildTime = APP_BUILD_TIME) {
  const date = new Date(buildTime)
  if (!buildTime || Number.isNaN(date.getTime())) return ''
  try {
    return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
      year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit',
    }).format(date)
  } catch {
    return date.toLocaleString('fa-IR')
  }
}

// هر build یک زمان ساخت یکتا دارد؛ حتی اگر عدد نسخه عوض نشده باشد، build تازه شناسایی می‌شود.
export const isNewerBuild = (remote, current = { version: APP_VERSION, buildTime: APP_BUILD_TIME }) =>
  Boolean(remote?.version) && (remote.version !== current.version
    || (Boolean(remote.buildTime) && Boolean(current.buildTime) && remote.buildTime !== current.buildTime))

const CHECK_INTERVAL = 60 * 60 * 1000
let timer = null
let prompting = false

export async function fetchServerVersion() {
  const response = await fetch(`/version.json?_=${Date.now()}`, { cache: 'no-store', headers: { Accept: 'application/json' } })
  if (!response.ok) return null
  const data = await response.json().catch(() => null)
  return data && typeof data.version === 'string' ? data : null
}

async function promptReload(remote) {
  if (prompting) return
  prompting = true
  try {
    const result = await Swal.fire({
      icon: 'info',
      title: 'نسخهٔ جدید آماده است',
      html: `<div class="app-update-text">نسخهٔ <b>${appVersionLabel(remote.version)}</b> روی سرور منتشر شده است`
        + ` و شما با نسخهٔ <b>${appVersionLabel(APP_VERSION)}</b> کار می‌کنید.<br>`
        + 'اگر فرمی را نیمه‌کاره دارید، اول آن را ذخیره کنید و بعد «به‌روزرسانی» را بزنید.</div>',
      showCancelButton: true,
      confirmButtonText: 'به‌روزرسانی',
      cancelButtonText: 'بعداً',
      confirmButtonColor: '#2563eb',
      reverseButtons: true,
      customClass: { popup: 'app-update-popup' },
    })
    if (result.isConfirmed) window.location.reload()
  } finally {
    prompting = false
  }
}

export async function checkForNewVersion() {
  try {
    const remote = await fetchServerVersion()
    if (isNewerBuild(remote)) await promptReload(remote)
  } catch {
    // اینترنت یا سرور در دسترس نیست؛ بررسی بعدی دوباره انجام می‌شود.
  }
}

// هر یک ساعت نسخهٔ سرور بررسی می‌شود؛ اگر کاربر «بعداً» بزند، ساعت بعد دوباره یادآوری می‌شود.
export function startVersionWatcher() {
  if (timer) return
  timer = window.setInterval(checkForNewVersion, CHECK_INTERVAL)
}

export function stopVersionWatcher() {
  if (timer) window.clearInterval(timer)
  timer = null
}
