<template>
  <div class="menu" :class="{ 'menu-unpinned': currentPage === 'Vaghtdahi' }">
    <ul class="menu-items">
      <!-- چراغ اتصال اینترنت؛ پیش از «پرونده» -->
      <li
        class="connection-lamp"
        :class="`is-${connectionStatus}`"
        role="status"
        aria-live="polite"
        :title="`${connectionLabelText} — برای بررسی دوباره کلیک کنید`"
        @click="$emit('check-connection')"
      >
        <span class="connection-lamp-bulb" aria-hidden="true"><i></i></span>
        <span v-if="connectionStatus === 'offline' || connectionStatus === 'server'" class="connection-lamp-copy">
          <b>{{ connectionShortLabel }}</b>
          <small>{{ connectionHint }}</small>
        </span>
      </li>

      <!-- آیتم‌ها -->
      <li
        v-for="item in primaryItems"
        :key="item.value"
        class="menu-item"
        :class="{
          active: currentPage === item.value || (item.value === 'Peygiri' && currentPage === 'ServiceFollowups')
        }"
        :title="menuBadgeTitle(item)"
        @click="select(item.value)"
      >
        <div class="menu-dot"></div>
        <span>{{ item.label }}</span>
        <span
          v-if="item.value !== 'Photos' && visibleMenuBadgeCount(item) > 0"
          class="notification-badge"
          :class="{ 'doctor-note-badge': item.value === 'Vaghtdahi' }"
          :aria-label="menuBadgeAriaLabel(item)"
        >
          {{ formatBadgeCount(visibleMenuBadgeCount(item)) }}
        </span>
      </li>

      <li
        v-if="overflowItems.length"
        class="menu-item more-menu-item"
        :class="{ active: overflowOpen || overflowActive }"
        role="button"
        tabindex="0"
        :aria-label="overflowOpen ? 'بستن منوی بیشتر' : 'باز کردن منوی بیشتر'"
        :title="overflowOpen ? 'بستن منوی بیشتر' : 'بیشتر'"
        :aria-expanded="overflowOpen"
        @click.stop="overflowOpen = !overflowOpen"
        @keydown.enter.stop.prevent="overflowOpen = !overflowOpen"
        @keydown.space.stop.prevent="overflowOpen = !overflowOpen"
      >
        <svg class="more-arrow" :class="{ open: overflowOpen }" viewBox="0 0 24 24" aria-hidden="true">
          <path d="M8 10l4 4 4-4"/>
        </svg>
        <span
          v-if="overflowNotificationCount > 0"
          class="notification-badge"
          :aria-label="`${overflowNotificationCount} مورد سررسید شده`"
        >
          {{ formatBadgeCount(overflowNotificationCount) }}
        </span>

        <div v-if="overflowOpen" class="more-submenu" role="menu" @click.stop>
          <button
            v-for="item in overflowItems"
            :key="item.value"
            type="button"
            role="menuitem"
            :class="{ active: currentPage === item.value }"
            @click="selectOverflow(item.value)"
          >
            <span>{{ item.label }}</span>
            <b v-if="visibleMenuBadgeCount(item) > 0">{{ formatBadgeCount(visibleMenuBadgeCount(item)) }}</b>
          </button>
        </div>
      </li>

      <!-- دکمه بستن -->
      <li class="menu-item close-btn" @click="$emit('close-all')">
        <svg
          viewBox="0 0 24 24"
          width="16"
          height="16"
          class="close-icon"
        >
          <line x1="18" y1="6" x2="6" y2="18"></line>
          <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
      </li>
    </ul>
  </div>
</template>

<script>
import { canOpenPage } from '../utils/access'
import { subscribeAppointmentNoteChanges } from '../services/presence'
import { connectionText } from '../utils/connectionStatus'

const API = '/api'
const INVENTORY_ZERO_NOTIFICATIONS_KEY = 'inventory_zero_stock_notifs_v1'

