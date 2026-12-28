// ساختار فرم‌ساز (روی همان landing_pages با kind=form):
// page.content = { pages: [ { id, title, nav: NavStyle, elements: [Element] } ] }
// Element = { id, type, props }
import { clone, uid, createElement as createLandingElement } from '../schema'

export const QUESTION_TYPES = ['short', 'long', 'choice', 'phone', 'date', 'time', 'rating', 'file', 'audio', 'signature']

export const FORM_ELEMENTS = [
  { type: 'cover', label: 'کاور', group: 'layout', icon: 'cover', hint: 'تصویر بالای فرم؛ فقط صفحهٔ اول یا تکرار در همه' },
  { type: 'title', label: 'عنوان و توضیح', group: 'layout', icon: 'text', hint: 'تیتر بخش با متن توضیح' },
  { type: 'image', label: 'عکس', group: 'layout', icon: 'image', hint: 'یک تصویر بین سؤال‌ها' },
  { type: 'divider', label: 'جداکننده', group: 'layout', icon: 'dash', hint: 'خط یا فاصله بین بخش‌ها' },
  { type: 'short', label: 'متن کوتاه', group: 'text', icon: 'short', hint: 'نام، عنوان، پاسخ یک‌خطی' },
  { type: 'long', label: 'متن بلند', group: 'text', icon: 'long', hint: 'توضیح و پاسخ چندخطی' },
  { type: 'choice', label: 'سؤال چندگزینه‌ای', group: 'choice', icon: 'choice', hint: 'تک‌انتخابی، چندانتخابی یا لیست کشویی' },
  { type: 'rating', label: 'امتیاز ستاره‌ای', group: 'choice', icon: 'star', hint: '۱ تا ۱۰ ستاره' },
  { type: 'phone', label: 'شماره تماس', group: 'info', icon: 'phone', hint: 'موبایل یا تلفن ثابت' },
  { type: 'date', label: 'تاریخ', group: 'info', icon: 'calendar', hint: 'تقویم شمسی' },
  { type: 'time', label: 'ساعت', group: 'info', icon: 'clock', hint: 'ساعت و دقیقه' },
  { type: 'file', label: 'آپلود فایل', group: 'media', icon: 'upload', hint: 'عکس، PDF یا سند با حجم مجاز' },
  { type: 'audio', label: 'صوت و ضبط ویس', group: 'media', icon: 'audio', hint: 'پخش راهنما و ضبط صدای پاسخ‌دهنده' },
  { type: 'signature', label: 'امضا', group: 'media', icon: 'sign', hint: 'امضای دستی روی صفحه، ذخیره به‌صورت عکس' },
  { type: 'link', label: 'دکمهٔ لینک', group: 'media', icon: 'link', hint: 'باز کردن یک لینک؛ فرم را ارسال نمی‌کند' },
]

export const FORM_GROUPS = [
  { key: 'layout', label: 'چیدمان' },
  { key: 'text', label: 'پاسخ متنی' },
  { key: 'choice', label: 'انتخابی' },
  { key: 'info', label: 'اطلاعات تماس و زمان' },
  { key: 'media', label: 'فایل، صدا و امضا' },
]

export const FILE_ACCEPT = [
  { value: 'image', label: 'عکس', accept: 'image/*,.heic,.heif' },
  { value: 'pdf', label: 'PDF', accept: '.pdf,application/pdf' },
  { value: 'doc', label: 'Word / Excel / متن', accept: '.doc,.docx,.xls,.xlsx,.txt' },
  { value: 'audio', label: 'صوت', accept: 'audio/*' },
  { value: 'video', label: 'ویدیو', accept: 'video/*' },
]

export const DIVIDER_STYLES = [
  { value: 'solid', label: 'خط ساده' },
  { value: 'dashed', label: 'خط‌چین' },
  { value: 'dotted', label: 'نقطه‌چین' },
  { value: 'double', label: 'دوخطی' },
  { value: 'gradient', label: 'گرادیان' },
  { value: 'dots', label: 'سه نقطه' },
  { value: 'space', label: 'فقط فاصله' },
]

