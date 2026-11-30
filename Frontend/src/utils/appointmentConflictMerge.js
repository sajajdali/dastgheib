// ادغام سه‌طرفهٔ ردیف نوبت هنگام تعارض نسخه (409):
// base = آخرین وضعیت ذخیره‌شده‌ای که این صفحه دیده، local = ردیف فعلی صفحه، server = نسخهٔ تازهٔ سرور.
// فیلدی که کاربر نسبت به base تغییر داده حفظ می‌شود؛ بقیه از سرور گرفته می‌شود.
const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null);
const IGNORED = new Set(["appointmentId", "lockVersion"]);

export function localEditedKeys(local, base) {
  return Object.keys(local || {}).filter(key => !key.startsWith("_") && !IGNORED.has(key) && !same(local[key], base?.[key]));
}

export function mergeConflictedRow(local, base, server) {
  const edited = new Set(localEditedKeys(local, base));
  Object.keys(server || {}).forEach(key => {
    if (key.startsWith("_") || edited.has(key)) return;
    local[key] = server[key];
  });
  return [...edited];
}
