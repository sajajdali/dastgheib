// محاسبهٔ قاب عکس؛ مرکز عکس و قاب مبدأ است و همهٔ اندازه‌ها پیکسل صفحه‌اند.
export const MAX_OUTPUT_SIDE = 1600

export function coverScale(size, frame) {
  if (!size.w || !size.h || !frame.w || !frame.h) return 1
  return Math.max(frame.w / size.w, frame.h / size.h)
}

/** عکس بزرگ‌تر از قاب لبهٔ خالی نمی‌گذارد؛ عکس کوچک‌تر از قاب بیرون نمی‌رود. */
export function clampOffset(offset, drawn, frame) {
  const limit = Math.abs(drawn - frame) / 2
  return Math.min(limit, Math.max(-limit, offset))
}

/** اندازهٔ خروجی و جای عکس در آن؛ کیفیت از عکس اصلی گرفته می‌شود، نه از اندازهٔ صفحه. */
export function cropOutput({ size, frame, scale, x, y }) {
  const k = Math.min(1 / scale, MAX_OUTPUT_SIDE / Math.max(frame.w, frame.h))
  const dw = size.w * scale * k
  const dh = size.h * scale * k
  const width = Math.max(1, Math.round(frame.w * k))
  const height = Math.max(1, Math.round(frame.h * k))
  return { width, height, dw, dh, dx: (width - dw) / 2 + x * k, dy: (height - dh) / 2 + y * k }
}