export const FORM_FONTS = [
  { value: 'Vazir', label: 'وزیر' },
  { value: 'Tahoma', label: 'تاهوما' },
  { value: 'IRANSans', label: 'ایران‌سنس' },
  { value: 'system-ui', label: 'پیش‌فرض دستگاه' },
]

export const TEMPLATES = [
  { value: 'line', label: 'خطی', hint: 'فقط یک خط زیر هر سؤال؛ ساده و مینیمال' },
  { value: 'box', label: 'کادری', hint: 'هر پاسخ داخل یک کادر با گوشه‌های گرد' },
]

export const formDef = (type) => FORM_ELEMENTS.find((e) => e.type === type)
export const isQuestion = (type) => QUESTION_TYPES.includes(type)

const option = (label) => ({ id: uid('o'), label })

export function createFormElement(type) {
  if (type === 'cover' || type === 'image') {
    const el = createLandingElement(type)
    if (type === 'cover') el.props.repeat = false
    return el
  }
  const base = { label: '', placeholder: '', help: '', required: false }
  const props = {
    title: { text: 'عنوان بخش', sub: '', align: 'right', size: 22, color: '' },
    divider: { style: 'solid', color: '#cbd5e1', thickness: 1, space: 18 },
    short: { ...base, label: 'سؤال متنی کوتاه', placeholder: 'پاسخ خود را بنویسید', isName: false },
    long: { ...base, label: 'سؤال متنی بلند', placeholder: 'توضیحات خود را بنویسید', rows: 4 },
    choice: { ...base, label: 'سؤال چندگزینه‌ای', placeholder: 'انتخاب کنید', mode: 'radio', options: [option('گزینهٔ ۱'), option('گزینهٔ ۲'), option('گزینهٔ ۳')], correct: [], points: 1, penalty: 0 },
    rating: { ...base, label: 'به ما امتیاز دهید', max: 5, color: '#f59e0b' },
    phone: { ...base, label: 'شمارهٔ موبایل', placeholder: '09xxxxxxxxx' },
    date: { ...base, label: 'تاریخ', placeholder: '۱۴۰۵/۰۱/۰۱' },
    time: { ...base, label: 'ساعت', placeholder: '۰۹:۳۰' },
    file: { ...base, label: 'فایل خود را بارگذاری کنید', accept: ['image', 'pdf'], maxMb: 5, maxFiles: 1, resize: true },
    audio: { ...base, label: 'پیام صوتی', guideUrl: '', autoplay: false, record: true, maxSeconds: 120 },
    signature: { ...base, label: 'امضا', placeholder: 'اینجا امضا کنید', penColor: '#0f172a' },
    link: { text: 'مشاهدهٔ لینک', url: '', color: '', textColor: '#ffffff', radius: 12, align: 'center', newTab: true },
  }[type] || { ...base }
  return { id: uid('e'), type, props: clone(props) }
}

export const defaultNav = () => ({
  nextText: 'مرحلهٔ بعد',
  prevText: 'مرحلهٔ قبل',
  submitText: 'ارسال',
  color: '',
  textColor: '#ffffff',
  size: 'md',
  radius: 12,
  align: 'center',
})

export function createFormPage(index = 0) {
  return { id: uid('p'), title: `صفحهٔ ${(index + 1).toLocaleString('fa-IR')}`, nav: defaultNav(), elements: [] }
}

export function reidPage(page) {
  const copy = clone(page)
  copy.id = uid('p')
  copy.elements = (copy.elements || []).map((e) => {
    const el = { ...e, id: uid('e') }
    if (el.type === 'choice') {
      const map = {}
      el.props.options = (el.props.options || []).map((o) => { const id = uid('o'); map[o.id] = id; return { ...o, id } })
      el.props.correct = (el.props.correct || []).map((c) => map[c]).filter(Boolean)
    }
    return el
  })
  return copy
}

/**
 * حالت «رفتن خودکار به مرحلهٔ بعد»: هر صفحه دقیقاً یک سؤال. عنوان و عکسِ پیش از هر سؤال همراه همان سؤال می‌ماند
 * و چیزی که بعد از آخرین سؤال آمده در صفحهٔ آخر می‌ماند. اگر چیدمان از قبل درست باشد همان آرایه برمی‌گردد.
 * همین قاعده در سرور (FormPages::splitPages) هم اجرا می‌شود.
 */