export default {
  props: {
    currentPage: {
      type: String,
      default: null
    },
    permissions: {
      type: Array,
      default: () => []
    },
    roles: {
      type: Array,
      default: () => []
    },
    attendanceEnabled: {
      type: Boolean,
      default: false
    },
    enabledFeatures: {
      type: Array,
      default: null
    },
    connectionStatus: {
      type: String,
      default: 'checking'
    }
  },

  emits: ['select', 'close-all', 'check-connection'],

  data() {
    return {
      notificationCounts: { Peygiri: 0, dermatracker: 0, Ticket: 0, Notif: 0, Anbar: 0, Vaghtdahi: 0, HRtimes: 0, Payroll: 0, Gozaresh: 0, ActivityLogs: 0 },
      doctorNoteUnreadCount: 0,
      doctorNoteUnreadKeys: new Set(),
      notificationTimer: null,
      inventoryZeroCount: 0,
      inventoryLowStockCount: 0,
      followupCampaigns: [],
      followupCampaignsRequest: null,
      overflowOpen: false,
      unsubscribeDoctorNoteChanges: null,
      // چند گزینهٔ اصلی در عرض فعلی منو جا می‌شود؛ بقیه به «بیشتر» می‌روند تا منو در گوشی بیرون نزند.
      primaryCapacity: 8,
      items: [
        { label: 'پرونده', value: 'Parvande', feature: 'patients' },
        { label: 'وقت دهی', value: 'Vaghtdahi', feature: 'booking' },
        { label: 'پیگیری', value: 'Peygiri', feature: 'followups' },
        { label: 'زیبایار', value: 'dermatracker', feature: 'beauty' },
        { label: 'عکس‌ها', value: 'Photos', feature: 'gallery' },
        { label: 'گزارش', value: 'Gozaresh', feature: 'report' },
        { label: 'خدمات', value: 'Anbar', feature: 'inventory' },
        { label: 'تیکت', value: 'Ticket', feature: 'tickets' },
        { label: 'خدمت یاب', value: 'Products', feature: 'finder' },
        { label: 'اتوماسیون', value: 'Automation', feature: 'automation' },
        { label: 'هزینه‌ها', value: 'Bills', feature: 'bills' },
        { label: 'حضور غیاب', value: 'HRtimes', feature: 'attendance' },
        { label: 'حقوق و تسویه', value: 'Payroll', feature: null },
        { label: 'وظایف', value: 'StaffTasks', feature: 'staff_tasks' },
        { label: 'لندینگ', value: 'Landing', feature: 'service_landing' },
        { label: 'مراقبت‌ها', value: 'Care', feature: 'care_sms' },
        { label: 'فرم‌ساز', value: 'Forms', feature: null },
        { label: 'پیامک اتوماتیک', value: 'AutomaticSms', feature: null }
      ]
    }
  },

  watch: {
    connectionStatus() {
      this.measurePrimaryCapacity()
    }
  },

  computed: {
    connectionLabelText() {
      return connectionText(this.connectionStatus)
    },
    connectionShortLabel() {
      return { online: 'آنلاین', offline: 'اینترنت قطع', server: 'سرور قطع', checking: 'بررسی…' }[this.connectionStatus] || 'نامشخص'
    },
    connectionHint() {
      return { online: 'ذخیره فعال است', offline: 'عدم بارگذاری اطلاعات', server: 'ذخیره ممکن نیست', checking: 'لحظه‌ای صبر کنید' }[this.connectionStatus] || ''
    },
    isClinicManager() {
      const allowed = ['مدیر کل', 'مدیر سیستم', 'super admin', 'super-admin']
      return this.roles.some(role => allowed.includes(String(role).trim().toLowerCase()))
    },

    visibleItems() {
      return this.items.filter(item => {
        if (item.value === 'HRtimes' && !this.attendanceEnabled) return false
        if (!this.featureEnabled(item.feature)) return false
        return canOpenPage(this.permissions, item.value)
      })
    },

    primaryItems() {
      const primaryValues = ['Parvande', 'Vaghtdahi', 'Peygiri', 'dermatracker', 'Photos', 'Gozaresh', 'Anbar', 'Ticket']
      const primary = this.visibleItems.filter(item => primaryValues.includes(item.value))
      if (primary.length <= this.primaryCapacity) return primary
      // صفحهٔ باز همیشه در نوار دیده می‌شود.
      const shown = primary.slice(0, this.primaryCapacity)
      const current = primary.find(item => item.value === this.currentPage)
      if (current && !shown.includes(current)) shown.splice(shown.length - 1, 1, current)
      return primary.filter(item => shown.includes(item))
    },

    overflowItems() {
      return this.visibleItems.filter(item => !this.primaryItems.includes(item))
    },

    overflowActive() {
      return this.overflowItems.some(item => item.value === this.currentPage)
    },

    overflowNotificationCount() {
      return this.overflowItems.reduce((sum, item) => sum + Number(this.visibleMenuBadgeCount(item) || 0), 0)
    }
  },

  mounted() {
    this.refreshNotificationCounts()
    this.notificationTimer = window.setInterval(this.refreshNotificationCounts, 60000)
    window.addEventListener('storage', this.refreshNotificationCounts)
    window.addEventListener('app:notifications-changed', this.refreshNotificationCounts)
    window.addEventListener('app:doctor-note-unread', this.handleDoctorNoteUnreadEvent)
    this.unsubscribeDoctorNoteChanges = subscribeAppointmentNoteChanges(this.handleRealtimeDoctorNoteBadge)
    document.addEventListener('pointerdown', this.closeOverflowOnOutsidePointer, true)
    this.measurePrimaryCapacity()
    if (window.ResizeObserver) {
      this.menuResizeObserver = new ResizeObserver(() => this.measurePrimaryCapacity())
      this.menuResizeObserver.observe(this.$el)
    } else {
      window.addEventListener('resize', this.measurePrimaryCapacity)
    }
  },

  beforeUnmount() {
    this.menuResizeObserver?.disconnect()
    window.removeEventListener('resize', this.measurePrimaryCapacity)
    window.clearInterval(this.notificationTimer)
    window.removeEventListener('storage', this.refreshNotificationCounts)
    window.removeEventListener('app:notifications-changed', this.refreshNotificationCounts)
    window.removeEventListener('app:doctor-note-unread', this.handleDoctorNoteUnreadEvent)
    this.unsubscribeDoctorNoteChanges?.()
    document.removeEventListener('pointerdown', this.closeOverflowOnOutsidePointer, true)
  },

  methods: {
    visibleMenuBadgeCount(item) {
      if (!item?.value || item.value === 'Photos') return 0
      if (item.value === 'Vaghtdahi') return Number(this.doctorNoteUnreadCount || 0)
      return Number(this.notificationCounts[item.value] || 0)
    },
    menuBadgeTitle(item) {
      const count = this.visibleMenuBadgeCount(item)
      if (!count) return null
      if (item.value === 'Anbar') return `${this.formatBadgeCount(count)} کالا با هشدار موجودی`
      if (item.value === 'Ticket') return `${this.formatBadgeCount(count)} تیکت سررسیدشده`
      if (item.value === 'Vaghtdahi') return `${this.formatBadgeCount(count)} پیام جدید پزشک در وقت‌دهی`
      return null
    },
    menuBadgeAriaLabel(item) {
      const count = this.visibleMenuBadgeCount(item)
      if (item.value === 'Vaghtdahi') return `${count} پیام جدید پزشک`
      if (item.value === 'Ticket') return `${count} تیکت سررسیدشده`
      return `${count} مورد سررسید شده`
    },
    canSeeDoctorNoteMenuBadge() {
      return !this.roles.some(role => /پزشک|doctor/i.test(String(role)))
        && this.permissions.includes('appointments.notes.view')
    },
    syncDoctorNoteUnreadCount(keys) {
      const next = new Set(
        (Array.isArray(keys) ? keys : [...(keys || [])])
          .map(key => String(key || '').trim())
          .filter(Boolean)
      )
      this.doctorNoteUnreadKeys = next
      this.doctorNoteUnreadCount = next.size
    },
    handleDoctorNoteUnreadEvent(event) {
      if (!this.canSeeDoctorNoteMenuBadge()) {
        this.syncDoctorNoteUnreadCount([])
        return
      }
      if (Array.isArray(event?.detail?.appointment_keys)) {
        this.syncDoctorNoteUnreadCount(event.detail.appointment_keys)
        return
      }
      if (Number.isFinite(Number(event?.detail?.count))) {
        this.doctorNoteUnreadCount = Math.max(0, Number(event.detail.count))
      }
    },
    handleRealtimeDoctorNoteBadge(event) {
      if (!this.canSeeDoctorNoteMenuBadge()) return
      const key = String(event?.appointment_key || '').trim()
      if (!key) return
      const next = new Set(this.doctorNoteUnreadKeys || [])
      if (event?.doctor_note_unread) next.add(key)
      else next.delete(key)
      this.syncDoctorNoteUnreadCount(next)
    },
    async countUnreadDoctorNotes() {
      if (!this.canSeeDoctorNoteMenuBadge()) return 0
      try {
        const response = await fetch(`${API}/appointment-notes/unread-count`, { headers: { Accept: 'application/json' } })
        if (!response.ok) throw new Error('doctor note unread request failed')
        const data = await response.json()
        this.syncDoctorNoteUnreadCount(data.appointment_keys || [])
        return Number(data.unread_count || this.doctorNoteUnreadCount || 0)
      } catch {
        return this.doctorNoteUnreadCount
      }
    },
    isTicketDueForAttention(ticket) {
      const status = String(ticket?.status || '').trim()
      if (status === 'done') return false
      if (status === 'expired') return true
      if (status !== 'active') return false

      const date = this.normalizeDigits(ticket?.date)
      if (!date) return false
      const jalaliToday = this.jalaliToday()
      const gregorianToday = this.gregorianToday()
      if (date === jalaliToday || date === gregorianToday) return true
      // Jalali and Gregorian yyyy-mm-dd compare lexicographically when zero-padded.
      if (/^\d{4}-\d{2}-\d{2}$/.test(date)) {
        if (date.includes('-') && Number(date.slice(0, 4)) > 1500) {
          return date <= gregorianToday
        }
        return date <= jalaliToday
      }
      return false
    },
    // عرض تقریبی هر گزینه ~۸۶px (موبایل ~۷۴px) و دکمهٔ «بیشتر» ~۵۲px.
    measurePrimaryCapacity() {
      const width = this.$el?.clientWidth || window.innerWidth
      const itemWidth = width < 520 ? 74 : 86
      // چراغ اتصال در حالت وصل فقط ~۵۰px جا می‌گیرد؛ متن قطعی فقط موقع قطع اضافه می‌شود.
      const lampHasText = ['offline', 'server'].includes(this.connectionStatus)
      const lampWidth = lampHasText ? (width < 768 ? 120 : 160) : 50
      const capacity = Math.floor((width - 60 - lampWidth) / itemWidth)
      this.primaryCapacity = Math.max(2, Math.min(8, capacity))
    },
    closeOverflowOnOutsidePointer(event) {
      if (!this.overflowOpen) return

      // گزینه های بازشدهٔ «بیشتر» هم جزو منو هستند؛ بستن در pointerdown
      // قبل از click باعث می شد گزینه ها هرگز انتخاب نشوند.
      if (!this.$el?.contains(event.target)) this.overflowOpen = false
    },
    select(val) {
      this.overflowOpen = false
      this.$emit('select', val)
    },
    selectOverflow(val) {
      this.overflowOpen = false
      this.$emit('select', val)
    },
    featureEnabled(feature) {
      if (!feature || !Array.isArray(this.enabledFeatures)) return true
      const aliases = {
        chat: 'patients',
        staffEval: 'resources',
        tasks: 'followups',
        campaign: 'automation',
        aiReport: 'beauty',
        shop: 'online_store',
        store: 'online_store'
      }
      const normalized = this.enabledFeatures.map(item => aliases[item] || item)
      return normalized.includes(feature)
    },
    normalizeDigits(value) {
      const persian = '۰۱۲۳۴۵۶۷۸۹'
      const arabic = '٠١٢٣٤٥٦٧٨٩'
      return String(value || '')
        .replace(/[۰-۹]/g, digit => persian.indexOf(digit))
        .replace(/[٠-٩]/g, digit => arabic.indexOf(digit))
        .replace(/\//g, '-')
        .replace(/\s/g, '')
    },
    jalaliToday() {
      return this.normalizeDigits(new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        year: 'numeric', month: '2-digit', day: '2-digit'
      }).format(new Date()))
    },
    currentJalaliParts() {
      const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn', {
        year: 'numeric', month: '2-digit', day: '2-digit'
      }).formatToParts(new Date())
        .filter(part => ['year', 'month', 'day'].includes(part.type))
        .map(part => [part.type, part.value]))

      return {
        year: Number(parts.year),
        month: Number(parts.month),
        day: Number(parts.day)
      }
    },
    previousJalaliMonth() {
      const current = this.currentJalaliParts()
      const month = current.month === 1 ? 12 : current.month - 1
      const year = current.month === 1 ? current.year - 1 : current.year
      return `${year}-${String(month).padStart(2, '0')}`
    },
    isFirstJalaliDay() {
      return this.currentJalaliParts().day === 1
    },
    isJalaliMonthEndReviewDay() {
      const day = this.currentJalaliParts().day
      return day === 29 || day === 30
    },
    currentJalaliMonth() {
      const current = this.currentJalaliParts()
      return `${current.year}-${String(current.month).padStart(2, '0')}`
    },
    gregorianToday() {
      const now = new Date()
      return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
    },
    // کمپین‌ها (سرنخ‌ها) از سرور خوانده می‌شوند تا نشان‌ها برای هر کاربر و مرورگری درست باشد؛
    // کمپین‌هایی که هنوز به سرور نرسیده‌اند از نسخهٔ محلی همین مرورگر اضافه می‌شوند.
    async loadFollowupCampaigns() {
      if (this.followupCampaignsRequest) return this.followupCampaignsRequest
      this.followupCampaignsRequest = (async () => {
        const unsyncedLocal = this.readLocalArray('campaigns_flwup_v1').filter(campaign => !campaign?._serverPersisted)
        try {
          const response = await fetch(`${API}/campaigns?summary=1`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          if (!response.ok) return []
          const data = await response.json()
          const server = (Array.isArray(data) ? data : []).map(item => {
            const payload = item?.ui_payload || {}
            return {
              ...payload,
              id: item.id,
              title: payload.title || item.name || '',
              date: payload.date || item.starts_on || '',
              campaignStatus: payload.campaignStatus || (item.active ? 'active' : 'archived'),
              isGeneralFollowup: Boolean(payload.isGeneralFollowup || item.note === '__system_general_followups__'),
              lead_stats: item.lead_stats || payload.lead_stats || null,
              rows: Array.isArray(payload.rows) ? payload.rows : []
            }
          })
          return [...server, ...unsyncedLocal]
        } catch {
          return this.readLocalArray('campaigns_flwup_v1')
        }
      })()
      try {
        this.followupCampaigns = await this.followupCampaignsRequest
      } finally {
        this.followupCampaignsRequest = null
      }
      return this.followupCampaigns
    },
    readLocalArray(key) {
      try {
        const value = JSON.parse(localStorage.getItem(key) || '[]')
        return Array.isArray(value) ? value : []
      } catch {
        return []
      }
    },
    normalizeFollowupDate(value) {
      const date = this.normalizeDigits(value)
      const parts = date.split('-').map(Number)
      if (parts.length !== 3 || parts.some(part => !Number.isFinite(part))) return ''
      return `${parts[0]}-${String(parts[1]).padStart(2, '0')}-${String(parts[2]).padStart(2, '0')}`
    },
    isPendingFollowup(row) {
      const status = String(row?.status || '').trim()
      return !row?.appointmentRegistered && !['پاسخ داد', 'اشتباه'].includes(status)
    },
    isActiveFollowupCampaign(campaign) {
      return String(campaign?.campaignStatus || 'active').trim().toLowerCase() === 'active'
    },
    campaignLeadStats(campaign) {
      return campaign?.lead_stats && typeof campaign.lead_stats === 'object' ? campaign.lead_stats : null
    },
    countTodayFollowups() {
      const jalaliToday = this.jalaliToday()
      const gregorianToday = this.gregorianToday()
      let count = 0
      this.followupCampaigns.forEach(campaign => {
        if (!this.isActiveFollowupCampaign(campaign)) return
        const stats = this.campaignLeadStats(campaign)
        if (stats && Number.isFinite(Number(stats.today))) {
          count += Number(stats.today)
          return
        }
        ;(Array.isArray(campaign.rows) ? campaign.rows : []).forEach(row => {
          if (!this.isPendingFollowup(row)) return
          const followUpDate = this.normalizeFollowupDate(row.followUpDate)
          if (followUpDate !== gregorianToday && followUpDate !== jalaliToday) return
          count += 1
        })
      })
      return count
    },
    countMissedFollowups() {
      let count = 0
      const gregorianToday = this.gregorianToday()
      this.followupCampaigns.forEach(campaign => {
        if (!this.isActiveFollowupCampaign(campaign)) return
        const stats = this.campaignLeadStats(campaign)
        if (stats && Number.isFinite(Number(stats.missed))) {
          count += Number(stats.missed)
          return
        }
        ;(Array.isArray(campaign.rows) ? campaign.rows : []).forEach(row => {
          if (!this.isPendingFollowup(row) || row?.appointmentRegistered) return
          const followUpDate = this.normalizeFollowupDate(row.followUpDate)
          if (followUpDate && followUpDate < gregorianToday) count += 1
        })
      })
      return count
    },
    countGeneralFollowups() {
      const campaign = this.followupCampaigns.find(item => item?.isGeneralFollowup)
      if (!campaign || !this.isActiveFollowupCampaign(campaign)) return 0
      const stats = this.campaignLeadStats(campaign)
      if (stats && Number.isFinite(Number(stats.total))) return Number(stats.total)
      return Array.isArray(campaign.rows) ? campaign.rows.length : 0
    },
    async countServiceFollowupsAttention(kind = '') {
      if (!this.featureEnabled('service_followups')) return 0
      try {
        const query = kind === 'period' || kind === 'booking' ? `?kind=${encodeURIComponent(kind)}` : ''
        const response = await fetch(`${API}/service-followups${query}`, {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
        if (!response.ok) return 0
        const data = await response.json()
        const rows = Array.isArray(data) ? data : []
        const pending = new Set(['pending', 'called'])
        const today = this.gregorianToday()
        return rows.filter(row => {
          if (!pending.has(String(row?.status || '').trim())) return false
          const due = this.normalizeFollowupDate(row?.due_date)
          return Boolean(due && due <= today)
        }).length
      } catch {
        return 0
      }
    },
    countDelayedInterestFollowups() {
      const thresholdMs = 10 * 60 * 1000
      const now = Date.now()
      let count = 0

      this.followupCampaigns.forEach(campaign => {
        ;(Array.isArray(campaign.rows) ? campaign.rows : []).forEach(row => {
          if (row.status !== 'پاسخ داد' || String(row.interest || '').trim()) return
          const answeredAt = Date.parse(row.answeredWithoutInterestAt || '')
          if (Number.isFinite(answeredAt) && now - answeredAt >= thresholdMs) count += 1
        })
      })

      return count
    },
    parseLocalDate(value) {
      const normalized = this.normalizeDigits(value).replace(/\//g, '-')
      const date = new Date(`${normalized}T12:00:00`)
      return Number.isNaN(date.getTime()) ? null : date
    },
    daysSince(value) {
      const date = this.parseLocalDate(value)
      if (!date) return 0
      const today = new Date(`${this.gregorianToday()}T12:00:00`)
      return Math.floor((today.getTime() - date.getTime()) / 86400000)
    },
    isMeaningfulLead(row) {
      return [
        row?.fullName,
        row?.phone,
        row?.contactDate,
        row?.followUpDate,
        row?.gender,
        row?.consultant,
        row?.description,
        row?.source,
        row?.status,
        row?.interest,
        row?.reason
      ].some(value => String(value || '').trim())
    },
    countUncalledCampaignLeadWarnings() {
      let count = 0

      this.followupCampaigns.forEach(campaign => {
        if (this.daysSince(campaign.date) < 4) return

        const hasUncalled = (Array.isArray(campaign.rows) ? campaign.rows : [])
          .filter(row => this.isMeaningfulLead(row))
          .some(row => !String(row.status || '').trim())

        if (hasUncalled) count += 1
      })

      return count
    },
    readTicketState() {
      try {
        const state = JSON.parse(localStorage.getItem('tickets_v1') || '{}')
        return {
          tickets: [
            ...(Array.isArray(state.tickets) ? state.tickets : []),
            ...(Array.isArray(state.expiredTickets) ? state.expiredTickets.map(ticket => ({ ...ticket, status: ticket.status || 'expired' })) : [])
          ]
        }
      } catch {
        return { tickets: [] }
      }
    },
    localTodayTicketCount() {
      return this.readTicketState().tickets.filter(ticket => this.isTicketDueForAttention(ticket)).length
    },
    async countTodayTickets() {
      try {
        const response = await fetch(`${API}/tickets`, { headers: { Accept: 'application/json' } })
        if (!response.ok) throw new Error('tickets request failed')
        const data = await response.json()
        return (Array.isArray(data) ? data : []).filter(ticket => this.isTicketDueForAttention(ticket)).length
      } catch {
        return this.localTodayTicketCount()
      }
    },
    // کالاهایی که هنوز موجودی دارند ولی به حداقل موجودی رسیده‌اند (موجودی صفر جداگانه شمرده می‌شود).
    async countLowStockItems() {
      try {
        const response = await fetch(`${API}/inventory`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const items = await response.json()
        return (Array.isArray(items) ? items : []).filter(item => {
          if (item?.active === false) return false
          const stock = Number(item?.stock) || 0
          const minStock = Number(item?.min_stock ?? 5) || 0
          return stock > 0 && stock <= minStock
        }).length
      } catch {
        return this.inventoryLowStockCount
      }
    },
    countInventoryZeroNotifications() {
      try {
        const value = JSON.parse(localStorage.getItem(INVENTORY_ZERO_NOTIFICATIONS_KEY) || '[]')
        return Array.isArray(value) ? value.length : 0
      } catch {
        return 0
      }
    },
    numericValue(value) {
      const normalized = this.normalizeDigits(value).replace(/,/g, '.')
      const number = Number(normalized)
      return Number.isFinite(number) ? number : 0
    },
    serviceNeedsMaterialCount(serviceName, inventoryByName) {
      const item = inventoryByName.get(String(serviceName || '').trim())
      if (!item) return false
      return Number(item.amount || 0) > 0 || item.stock != null || item.min_stock != null
    },
    missingMaterialLines(appointment, inventoryByName) {
      return (Array.isArray(appointment?.services) ? appointment.services : [])
        .flatMap(service => [
          { name: service?.name, cc: service?.cc },
          ...(Array.isArray(service?.addons) ? service.addons.map(addon => ({ name: addon?.name, cc: addon?.cc })) : [])
        ])
        .filter(line => {
          const name = String(line.name || '').trim()
          if (!name || !this.serviceNeedsMaterialCount(name, inventoryByName)) return false
          return this.numericValue(line.cc) <= 0
        })
    },
    async countMissingMaterialAppointments() {
      try {
        const [appointmentsRes, inventoryRes] = await Promise.all([
          fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } }),
          fetch(`${API}/inventory`, { headers: { Accept: 'application/json' } })
        ])
        if (!appointmentsRes.ok || !inventoryRes.ok) return this.notificationCounts.Vaghtdahi

        const appointments = await appointmentsRes.json()
        const inventory = await inventoryRes.json()
        const inventoryByName = new Map((Array.isArray(inventory) ? inventory : [])
          .filter(item => item?.active !== false && item?.name)
          .map(item => [String(item.name).trim(), item]))

        return (Array.isArray(appointments) ? appointments : [])
          .reduce((total, appointment) => total + this.missingMaterialLines(appointment, inventoryByName).length, 0)
      } catch {
        return this.notificationCounts.Vaghtdahi
      }
    },
    async countMissingPhoneAppointments() {
      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const appointments = await response.json()
        return (Array.isArray(appointments) ? appointments : [])
          .filter(appointment => this.isMeaningfulAppointment(appointment))
          .filter(appointment => String(appointment?.lastname || '').trim())
          .filter(appointment => !String(appointment?.phone || '').trim())
          .length
      } catch {
        return 0
      }
    },
    serviceSectionId(serviceName, inventoryByName) {
      const item = inventoryByName.get(String(serviceName || '').trim())
      return item?.section_id || item?.section?.id || ''
    },
    serviceHasDefinedDoctor(sectionId, doctors) {
      const value = String(sectionId || '')
      if (!value) return false
      return (Array.isArray(doctors) ? doctors : []).some(doctor =>
        (Array.isArray(doctor?.service_section_ids) ? doctor.service_section_ids : [])
          .map(String)
          .includes(value)
      )
    },
    appointmentNeedsDoctor(appointment, inventoryByName, doctors) {
      return (Array.isArray(appointment?.services) ? appointment.services : [])
        .some(service => {
          const name = String(service?.name || '').trim()
          if (!name || String(service?.doctor || '').trim()) return false
          const sectionId = service?.section_id || service?.sectionId || this.serviceSectionId(name, inventoryByName)
          return this.serviceHasDefinedDoctor(sectionId, doctors)
        })
    },
    async countMissingDoctorAppointments() {
      try {
        const [appointmentsRes, inventoryRes, doctorsRes] = await Promise.all([
          fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } }),
          fetch(`${API}/inventory`, { headers: { Accept: 'application/json' } }),
          fetch(`${API}/doctors`, { headers: { Accept: 'application/json' } })
        ])
        if (!appointmentsRes.ok || !inventoryRes.ok || !doctorsRes.ok) return this.notificationCounts.Vaghtdahi

        const appointments = await appointmentsRes.json()
        const inventory = await inventoryRes.json()
        const doctors = await doctorsRes.json()
        const doctorList = Array.isArray(doctors) ? doctors : []
        const inventoryByName = new Map((Array.isArray(inventory) ? inventory : [])
          .filter(item => item?.active !== false && item?.name)
          .map(item => [String(item.name).trim(), item]))

        return (Array.isArray(appointments) ? appointments : [])
          .filter(appointment => String(appointment?.lastname || '').trim())
          .filter(appointment => this.appointmentNeedsDoctor(appointment, inventoryByName, doctorList))
          .length
      } catch {
        return this.notificationCounts.Vaghtdahi
      }
    },
    async countConsultationOnlyPreviousMonth() {
      if (!this.isFirstJalaliDay()) return 0

      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0

        const previousMonth = this.previousJalaliMonth()
        const appointments = await response.json()
        const people = new Set()

        ;(Array.isArray(appointments) ? appointments : [])
          .filter(appointment => String(appointment.month || '') === previousMonth)
          .filter(appointment => String(appointment.done || '').trim() === 'مشاوره')
          .forEach((appointment, index) => {
            const identity = String(appointment.phone || '').replace(/\D/g, '')
              || String(appointment.file_number || '').trim()
              || String(appointment.lastname || '').trim()
              || `${appointment.id || index}`
            people.add(identity)
          })

        return people.size > 0 ? 1 : 0
      } catch {
        return 0
      }
    },
    appointmentIdentity(appointment, index) {
      return String(appointment.phone || '').replace(/\D/g, '')
        || String(appointment.file_number || '').trim()
        || String(appointment.lastname || '').trim()
        || `${appointment.id || index}`
    },
    isMeaningfulAppointment(appointment) {
      return [
        appointment?.lastname,
        appointment?.phone,
        appointment?.file_number,
        appointment?.time,
        appointment?.status,
        appointment?.done,
        appointment?.services?.length ? 'service' : ''
      ].some(value => String(value || '').trim())
    },
    isTodayAppointment(appointment) {
      const current = this.currentJalaliParts()
      return String(appointment?.month || '') === `${current.year}-${String(current.month).padStart(2, '0')}`
        && Number(appointment?.day_num || 0) === current.day
    },
    isAfterEightMorning() {
      return new Date().getHours() >= 8
    },
    async countTodayAppointmentSummary() {
      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const appointments = await response.json()
        const count = (Array.isArray(appointments) ? appointments : [])
          .filter(appointment => this.isTodayAppointment(appointment))
          .filter(appointment => this.isMeaningfulAppointment(appointment))
          .length

        return count > 0 ? 1 : 0
      } catch {
        return 0
      }
    },
    isVipAppointment(appointment) {
      return String(appointment?.customer_level || appointment?.customerLevel || '').trim() === 'gold'
    },
    async countTodayVipAppointmentWarning() {
      if (!this.isAfterEightMorning()) return 0

      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const appointments = await response.json()
        const people = new Set()

        ;(Array.isArray(appointments) ? appointments : [])
          .filter(appointment => this.isTodayAppointment(appointment))
          .filter(appointment => this.isMeaningfulAppointment(appointment))
          .filter(appointment => this.isVipAppointment(appointment))
          .forEach((appointment, index) => {
            people.add(this.appointmentIdentity(appointment, index))
          })

        return people.size > 0 ? 1 : 0
      } catch {
        return 0
      }
    },
    isCompletedAppointment(appointment) {
      return String(appointment?.done || '').trim() === 'انجام شد'
    },
    async countUnconvertedAppointmentsPreviousMonth() {
      if (!this.isFirstJalaliDay()) return 0

      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0

        const previousMonth = this.previousJalaliMonth()
        const appointments = await response.json()
        const people = new Set()

        ;(Array.isArray(appointments) ? appointments : [])
          .filter(appointment => String(appointment.month || '') === previousMonth)
          .filter(appointment => this.isMeaningfulAppointment(appointment))
          .filter(appointment => !this.isCompletedAppointment(appointment))
          .forEach((appointment, index) => {
            people.add(this.appointmentIdentity(appointment, index))
          })

        return people.size > 0 ? 1 : 0
      } catch {
        return 0
      }
    },
    async countPreviousMonthCancellationWarning() {
      if (!this.isFirstJalaliDay()) return 0

      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0

        const previousMonth = this.previousJalaliMonth()
        const appointments = await response.json()
        const people = new Set()

        ;(Array.isArray(appointments) ? appointments : [])
          .filter(appointment => String(appointment.month || '') === previousMonth)
          .filter(appointment => this.isMeaningfulAppointment(appointment))
          .filter(appointment => this.isCanceledAppointment(appointment))
          .forEach((appointment, index) => {
            people.add(this.appointmentIdentity(appointment, index))
          })

        return people.size > 0 ? 1 : 0
      } catch {
        return 0
      }
    },
    attendanceDayIsBeforeToday(month, day) {
      const current = this.currentJalaliParts()
      const year = Number(month?.year || 0)
      const monthNumber = Number(month?.month || 0)
      const dayNumber = Number(day?.day || 0)
      if (!year || !monthNumber || !dayNumber) return false
      const value = year * 10000 + monthNumber * 100 + dayNumber
      const today = current.year * 10000 + current.month * 100 + current.day
      return value < today
    },
    async countMissingAttendanceExits() {
      try {
        const response = await fetch(`${API}/attendance/months`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return this.notificationCounts.HRtimes
        const data = await response.json()
        const months = Array.isArray(data.months) ? data.months : []

        return months.reduce((total, month) => {
          const missing = (Array.isArray(month.days) ? month.days : [])
            .filter(day => this.attendanceDayIsBeforeToday(month, day))
            .filter(day => String(day?.in || '').trim() && !String(day?.out || '').trim())
            .length
          return total + missing
        }, 0)
      } catch {
        return this.notificationCounts.HRtimes
      }
    },
    appointmentHasPendingSms(appointment) {
      return [appointment?.appointment_sms, appointment?.info_sms]
        .some(value => String(value || '').trim() === 'انتظار')
    },
    async countPendingSmsQueue() {
      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const appointments = await response.json()
        const people = new Set()

        ;(Array.isArray(appointments) ? appointments : [])
          .filter(appointment => this.appointmentHasPendingSms(appointment))
          .forEach((appointment, index) => {
            people.add(this.appointmentIdentity(appointment, index))
          })

        return people.size > 0 ? 1 : 0
      } catch {
        return 0
      }
    },
    previousJalaliDayParts() {
      const date = new Date(`${this.gregorianToday()}T12:00:00`)
      date.setDate(date.getDate() - 1)
      const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn', {
        year: 'numeric', month: '2-digit', day: '2-digit'
      }).formatToParts(date)
        .filter(part => ['year', 'month', 'day'].includes(part.type))
        .map(part => [part.type, part.value]))

      return {
        year: Number(parts.year),
        month: Number(parts.month),
        day: Number(parts.day)
      }
    },
    isYesterdayAppointment(appointment) {
      const previous = this.previousJalaliDayParts()
      return String(appointment?.month || '') === `${previous.year}-${String(previous.month).padStart(2, '0')}`
        && Number(appointment?.day_num || 0) === previous.day
    },
    appointmentJalaliDateKey(appointment) {
      const month = this.normalizeDigits(appointment?.month)
      const match = month.match(/^(\d{4})-(\d{1,2})$/)
      const day = Number(this.normalizeDigits(appointment?.day_num))
      if (!match || day < 1 || day > 31) return ''
      return `${match[1]}-${String(Number(match[2])).padStart(2, '0')}-${String(day).padStart(2, '0')}`
    },
    isPastAppointmentDay(appointment) {
      const appointmentDate = this.appointmentJalaliDateKey(appointment)
      return Boolean(appointmentDate && appointmentDate < this.jalaliToday())
    },
    appointmentOutcomeIsUnresolved(appointment) {
      const status = String(appointment?.status || '').trim()
      const done = String(appointment?.done || '').trim()
      return status === 'وقت داده شد' && !done
    },
    async countOverdueUnresolvedAppointments() {
      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const appointments = await response.json()
        return (Array.isArray(appointments) ? appointments : [])
          .filter(appointment => this.isPastAppointmentDay(appointment))
          .filter(appointment => this.appointmentOutcomeIsUnresolved(appointment))
          .filter(appointment => String(appointment?.lastname || '').trim())
          .length
      } catch {
        return 0
      }
    },
    parseDateTime(value) {
      const raw = String(value || '').trim()
      if (!raw) return null
      const normalized = raw.includes('T') ? raw : raw.replace(' ', 'T')
      const date = new Date(normalized)
      return Number.isNaN(date.getTime()) ? null : date
    },
    appointmentMissingDoneAfterArrival(appointment) {
      const status = String(appointment?.status || '').trim()
      if (status !== 'آمد' || String(appointment?.done || '').trim()) return false
      const arrivedAt = this.parseDateTime(appointment?.arrived_at)
      if (!arrivedAt) return false
      return Date.now() - arrivedAt.getTime() >= 60 * 60 * 1000
    },
    async countMissingDoneAfterArrivalAppointments() {
      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const appointments = await response.json()
        return (Array.isArray(appointments) ? appointments : [])
          .filter(appointment => this.appointmentMissingDoneAfterArrival(appointment))
          .filter(appointment => String(appointment?.lastname || '').trim())
          .length
      } catch {
        return 0
      }
    },
    async countMissingSourceYesterdayAppointments() {
      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const appointments = await response.json()
        return (Array.isArray(appointments) ? appointments : [])
          .filter(appointment => this.isYesterdayAppointment(appointment))
          .filter(appointment => this.isMeaningfulAppointment(appointment))
          .filter(appointment => !String(appointment?.source || '').trim())
          .filter(appointment => String(appointment?.lastname || '').trim())
          .length
      } catch {
        return 0
      }
    },
    isCanceledAppointment(appointment) {
      return String(appointment?.status || '').trim() === 'کنسل شد'
    },
    async countHighCancellationWarning() {
      if (!this.isJalaliMonthEndReviewDay()) return 0

      try {
        const response = await fetch(`${API}/appointments`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const currentMonth = this.currentJalaliMonth()
        const appointments = await response.json()
        const rows = (Array.isArray(appointments) ? appointments : [])
          .filter(appointment => String(appointment.month || '') === currentMonth)
          .filter(appointment => this.isMeaningfulAppointment(appointment))

        if (!rows.length) return 0

        const cancelRate = rows.filter(appointment => this.isCanceledAppointment(appointment)).length / rows.length
        return cancelRate >= 0.5 ? 1 : 0
      } catch {
        return 0
      }
    },
    async countUpcomingBirthdays() {
      try {
        const response = await fetch(`${API}/patients/upcoming-birthdays?days=7`, { headers: { Accept: 'application/json' } })
        if (!response.ok) return 0
        const data = await response.json()
        return Array.isArray(data) ? data.length : 0
      } catch {
        return 0
      }
    },
    async countTodayBeautyPatients() {
      try {
        const today = this.gregorianToday()
        const params = new URLSearchParams({ status: 'pending', annotation_date: today })
        const response = await fetch(`${API}/beauty/annotations?${params}`)
        if (!response.ok) return this.notificationCounts.dermatracker
        const data = await response.json()
        if (Number.isFinite(Number(data.patient_count))) return Number(data.patient_count)
        return new Set((data.annotations || [])
          .filter(item => item.annotation_date === today)
          .map(item => item.patient_id)
          .filter(Boolean)).size
      } catch {
        return this.notificationCounts.dermatracker
      }
    },
    async refreshNotificationCounts() {
      // Doctor-chat badge is independent of leads permissions: any secretary-like
      // user with notes.view should see وقت‌دهی attention without opening booking.
      await this.countUnreadDoctorNotes()

      // اعلان‌ها و نشان‌های منو بخشی از «سرنخ‌ها» هستند: غیرفعال ⇒ هیچ نشانی،
      // «مرتبط با خود» ⇒ نشان پیگیری فقط از موارد همین کاربر (فیلترشده روی سرور).
      if (!this.permissions.includes('leads.view')) {
        Object.keys(this.notificationCounts).forEach(key => { this.notificationCounts[key] = 0 })
        return
      }
      if (!this.permissions.includes('leads.view_all')) {
        Object.keys(this.notificationCounts).forEach(key => { this.notificationCounts[key] = 0 })
        try {
          const response = await fetch(`${API}/leads/feed`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          if (!response.ok) return
          const feed = await response.json()
          this.notificationCounts.Peygiri = (feed.followups?.today || []).length
          this.notificationCounts.Ticket = (Array.isArray(feed.tickets) ? feed.tickets : [])
            .filter(ticket => this.isTicketDueForAttention(ticket)).length
          this.notificationCounts.dermatracker = (feed.beauty || []).length
          this.notificationCounts.Notif = this.notificationCounts.Peygiri + this.notificationCounts.Ticket + this.notificationCounts.dermatracker
        } catch {
          // نشان‌ها اختیاری‌اند؛ خطای شبکه نباید منو را از کار بیندازد.
        }
        return
      }
      await this.loadFollowupCampaigns()
      const delayedInterestFollowups = this.countDelayedInterestFollowups()
      const uncalledCampaignLeadWarnings = this.countUncalledCampaignLeadWarnings()
      // نشانِ پیگیری: امروز + عدم پیگیری + پیگیری نوبت‌های اقدام‌پذیر + زیبایار امروز.
      // شمارندهٔ دکمهٔ «پیگیری کلی» حجم کل جدول است؛ سهم اقدام‌پذیرش در today/missed می‌آید.
      const beautyTodayCount = await this.countTodayBeautyPatients()
      const missedFollowups = this.countMissedFollowups()
      const [periodFollowups, bookingFollowups] = await Promise.all([
        this.countServiceFollowupsAttention('period'),
        this.countServiceFollowupsAttention('booking'),
      ])
      // نشان منو = امروز + عدم پیگیری + دورهٔ پیگیری + پیگیری نوبت‌ها + زیبایار امروز
      this.notificationCounts.Peygiri = this.countTodayFollowups()
        + missedFollowups
        + periodFollowups
        + bookingFollowups
        + beautyTodayCount
      this.notificationCounts.Ticket = await this.countTodayTickets()
      this.inventoryZeroCount = this.countInventoryZeroNotifications()
      this.inventoryLowStockCount = await this.countLowStockItems()
      this.notificationCounts.Anbar = this.inventoryZeroCount + this.inventoryLowStockCount
      this.notificationCounts.Gozaresh = await this.countHighCancellationWarning()
      this.notificationCounts.HRtimes = await this.countMissingAttendanceExits()
      this.notificationCounts.Vaghtdahi = 0
      this.notificationCounts.Vaghtdahi += await this.countMissingMaterialAppointments()
      this.notificationCounts.Vaghtdahi += await this.countMissingPhoneAppointments()
      this.notificationCounts.Vaghtdahi += await this.countPendingSmsQueue()
      this.notificationCounts.Vaghtdahi += await this.countOverdueUnresolvedAppointments()
      this.notificationCounts.Vaghtdahi += await this.countMissingDoneAfterArrivalAppointments()
      this.notificationCounts.Vaghtdahi += await this.countMissingSourceYesterdayAppointments()
      this.notificationCounts.Vaghtdahi += await this.countMissingDoctorAppointments()
      const consultationOnlyPreviousMonth = await this.countConsultationOnlyPreviousMonth()
      this.notificationCounts.Vaghtdahi += consultationOnlyPreviousMonth
      const unconvertedAppointmentsPreviousMonth = await this.countUnconvertedAppointmentsPreviousMonth()
      this.notificationCounts.Vaghtdahi += unconvertedAppointmentsPreviousMonth
      this.notificationCounts.Vaghtdahi += await this.countPreviousMonthCancellationWarning()
      this.notificationCounts.Notif = this.notificationCounts.Anbar + this.notificationCounts.Ticket + this.notificationCounts.Vaghtdahi + this.notificationCounts.HRtimes + this.notificationCounts.Gozaresh + delayedInterestFollowups + uncalledCampaignLeadWarnings
      this.notificationCounts.dermatracker = beautyTodayCount
      this.notificationCounts.Notif += this.notificationCounts.dermatracker
      this.notificationCounts.Notif += await this.countUpcomingBirthdays()
    },
    formatBadgeCount(count) {
      return count > 99 ? '۹۹+' : Number(count).toLocaleString('fa-IR')
    }
  }
}
</script>

