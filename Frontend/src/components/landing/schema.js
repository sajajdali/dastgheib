// ساختار دادهٔ لندینگ:
// page.content = { containers: [Container] }
// Container = { id, layout: 'full'|'split', columns: [[Element], [Element]], gapTop, bg, padding, ... }
// Element   = { id, type, props }

export const uid = (prefix = 'e') => `${prefix}${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`

export const clone = (value) => JSON.parse(JSON.stringify(value))

export const FONTS = [
  { value: 'Vazir', label: 'وزیر' },
  { value: 'Tahoma', label: 'تاهوما' },
  { value: 'system-ui', label: 'پیش‌فرض دستگاه' },
]

export const PALETTE = ['#2563eb', '#0f766e', '#16a34a', '#e11d48', '#db2777', '#7c3aed', '#f59e0b', '#ea580c', '#0f172a', '#475569', '#ffffff']

/** علامت‌های ساده برای لیست/تیتر کوتاه کنار متن دلخواه. */
export const FEATURE_MARKS = [
  { key: 'check', label: 'تیک', group: 'mark' },
  { key: 'dot', label: 'نقطه', group: 'mark' },
  { key: 'dash', label: 'خط تیره', group: 'mark' },
  { key: 'arrow', label: 'فلش', group: 'mark' },
]

/** آیکن امکانات مرکز + علامت‌های ساده (کلید = نام آیکن در icons.js). */
export const FEATURE_ICONS = [
  ...FEATURE_MARKS,
  { key: 'parking', label: 'پارکینگ', group: 'facility' },
  { key: 'elevator', label: 'آسانسور', group: 'facility' },
  { key: 'wifi', label: 'اینترنت رایگان', group: 'facility' },
  { key: 'wheelchair', label: 'دسترسی ویلچر', group: 'facility' },
  { key: 'ac', label: 'تهویهٔ مطبوع', group: 'facility' },
  { key: 'cafe', label: 'پذیرایی', group: 'facility' },
  { key: 'card', label: 'کارتخوان / اقساط', group: 'facility' },
  { key: 'shield', label: 'ضمانت خدمات', group: 'facility' },
  { key: 'doctor', label: 'پزشک متخصص', group: 'facility' },
  { key: 'clock', label: 'ساعات کاری', group: 'facility' },
  { key: 'heart', label: 'رضایت مراجعان', group: 'facility' },
  { key: 'gift', label: 'هدیه', group: 'facility' },
  { key: 'star', label: 'کیفیت ممتاز', group: 'facility' },
]

/** آیتم‌های المان features را با کاتالوگ فعلی هم‌تراز می‌کند (علامت‌های جدید برای صفحات قدیمی). */
export function syncFeatureItems(items) {
  const list = Array.isArray(items) ? items.slice() : []
  const byKey = new Map(list.map((item) => [item?.key, item]))
  return FEATURE_ICONS.map((f, i) => {
    const prev = byKey.get(f.key)
    if (prev && typeof prev === 'object') {
      return {
        key: f.key,
        enabled: Boolean(prev.enabled),
        text: String(prev.text ?? f.label),
      }
    }
    return { key: f.key, enabled: false, text: f.label }
  })
}

export const SOCIALS = [
  { key: 'instagram', label: 'اینستاگرام', placeholder: 'https://instagram.com/clinic', color: '#e1306c' },
  { key: 'website', label: 'وب‌سایت', placeholder: 'https://example.ir', color: '#2563eb' },
  { key: 'telegram', label: 'تلگرام', placeholder: 'https://t.me/clinic', color: '#229ed9' },
  { key: 'whatsapp', label: 'واتساپ', placeholder: '09121234567', color: '#16a34a' },
  { key: 'eitaa', label: 'ایتا', placeholder: 'https://eitaa.com/clinic', color: '#ea580c' },
  { key: 'bale', label: 'بله', placeholder: 'https://ble.ir/clinic', color: '#0d9488' },
  { key: 'phone', label: 'شماره تماس', placeholder: '02112345678', color: '#0f766e' },
  { key: 'email', label: 'ایمیل', placeholder: 'info@example.ir', color: '#7c3aed' },
  { key: 'map', label: 'مسیریابی', placeholder: 'لینک نشان / گوگل‌مپ', color: '#f59e0b' },
  { key: 'bank', label: 'شماره کارت / حساب', placeholder: 'لینک پرداخت یا صفحهٔ بانک', color: '#475569' },
]

export const DISCOUNT_TEMPLATES = [
  { key: 'card', label: 'کارت عمودی' },
  { key: 'horizontal', label: 'افقی' },
  { key: 'ribbon', label: 'روبان' },
  { key: 'ticket', label: 'بلیت' },
  { key: 'gradient', label: 'گرادیان' },
]

