import { reactive } from 'vue'
import Swal from 'sweetalert2'
import { fromUserAction } from './connectionStatus'
import { compareVersions, isValidVersion, isNewerBuild as isNewerBuildCore, isForcedUpdate as isForcedUpdateCore, reachedTarget as reachedTargetCore } from './appVersionCore'

// نسخه و زمان build هنگام ساخت از package.json تزریق می‌شود (vite.config.js).
/* global __APP_VERSION__, __APP_BUILD_TIME__ */
export const APP_VERSION = typeof __APP_VERSION__ !== 'undefined' ? __APP_VERSION__ : '0.0.0'
export const APP_BUILD_TIME = typeof __APP_BUILD_TIME__ !== 'undefined' ? __APP_BUILD_TIME__ : ''
export const APP_VERSION_HEADER = 'X-App-Version'

const toPersianDigits = (value) => String(value ?? '').replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[digit])
export const appVersionLabel = (version = APP_VERSION) => toPersianDigits(version)


export { compareVersions, isValidVersion }
const CURRENT = { version: APP_VERSION, buildTime: APP_BUILD_TIME }
export const isNewerBuild = (remote, current = CURRENT) => isNewerBuildCore(remote, current)
export const isForcedUpdate = (policy, current = APP_VERSION) => isForcedUpdateCore(policy, current)
export const reachedTarget = (target, current = CURRENT) => reachedTargetCore(target, current)

export const versionState = reactive({
  current: APP_VERSION,
  latest: null,
  latestBuildTime: null,
  minVersion: null,
  outdated: false,
  forced: false,
  message: null,
})

// ---- درخواست‌های ذخیرهٔ در جریان: پیش از رفرش صبر می‌کنیم تا کار کاربر از دست نرود ----
let pendingWrites = 0
export const trackWriteStart = () => { pendingWrites += 1 }
export const trackWriteEnd = () => { pendingWrites = Math.max(0, pendingWrites - 1) }

async function waitForPendingWrites(timeout = 15000) {
  const started = Date.now()
  while (pendingWrites > 0 && Date.now() - started < timeout) {
    await new Promise((resolve) => setTimeout(resolve, 250))
  }
}

// ---- رفرشِ مطمئن: آدرس یکتا تا کش دور زده شود، و جلوگیری از رفرش بی‌پایان ----
const ATTEMPT_KEY = 'app_update_attempt_v1'
const RELOAD_PARAM = '__app_v'
const MAX_ATTEMPTS = 2

const readAttempt = () => {
  try { return JSON.parse(sessionStorage.getItem(ATTEMPT_KEY) || 'null') } catch { return null }
}
const writeAttempt = (value) => {
  try {
    if (value) sessionStorage.setItem(ATTEMPT_KEY, JSON.stringify(value))
    else sessionStorage.removeItem(ATTEMPT_KEY)
  } catch { /* حالت خصوصی مرورگر */ }
}

export async function reloadToLatest(target = { version: versionState.latest, buildTime: versionState.latestBuildTime }) {
  const previous = readAttempt()
  const sameTarget = previous && previous.version === (target?.version || null) && previous.buildTime === (target?.buildTime || null)
  writeAttempt({
    version: target?.version || null,
    buildTime: target?.buildTime || null,
    count: (sameTarget ? Number(previous.count || 0) : 0) + 1,
    at: Date.now(),
  })
  await waitForPendingWrites()
  const url = new URL(window.location.href)
  url.searchParams.set(RELOAD_PARAM, `${target?.version || 'latest'}-${Date.now()}`)
  window.location.replace(url.toString())
}

// ---- گزارش نسخهٔ این کاربر به پنل مرکزی (فقط بعد از ورود) ----
let userKnown = false
let reportedVersion = false
let pendingFailureReport = false

export async function reportClientVersion({ reloadFailed = false } = {}) {
  if (!userKnown) {
    if (reloadFailed) pendingFailureReport = true
    return
  }
  if (!reloadFailed) {
    if (reportedVersion) return
    reportedVersion = true
  }
  try {
    await fetch('/api/app-version/report', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ version: APP_VERSION, build_time: APP_BUILD_TIME || null, reload_failed: reloadFailed }),
    })
  } catch { /* گزارش اختیاری است */ }
}

export function setVersionUser(loggedIn) {
  userKnown = Boolean(loggedIn)
  if (!userKnown) {
    reportedVersion = false
    return
  }
  reportClientVersion()
  if (pendingFailureReport) {
    pendingFailureReport = false
    reportClientVersion({ reloadFailed: true })
  }
}

// ---- پیام‌ها ----
let dialogOpen = null
const shortcut = () => (/Mac|iPhone|iPad/i.test(navigator.platform || navigator.userAgent) ? 'Cmd + Shift + R' : 'Ctrl + Shift + R')

