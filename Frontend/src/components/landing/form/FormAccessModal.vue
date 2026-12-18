<template>
  <Teleport to="body">
    <div class="lmod" dir="rtl" @click.self="$emit('close')">
      <section class="lmod__panel" :class="{ dark }">
        <div class="lmod__head">
          <b>دسترسی «{{ page.title }}»</b>
          <button type="button" class="lmod__x" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>
        </div>
        <p class="lmod__f"><small>
          <b>مشاهده:</b> دیدن فرم و پاسخ‌ها — <b>ویرایش:</b> طراحی، تنظیمات و حذف پاسخ —
          <b>فقط تکمیل:</b> پر کردن فرم داخلی با حساب خود، بدون دیدن پاسخ دیگران.
          <template v-if="!internal"> (این فرم عمومی است؛ «فقط تکمیل» برای آن لازم نیست.)</template>
        </small></p>
        <div class="acc-search"><LIcon name="search" :size="16" /><input v-model.trim="q" type="search" placeholder="جست‌وجوی حساب"></div>
        <div v-if="loading" class="lmod__f"><small>در حال بارگذاری…</small></div>
        <ul v-else class="acc-list">
          <li v-for="u in filtered" :key="u.id">
            <span class="acc-who"><img v-if="u.avatar" :src="u.avatar" alt=""><i v-else>{{ (u.name || '؟').slice(0, 1) }}</i>{{ u.name }}</span>
            <em v-if="u.id === ownerId" class="acc-owner">سازنده</em>
            <select v-else v-model="access[u.id]" class="lmod__in acc-sel" :disabled="!canManage">
              <option v-for="l in levels" :key="l.value" :value="l.value">{{ l.label }}</option>
            </select>
          </li>
        </ul>
        <p v-if="error" class="lmod__err">{{ error }}</p>
        <div class="lmod__actions">
          <button type="button" class="lmod__btn" @click="$emit('close')">بستن</button>
          <button v-if="canManage" type="button" class="lmod__btn primary" :disabled="saving" @click="save">{{ saving ? 'ذخیره…' : 'ذخیرهٔ دسترسی‌ها' }}</button>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios'
import LIcon from '../LIcon.vue'
import '../modal.css'
import { LEVELS } from './formSchema'

export default {
  name: 'FormAccessModal',
  components: { LIcon },
  props: { page: { type: Object, required: true }, dark: Boolean },
  emits: ['close', 'saved'],
  data: () => ({ users: [], access: {}, ownerId: null, loading: true, saving: false, error: '', q: '' }),
  computed: {
    internal() { return this.page.audience === 'internal' || this.page.settings?.audience === 'internal' },
    canManage() { return this.page.my_level === 'owner' },
    levels() { return this.internal ? LEVELS : LEVELS.filter((l) => l.value !== 'fill' || Object.values(this.access).includes('fill')) },
    filtered() {
      const term = this.q.toLowerCase()
      return this.users.filter((u) => !term || String(u.name || '').toLowerCase().includes(term))
    },
  },
  async mounted() {
    try {
      const [users, acc] = await Promise.all([axios.get('/api/landing-pages/form-users'), axios.get(`/api/landing-pages/${this.page.id}/access`)])
      this.users = users.data.users
      this.ownerId = acc.data.owner_id
      const map = {}
      this.users.forEach((u) => { map[u.id] = acc.data.access?.[u.id] || 'none' })
      this.access = map
    } catch (e) {
      this.error = e.response?.data?.message || 'فهرست حساب‌ها بارگذاری نشد.'
    } finally {
      this.loading = false
    }
  },
  methods: {
    async save() {
      this.saving = true
      this.error = ''
      try {
        await axios.put(`/api/landing-pages/${this.page.id}/access`, { access: this.access })
        this.$emit('saved')
        this.$emit('close')
      } catch (e) {
        this.error = e.response?.data?.message || 'ذخیره نشد.'
      } finally {
        this.saving = false
      }
    },
  },
}
</script>

<style scoped>
.acc-search { display: flex; align-items: center; gap: 6px; padding: 0 12px; border: 1px solid var(--border); border-radius: 12px; color: var(--muted); }
.acc-search input { flex: 1; height: 40px; border: 0; background: transparent; font: inherit; color: var(--text); outline: none; }
.acc-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; max-height: 50vh; overflow-y: auto; }
.acc-list li { display: flex; align-items: center; gap: 8px; padding: 6px 4px; border-bottom: 1px solid var(--border); }
.acc-who { flex: 1; min-width: 0; display: inline-flex; align-items: center; gap: 8px; font-size: 13.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.acc-who img, .acc-who i { width: 30px; height: 30px; flex: 0 0 30px; border-radius: 50%; object-fit: cover; }
.acc-who i { display: grid; place-items: center; font-style: normal; font-weight: 800; font-size: 13px; background: #e0e7ff; color: #4338ca; }
.acc-sel { width: 140px; padding: 7px 9px; font-size: 13px; }
.acc-owner { font-style: normal; font-size: 12px; font-weight: 800; color: #7c3aed; padding: 0 10px; }
</style>
