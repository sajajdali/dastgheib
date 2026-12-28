// راه‌اندازی اولیه آیکن کانال را با نام ذخیره می‌کند (globe، phone…) و تنظیمات با خود نماد؛ هر دو باید «آیکن» دیده شوند.
const GLYPHS = {
  instagram: '📷',
  users: '👥',
  globe: '🌐',
  website: '🌐',
  phone: '☎️',
  sms: '💬',
  google: '🔍',
  store: '📍',
  other: '📣',
}

/** نماد قابل‌نمایش؛ خالی = آیکنی انتخاب نشده یا نام ناشناخته. */
export function channelGlyph(icon) {
  const raw = String(icon || '').trim()
  if (!raw) return ''
  return GLYPHS[raw.toLowerCase()] || (/^[\w-]+$/.test(raw) ? '' : raw)
}

/** نماد کانال برای نمایش؛ بدون آیکن انتخابی، از روی نام کانال (وب‌سایت، تماس مستقیم، پیامک…). */
export function channelDisplayGlyph(icon, name) {
  const chosen = channelGlyph(icon)
  if (chosen) return chosen
  const key = String(name || '').replace(/[\u200c\s]+/g, ' ').trim().toLowerCase()
  if (/اینستا|insta/.test(key)) return GLYPHS.instagram
  if (/وب ?سایت|^سایت|website/.test(key)) return GLYPHS.globe
  if (/^معرف|referral/.test(key)) return '🤝'
  if (/پیامک|sms/.test(key)) return GLYPHS.sms
  if (/تماس|تلفن|phone|call/.test(key)) return GLYPHS.phone
  if (/گوگل|google/.test(key)) return GLYPHS.google
  if (/تابلو|ویترین/.test(key)) return GLYPHS.store
  return GLYPHS.other
}