<style scoped>
@import '@/scss/main.scss';

.menu {
  position: sticky;
  top: 10px;
  /* Keep the global navigation and its overflow menu above page-level
     controls such as date pickers on every module. */
  /* مدال‌های صفحه باید بتوانند روی ناوبری باز شوند. */
  z-index: 2147483000;
  /* سمت چپ برای دکمهٔ منوی کاربری و دکمهٔ بستن ناوبری رزرو می‌شود. */
  width: calc(100% - 92px);
  min-width: 0;
  margin: 0 0 0 92px;
  padding: 7px 8px;
  overflow: visible;
  direction: rtl;
  border: 1px solid rgba(219, 234, 254, .9);
  border-radius: 20px;
  background: rgba(255, 255, 255, .84);
  box-shadow: 0 10px 30px rgba(15, 23, 42, .08);
  backdrop-filter: blur(18px) saturate(150%);
  scrollbar-width: thin;
  scrollbar-color: #cbd5e1 transparent;
}

/* در نوبت‌دهی، منوی اصلی با صفحه حرکت می‌کند تا فضای کاری بازتر باشد. */
.menu.menu-unpinned {
  position: relative;
  top: auto;
}

.menu::-webkit-scrollbar {
  height: 4px;
}

.menu::-webkit-scrollbar-track {
  background: transparent;
}

