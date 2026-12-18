<template>
  <div class="frs" dir="rtl">
    <div class="frs-head">
      <div class="frs-seg" role="tablist">
        <button type="button" :class="{ on: view === 'people' }" @click="view = 'people'"><LIcon name="users" :size="15" /> هر پاسخ‌دهنده</button>
        <button type="button" :class="{ on: view === 'summary' }" @click="view = 'summary'"><LIcon name="chart" :size="15" /> خلاصهٔ پاسخ‌ها</button>
        <button v-if="data.quiz" type="button" :class="{ on: view === 'quiz' }" @click="view = 'quiz'"><LIcon name="trophy" :size="15" /> جدول امتیاز</button>
      </div>
      <span class="frs-count">{{ fa(rows.length) }} پاسخ</span>
      <button type="button" class="frs-ib" title="بارگذاری دوباره" aria-label="بارگذاری دوباره" @click="load"><LIcon name="clock" :size="17" /></button>
    </div>

    <div v-if="loading" class="frs-empty">در حال بارگذاری…</div>
    <div v-else-if="error" class="frs-empty err">{{ error }}</div>
    <div v-else-if="!rows.length" class="frs-empty">هنوز پاسخی ثبت نشده است.</div>

    <!-- هر پاسخ‌دهنده -->
    <template v-else-if="view === 'people'">
      <div class="frs-search"><LIcon name="search" :size="16" /><input v-model.trim="q" type="search" placeholder="جست‌وجوی نام یا شماره"></div>
      <div class="frs-table-wrap">
        <table class="frs-table">
          <thead><tr><th>تاریخ</th><th>ساعت</th><th>نام</th><th>شماره</th><th v-if="data.quiz">امتیاز</th></tr></thead>
          <tbody>
            <tr v-for="r in filtered" :key="r.id" :class="{ on: open && open.id === r.id }" @click="open = r">
              <td>{{ date(r.created_at) }}</td>
              <td>{{ time(r.created_at) }}</td>
              <td><span class="frs-who"><img v-if="r.avatar" :src="r.avatar" alt=""><i v-else>{{ (r.name || '؟').slice(0, 1) }}</i>{{ r.name || 'بدون نام' }}</span></td>
              <td dir="ltr" class="num">{{ r.phone || '—' }}</td>
              <td v-if="data.quiz" class="num"><b v-if="r.max_score">{{ fa(r.score) }} / {{ fa(r.max_score) }}</b><span v-else>—</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- خلاصه -->
    <div v-else-if="view === 'summary'" class="frs-sum">
      <article v-for="(q, i) in summary" :key="q.id" class="frs-card">
        <header><b>{{ fa(i + 1) }}. {{ q.label || 'بدون عنوان' }}</b><small>{{ fa(q.answered) }} نفر پاسخ داده‌اند</small></header>
        <template v-if="q.type === 'choice'">
          <p v-if="q.mode === 'checkbox'" class="frs-sub">{{ fa(q.answered) }} پاسخ‌دهنده — {{ fa(q.selections) }} انتخاب در مجموع</p>
          <div v-for="o in q.options" :key="o.id" class="frs-bar" :class="{ good: q.correct.includes(o.id) }">
            <span class="frs-bar__lbl">{{ o.label }} <em v-if="q.correct.includes(o.id)">درست</em></span>
            <span class="frs-bar__track"><i :style="{ width: `${pct(o.count, q.answered)}%` }"></i></span>
            <span class="frs-bar__n">{{ fa(o.count) }} <small>({{ fa(pct(o.count, q.answered)) }}٪)</small></span>
          </div>
        </template>
        <template v-else-if="q.type === 'rating'">
          <p class="frs-sub">میانگین: <b>{{ fa(q.avg) }}</b> از {{ fa(q.max) }}</p>
          <div v-for="o in q.dist" :key="o.n" class="frs-bar">
            <span class="frs-bar__lbl">{{ fa(o.n) }} ستاره</span>
            <span class="frs-bar__track"><i :style="{ width: `${pct(o.count, q.answered)}%` }"></i></span>
            <span class="frs-bar__n">{{ fa(o.count) }}</span>
          </div>
        </template>
        <template v-else-if="['file', 'audio', 'signature'].includes(q.type)">
          <ul class="frs-vals">
            <li v-for="(v, k) in q.values" :key="k"><a :href="v.url" target="_blank" rel="noopener">{{ v.name || 'فایل' }}</a> <small>— {{ v.who }}</small></li>
          </ul>
        </template>
        <ul v-else class="frs-vals">
          <li v-for="(v, k) in q.values" :key="k"><span>{{ v.text }}</span> <small>— {{ v.who }}</small></li>
        </ul>
      </article>
    </div>

    <!-- جدول امتیاز -->
    <div v-else-if="view === 'quiz'" class="frs-table-wrap">
      <table class="frs-table">
        <thead><tr><th>رتبه</th><th>{{ data.internal ? 'کارمند' : 'پاسخ‌دهنده' }}</th><th>امتیاز</th><th>از</th><th>درصد</th><th>تاریخ</th></tr></thead>
        <tbody>
          <tr v-for="(r, i) in ranked" :key="r.id" @click="open = r">
            <td class="num">{{ fa(i + 1) }}</td>
            <td><span class="frs-who"><img v-if="r.avatar" :src="r.avatar" alt=""><i v-else>{{ (r.name || '؟').slice(0, 1) }}</i>{{ r.name || 'بدون نام' }}</span></td>
            <td class="num"><b :class="{ neg: r.score < 0 }">{{ fa(r.score) }}</b></td>
            <td class="num">{{ fa(r.max_score) }}</td>
            <td class="num">{{ fa(pct(r.score, r.max_score)) }}٪</td>
            <td>{{ date(r.created_at) }}</td>
          </tr>
        </tbody>
      </table>
      <p class="frs-note">امتیازها به حساب هر کارمند متصل است و در مرحلهٔ بعد به «حقوق و تسویه» (پاداش) وصل می‌شود.</p>
    </div>

    <!-- جزئیات یک پاسخ -->
    <Teleport to="body">
      <div v-if="open" class="frs-drawer" dir="rtl" @click.self="open = null">
        <section class="frs-panel" :class="{ dark }">
          <header>
            <div>
              <b>{{ open.name || 'بدون نام' }}</b>
              <small>{{ date(open.created_at) }} — {{ time(open.created_at) }} <span v-if="open.phone" dir="ltr">· {{ open.phone }}</span></small>
            </div>
            <div v-if="open.max_score" class="frs-total">{{ fa(open.score) }} <small>از {{ fa(open.max_score) }}</small></div>
            <button type="button" class="frs-ib" aria-label="بستن" @click="open = null"><LIcon name="close" :size="18" /></button>
          </header>
          <div class="frs-answers">
            <div v-for="q in data.questions" :key="q.id" class="frs-ans" :class="ansClass(open.answers[q.id])">
              <div class="frs-ans__q">
                <span>{{ q.label || 'بدون عنوان' }}</span>
                <em v-if="open.answers[q.id] && 'points' in open.answers[q.id]">{{ open.answers[q.id].points > 0 ? '+' : '' }}{{ fa(open.answers[q.id].points) }}</em>
              </div>
              <div class="frs-ans__a">
                <template v-if="!open.answers[q.id] || isBlank(open.answers[q.id])"><span class="muted">بدون پاسخ</span></template>
                <template v-else-if="open.answers[q.id].type === 'choice'">
                  <span v-for="(l, k) in open.answers[q.id].labels" :key="k" class="chip">{{ l }}</span>
                  <small v-if="open.answers[q.id].is_correct === false" class="right">پاسخ درست: {{ correctLabels(open.answers[q.id]) }}</small>
                </template>
                <template v-else-if="open.answers[q.id].type === 'rating'">
                  <span class="stars">{{ '★'.repeat(open.answers[q.id].value) }}<i>{{ '★'.repeat(Math.max(0, (open.answers[q.id].max || 5) - open.answers[q.id].value)) }}</i></span>
                </template>
                <template v-else-if="open.answers[q.id].files">
                  <template v-for="(f, k) in open.answers[q.id].files" :key="k">
                    <img v-if="(f.mime || '').startsWith('image/')" :src="f.url" class="img" :class="{ sign: open.answers[q.id].type === 'signature' }" alt="" @click="openUrl(f.url)">
                    <audio v-else-if="(f.mime || '').startsWith('audio/') || open.answers[q.id].type === 'audio'" :src="f.url" controls preload="none"></audio>
                    <a v-else :href="f.url" target="_blank" rel="noopener" class="file"><LIcon name="download" :size="15" /> {{ f.name || 'دانلود فایل' }}</a>
                  </template>
                </template>
                <span v-else class="txt" :dir="open.answers[q.id].type === 'phone' ? 'ltr' : undefined">{{ open.answers[q.id].value }}</span>
              </div>
            </div>
          </div>
          <footer v-if="data.can_delete">
            <button type="button" class="frs-del" @click="remove(open)"><LIcon name="trash" :size="15" /> حذف این پاسخ</button>
          </footer>
        </section>
      </div>
    </Teleport>
  </div>
