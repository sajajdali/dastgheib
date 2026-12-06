// منطق خالص نسخه (بدون DOM) تا با node:test آزموده شود.
const VERSION_PATTERN = /^\d{1,4}\.\d{1,4}\.\d{1,6}$/
export const isValidVersion = (value) => typeof value === 'string' && VERSION_PATTERN.test(value)

/** مقایسهٔ عددی نسخه‌ها (۱.۰.۱۰ از ۱.۰.۹ بزرگ‌تر است). */
export function compareVersions(a, b) {
  const left = String(a || '0').split('.').map(Number)
  const right = String(b || '0').split('.').map(Number)
  for (let index = 0; index < 3; index += 1) {
    const diff = (left[index] || 0) - (right[index] || 0)
    if (diff) return diff > 0 ? 1 : -1
  }
  return 0
}

/**
 * آیا «remote» از «current» تازه‌تر است؟ مقایسه جهت‌دار است:
 * نسخهٔ بالاتر، یا همان نسخه با buildTime جدیدتر. buildTime قدیمی‌تر (مثلاً
 * version.json عمومی در برابر Vite محلی تازه‌تر) آپدیت حساب نمی‌شود.
 */
export const isNewerBuild = (remote, current) => {
  if (!remote?.version || !isValidVersion(remote.version)) return false
  const currentVersion = current?.version
  if (!isValidVersion(currentVersion)) return true
  const versionCmp = compareVersions(remote.version, currentVersion)
  if (versionCmp !== 0) return versionCmp > 0
  if (remote.buildTime && current?.buildTime) return remote.buildTime > current.buildTime
  return false
}

/** اجباری فقط وقتی معنی دارد که نسخهٔ منتشرشده خودش به حداقل رسیده باشد؛ وگرنه رفرش هم فایده‌ای ندارد. */
export function isForcedUpdate(policy, current) {
  if (!policy?.enforce || !isValidVersion(policy.min_version)) return false
  if (isValidVersion(policy.latest) && compareVersions(policy.latest, policy.min_version) < 0) return false
  return !isValidVersion(current) || compareVersions(current, policy.min_version) < 0
}

/** بعد از رفرش: آیا به build هدف رسیدیم (یا از آن جلوتریم)؟ */
export function reachedTarget(target, current) {
  if (!target || (!target.version && !target.buildTime)) return true
  // عدد نسخه باید حداقل به هدف رسیده باشد.
  if (isValidVersion(target.version) && compareVersions(current.version, target.version) < 0) return false
  // همان build یا build جدیدتر (مثلاً Vite محلی بعد از publish عمومی) کافی است.
  if (target.buildTime && current.buildTime) return current.buildTime >= target.buildTime
  return true
}

