import axios from 'axios'
import Swal from 'sweetalert2'

// آستانهٔ «کیفیت/حجم بالا» برای عکس‌ها؛ بالاتر از این، با تأیید کاربر سبک می‌شود.
const IMAGE_SOFT_BYTES = 900 * 1024
const IMAGE_MAX_SIDE = 1920
const VIDEO_SOFT_BYTES = 25 * 1024 * 1024
const AUDIO_SOFT_BYTES = 6 * 1024 * 1024

const mb = (bytes) => (bytes / 1024 / 1024).toLocaleString('fa-IR', { maximumFractionDigits: 1 })

const swalBase = {
  confirmButtonColor: '#2563eb',
  cancelButtonColor: '#94a3b8',
  customClass: { popup: 'lp-swal' },
}

function loadImage(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => resolve({ img, url })
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('image')) }
    img.src = url
  })
}

/** کوچک‌کردن عکس در مرورگر به WebP (یا JPEG) با بیشترین ضلع ۱۹۲۰ پیکسل. */
async function compressImage(file, maxSide = IMAGE_MAX_SIDE, quality = 0.82) {
  const { img, url } = await loadImage(file)
  try {
    const scale = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight))
    const width = Math.round(img.naturalWidth * scale)
    const height = Math.round(img.naturalHeight * scale)
    const canvas = document.createElement('canvas')
    canvas.width = width
    canvas.height = height
    canvas.getContext('2d').drawImage(img, 0, 0, width, height)
    const type = 'image/webp'
    let blob = await new Promise((res) => canvas.toBlob(res, type, quality))
    if (!blob || blob.type !== type) blob = await new Promise((res) => canvas.toBlob(res, 'image/jpeg', quality))
    if (!blob || blob.size >= file.size) return file
    const ext = blob.type === 'image/webp' ? 'webp' : 'jpg'
    return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.' + ext, { type: blob.type })
  } finally {
    URL.revokeObjectURL(url)
  }
}

/**
 * انتخاب فایل از دستگاه.
 * accept مثل 'image/*'
 */
export function pickFile(accept) {
  return new Promise((resolve) => {
    const input = document.createElement('input')
    input.type = 'file'
    input.accept = accept
    input.style.display = 'none'
    input.addEventListener('change', () => {
      resolve(input.files?.[0] || null)
      input.remove()
    })
    document.body.appendChild(input)
    input.click()
  })
}

/** اگر عکس سنگین است، از کاربر می‌پرسد و با تأیید سبک می‌کند. */
export async function prepareImage(file) {
  if (!file || !file.type.startsWith('image/') || file.type === 'image/gif') return file
  let dims = null
  try {
    const { img, url } = await loadImage(file)
    dims = { w: img.naturalWidth, h: img.naturalHeight }
    URL.revokeObjectURL(url)
  } catch {
    return file // HEIC و فرمت‌های ناشناخته را سرور رد یا تبدیل می‌کند
  }
  const heavy = file.size > IMAGE_SOFT_BYTES || Math.max(dims.w, dims.h) > IMAGE_MAX_SIDE
  if (!heavy) return file

  const result = await Swal.fire({
    ...swalBase,
    icon: 'info',
    title: 'کیفیت عکس بالاست',
    html: `حجم این عکس <b>${mb(file.size)} مگابایت</b> و ابعادش ${dims.w.toLocaleString('fa-IR')}×${dims.h.toLocaleString('fa-IR')} است.<br>برای باز شدن سریع صفحه در موبایل، کیفیت بهینه شود؟`,
    showCancelButton: true,
    confirmButtonText: 'بله، بهینه کن',
    cancelButtonText: 'همین فایل',
    reverseButtons: true,
  })
  if (!result.isConfirmed) return file
  try {
    return await compressImage(file)
  } catch {
    return file
  }
}

async function warnHeavy(file, kind) {
  const soft = kind === 'video' ? VIDEO_SOFT_BYTES : AUDIO_SOFT_BYTES
  if (file.size <= soft) return true
  const result = await Swal.fire({
    ...swalBase,
    icon: 'warning',
    title: kind === 'video' ? 'ویدیو حجیم است' : 'فایل صوتی حجیم است',
    html: `حجم فایل <b>${mb(file.size)} مگابایت</b> است و صفحه در اینترنت موبایل کند باز می‌شود.<br>پیشنهاد: فایل را فشرده کنید${kind === 'video' ? ' یا لینک آپارات بگذارید' : ''}.`,
    showCancelButton: true,
    confirmButtonText: 'با همین فایل ادامه بده',
    cancelButtonText: 'انصراف',
    reverseButtons: true,
  })
  return result.isConfirmed
}

/**
 * انتخاب + بهینه‌سازی + آپلود. خروجی: { url, path } یا null.
 * onProgress(0..100)
 */
export async function pickAndUpload(pageId, kind, onProgress = () => {}) {
  const accept = { image: 'image/*', video: 'video/mp4,video/webm,video/quicktime', audio: 'audio/*' }[kind]
  let file = await pickFile(accept)
  if (!file) return null
  return uploadFile(pageId, kind, file, onProgress)
}

export async function uploadFile(pageId, kind, file, onProgress = () => {}, { prepared = false } = {}) {
  if (kind === 'image') file = prepared ? file : await prepareImage(file)
  else if (!(await warnHeavy(file, kind))) return null

  const form = new FormData()
  form.append('file', file)
  form.append('kind', kind)
  try {
    const { data } = await axios.post(`/api/landing-pages/${pageId}/media`, form, {
      onUploadProgress: (e) => e.total && onProgress(Math.round((e.loaded * 100) / e.total)),
    })
    return data
  } catch (error) {
    const message = error.response?.data?.errors?.file?.[0] || error.response?.data?.message || 'آپلود انجام نشد.'
    Swal.fire({ ...swalBase, icon: 'error', title: 'خطا در آپلود', text: message, confirmButtonText: 'باشه' })
    return null
  } finally {
    onProgress(0)
  }
}

/** فشرده‌سازی عکس فرم مشتری با همان compressImage لندینگ؛ HEIC را سرور تبدیل می‌کند. */
export async function compressLeadPhoto(file) {
  if (!file) return file
  const heic = /\.(heic|heif)$/i.test(file.name || '') || /image\/hei[cf]/i.test(file.type || '')
  if (heic) return file
  try {
    return await compressImage(file, 1600, 0.8)
  } catch {
    return file
  }
}

export { compressImage }
