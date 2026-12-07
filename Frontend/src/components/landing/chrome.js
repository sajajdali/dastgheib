import './chrome.css'

// منو و دکمه‌های شناور برنامه z-index بسیار بالایی دارند؛ هنگام باز بودن ویرایشگر یا پنجره‌های لندینگ
// موقتاً پنهان می‌شوند. شمارنده برای حالتی است که چند پنجره هم‌زمان باز باشند.
let open = 0

export function hideAppChrome() {
  open += 1
  document.documentElement.classList.add('lp-editor-open')
}

export function showAppChrome() {
  open = Math.max(0, open - 1)
  if (!open) document.documentElement.classList.remove('lp-editor-open')
}