function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]))
}

async function showForcedPrompt(serverMessage) {
  if (dialogOpen === 'forced' || dialogOpen === 'failed') return
  dialogOpen = 'forced'
  const note = versionState.message
  const required = versionState.minVersion || versionState.latest
  await Swal.fire({
    icon: 'warning',
    title: 'به‌روزرسانی برنامه لازم است',
    html: '<div class="app-update-text">'
      + (serverMessage ? `<b>${escapeHtml(serverMessage)}</b><br>` : '')
      + `نسخهٔ شما <b>${appVersionLabel(APP_VERSION)}</b> است`
      + (required ? ` و برای ادامهٔ کار حداقل نسخهٔ <b>${appVersionLabel(required)}</b> لازم است.` : ' و باید به‌روزرسانی شود.')
      + (note ? `<div class="app-update-note">${escapeHtml(note)}</div>` : '<br>')
      + 'با زدن «به‌روزرسانی»، اول ذخیره‌های در جریان تمام می‌شوند و بعد صفحه تازه می‌شود.</div>',
    confirmButtonText: 'به‌روزرسانی',
    confirmButtonColor: '#dc2626',
    allowOutsideClick: false,
    allowEscapeKey: false,
    showLoaderOnConfirm: true,
    preConfirm: () => reloadToLatest(),
    customClass: { popup: 'app-update-popup is-forced' },
  })
  dialogOpen = null
}

async function showSoftPrompt() {
  if (dialogOpen) return
  dialogOpen = 'soft'
  const result = await Swal.fire({
    icon: 'info',
    title: 'نسخهٔ جدید آماده است',
    html: `<div class="app-update-text">نسخهٔ <b>${appVersionLabel(versionState.latest)}</b> منتشر شده است`
      + ` و شما با نسخهٔ <b>${appVersionLabel(APP_VERSION)}</b> کار می‌کنید.<br>`
      + 'اگر فرمی را نیمه‌کاره دارید، اول آن را ذخیره کنید و بعد «به‌روزرسانی» را بزنید.</div>',
    showCancelButton: true,
    confirmButtonText: 'به‌روزرسانی',
    cancelButtonText: 'بعداً',
    confirmButtonColor: '#2563eb',
    reverseButtons: true,
    customClass: { popup: 'app-update-popup' },
  })
  dialogOpen = null
  if (result.isConfirmed) await reloadToLatest()
  else lastSoftPromptAt = Date.now()
}

async function showReloadFailed(target) {
  dialogOpen = 'failed'
  const result = await Swal.fire({
    icon: 'error',
    title: 'به‌روزرسانی کامل نشد',
    html: '<div class="app-update-text">'
      + `مرورگر هنوز نسخهٔ قبلی (<b>${appVersionLabel(APP_VERSION)}</b>) را باز می‌کند.<br>`
      + `لطفاً کلیدهای <b dir="ltr">${shortcut()}</b> را با هم بزنید.<br>`
      + 'اگر باز هم همین پیام آمد، با پشتیبانی تماس بگیرید.</div>',
    showCancelButton: true,
    confirmButtonText: 'تلاش دوباره',
    cancelButtonText: 'بستن',
    confirmButtonColor: '#2563eb',
    reverseButtons: true,
    customClass: { popup: 'app-update-popup is-forced' },
  })
  dialogOpen = null
  if (result.isConfirmed) {
    writeAttempt(null)
    await reloadToLatest(target)
  }
}

// ---- بررسی نسخه ----
async function fetchJson(url) {
  const response = await fetch(`${url}${url.includes('?') ? '&' : '?'}_=${Date.now()}`, {
    cache: 'no-store',
    headers: { Accept: 'application/json' },
  })
  if (!response.ok) return null
  return response.json().catch(() => null)
}

let checking = null
let lastCheckAt = 0
let lastSoftPromptAt = 0
const SOFT_REMIND_INTERVAL = 55 * 60 * 1000

export function applyPolicy(policy, staticBuild) {
  // نسخه و زمان build باید از یک منبع باشند (سرور: version.json منتشرشده؛ در نبودش فایل ثابت فرانت).
  const fromServer = isValidVersion(policy?.latest)
  const latest = fromServer ? policy.latest : (isValidVersion(staticBuild?.version) ? staticBuild.version : null)
  versionState.latest = latest
  versionState.latestBuildTime = (fromServer ? policy.build_time : staticBuild?.buildTime) || null
  versionState.minVersion = isValidVersion(policy?.min_version) ? policy.min_version : null
  versionState.message = policy?.message || null
  versionState.forced = isForcedUpdate({ ...(policy || {}), latest })
  versionState.outdated = versionState.forced
    || isNewerBuild({ version: latest, buildTime: versionState.latestBuildTime })
}

