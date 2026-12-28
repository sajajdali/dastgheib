// scrollLeft در ناحیهٔ راست‌به‌چپ از صفر تا منفیِ بیشینه می‌رود؛ خروجی همیشه از چپ فیزیکی صفحه است.
export function scrollFraction(scrollLeft, max, rtl) {
  if (max <= 0) return 0;
  return Math.min(1, Math.max(0, (rtl ? max + scrollLeft : scrollLeft) / max));
}

export function scrollLeftFor(fraction, max, rtl) {
  return rtl ? fraction * max - max : fraction * max;
}

// دستگیره هرچقدر هم محتوا بلند باشد، به‌اندازهٔ گرفتن با انگشت می‌ماند.
export function thumbSize(visible, total) {
  if (total <= 0 || visible >= total) return 100;
  return Math.max(16, (visible / total) * 100);
}