const wheelColors = ['#2563eb', '#f59e0b', '#16a34a', '#e11d48', '#7c3aed', '#0ea5e9', '#ea580c', '#db2777']

// کاتالوگ المان‌ها؛ hint کوتاه یکدست برای راهنمای کنار هر ابزار.
export const ELEMENTS = [
  {
    type: 'cover', label: 'کاور', group: 'media',
    hint: 'تصویر بزرگ بالای صفحه با تیتر؛ چند عکس بگذارید تا خودکار جابه‌جا شوند.',
    defaults: () => ({ slides: [], fit: 'cover', focusX: 50, focusY: 50, zoom: 100, height: 420, interval: 4, overlay: 0.3, title: 'عنوان جذاب خدمت شما', subtitle: 'یک جملهٔ کوتاه دربارهٔ مزیت اصلی', titleColor: '#ffffff', titleSize: 28, align: 'right', vAlign: 'end', font: 'Vazir', bottomRadius: 28 }),
  },
  {
    type: 'text', label: 'متن / پاراگراف', group: 'content',
    hint: 'تیتر یا پاراگراف با رنگ، اندازه، فونت و چینش دلخواه.',
    defaults: () => ({ text: 'متن خود را اینجا بنویسید. خدمات، مزایا و نکات مهم را کوتاه و روشن توضیح دهید.', variant: 'p', align: 'right', size: 15, color: '', font: 'Vazir', weight: 400 }),
  },
  {
    type: 'image', label: 'عکس', group: 'media',
    hint: 'عکس با گوشهٔ گرد قابل تنظیم و نسبت قاب دلخواه.',
    defaults: () => ({ url: '', fit: 'cover', ratio: 'auto', radius: 14, alt: '', link: '', shadow: true }),
  },
  {
    type: 'video', label: 'ویدیو', group: 'media',
    hint: 'آپلود فایل یا لینک آپارات / یوتیوب؛ پخش خودکار اختیاری.',
    defaults: () => ({ source: 'upload', url: '', link: '', autoplay: false, loop: false, radius: 14, ratio: '16/9' }),
  },
  {
    type: 'beforeAfter', label: 'قبل و بعد', group: 'media',
    hint: 'مقایسهٔ دو عکس با اسلایدر کشویی؛ افقی یا عمودی.',
    defaults: () => ({ before: '', after: '', layout: 'horizontal', start: 50, ratio: '4/5', fit: 'cover', radius: 14, beforeLabel: 'قبل', afterLabel: 'بعد', zoom: true }),
  },
  {
    type: 'audio', label: 'صدا / ویس', group: 'media',
    hint: 'ویس معرفی خدمت؛ پخش خودکار اختیاری.',
    defaults: () => ({ url: '', title: 'توضیح صوتی پزشک', subtitle: '', autoplay: false, color: '#2563eb' }),
  },
  {
    type: 'button', label: 'دکمه', group: 'convert',
    hint: 'دکمه با لینک، تماس یا فرم ثبت اطلاعات؛ می‌تواند شناور پایین صفحه باشد.',
    defaults: () => ({ text: 'دریافت مشاوره رایگان', action: 'form', link: '', color: '#2563eb', textColor: '#ffffff', floating: false, full: true, radius: 14, size: 'lg', formTitle: 'ثبت درخواست مشاوره', formNote: 'نام و شماره خود را وارد کنید تا با شما تماس بگیریم.', askPhoto: true, photoMaxCount: 3, askMessage: false }),
  },
  {
    type: 'discount', label: 'باکس تخفیف', group: 'convert',
    hint: 'قالب‌های آمادهٔ تخفیف با قیمت قبل و بعد و تایمر شمارش معکوس.',
    defaults: () => ({ template: 'card', badge: 'تخفیف ویژه', title: 'جشنوارهٔ پاییزه', subtitle: 'فقط برای مراجعین این ماه', oldPrice: 4500000, newPrice: 2900000, unit: 'تومان', color: '#e11d48', showTimer: true, endsAt: '' }),
  },
  {
    type: 'wheel', label: 'گردونهٔ جایزه', group: 'convert',
    hint: 'مشتری با ثبت نام و شماره، گردونه را می‌چرخاند و کد تخفیف می‌گیرد.',
    defaults: () => ({
      title: 'گردونهٔ شانس', subtitle: 'بچرخانید و هدیه بگیرید', buttonText: 'چرخاندن گردونه', color: '#2563eb', theme: 'classic',
      segments: ['۱۰٪ تخفیف', 'پوچ', '۲۰٪ تخفیف', 'مشاورهٔ رایگان', '۱۵٪ تخفیف', 'پوچ', 'جلسهٔ هدیه', '۵٪ تخفیف']
        .map((label, i) => ({ label, weight: label === 'پوچ' ? 25 : (label === 'جلسهٔ هدیه' ? 2 : 10), empty: label === 'پوچ', color: wheelColors[i % wheelColors.length], validDays: label === 'پوچ' ? 0 : 30 })),
    }),
  },
  {
    type: 'accordion', label: 'پرسش و پاسخ', group: 'content',
    hint: 'سؤال‌های پرتکرار؛ با لمس هر سؤال پاسخ باز و بسته می‌شود.',
    defaults: () => ({ title: 'سؤالات متداول', color: '#2563eb', firstOpen: true, items: [{ q: 'هر جلسه چقدر طول می‌کشد؟', a: 'معمولاً بین ۳۰ تا ۴۵ دقیقه.' }, { q: 'آیا نیاز به مراقبت خاصی بعد از درمان هست؟', a: 'بله، توصیه‌های لازم پس از جلسه به شما داده می‌شود.' }] }),
  },
  {
    type: 'features', label: 'آیکن و متن', group: 'content',
    hint: 'علامت یا آیکن کنار متن دلخواه؛ برای لیست نکات یا امکانات مرکز.',
    defaults: () => ({
      title: 'نکات و امکانات',
      columns: 2,
      color: '#2563eb',
      items: FEATURE_ICONS.map((f, i) => ({
        key: f.key,
        enabled: f.group === 'mark' ? i < 2 : false,
        text: f.label,
      })),
    }),
  },
  {
    type: 'social', label: 'شبکه‌های اجتماعی و تماس', group: 'content',
    hint: 'آیکن اینستاگرام، تلگرام، تماس و… که هر کدام به لینک خودش می‌رود.',
    defaults: () => ({ title: 'با ما در ارتباط باشید', style: 'grid', items: Object.fromEntries(SOCIALS.map((s) => [s.key, { enabled: ['instagram', 'phone', 'map'].includes(s.key), link: '' }])) }),
  },
  {
    type: 'location', label: 'لوکیشن', group: 'content',
    hint: 'نقشهٔ موقعیت مرکز؛ با لمس، مسیریابی در گوگل‌مپ باز می‌شود.',
    defaults: () => ({ lat: 35.6997, lng: 51.338, zoom: 15, address: '', height: 220, title: 'آدرس ما', radius: 14 }),
  },
  {
    type: 'booking', label: 'وقت‌دهی آنلاین', group: 'convert', module: 'booking',
    hint: 'فرم درخواست نوبت؛ فقط وقتی ماژول وقت‌دهی آنلاین فعال باشد.',
    defaults: () => ({ title: 'رزرو آنلاین نوبت', note: 'روز دلخواه خود را بنویسید تا همکاران ما برای قطعی کردن نوبت تماس بگیرند.', buttonText: 'ثبت درخواست نوبت', color: '#2563eb' }),
  },
]