.menu::-webkit-scrollbar-thumb {
  border-radius: 999px;
  background: #cbd5e1;
}

.menu-items {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  align-items: center;
  gap: 4px;
  flex-wrap: nowrap;
  width: max-content;
  min-width: 100%;
}

.menu-item {
  flex: 0 0 auto;
  white-space: nowrap;
  cursor: pointer;
  min-height: 42px;
  padding: 0 14px;
  color: #475569;
  position: relative;
  user-select: none;
  transition: color 180ms ease, background-color 180ms ease, box-shadow 180ms ease, transform 180ms ease;

  border: 1px solid transparent;
  border-radius: 13px;
  font-size: 12px;
  font-weight: 800;

  background: transparent;

  display: flex;
  align-items: center;
  gap: 8px;
}

.menu-dot {
  width: 7px;
  height: 7px;
  flex: 0 0 7px;
  border-radius: 50%;
  background: #94a3b8;
  box-shadow: 0 0 0 3px rgba(148, 163, 184, .12);
  transition: background-color 180ms ease, box-shadow 180ms ease, transform 180ms ease;
}

.menu-item:hover {
  border-color: #dbeafe;
  color: #2563eb;
  background: rgba(239, 246, 255, .9);
}

.menu-item:hover .menu-dot {
  background: #3b82f6;
  box-shadow: 0 0 0 4px rgba(59, 130, 246, .12);
  transform: scale(1.08);
}

