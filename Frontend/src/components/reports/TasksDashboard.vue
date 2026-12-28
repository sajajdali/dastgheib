<template>
  <div class="mdb" :aria-busy="loading">
    <p v-if="error" class="mdb-note mdb-error" role="alert">{{ error }} <button type="button" @click="load">تلاش دوباره</button></p>
    <p v-else-if="!data" class="mdb-note" role="status">در حال دریافت گزارش تسک‌ها…</p>
    <p v-else-if="!data.summary.all" class="mdb-note">در این بازه وظیفه‌ای ثبت نشده است.</p>
    <template v-else>
      <div class="mdb-tiles">
        <div v-for="card in cards" :key="card.label"><span>{{ card.label }}</span><b>{{ card.value }}</b></div>
        <div v-if="data.best_performer"><span>بهترین عملکرد</span><b class="name">{{ data.best_performer.staff.name }}</b><small>{{ fa(data.best_performer.percent_done) }}٪ انجام</small></div>
      </div>

      <div class="mdb-cols">
        <section>
          <h3>وضعیت وظایف</h3>
          <ul class="mdb-list">
            <li v-for="row in data.status_chart" :key="String(row.status_id)" class="mdb-bar">
              <span>{{ row.title }}</span>
              <span class="mdb-track"><i :style="{ width: `${row.count * 100 / maxStatus}%`, background: color(row.color).c }"></i></span>
              <b>{{ fa(row.count) }}</b>
            </li>
          </ul>
        </section>
        <section>
          <h3>عملکرد پرسنل</h3>
          <ul v-if="data.per_staff.length" class="mdb-list">
            <li v-for="row in data.per_staff" :key="row.staff.id">
              <div class="mdb-bar">
                <b>{{ row.staff.name }}</b>
                <span class="mdb-track"><i :style="{ width: `${row.percent_done}%` }"></i></span>
                <b>{{ fa(row.percent_done) }}٪</b>
              </div>
              <small>{{ fa(row.total) }} وظیفه · {{ fa(row.done) }} انجام‌شده · {{ fa(row.not_done) }} انجام‌نشده · {{ fa(row.overdue) }} عقب‌افتاده</small>
            </li>
          </ul>
          <small v-else>برای وظایف این بازه مسئولی ثبت نشده است.</small>
        </section>
      </div>

      <section v-if="data.overdue_tasks.length">
        <h3>وظایف عقب‌افتاده</h3>
        <ul class="mdb-list">
          <li v-for="task in data.overdue_tasks" :key="task.id"><b>{{ task.title }}</b><small>{{ names(task) }} · مهلت {{ deadline(task) }}</small></li>
        </ul>
      </section>

      <section>
        <h3>فهرست وظایف <small v-if="data.tasks.length < data.summary.all" class="mdb-pill">{{ fa(data.tasks.length) }} مورد آخر از {{ fa(data.summary.all) }}</small></h3>
        <div class="mdb-table" tabindex="0" role="region" aria-label="فهرست وظایف">
          <table>
            <thead><tr><th>عنوان</th><th>مسئولان</th><th>اولویت</th><th>تاریخ</th><th>مهلت</th><th>وضعیت</th><th>پیشرفت</th></tr></thead>
            <tbody>
              <tr v-for="task in data.tasks" :key="task.id">
                <td class="wrap">{{ task.title }}</td>
                <td>{{ names(task) }}</td>
                <td>{{ PRIORITIES[task.priority] || task.priority }}</td>
                <td>{{ day(task.task_date) }}</td>
                <td>{{ deadline(task) }}</td>
                <td><span class="mdb-pill" :style="task.status && { background: color(task.status.color).c, color: color(task.status.color).fg }">{{ task.status?.title || 'بدون وضعیت' }}</span></td>
                <td>{{ fa(task.progress || 0) }}٪</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { PALETTE } from '../staff-tasks/useStaffTasks'
import { fa, isoToJdn, d2j, MONTHS } from '../staff-tasks/jalali'
import { useModuleDashboard } from './useModuleDashboard'
import './moduleDashboards.css'

const props = defineProps({ from: { type: String, required: true }, to: { type: String, required: true } })
const { data, error, loading, load } = useModuleDashboard('/api/reports/modules/tasks', props)
defineExpose({ load })

const PRIORITIES = { low: 'کم', normal: 'عادی', high: 'زیاد', urgent: 'فوری' }
const cards = computed(() => {
  const s = data.value.summary
  return [
    { label: 'همه وظایف', value: fa(s.all) },
    { label: 'وظایف من', value: fa(s.mine) },
    { label: 'واگذارشده توسط من', value: fa(s.assigned_by_me) },
    { label: 'در حال انجام', value: fa(s.in_progress) },
    { label: 'انجام‌شده', value: fa(s.done) },
    { label: 'انجام‌نشده', value: fa(s.not_done) },
    { label: 'عقب‌افتاده', value: fa(s.overdue) },
    { label: 'درصد انجام', value: `${fa(s.percent_done)}٪` },
  ]
})
const maxStatus = computed(() => Math.max(1, ...data.value.status_chart.map((row) => row.count)))
const color = (index) => PALETTE[index] || PALETTE[7]
const names = (task) => task.assignees.map((person) => person.name).join('، ') || 'بدون مسئول'

function day(iso) {
  if (!iso) return '—'
  const [year, month, date] = d2j(isoToJdn(iso))
  return `${fa(date)} ${MONTHS[month - 1]} ${fa(year)}`
}
const deadline = (task) => task.expiry.enabled ? `${day(task.expiry.date)} ${fa(task.expiry.time || '')}`.trim() : '—'
</script>