export const ELEMENT_GROUPS = [
  { key: 'media', label: 'رسانه' },
  { key: 'content', label: 'محتوا' },
  { key: 'convert', label: 'جذب مشتری' },
]

/** بخش «پوچ» کد نمی‌دهد: یا تیک «پوچ» خورده یا متنش «پوچ» / «بدون جایزه» است (هم‌سان با سرور). */
export function isEmptySegment(seg) {
  if (!seg) return true
  if (seg.empty) return true
  const t = String(seg.label || '').replace(/[\s\u200c\u200e\u200f!.،…:-]+/g, '').replace(/ي/g, 'ی').replace(/ك/g, 'ک')
  return t.includes('پوچ') || t.includes('بدونجایزه')
}

export const elementDef = (type) => ELEMENTS.find((e) => e.type === type)

export function createElement(type) {
  const def = elementDef(type)
  return { id: uid('e'), type, props: def ? def.defaults() : {} }
}

export function createContainer(layout = 'full') {
  return {
    id: uid('c'),
    layout,
    ratio: 50,
    stackOnMobile: true,
    mobileOrder: 'start',
    gapTop: 16,
    padding: 16,
    bg: '',
    radius: 0,
    fullBleed: false,
    columns: layout === 'split' ? [[], []] : [[]],
  }
}

/** شناسه‌های جدید برای کپی/پیست کانتینر تا دو المان یک id نداشته باشند. */
export function reidContainer(container) {
  const copy = clone(container)
  copy.id = uid('c')
  copy.columns = (copy.columns || [[]]).map((col) => col.map((el) => ({ ...el, id: uid('e') })))
  return copy
}