export function splitPagesForAutoAdvance(pages = []) {
  const count = (pg) => (pg.elements || []).filter((e) => isQuestion(e.type)).length
  if (pages.every((pg) => count(pg) === 1)) return pages
  if (!pages.some((pg) => count(pg))) return pages
  const out = []
  let waiting = []
  for (const pg of pages) {
    let first = true
    const push = (elements) => {
      out.push({ ...pg, id: first ? pg.id : uid('p'), nav: { ...(pg.nav || {}) }, elements })
      first = false
    }
    let bucket = [...waiting]
    waiting = []
    for (const el of pg.elements || []) {
      bucket.push(el)
      if (isQuestion(el.type)) { push(bucket); bucket = [] }
    }
    if (!bucket.length) continue
    if (first) waiting = bucket // صفحهٔ بدون سؤال به سؤال بعدی می‌چسبد
    else out[out.length - 1].elements.push(...bucket)
  }
  if (waiting.length) out[out.length - 1].elements.push(...waiting)
  // نام‌های پیش‌فرض دوباره شماره می‌خورند؛ نامی که کاربر گذاشته می‌ماند.
  out.forEach((pg, i) => { if (/^صفحهٔ [۰-۹]+$/.test(pg.title || '')) pg.title = `صفحهٔ ${(i + 1).toLocaleString('fa-IR')}` })
  return out
}

/** المان‌هایی که با آیکن چشم موقتاً پنهان شده‌اند در فرم منتشرشده نمی‌آیند؛ صفحهٔ خالی‌شده هم رد می‌شود. */
export function publishedPages(pages = []) {
  const shown = pages.filter(Boolean).map((pg) => ({ ...pg, elements: (pg.elements || []).filter((e) => !e.props?.hidden) }))
  const filled = shown.filter((pg) => pg.elements.length)
  return filled.length ? filled : shown.slice(0, 1)
}

export function defaultFormSettings({ topic = '', description = '', audience = 'public', template = 'box' } = {}) {
  return {
    topic,
    description,
    audience,
    template,
    font: 'Vazir',
    textColor: '#1e293b',
    bgColor: '#f5f7fb',
    cardColor: '#ffffff',
    bgImage: '',
    bgOpacity: 35,
    accent: '#2563eb',
    inputBg: '#ffffff',
    inputBgOpacity: 100,
    inputBorder: '#cbd5e1',
    inputRadius: 12,
    afterSubmit: 'message',
    thankYou: 'پاسخ شما با موفقیت ثبت شد. از همراهی شما سپاسگزاریم.',
    redirectUrl: '',
    autoAdvance: false,
    quiz: false,
    quizReveal: false,
    autosave: true,
  }
}

export function emptyFormContent() {
  const page = createFormPage(0)
  const title = createFormElement('title')
  page.elements.push(title)
  return { pages: [page] }
}

/** رنگ hex + درصد شفافیت → rgba */
export function withAlpha(hex, percent = 100) {
  const h = String(hex || '').replace('#', '')
  if (!/^[0-9a-f]{6}$/i.test(h)) return hex || 'transparent'
  const n = parseInt(h, 16)
  return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${Math.max(0, Math.min(100, Number(percent ?? 100))) / 100})`
}

export function formVars(settings = {}) {
  const accent = settings.accent || '#2563eb'
  return {
    '--f-accent': accent,
    '--f-card': withAlpha(settings.cardColor || '#ffffff', settings.bgImage ? 88 : 100),
    '--f-text': settings.textColor || '#1e293b',
    '--f-input-bg': withAlpha(settings.inputBg || '#ffffff', settings.inputBgOpacity ?? 100),
    '--f-input-border': settings.inputBorder || '#cbd5e1',
    '--f-radius': `${Number(settings.inputRadius ?? 12)}px`,
    fontFamily: `${settings.font || 'Vazir'}, Vazir, sans-serif`,
    color: settings.textColor || '#1e293b',
  }
}

export const LEVELS = [
  { value: 'none', label: 'بدون دسترسی' },
  { value: 'fill', label: 'فقط تکمیل' },
  { value: 'view', label: 'مشاهده' },
  { value: 'edit', label: 'ویرایش' },
]