.menu-item.active {
  border-color: transparent;
  background: linear-gradient(135deg, #2563eb, #3b82f6);
  color: white;
  box-shadow: 0 7px 18px rgba(37, 99, 235, .24);
  transform: translateY(-1px);
}

.menu-item.active .menu-dot {
  background: white;
  box-shadow: 0 0 0 4px rgba(255, 255, 255, .18);
}

.more-menu-item { min-width: 44px; justify-content: center; overflow: visible; padding: 0 10px; }
.more-backdrop{position:fixed;inset:0;z-index:2147483001;border:0;background:transparent;cursor:default}
.more-arrow{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:3;stroke-linecap:round;stroke-linejoin:round;filter:drop-shadow(0 2px 3px rgba(15,23,42,.16));transition:transform 180ms ease,filter 180ms ease}.more-menu-item:hover .more-arrow,.more-menu-item.active .more-arrow{filter:drop-shadow(0 3px 6px rgba(37,99,235,.3))}.more-arrow.open{transform:rotate(180deg)}
.more-submenu{position:absolute;top:calc(100% + 8px);right:0;z-index:2147483002;width:190px;padding:8px;display:grid;gap:5px;border:1px solid #dbe3ed;border-radius:12px;background:#fff;box-shadow:0 18px 48px rgba(15,23,42,.18)}
.more-submenu button{min-height:36px;padding:0 10px;display:flex;align-items:center;justify-content:space-between;gap:8px;border:0;border-radius:8px;background:transparent;color:#475569;cursor:pointer;font-size:12px;font-weight:850;text-align:right}.more-submenu button:hover,.more-submenu button.active{background:#eff6ff;color:#2563eb}.more-submenu button b{min-width:20px;height:20px;padding:0 6px;display:inline-grid;place-items:center;border-radius:999px;background:#dc2626;color:#fff;font-size:10px}

.notification-badge {
  position: absolute;
  top: -7px;
  left: -7px;
  min-width: 22px;
  height: 22px;
  padding: 0 6px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 2px solid #fff;
  border-radius: 999px;
  background: linear-gradient(145deg, #ff453a, #dc2626);
  color: #fff;
  box-shadow: 0 4px 12px rgba(220, 38, 38, 0.42);
  font-size: 11px;
  font-weight: 900;
  line-height: 1;
  z-index: 2;
  animation: notification-pop 0.28s ease-out;
}

.menu-item.active .notification-badge { border-color: #318dfd; }
.notification-badge.doctor-note-badge {
  background: linear-gradient(145deg, #38bdf8, #2563eb);
  box-shadow: 0 4px 12px rgba(37, 99, 235, 0.42);
}

@keyframes notification-pop {
  from { opacity: 0; transform: scale(0.45); }
  to { opacity: 1; transform: scale(1); }
}

/* دکمه ضربدر */
.close-btn {
  min-width: 42px;
  justify-content: center;
  padding: 0;
  color: #94a3b8;
}

.close-btn:hover {
  border-color: #e2e8f0;
  color: #475569;
  background: #f8fafc;
}

.close-icon {
  stroke: currentColor;
  stroke-width: 2.4;
  fill: none;
  stroke-linecap: round;
  stroke-linejoin: round;
}


/* چراغ اتصال: بزرگ، کنار «پرونده»، سبز = وصل، قرمز چشمک‌زن = قطع، نارنجی = سرور/در حال بررسی */
.connection-lamp {
  /* شبیه چراغ LED: دایرهٔ ساده با رینگ تیره‌تر و حلقهٔ کم‌رنگ، بدون گرادینت */
  --lamp: #4ade80;
  --lamp-ring: #22c55e;
  --lamp-halo: rgba(74, 222, 128, .28);
  flex: 0 0 auto;
  min-height: 42px;
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 0 8px;
  margin-left: 4px;
  border: 0;
  background: transparent;
  color: var(--lamp-ring);
  cursor: pointer;
  user-select: none;
  white-space: nowrap;
  transition: background-color 220ms ease, border-color 220ms ease, transform 180ms ease;
}
.connection-lamp:hover .connection-lamp-bulb { transform: scale(1.08); }
.connection-lamp-bulb {
  position: relative;
  width: 24px;
  height: 24px;
  flex: 0 0 24px;
  display: grid;
  place-items: center;
}
.connection-lamp-bulb i {
  position: relative;
  width: 18px;
  height: 18px;
  box-sizing: border-box;
  border: 2px solid var(--lamp-ring);
  border-radius: 50%;
  background: var(--lamp);
  box-shadow: 0 0 0 4px var(--lamp-halo);
}
.connection-lamp-copy {
  display: grid;
  gap: 1px;
  line-height: 1.25;
  text-align: right;
}
.connection-lamp-copy b { font-size: 12px; font-weight: 900; }
.connection-lamp-copy small { font-size: 9px; font-weight: 700; opacity: .8; }
.connection-lamp.is-offline {
  --lamp: #f87171;
  --lamp-ring: #dc2626;
  --lamp-halo: rgba(248, 113, 113, .32);
}
.connection-lamp.is-offline .connection-lamp-bulb { animation: connectionLampPulse 1.2s ease-in-out infinite; }
.connection-lamp.is-server,
.connection-lamp.is-checking {
  --lamp: #fbbf24;
  --lamp-ring: #f59e0b;
  --lamp-halo: rgba(251, 191, 36, .3);
}
.connection-lamp.is-checking .connection-lamp-bulb { animation: connectionLampPulse 1.8s ease-in-out infinite; }
/* وقتی وصل است فقط خود چراغ دیده می‌شود. */
.connection-lamp.is-online,
.connection-lamp.is-checking { padding: 0 6px; gap: 0; }
/* قطع: چراغ و متن چشمک می‌زنند تا حتماً دیده شود. */
.connection-lamp.is-offline .connection-lamp-copy { animation: connectionLampBlink 1.2s steps(1, end) infinite; }
/* وصل: چشمک ریز و آرام مثل چراغ دستگاه (هر چند ثانیه یک چشمک کوتاه). */
.connection-lamp.is-online .connection-lamp-bulb i { animation: connectionLampTwinkle 2.6s ease-in-out infinite; }
@keyframes connectionLampTwinkle {
  0%, 70%, 100% { opacity: 1; box-shadow: 0 0 0 4px var(--lamp-halo); }
  82% { opacity: .55; box-shadow: 0 0 0 2px var(--lamp-halo); }
}
@keyframes connectionLampBlink { 50% { opacity: .25; } }
@keyframes connectionLampPulse { 50% { opacity: .5; transform: scale(.86); } }
@media (prefers-reduced-motion: reduce) {
  .connection-lamp, .connection-lamp .connection-lamp-bulb, .connection-lamp .connection-lamp-bulb i, .connection-lamp .connection-lamp-copy { animation: none !important; }
}


/* موبایل */
@media (max-width: 768px) {
  .connection-lamp { min-height: 38px; padding: 0 6px; }
  .connection-lamp-copy small { display: none; }
  .menu {
    width: calc(100% - 72px);
    margin-left: 72px;
    top: 7px;
    padding: 6px 7px;
    border-radius: 16px;
  }
  .menu-items {
    gap: 3px;
  }
  .menu-item { min-height: 38px; padding: 0 11px; font-size: 11px; }
  .menu-dot { width: 6px; height: 6px; flex-basis: 6px; }
  .notification-badge {
    top: -6px;
    left: -6px;
    min-width: 21px;
    height: 21px;
    font-size: 10px;
  }
}

:global(.dark) .menu {
  border-color: #2c3038;
  background: #1a1c22;
  box-shadow: 0 12px 32px rgba(0, 0, 0, .35);
}

:global(.dark) .menu-item {
  background: transparent !important;
  color: #f1f3f4 !important;
}

:global(.dark) .menu-item:hover {
  border-color: #5b6472;
  background: #2a2f3a !important;
  color: #fff !important;
}

:global(.dark) .menu-item.active {
  background: #2f3542 !important;
  color: #fff !important;
  box-shadow: inset 0 0 0 1px #5b6472;
}

:global(.dark) .menu-dot {
  background: #9aa0a6;
  box-shadow: 0 0 0 3px rgba(154, 160, 166, .15);
}

:global(.dark) .more-submenu {
  border-color: #2c3038;
  background: #1a1c22;
}

:global(.dark) .more-submenu button {
  color: #c5cad3;
}

:global(.dark) .more-submenu button:hover,
:global(.dark) .more-submenu button.active {
  background: #22252d;
  color: #e8eaed;
}
</style>

<style>
html body.dark .more-submenu,
html #app.dark .more-submenu {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  box-shadow: 0 18px 48px rgba(0, 0, 0, .45) !important;
}
html body.dark .more-submenu button,
html #app.dark .more-submenu button {
  background: transparent !important;
  color: #e8eaed !important;
}
html body.dark .more-submenu button:hover,
html body.dark .more-submenu button.active,
html #app.dark .more-submenu button:hover,
html #app.dark .more-submenu button.active {
  background: #2a2f3a !important;
  color: #f1f3f4 !important;
}
</style>