export function defaultSettings(context = {}) {
  return {
    bgColor: '#f5f7fb',
    textColor: '#1e293b',
    accent: '#2563eb',
    font: 'Vazir',
    floatingCall: false,
    callPhone: context.clinic_phone || '',
    thankYou: 'ممنون از اعتماد شما! اطلاعاتتان ثبت شد و همکاران ما به‌زودی تماس می‌گیرند.',
    autosave: true,
    motion: true,
    description: '',
  }
}

/** صفحهٔ جدید خالی ساخته می‌شود؛ کاربر خودش کانتینر و المان اضافه می‌کند. */
export function emptyContent() {
  return { containers: [] }
}

export const LEAD_PHOTO_MAX_DEFAULT = 3
export const LEAD_PHOTO_MAX_LIMIT = 10

/** پیش‌فرض درخواست عکس روشن است مگر صریحاً خاموش شده باشد. */
export function wantsLeadPhoto(config) {
  if (!config || config.askPhoto == null) return true
  return !(config.askPhoto === false || config.askPhoto === 0 || config.askPhoto === '0' || config.askPhoto === 'false')
}

/** تعداد عکس مجاز فرم؛ پیش‌فرض ۳ و سقف ۱۰. */
export function leadPhotoMaxCount(config) {
  if (!wantsLeadPhoto(config)) return 0
  const n = Number(config?.photoMaxCount)
  if (!Number.isFinite(n) || n < 1) return LEAD_PHOTO_MAX_DEFAULT
  return Math.max(1, Math.min(LEAD_PHOTO_MAX_LIMIT, Math.round(n)))
}

/** لینک امن: فقط http(s)، tel، mailto یا مسیر نسبی. */
export function safeHref(value) {
  const raw = String(value || '').trim()
  if (!raw) return ''
  if (/^(https?:|tel:|mailto:|sms:)/i.test(raw)) return raw
  if (/^\/[^/]/.test(raw)) return raw
  if (/^(javascript|data|vbscript):/i.test(raw.replace(/\s+/g, ''))) return ''
  if (/^[\d+\s-]{6,}$/.test(raw)) return `tel:${raw.replace(/[\s-]/g, '')}`
  if (/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(raw)) return `mailto:${raw}`
  return `https://${raw.replace(/^\/+/, '')}`
}

export function socialHref(key, value) {
  const raw = String(value || '').trim()
  if (!raw) return ''
  const digits = toEnDigits(raw).replace(/[^\d+]/g, '')
  if (key === 'phone') return `tel:${digits}`
  if (key === 'email') return raw.startsWith('mailto:') ? raw : `mailto:${raw}`
  if (key === 'whatsapp' && /^\+?\d{8,}$/.test(digits)) return `https://wa.me/${digits.replace(/^0/, '98').replace(/^\+/, '')}`
  if (key === 'instagram' && !/^https?:/i.test(raw)) return `https://instagram.com/${raw.replace(/^@/, '')}`
  if (key === 'telegram' && !/^https?:/i.test(raw)) return `https://t.me/${raw.replace(/^@/, '')}`
  return safeHref(raw)
}

export function toEnDigits(value) {
  return String(value ?? '').replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
}

export const fa = (value) => Number(value || 0).toLocaleString('fa-IR')

/** تبدیل لینک آپارات / یوتیوب به آدرس embed. */
export function videoEmbed(link, autoplay = false) {
  const raw = String(link || '').trim()
  if (!raw) return ''
  const yt = raw.match(/(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([\w-]{6,})/i)
  if (yt) return `https://www.youtube.com/embed/${yt[1]}?rel=0&playsinline=1${autoplay ? '&autoplay=1&mute=1' : ''}`
  const aparat = raw.match(/aparat\.com\/(?:v\/|video\/video\/embed\/videohash\/)([\w-]+)/i)
  if (aparat) return `https://www.aparat.com/video/video/embed/videohash/${aparat[1]}/vt/frame${autoplay ? '?autoplay=true&muted=true' : ''}`
  if (/^https:\/\//i.test(raw) && /\.(mp4|webm)(\?|$)/i.test(raw)) return raw
  return ''
}

export function isDirectVideo(url) {
  return /\.(mp4|webm|mov)(\?|$)/i.test(String(url || '')) || String(url || '').includes('/tenant-files/')
}

export function landingUrl(slug) {
  return `${window.location.origin}/l/${slug}`
}

/** شناسهٔ ناشناس بازدیدکننده برای آمار یکتا (بدون اطلاعات شخصی). */
export function visitorId() {
  try {
    let id = localStorage.getItem('lp_visitor')
    if (!id) {
      id = uid('v')
      localStorage.setItem('lp_visitor', id)
    }
    return id
  } catch {
    return ''
  }
}
