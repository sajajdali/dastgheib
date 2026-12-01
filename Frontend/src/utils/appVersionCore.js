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

// هر build یک زمان ساخت یکتا دارد؛ حتی اگر عدد نسخه عوض نشده باشد، build تازه شناسایی می‌شود.
export const isNewerBuild = (remote, current) =>
  Boolean(remote?.version) && (remote.version !== current.version
    || (Boolean(remote.buildTime) && Boolean(current.buildTime) && remote.buildTime !== current.buildTime))

/** اجباری فقط وقتی معنی دارد که نسخهٔ منتشرشده خودش به حداقل رسیده باشد؛ وگرنه رفرش هم فایده‌ای ندارد. */
export function isForcedUpdate(policy, current) {
  if (!policy?.enforce || !isValidVersion(policy.min_version)) return false
  if (isValidVersion(policy.latest) && compareVersions(policy.latest, policy.min_version) < 0) return false
  return !isValidVersion(current) || compareVersions(current, policy.min_version) < 0
}

/** بعد از رفرش: آیا به build هدف رسیدیم؟ */
export function reachedTarget(target, current) {
  if (!target || (!target.version && !target.buildTime)) return true
  // عدد نسخه باید رسیده باشد و اگر build مشخصی هدف بود، همان build باز شده باشد.
  if (isValidVersion(target.version) && compareVersions(current.version, target.version) < 0) return false
  if (target.buildTime && current.buildTime) return target.buildTime === current.buildTime
  return true
}

