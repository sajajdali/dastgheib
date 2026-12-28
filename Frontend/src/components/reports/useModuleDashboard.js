import { onBeforeUnmount, ref, watch } from 'vue'
import axios from 'axios'

/** دریافت دادهٔ یک داشبورد ماژول برای بازهٔ صفحهٔ گزارشات؛ پاسخ بازهٔ قبلی نادیده گرفته می‌شود. */
export function useModuleDashboard(url, props) {
  const data = ref(null)
  const error = ref('')
  const loading = ref(false)
  let current = 0

  async function load() {
    const id = ++current
    loading.value = true
    error.value = ''
    try {
      const response = await axios.get(url, { params: { from: props.from, to: props.to } })
      if (id === current) data.value = response.data
    } catch (e) {
      if (id !== current) return
      data.value = null
      error.value = e.response?.data?.message || 'اطلاعات این داشبورد دریافت نشد.'
    } finally {
      if (id === current) loading.value = false
    }
  }

  watch(() => [props.from, props.to], load, { immediate: true })
  onBeforeUnmount(() => { current++ })

  return { data, error, loading, load }
}