</template>

<script>
import axios from 'axios'
import Swal from 'sweetalert2'
import LIcon from '../LIcon.vue'

export default {
  name: 'FormResponses',
  components: { LIcon },
  props: { page: { type: Object, required: true }, dark: Boolean },
  data: () => ({ loading: true, error: '', data: { responses: [], questions: [] }, view: 'people', open: null, q: '' }),
  computed: {
    rows() { return this.data.responses || [] },
    filtered() {
      if (!this.q) return this.rows
      const term = this.q.toLowerCase()
      return this.rows.filter((r) => String(r.name || '').toLowerCase().includes(term) || String(r.phone || '').includes(term))
    },
    ranked() { return this.rows.filter((r) => r.max_score).slice().sort((a, b) => b.score - a.score) },
    summary() {
      return (this.data.questions || []).map((q) => {
        const answers = this.rows.map((r) => ({ a: r.answers?.[q.id], who: r.name || r.phone || 'بدون نام' })).filter((x) => x.a && !this.isBlank(x.a))
        const out = { ...q, correct: Array.isArray(q.correct) ? q.correct : [], answered: answers.length }
        if (q.type === 'choice') {
          const counts = {}
          let selections = 0
          answers.forEach(({ a }) => (a.value || []).forEach((id) => { counts[id] = (counts[id] || 0) + 1; selections += 1 }))
          out.options = (q.options || []).map((o) => ({ ...o, count: counts[o.id] || 0 }))
          out.selections = selections
        } else if (q.type === 'rating') {
          const max = Number(q.max || 5)
          const sum = answers.reduce((s, { a }) => s + Number(a.value || 0), 0)
          out.avg = answers.length ? Math.round((sum / answers.length) * 10) / 10 : 0
          out.max = max
          out.dist = Array.from({ length: max }, (_, i) => max - i).map((n) => ({ n, count: answers.filter(({ a }) => Number(a.value) === n).length }))
        } else if (['file', 'audio', 'signature'].includes(q.type)) {
          out.values = answers.flatMap(({ a, who }) => (a.files || []).map((f) => ({ ...f, who })))
        } else {
          out.values = answers.map(({ a, who }) => ({ text: a.value, who }))
        }
        return out
      })
    },
  },
  mounted() { this.load() },
  methods: {
    fa(v) { return Number(v || 0).toLocaleString('fa-IR', { maximumFractionDigits: 2 }) },
    openUrl(url) { window.open(url, '_blank', 'noopener') },
    pct(n, total) { return total ? Math.round((Number(n) * 100) / Number(total)) : 0 },
    date(iso) { return iso ? new Date(iso).toLocaleDateString('fa-IR') : '' },
    time(iso) { return iso ? new Date(iso).toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' }) : '' },
    isBlank(a) {
      if (a.files) return !a.files.length
      if (Array.isArray(a.value)) return !a.value.length
      return a.value === null || a.value === undefined || a.value === ''
    },
    ansClass(a) {
      if (!a || !('is_correct' in a)) return ''
      return a.is_correct === true ? 'good' : a.is_correct === false ? 'bad' : 'skip'
    },
    correctLabels(a) {
      return (a.options || []).filter((o) => (a.correct || []).includes(o.id)).map((o) => o.label).join('، ')
    },
    async load() {
      this.loading = true
      this.error = ''
      try {
        const { data } = await axios.get(`/api/landing-pages/${this.page.id}/responses`)
        this.data = data
      } catch (e) {
        this.error = e.response?.data?.message || 'پاسخ‌ها بارگذاری نشد.'
      } finally {
        this.loading = false
      }
    },
    async remove(r) {
      const res = await Swal.fire({ icon: 'warning', title: 'حذف پاسخ', text: 'این پاسخ و فایل‌هایش برای همیشه حذف می‌شود.', showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'انصراف', confirmButtonColor: '#dc2626', reverseButtons: true })
      if (!res.isConfirmed) return
      try {
        await axios.delete(`/api/landing-pages/${this.page.id}/responses/${r.id}`)
        this.data.responses = this.rows.filter((x) => x.id !== r.id)
        this.open = null
      } catch (e) {
        Swal.fire({ icon: 'error', text: e.response?.data?.message || 'حذف انجام نشد.', confirmButtonText: 'باشه' })
      }
    },
  },
}
</script>

<style scoped>
.frs { flex: 1; min-height: 0; overflow-y: auto; padding: 16px; display: grid; align-content: start; gap: 12px; max-width: 1000px; width: 100%; margin: 0 auto; box-sizing: border-box; }
.frs-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.frs-seg { display: flex; gap: 2px; padding: 3px; border-radius: 12px; background: var(--soft, #f1f5f9); }
.frs-seg button { display: inline-flex; align-items: center; gap: 5px; height: 34px; padding: 0 12px; border: 0; border-radius: 9px; background: transparent; color: var(--muted, #64748b); font: inherit; font-size: 12.5px; font-weight: 700; cursor: pointer; }
.frs-seg button.on { background: var(--card, #fff); color: #2563eb; box-shadow: 0 1px 4px rgba(15,23,42,.1); }
.frs-count { margin-inline-start: auto; font-size: 12.5px; color: var(--muted, #64748b); }
.frs-ib { width: 36px; height: 36px; border: 1px solid var(--border, #e5e9f0); border-radius: 11px; background: var(--card, #fff); color: var(--muted, #64748b); display: grid; place-items: center; cursor: pointer; }
.frs-empty { padding: 40px 12px; text-align: center; color: var(--muted, #64748b); border: 1px dashed var(--border, #e5e9f0); border-radius: 18px; background: var(--card, #fff); }
.frs-empty.err { color: #dc2626; }
.frs-search { display: flex; align-items: center; gap: 6px; padding: 0 12px; border: 1px solid var(--border, #e5e9f0); border-radius: 12px; background: var(--card, #fff); color: var(--muted, #64748b); }
.frs-search input { flex: 1; height: 40px; border: 0; background: transparent; font: inherit; color: var(--text, #0f172a); outline: none; }
.frs-table-wrap { overflow-x: auto; border-radius: 16px; border: 1px solid var(--border, #e5e9f0); background: var(--card, #fff); }
.frs-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.frs-table th { position: sticky; top: 0; text-align: right; padding: 10px 12px; font-size: 12px; color: var(--muted, #64748b); background: var(--soft, #f8fafc); white-space: nowrap; }
.frs-table td { padding: 10px 12px; border-top: 1px solid var(--border, #eef2f7); white-space: nowrap; }
.frs-table tbody tr { cursor: pointer; }
.frs-table tbody tr:hover, .frs-table tbody tr.on { background: #eff6ff; }
.frs-table .num { font-variant-numeric: tabular-nums; }
.frs-table .neg { color: #dc2626; }
.frs-who { display: inline-flex; align-items: center; gap: 7px; }
.frs-who img, .frs-who i { width: 26px; height: 26px; border-radius: 50%; object-fit: cover; }
.frs-who i { display: grid; place-items: center; font-style: normal; font-size: 12px; font-weight: 800; background: #e0e7ff; color: #4338ca; }
.frs-note { margin: 0; padding: 10px 12px; font-size: 12px; color: var(--muted, #64748b); }

.frs-sum { display: grid; gap: 12px; }
.frs-card { display: grid; gap: 8px; padding: 14px; border-radius: 16px; border: 1px solid var(--border, #e5e9f0); background: var(--card, #fff); }
.frs-card header { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px; }
.frs-card header b { font-size: 14px; }
.frs-card header small, .frs-sub { font-size: 12px; color: var(--muted, #64748b); margin: 0; }
.frs-bar { display: grid; grid-template-columns: minmax(90px, 1.2fr) 2fr auto; align-items: center; gap: 10px; font-size: 12.5px; }
.frs-bar__lbl em { font-style: normal; font-size: 10.5px; color: #16a34a; font-weight: 800; }
.frs-bar__track { height: 9px; border-radius: 99px; background: var(--soft, #f1f5f9); overflow: hidden; }
.frs-bar__track i { display: block; height: 100%; border-radius: 99px; background: #2563eb; }
.frs-bar.good .frs-bar__track i { background: #16a34a; }
.frs-bar__n small { color: var(--muted, #64748b); }
.frs-vals { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; max-height: 260px; overflow-y: auto; font-size: 13px; }
.frs-vals li { padding: 6px 9px; border-radius: 9px; background: var(--soft, #f8fafc); white-space: pre-line; }
.frs-vals small { color: var(--muted, #94a3b8); }

.frs-drawer { position: fixed; inset: 0; z-index: 10040; background: rgba(15,23,42,.45); display: flex; justify-content: flex-start; font-family: Vazir, sans-serif; }
.frs-panel { width: min(520px, 100%); height: 100%; overflow-y: auto; background: #fff; color: #0f172a; display: flex; flex-direction: column; box-shadow: 10px 0 40px rgba(0,0,0,.2); }
.frs-panel.dark { background: #1a1c22; color: #e8eaed; }
.frs-panel header { position: sticky; top: 0; z-index: 2; display: flex; align-items: center; gap: 10px; padding: 14px 16px; border-bottom: 1px solid #eef2f7; background: inherit; }
.frs-panel header > div:first-child { flex: 1; display: grid; }
.frs-panel header small { font-size: 12px; color: #64748b; }
.frs-total { padding: 6px 12px; border-radius: 12px; background: #f5f3ff; color: #5b21b6; font-weight: 900; font-size: 18px; }
.frs-total small { font-size: 11px; font-weight: 600; }
.frs-answers { display: grid; gap: 10px; padding: 14px 16px; }
.frs-ans { display: grid; gap: 6px; padding: 10px 12px; border-radius: 12px; border: 1px solid #eef2f7; }
.frs-ans.good { border-color: #86efac; background: #f0fdf4; }
.frs-ans.bad { border-color: #fca5a5; background: #fef2f2; }
.frs-ans.skip { border-style: dashed; }
.frs-ans__q { display: flex; justify-content: space-between; gap: 8px; font-size: 12.5px; color: #64748b; font-weight: 700; }
.frs-ans__q em { font-style: normal; font-weight: 900; color: #16a34a; }
.frs-ans.bad .frs-ans__q em { color: #dc2626; }
.frs-ans__a { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 14px; }
.frs-ans__a .muted { color: #94a3b8; font-size: 12.5px; }
.frs-ans__a .chip { padding: 3px 10px; border-radius: 99px; background: #e0e7ff; color: #3730a3; font-size: 12.5px; font-weight: 700; }
.frs-ans.good .chip { background: #dcfce7; color: #166534; }
.frs-ans.bad .chip { background: #fee2e2; color: #991b1b; }
.frs-ans__a .right { width: 100%; color: #16a34a; font-size: 12px; }
.frs-ans__a .txt { white-space: pre-line; line-height: 1.9; }
.frs-ans__a .stars { color: #f59e0b; letter-spacing: 2px; }
.frs-ans__a .stars i { color: #e2e8f0; font-style: normal; }
.frs-ans__a .img { max-width: 100%; max-height: 220px; border-radius: 10px; cursor: zoom-in; border: 1px solid #e2e8f0; }
.frs-ans__a .img.sign { background: #fff; max-height: 140px; }
.frs-ans__a audio { width: 100%; }
.frs-ans__a .file { display: inline-flex; align-items: center; gap: 5px; padding: 6px 11px; border-radius: 10px; background: #eff6ff; color: #1d4ed8; text-decoration: none; font-size: 12.5px; font-weight: 700; }
.frs-panel footer { margin-top: auto; padding: 12px 16px; border-top: 1px solid #eef2f7; }
.frs-del { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #fecaca; border-radius: 11px; padding: 8px 14px; background: #fff; color: #dc2626; font: inherit; font-size: 12.5px; font-weight: 700; cursor: pointer; }
</style>
