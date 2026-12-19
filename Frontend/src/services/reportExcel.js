import axios from 'axios'

/** دانلود خروجی اکسل از سرور؛ خطای سرور (که به شکل blob می‌آید) به پیام قابل‌خواندن تبدیل می‌شود. */
export async function downloadReportExcel(url, params, name) {
  try {
    const { data } = await axios.get(url, { params, responseType: 'blob' })
    const href = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = href
    link.download = `${String(name).replace(/[\\/:*?"<>|]+/g, '-')}.xlsx`
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(href), 1000)
  } catch (error) {
    let message = ''
    if (error.response?.status === 403) message = 'شما دسترسی خروجی اکسل داشبوردها را ندارید.'
    else {
      try { message = JSON.parse(await error.response.data.text()).message } catch { /* پاسخ JSON نبود */ }
    }
    throw new Error(message || 'دریافت خروجی اکسل انجام نشد.')
  }
}