export async function checkForNewVersion({ prompt = true } = {}) {
  if (checking) return checking
  checking = (async () => {
    try {
      const [staticBuild, policy] = await Promise.all([
        fetchJson('/version.json').catch(() => null),
        fetchJson('/api/app-version').catch(() => null),
      ])
      if (!staticBuild && !policy) return
      lastCheckAt = Date.now()
      applyPolicy(policy, staticBuild)
      if (!prompt || readAttempt()) return
      if (versionState.forced) await showForcedPrompt()
      else if (versionState.outdated && Date.now() - lastSoftPromptAt > SOFT_REMIND_INTERVAL) await showSoftPrompt()
    } catch {
      // اینترنت یا سرور در دسترس نیست؛ بررسی بعدی دوباره انجام می‌شود.
    } finally {
      checking = null
    }
  })()
  return checking
}

/** پاسخ ۴۲۶ سرور: ذخیره به‌خاطر نسخهٔ قدیمی رد شد. */
export function handleOutdatedResponse(payload) {
  if (isValidVersion(payload?.min_version)) versionState.minVersion = payload.min_version
  if (isValidVersion(payload?.latest)) versionState.latest = payload.latest
  versionState.forced = true
  versionState.outdated = true
  // فقط اگر کاربر همین الان چیزی ثبت کرده بگو ذخیره نشد؛ ذخیره‌های خودکار پس‌زمینه این پیام را نمی‌دهند.
  const userSave = fromUserAction()
  const note = userSave ? 'آخرین تغییر شما ذخیره نشد؛ بعد از به‌روزرسانی دوباره ثبت کنید.' : ''
  // اول وضعیت کامل (توضیح مدیر و نسخهٔ هدف) گرفته می‌شود؛ پیام خطای خود صفحه هم کمی بعد جایش را می‌دهد.
  window.setTimeout(() => {
    checkForNewVersion({ prompt: false }).finally(() => {
      versionState.forced = true
      versionState.outdated = true
      showForcedPrompt(note)
    })
  }, 200)
}

// بعد از رفرش: اگر به build هدف رسیدیم (یا از آن جلوتریم) پاک کن؛ اگر بعد از دو بار هنوز قدیمی است، راهنمایی دستی نشان بده.
function settlePreviousAttempt() {
  const url = new URL(window.location.href)
  if (url.searchParams.has(RELOAD_PARAM)) {
    url.searchParams.delete(RELOAD_PARAM)
    window.history.replaceState(window.history.state, '', url.toString())
  }
  const attempt = readAttempt()
  if (!attempt) return
  // Vite محلی اغلب buildTime تازه‌تری از public/version.json دارد؛ این را موفقیت حساب کن تا مودال قفل نشود.
  if (reachedTarget(attempt) || Date.now() - Number(attempt.at || 0) > 10 * 60 * 1000) {
    writeAttempt(null)
    return
  }
  if (Number(attempt.count || 0) >= MAX_ATTEMPTS) {
    writeAttempt(null)
    reportClientVersion({ reloadFailed: true })
    window.setTimeout(() => showReloadFailed(attempt), 600)
    return
  }
  // یک بار دیگر خودکار تلاش کن (مثلاً کش میانی هنوز نسخهٔ قبلی را داده بود).
  window.setTimeout(() => reloadToLatest(attempt), 400)
}

// اگر تب قبلاً قفل شده و الان بیلد فعلی از هدف جلوتر است، بدون رفرش دوباره قفل را بردار.
try {
  const stuck = readAttempt()
  if (stuck && reachedTarget(stuck)) writeAttempt(null)
} catch { /* sessionStorage در دسترس نیست */ }

const CHECK_INTERVAL = 60 * 60 * 1000
const FOCUS_RECHECK = 10 * 60 * 1000
let timer = null

function onVisible() {
  if (document.visibilityState !== 'visible') return
  if (Date.now() - lastCheckAt > FOCUS_RECHECK) checkForNewVersion()
}

// هنگام باز شدن، هنگام برگشت به تب (اگر ۱۰ دقیقه گذشته باشد) و هر یک ساعت بررسی می‌شود.
export function startVersionWatcher() {
  if (timer) return
  settlePreviousAttempt()
  timer = window.setInterval(checkForNewVersion, CHECK_INTERVAL)
  document.addEventListener('visibilitychange', onVisible)
  window.addEventListener('focus', onVisible)
  window.setTimeout(checkForNewVersion, 3000)
}

export function stopVersionWatcher() {
  if (timer) window.clearInterval(timer)
  timer = null
  document.removeEventListener('visibilitychange', onVisible)
  window.removeEventListener('focus', onVisible)
}
