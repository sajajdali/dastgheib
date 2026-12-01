// درآمد یک نوبت: فقط پولِ دریافت‌شده برای نوبتِ «انجام شد»، حداکثر تا مبلغ نوبت.
// نوبت انجام‌نشده یا انجام‌شدهٔ پرداخت‌نشده درآمد ندارد؛ اضافه‌پرداخت هم درآمد نوبت نیست (به کیف پول می‌رود).
// همان قاعدهٔ ClinicReportService::incomeValue در سرور.
export function appointmentIncome({ done, value, paid }) {
  if (!done) return 0;
  const total = Math.max(0, Number(value) || 0);
  if (total <= 0) return 0;
  return Math.min(total, Math.max(0, Number(paid) || 0));
}
