<template>
  <div class="le" :class="{ 'is-dark': dark }" dir="rtl">
    <!-- نوار بالا -->
    <header class="le-top">
      <button type="button" class="le-ibtn" title="بازگشت به لیست" aria-label="بازگشت" @click="requestBack"><LIcon name="back" :size="20" /></button>
      <button type="button" class="le-title" title="تنظیمات کلی صفحه" @click="selectPage">
        <strong>{{ page.title || 'بدون نام' }}</strong>
        <small :class="statusClass">{{ statusText }}</small>
      </button>
      <div class="le-top__tools">
        <div class="le-device hide-sm" role="group" aria-label="اندازهٔ نمایش">
          <button type="button" :class="{ on: device === 'mobile' }" title="نمای موبایل" @click="device = 'mobile'"><LIcon name="mobile" :size="17" /></button>
          <button type="button" :class="{ on: device === 'desktop' }" title="نمای دسکتاپ" @click="device = 'desktop'"><LIcon name="desktop" :size="17" /></button>
        </div>
        <button type="button" class="le-ibtn" :class="{ on: selection.kind === 'page' }" title="تنظیمات کلی لندینگ" aria-label="تنظیمات کلی" @click="selectPage"><LIcon name="gear" :size="19" /></button>
        <button v-if="canReport" type="button" class="le-ibtn hide-xs" title="گزارش صفحه" aria-label="گزارش" @click="$emit('open-stats', page)"><LIcon name="chart" :size="19" /></button>
        <button type="button" class="le-btn ghost" title="پیش‌نمایش" @click="previewOpen = true"><LIcon name="eye" :size="17" /><span class="hide-xs">پیش‌نمایش</span></button>
        <button type="button" class="le-btn primary" :disabled="saving || !dirty" @click="save()"><LIcon :name="saving ? 'clock' : 'save'" :size="17" /><span>{{ saving ? 'ذخیره…' : 'ذخیره' }}</span></button>
      </div>
    </header>

    <div class="le-body">
      <!-- ابزارها (سمت راست) -->
      <aside class="le-palette" :class="{ open: sheet === 'palette' }" aria-label="المان‌ها">
        <div class="le-sheet-head">
          <b>{{ paletteTarget ? 'افزودن المان به این ستون' : 'افزودن المان' }}</b>
          <button type="button" class="le-ibtn sm" aria-label="بستن" @click="closeSheet"><LIcon name="close" :size="18" /></button>
        </div>
        <div class="le-palette__scroll">
          <section v-for="group in paletteGroups" :key="group.key" class="le-palette__group">
            <h4>{{ group.label }}</h4>
            <button
              v-for="el in paletteElements.filter((e) => e.group === group.key)"
              :key="el.type"
              type="button"
              class="le-tool"
              :class="{ locked: el.module === 'booking' && !context.booking_enabled }"
              @click="addElement(el.type)"
            >
              <span class="le-tool__ic"><LIcon :name="el.type" :size="20" /></span>
              <span class="le-tool__txt">
                <b>{{ el.label }} <em v-if="el.module === 'booking' && !context.booking_enabled">نیاز به ماژول</em></b>
                <small>{{ el.hint }}</small>
              </span>
              <LIcon name="plus" :size="16" class="le-tool__plus" />
            </button>
          </section>
        </div>
      </aside>

      <!-- بوم -->
      <main class="le-canvas" @click="clearSelection">
        <div class="le-frame" :class="`d-${device}`" :style="pageStyle">
          <div v-if="page.settings.bgImage" class="le-frame__bg" :style="{ backgroundImage: `url('${page.settings.bgImage}')`, opacity: Math.max(5, Math.min(100, Number(page.settings.bgOpacity ?? 35))) / 100 }"></div>
          <draggable v-model="containers" item-key="id" handle=".le-c__drag" :animation="200" ghost-class="le-ghost" @start="dragging = true" @end="dragging = false">
            <template #item="{ element: container, index: ci }">
              <div class="le-c-wrap">
                <!-- افزودن کانتینر بالای این کانتینر -->
                <div class="le-add" :class="{ open: addAt === ci }" @click.stop>
                  <button v-if="addAt !== ci" type="button" class="le-add__plus" title="افزودن کانتینر" aria-label="افزودن کانتینر" @click="addAt = ci"><LIcon name="plus" :size="14" /></button>
                  <div v-else class="le-add__choice">
                    <span>نوع کانتینر جدید؟</span>
                    <button type="button" @click="addContainer('full', ci)"><LIcon name="full" :size="18" /> کامل</button>
                    <button type="button" @click="addContainer('split', ci)"><LIcon name="split" :size="18" /> دو ستونه</button>
                    <button v-if="clipboard" type="button" @click="pasteContainer(ci)"><LIcon name="paste" :size="18" /> پیست</button>
                    <button type="button" class="x" aria-label="انصراف" @click="addAt = null"><LIcon name="close" :size="16" /></button>
                  </div>
                </div>

                <section
                  class="le-c"
                  :class="[`is-${container.layout}`, { sel: isSelContainer(container), bleed: container.fullBleed, stack: container.stackOnMobile !== false, rev: container.mobileOrder === 'end' }]"
                  :style="containerStyle(container)"
                  @click.stop="onContainerClick($event, container)"
                >
                  <div class="le-c__bar" @click.stop>
                    <span class="le-c__drag" title="جابه‌جایی با کشیدن"><LIcon name="drag" :size="15" /></span>
                    <span class="le-c__name" @click="selectContainer(container)">{{ container.layout === 'split' ? 'دو ستونه' : 'کانتینر' }} {{ (ci + 1).toLocaleString('fa-IR') }}</span>
                    <button type="button" :disabled="ci === 0" title="بالا" aria-label="انتقال به بالا" @click="moveContainer(ci, -1)"><LIcon name="up" :size="15" /></button>
                    <button type="button" :disabled="ci === containers.length - 1" title="پایین" aria-label="انتقال به پایین" @click="moveContainer(ci, 1)"><LIcon name="down" :size="15" /></button>
                    <button type="button" title="کپی" aria-label="کپی" @click="copyContainer(container)"><LIcon name="copy" :size="15" /></button>
                    <button type="button" title="تکثیر زیر همین" aria-label="تکثیر" @click="duplicateContainer(ci)"><LIcon name="paste" :size="15" /></button>
                    <button type="button" title="تنظیمات کانتینر" aria-label="تنظیمات" @click="selectContainer(container)"><LIcon name="gear" :size="15" /></button>
                    <button type="button" class="danger" title="حذف" aria-label="حذف کانتینر" @click="removeContainer(ci)"><LIcon name="trash" :size="15" /></button>
                  </div>

                  <div class="le-c__grid" :style="gridStyle(container)">
                    <div v-for="(column, col) in container.columns" :key="col" class="le-col" :class="{ target: paletteTarget && paletteTarget.cid === container.id && paletteTarget.col === col }">
                      <draggable
                        :list="column"
                        item-key="id"
                        group="lp-elements"
                        handle=".le-el__drag"
                        :animation="200"
                        ghost-class="le-ghost"
                        class="le-col__list"
                        @start="dragging = true"
                        @end="dragging = false"
                      >
                        <template #item="{ element, index: ei }">
                          <div
                            :id="`le-${element.id}`"
                            class="le-el"
                            :class="{ sel: selection.eid === element.id }"
                            @click.capture="selectElement(container, element)"
                          >
                            <div v-if="selection.eid === element.id" class="le-el__bar" @click.stop>
                              <span class="le-el__drag" title="جابه‌جایی با کشیدن"><LIcon name="drag" :size="14" /></span>
                              <b>{{ labelOf(element.type) }}</b>
                              <button type="button" :disabled="ei === 0" aria-label="بالا" @click="moveElement(column, ei, -1)"><LIcon name="up" :size="14" /></button>
                              <button type="button" :disabled="ei === column.length - 1" aria-label="پایین" @click="moveElement(column, ei, 1)"><LIcon name="down" :size="14" /></button>
                              <button type="button" aria-label="تکثیر" @click="duplicateElement(column, ei)"><LIcon name="copy" :size="14" /></button>
                              <button type="button" class="show-sm" aria-label="تنظیمات" @click="sheet = 'inspector'"><LIcon name="gear" :size="14" /></button>
                              <button type="button" class="danger" aria-label="حذف" @click="removeElement(column, ei)"><LIcon name="trash" :size="14" /></button>
                            </div>
                            <span v-else class="le-el__drag le-el__drag--ghost" title="جابه‌جایی"><LIcon name="drag" :size="14" /></span>
                            <LandingElement :element="element" />
                          </div>
                        </template>
                        <template #footer>
                          <button type="button" class="le-col__add" :class="{ empty: !column.length }" @click.stop="openPaletteFor(container, col)">
                            <LIcon name="plus" :size="15" />
                            <span>{{ column.length ? 'المان' : (container.layout === 'split' ? (col === 0 ? 'ستون راست — افزودن المان' : 'ستون چپ — افزودن المان') : 'افزودن المان') }}</span>
                          </button>
                        </template>
                      </draggable>
                    </div>
                  </div>
                </section>
              </div>
            </template>
            <template #footer>
              <div class="le-add le-add--end" :class="{ open: addAt === containers.length || !containers.length }" @click.stop>
                <button v-if="addAt !== containers.length && containers.length" type="button" class="le-add__plus" title="افزودن کانتینر" aria-label="افزودن کانتینر" @click="addAt = containers.length"><LIcon name="plus" :size="14" /></button>
                <div v-else class="le-add__choice">
                  <span>{{ containers.length ? 'نوع کانتینر جدید؟' : 'صفحه خالی است؛ اولین کانتینر را بسازید' }}</span>
                  <button type="button" @click="addContainer('full', containers.length)"><LIcon name="full" :size="18" /> کامل</button>
                  <button type="button" @click="addContainer('split', containers.length)"><LIcon name="split" :size="18" /> دو ستونه</button>
                  <button v-if="clipboard" type="button" @click="pasteContainer(containers.length)"><LIcon name="paste" :size="18" /> پیست</button>
                  <button v-if="containers.length" type="button" class="x" aria-label="انصراف" @click="addAt = null"><LIcon name="close" :size="16" /></button>
                </div>
              </div>
            </template>
          </draggable>
        </div>
      </main>

      <!-- تنظیمات (سمت چپ) -->
      <aside class="le-inspector" :class="{ open: sheet === 'inspector' }" aria-label="تنظیمات">
        <div class="le-sheet-head">
          <b>{{ inspectorTitle }}</b>
          <button type="button" class="le-ibtn sm" aria-label="بستن" @click="closeSheet"><LIcon name="close" :size="18" /></button>
        </div>
        <div class="le-inspector__scroll">
          <LandingInspector
            :key="inspectorKey"
            :kind="selection.kind"
            :target="inspectorTarget"
            :page="page"
            :context="context"
            :all-elements="allElements"
            @copy-link="copyLink"
            @open-winners="$emit('open-winners', page)"
            @open-store="$emit('open-store', $event)"
            @set-layout="setLayout(inspectorTarget, $event)"
          />
        </div>
      </aside>
    </div>

    <!-- نوار پایین موبایل -->
    <nav class="le-dock">
      <button type="button" @click="openPalette"><LIcon name="plus" :size="20" /><span>المان</span></button>
      <button type="button" @click="addAt = containers.length; scrollCanvasEnd()"><LIcon name="full" :size="20" /><span>کانتینر</span></button>
      <button type="button" :disabled="!canUndo" @click="undo"><LIcon name="back" :size="20" style="transform: scaleX(-1)" /><span>برگشت</span></button>
      <button type="button" :class="{ on: sheet === 'inspector' }" @click="sheet = 'inspector'"><LIcon name="gear" :size="20" /><span>تنظیمات</span></button>
    </nav>
    <div v-if="sheet" class="le-backdrop" @click="closeSheet"></div>

    <!-- پیش‌نمایش -->
    <Teleport to="body">
      <div v-if="previewOpen" class="le-preview" :class="{ 'is-dark': dark }" dir="rtl">
        <header>
          <b>پیش‌نمایش</b>
          <div class="le-device" role="group">
            <button type="button" :class="{ on: previewDevice === 'mobile' }" @click="previewDevice = 'mobile'"><LIcon name="mobile" :size="17" /></button>
            <button type="button" :class="{ on: previewDevice === 'desktop' }" @click="previewDevice = 'desktop'"><LIcon name="desktop" :size="17" /></button>
          </div>
          <button type="button" class="le-ibtn" aria-label="بستن پیش‌نمایش" @click="previewOpen = false"><LIcon name="close" :size="20" /></button>
        </header>
        <div class="le-preview__stage">
          <div class="le-preview__device" :class="`d-${previewDevice}`">
            <div class="le-preview__scroll">
              <LandingRenderer :content="page.content" :settings="page.settings" mode="preview" :api="previewApi" :booking-enabled="!!context.booking_enabled" :clinic="{ name: context.clinic_name, phone: context.clinic_phone }" />
            </div>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script>
import axios from 'axios'
import Swal from 'sweetalert2'
import draggable from 'vuedraggable'
import LIcon from './LIcon.vue'
import LandingElement from './LandingElement.vue'
import LandingInspector from './LandingInspector.vue'
import LandingRenderer from './LandingRenderer.vue'
import { hideAppChrome, showAppChrome } from './chrome'
import { ELEMENTS, ELEMENT_GROUPS, clone, createContainer, createElement, defaultSettings, elementDef, isEmptySegment, landingUrl, reidContainer, uid } from './schema'

const CLIP_KEY = 'lp_clip_container'
const AUTOSAVE_MS = 4000

export default {
  name: 'LandingEditor',
  components: { draggable, LIcon, LandingElement, LandingInspector, LandingRenderer },
  provide() {
    const vm = this
    return {
      lp: {
        mode: 'edit',
        get bookingEnabled() { return !!vm.context.booking_enabled },
        autoplayOwner: '',
        track: () => {},
        submitLead: async () => '',
        spin: async () => ({}),
        openForm: () => {},
        runButton: () => {},
        call: () => {},
      },
    }
  },
  props: {
    initialPage: { type: Object, required: true },
    context: { type: Object, default: () => ({}) },
    dark: Boolean,
    canReport: Boolean,
  },
  emits: ['back', 'saved', 'open-stats', 'open-winners', 'open-store'],
  data() {
    const page = clone(this.initialPage)
    page.settings = { ...defaultSettings(this.context), ...(Array.isArray(page.settings) ? {} : page.settings || {}) }
    page.content = page.content && Array.isArray(page.content.containers) ? page.content : { containers: [] }
    page.password_protected = !!page.password_protected
    page.has_password = !!page.has_password
    page.passwordDraft = ''
    page.clearPassword = false
    return {
      ELEMENTS,
      ELEMENT_GROUPS,
      page,
      selection: { kind: 'page', cid: null, eid: null },
      paletteTarget: null,
      addAt: null,
      sheet: null,
      device: 'mobile',
      previewOpen: false,
      previewDevice: 'mobile',
      dirty: false,
      saving: false,
      savedAt: null,
      saveError: '',
      dragging: false,
      clipboard: this.readClipboard(),
      history: [],
      future: [],
      applyingHistory: false,
      historyTimer: null,
      autosaveTimer: null,
      lastSnapshot: '',
    }
  },
  computed: {
    // صفحهٔ مراقبتی فقط ابزارهای مجاز سرور (کاور، عکس، ویدیو، صدا، متن، پرسش و پاسخ، دکمه) را نشان می‌دهد.
    paletteElements() {
      const allowed = this.context.allowed_elements
      return Array.isArray(allowed) ? this.ELEMENTS.filter((e) => allowed.includes(e.type)) : this.ELEMENTS
    },
    paletteGroups() {
      return this.ELEMENT_GROUPS.filter((g) => this.paletteElements.some((e) => e.group === g.key))
    },
    containers: {
      get() { return this.page.content.containers },
      set(v) { this.page.content.containers = v },
    },
    allElements() { return this.containers.flatMap((c) => c.columns.flat()) },
    pageStyle() {
      const s = this.page.settings
      return {
        '--lp-page-bg': s.bgColor || '#f5f7fb',
        background: s.bgColor || '#f5f7fb',
        color: s.textColor || '#1e293b',
        fontFamily: `${s.font || 'Vazir'}, Vazir, sans-serif !important`,
      }
    },
    selectedContainer() { return this.containers.find((c) => c.id === this.selection.cid) || null },
    selectedElement() { return this.allElements.find((e) => e.id === this.selection.eid) || null },
    inspectorTarget() {
      if (this.selection.kind === 'element') return this.selectedElement
      if (this.selection.kind === 'container') return this.selectedContainer
      return null
    },
    inspectorKey() { return `${this.selection.kind}-${this.selection.eid || this.selection.cid || 'page'}` },
    inspectorTitle() {
      if (this.selection.kind === 'element') return `تنظیمات ${this.labelOf(this.selectedElement?.type)}`
      if (this.selection.kind === 'container') return 'تنظیمات کانتینر'
      return this.context.kind === 'care' ? 'تنظیمات کلی صفحهٔ مراقبتی' : 'تنظیمات کلی لندینگ'
    },
    canUndo() { return this.history.length > 1 },
    canRedo() { return this.future.length > 0 },
    statusText() {
      if (this.saving) return 'در حال ذخیره…'
      if (this.saveError) return this.saveError
      if (this.dirty) return this.page.settings.autosave ? 'تغییرات — ذخیرهٔ خودکار…' : 'تغییرات ذخیره نشده'
      if (this.savedAt) return `ذخیره شد ${this.savedAt}`
      return this.page.is_active ? 'فعال' : 'غیرفعال'
    },
    statusClass() { return { warn: this.dirty && !this.saving, err: !!this.saveError, ok: !this.dirty && this.savedAt } },
    previewApi() {
      return {
        track: () => {},
        lead: async () => { await new Promise((r) => setTimeout(r, 500)); return this.page.settings.thankYou || 'ثبت شد.' },
        spin: async (payload) => {
          const wheel = this.allElements.find((e) => e.id === payload.element_id)
          const segs = (wheel?.props.segments || []).filter((s) => String(s.label || '').trim())
          const index = Math.floor(Math.random() * Math.max(1, segs.length))
          const win = !isEmptySegment(segs[index])
          return { index, prize: segs[index]?.label, win, code: win ? 'DEMO24' : null }
        },
      }
    },
  },
  watch: {
    page: {
      deep: true,
      handler() {
        const snap = this.snapshot()
        if (snap === this.lastSnapshot) return
        this.lastSnapshot = snap
        this.dirty = true
        this.saveError = ''
        if (!this.applyingHistory) {
          clearTimeout(this.historyTimer)
          this.historyTimer = setTimeout(() => this.pushHistory(snap), 350)
        }
        this.scheduleAutosave()
      },
    },
  },
  created() {
    this.lastSnapshot = this.snapshot()
    this.history = [this.lastSnapshot]
    if (!this.containers.length) this.addAt = 0
  },
  mounted() {
    // ویرایشگر تمام‌صفحه است؛ منو و دکمه‌های شناور برنامه (z-index خیلی بالا) موقتاً پنهان می‌شوند.
    hideAppChrome()
    window.addEventListener('keydown', this.onKey)
    window.addEventListener('beforeunload', this.onBeforeUnload)
    window.addEventListener('storage', this.onStorage)
    if (window.matchMedia('(min-width: 1100px)').matches) this.device = 'mobile'
  },
  beforeUnmount() {
    showAppChrome()
    window.removeEventListener('keydown', this.onKey)
    window.removeEventListener('beforeunload', this.onBeforeUnload)
    window.removeEventListener('storage', this.onStorage)
    clearTimeout(this.autosaveTimer)
    clearTimeout(this.historyTimer)
  },
  methods: {
    labelOf(type) { return elementDef(type)?.label || 'المان' },
    snapshot() {
      return JSON.stringify({
        title: this.page.title,
        content: this.page.content,
        settings: this.page.settings,
        is_active: this.page.is_active,
        is_suggested: this.page.is_suggested,
        password_protected: !!this.page.password_protected,
        passwordDraft: this.page.passwordDraft || '',
        clearPassword: !!this.page.clearPassword,
      })
    },
    containerStyle(c) {
      return {
        marginTop: `${Number(c.gapTop ?? 16)}px`,
        background: c.bg || 'transparent',
        padding: `${Math.max(Number(c.padding ?? 16), 0)}px`,
        borderRadius: c.fullBleed ? 0 : `${Number(c.radius || 0)}px`,
      }
    },
    gridStyle(c) {
      if (c.layout !== 'split') return {}
      const r = Math.max(25, Math.min(75, Number(c.ratio || 50)))
      return { '--cols': `${r}fr ${100 - r}fr` }
    },
    isSelContainer(c) { return this.selection.cid === c.id && this.selection.kind === 'container' },
    isMobile() { return window.matchMedia('(max-width: 1023px)').matches },

    // ---------------- انتخاب
    selectPage() {
      this.selection = { kind: 'page', cid: null, eid: null }
      if (this.isMobile()) this.sheet = 'inspector'
    },
    selectContainer(c) {
      this.selection = { kind: 'container', cid: c.id, eid: null }
      this.paletteTarget = null
      if (this.isMobile()) this.sheet = 'inspector'
    },
    onContainerClick(e, c) {
      if (e.target.closest('.le-el') || e.target.closest('.le-col__add')) return
      this.selectContainer(c)
    },
    selectElement(container, element) {
      if (this.dragging) return
      const already = this.selection.eid === element.id
      this.selection = { kind: 'element', cid: container.id, eid: element.id }
      this.paletteTarget = null
      // در موبایل لمس دوم روی المان انتخاب‌شده پنل تنظیمات را باز می‌کند.
      if (already && this.isMobile()) this.sheet = 'inspector'
    },
    clearSelection() {
      this.addAt = null
      if (this.selection.kind !== 'page') this.selection = { kind: 'page', cid: null, eid: null }
      this.paletteTarget = null
    },
    closeSheet() { this.sheet = null; this.paletteTarget = null },
    openPalette() { this.sheet = 'palette' },
    openPaletteFor(container, col) {
      this.paletteTarget = { cid: container.id, col }
      this.selection = { kind: 'container', cid: container.id, eid: null }
      if (this.isMobile()) this.sheet = 'palette'
      else this.$el.querySelector('.le-palette__scroll')?.scrollTo({ top: 0, behavior: 'smooth' })
    },

    // ---------------- کانتینر
    addContainer(layout, index) {
      const c = createContainer(layout)
      this.containers.splice(index, 0, c)
      this.addAt = null
      this.selectContainer(c)
      this.paletteTarget = { cid: c.id, col: 0 }
      if (this.isMobile()) this.sheet = 'palette'
      this.$nextTick(() => this.scrollTo(`.le-c-wrap:nth-child(${index + 1})`))
    },
    moveContainer(i, dir) {
      const j = i + dir
      if (j < 0 || j >= this.containers.length) return
      const [c] = this.containers.splice(i, 1)
      this.containers.splice(j, 0, c)
    },
    copyContainer(c) {
      try {
        localStorage.setItem(CLIP_KEY, JSON.stringify(c))
        this.clipboard = clone(c)
        this.toast('کانتینر کپی شد؛ با دکمهٔ + و «پیست» هر جا (حتی در لندینگ دیگر) بگذارید.')
      } catch {
        this.toast('کپی انجام نشد.')
      }
    },
    pasteContainer(index) {
      if (!this.clipboard) return
      const c = reidContainer(this.clipboard)
      this.containers.splice(index, 0, c)
      this.addAt = null
      this.selectContainer(c)
    },
    duplicateContainer(i) {
      const c = reidContainer(this.containers[i])
      this.containers.splice(i + 1, 0, c)
      this.selectContainer(c)
    },
    async removeContainer(i) {
      const c = this.containers[i]
      const count = c.columns.flat().length
      if (count) {
        const ok = await this.confirm('حذف کانتینر', `این کانتینر ${count.toLocaleString('fa-IR')} المان دارد و همه حذف می‌شوند.`, 'حذف')
        if (!ok) return
      }
      this.containers.splice(i, 1)
      this.selection = { kind: 'page', cid: null, eid: null }
    },
    setLayout(container, layout) {
      if (!container || container.layout === layout) return
      if (layout === 'split') container.columns = [container.columns[0] || [], []]
      else container.columns = [[...(container.columns[0] || []), ...(container.columns[1] || [])]]
      container.layout = layout
    },

    // ---------------- المان
    addElement(type) {
      const def = elementDef(type)
      if (!this.paletteElements.some((e) => e.type === type)) return
      if (def?.module === 'booking' && !this.context.booking_enabled) {
        this.lockedModule()
        return
      }
      const el = createElement(type)
      if (type === 'social') this.prefillSocial(el)
      if (type === 'location' && this.context.clinic_latitude) {
        el.props.lat = Number(this.context.clinic_latitude) || el.props.lat
        el.props.lng = Number(this.context.clinic_longitude) || el.props.lng
        el.props.address = this.context.clinic_address || ''
      }

      let container = null
      let column = null
      let index = null
      if (this.paletteTarget) {
        container = this.containers.find((c) => c.id === this.paletteTarget.cid)
        column = container?.columns[this.paletteTarget.col]
      } else if (this.selection.kind === 'element' && this.selectedElement) {
        container = this.selectedContainer
        column = container?.columns.find((col) => col.includes(this.selectedElement))
        index = column ? column.indexOf(this.selectedElement) + 1 : null
      } else if (this.selection.kind === 'container' && this.selectedContainer) {
        container = this.selectedContainer
        column = container.columns[0]
      }
      if (!column) {
        container = createContainer('full')
        if (type === 'cover') Object.assign(container, { padding: 0, gapTop: 0, fullBleed: true })
        this.containers.push(container)
        column = container.columns[0]
      }
      if (index === null) column.push(el)
      else column.splice(index, 0, el)

      this.paletteTarget = null
      this.selection = { kind: 'element', cid: container.id, eid: el.id }
      this.sheet = this.isMobile() ? 'inspector' : null
      this.$nextTick(() => this.scrollTo(`#le-${el.id}`))
    },
    prefillSocial(el) {
      if (this.context.clinic_instagram_url) el.props.items.instagram = { enabled: true, link: this.context.clinic_instagram_url }
      if (this.context.clinic_phone) el.props.items.phone = { enabled: true, link: this.context.clinic_phone }
      if (this.context.clinic_latitude) el.props.items.map = { enabled: true, link: `https://www.google.com/maps/dir/?api=1&destination=${this.context.clinic_latitude},${this.context.clinic_longitude}` }
    },
    moveElement(column, i, dir) {
      const j = i + dir
      if (j < 0 || j >= column.length) return
      const [el] = column.splice(i, 1)
      column.splice(j, 0, el)
    },
    duplicateElement(column, i) {
      const copy = { ...clone(column[i]), id: uid('e') }
      column.splice(i + 1, 0, copy)
      this.selection = { ...this.selection, eid: copy.id }
    },
    removeElement(column, i) {
      column.splice(i, 1)
      this.selection = { kind: this.selection.cid ? 'container' : 'page', cid: this.selection.cid, eid: null }
      this.sheet = null
    },

    // ---------------- تاریخچه
    pushHistory(snap) {
      if (this.history[this.history.length - 1] === snap) return
      this.history.push(snap)
      if (this.history.length > 60) this.history.shift()
      this.future = []
    },
    applySnapshot(snap) {
      this.applyingHistory = true
      const data = JSON.parse(snap)
      Object.assign(this.page, data)
      this.$nextTick(() => { this.applyingHistory = false })
    },
    undo() {
      if (!this.canUndo) return
      clearTimeout(this.historyTimer)
      this.future.push(this.history.pop())
      this.applySnapshot(this.history[this.history.length - 1])
    },
    redo() {
      if (!this.canRedo) return
      const snap = this.future.pop()
      this.history.push(snap)
      this.applySnapshot(snap)
    },

    // ---------------- ذخیره
    scheduleAutosave() {
      clearTimeout(this.autosaveTimer)
      if (!this.page.settings.autosave) return
      this.autosaveTimer = setTimeout(() => { if (this.dirty && !this.dragging) this.save(true) }, AUTOSAVE_MS)
    },
    async save(silent = false) {
      if (this.saving) return false
      this.saving = true
      const snap = this.snapshot()
      try {
        const payload = {
          title: this.page.title || 'بدون نام',
          content: this.page.content,
          settings: this.page.settings,
          is_active: this.page.is_active,
          is_suggested: this.page.is_suggested,
          password_protected: !!this.page.password_protected,
          updated_at: this.page.updated_at,
        }
        if (this.page.passwordDraft) payload.password = this.page.passwordDraft
        if (this.page.clearPassword) payload.clear_password = true
        const { data } = await axios.put(`/api/landing-pages/${this.page.id}`, payload)
        this.page.updated_at = data.page.updated_at
        this.page.media_bytes = data.page.media_bytes
        this.page.password_protected = !!data.page.password_protected
        this.page.has_password = !!data.page.has_password
        this.page.passwordDraft = ''
        this.page.clearPassword = false
        this.lastSnapshot = this.snapshot()
        if (snap === this.lastSnapshot) this.dirty = false
        this.savedAt = new Date().toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' })
        this.$emit('saved', data.page)
        if (!silent) this.toast('ذخیره شد')
        return true
      } catch (error) {
        const status = error.response?.status
        const message = error.response?.data?.message || 'ذخیره انجام نشد.'
        this.saveError = status === 409 ? 'نسخهٔ جدیدتری روی سرور است' : 'ذخیره نشد'
        if (!silent || status === 409) {
          Swal.fire({ icon: status === 409 ? 'warning' : 'error', title: status === 409 ? 'تداخل ذخیره' : 'خطا', text: message, confirmButtonText: 'باشه', confirmButtonColor: '#2563eb' })
        }
        if (status === 409) this.page.settings.autosave = false
        return false
      } finally {
        this.saving = false
      }
    },
    async requestBack() {
      if (this.dirty) {
        const res = await Swal.fire({
          icon: 'question', title: 'تغییرات ذخیره نشده', text: 'قبل از خروج ذخیره شود؟',
          showCancelButton: true, showDenyButton: true, confirmButtonText: 'ذخیره و خروج', denyButtonText: 'خروج بدون ذخیره', cancelButtonText: 'ماندن',
          confirmButtonColor: '#2563eb', denyButtonColor: '#94a3b8', reverseButtons: true,
        })
        if (res.isDismissed) return
        if (res.isConfirmed && !(await this.save(true))) return
      }
      this.$emit('back')
    },
    onBeforeUnload(e) {
      if (this.dirty) { e.preventDefault(); e.returnValue = '' }
    },
    onKey(e) {
      const mod = e.ctrlKey || e.metaKey
      if (mod && e.key.toLowerCase() === 's') { e.preventDefault(); this.save() }
      if (mod && e.key.toLowerCase() === 'z' && !/INPUT|TEXTAREA/.test(document.activeElement?.tagName || '')) {
        e.preventDefault()
        if (e.shiftKey) this.redo(); else this.undo()
      }
      if (e.key === 'Escape') { this.previewOpen = false; this.closeSheet() }
    },
    onStorage(e) { if (e.key === CLIP_KEY) this.clipboard = this.readClipboard() },
    readClipboard() {
      try { const raw = localStorage.getItem(CLIP_KEY); return raw ? JSON.parse(raw) : null } catch { return null }
    },

    // ---------------- کمکی
    async copyLink() {
      const url = landingUrl(this.page.slug)
      try { await navigator.clipboard.writeText(url); this.toast('لینک کپی شد') } catch { window.prompt('لینک صفحه:', url) }
    },
    scrollTo(selector) {
      const el = this.$el.querySelector(selector)
      el?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    },
    scrollCanvasEnd() {
      this.$nextTick(() => this.scrollTo('.le-add--end'))
    },
    toast(text) {
      Swal.fire({ toast: true, position: 'top', icon: 'success', title: text, showConfirmButton: false, timer: 1800, timerProgressBar: true })
    },
    async confirm(title, text, confirmText) {
      const res = await Swal.fire({ icon: 'warning', title, text, showCancelButton: true, confirmButtonText: confirmText, cancelButtonText: 'انصراف', confirmButtonColor: '#dc2626', reverseButtons: true })
      return res.isConfirmed
    },
    async lockedModule() {
      const res = await Swal.fire({
        icon: 'info', title: 'ماژول وقت‌دهی آنلاین فعال نیست',
        text: 'المان «وقت‌دهی آنلاین» بعد از خرید یا فعال‌سازی این ماژول قابل استفاده است.',
        showCancelButton: true, confirmButtonText: 'مشاهده در فروشگاه', cancelButtonText: 'بستن', confirmButtonColor: '#2563eb', reverseButtons: true,
      })
      if (res.isConfirmed) this.$emit('open-store', 'booking')
    },
  },
}
</script>

<style scoped>
.le { --le-bg: #eef2f7; --le-card: #fff; --le-border: #e5e9f0; --le-soft: #f1f5f9; --le-text: #0f172a; --le-muted: #64748b; --le-input: #fff;
  position: fixed; inset: 0; z-index: 1000; display: flex; flex-direction: column; background: var(--le-bg); color: var(--le-text); font-family: Vazir, sans-serif; }
.le.is-dark { --le-bg: #121316; --le-card: #1a1c22; --le-border: #2c3038; --le-soft: #22252d; --le-text: #e8eaed; --le-muted: #a3aab5; --le-input: #121417; }

/* نوار بالا */
.le-top { display: flex; align-items: center; gap: 8px; padding: 10px 12px; background: var(--le-card); border-bottom: 1px solid var(--le-border); box-shadow: 0 4px 18px rgba(15,23,42,.04); z-index: 5; }
.le-title { flex: 1; min-width: 0; display: grid; text-align: right; border: 0; background: transparent; color: inherit; font: inherit; cursor: pointer; padding: 2px 4px; border-radius: 10px; }
.le-title strong { font-size: 15px; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.le-title small { font-size: 11.5px; color: var(--le-muted); }
.le-title small.warn { color: #d97706; }
.le-title small.err { color: #dc2626; }
.le-title small.ok { color: #16a34a; }
.le-top__tools { display: flex; align-items: center; gap: 6px; }
.le-ibtn { width: 40px; height: 40px; flex: 0 0 40px; border: 1px solid var(--le-border); border-radius: 12px; background: var(--le-card); color: var(--le-muted); display: grid; place-items: center; cursor: pointer; padding: 0; }
.le-ibtn.sm { width: 34px; height: 34px; flex-basis: 34px; border-radius: 10px; }
.le-ibtn.on { color: #2563eb; border-color: #bfdbfe; background: #eff6ff; }
.le-ibtn:disabled { opacity: .4; cursor: default; }
.le-btn { height: 40px; display: inline-flex; align-items: center; gap: 6px; border-radius: 12px; padding: 0 14px; font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; border: 1px solid transparent; white-space: nowrap; }
.le-btn.primary { background: #2563eb; color: #fff; box-shadow: 0 7px 16px rgba(37,99,235,.22); }
.le-btn.primary:disabled { background: #93c5fd; box-shadow: none; cursor: default; }
.le-btn.ghost { background: var(--le-card); color: var(--le-text); border-color: var(--le-border); }
.le-device { display: flex; padding: 3px; gap: 2px; border-radius: 12px; background: var(--le-soft); }
.le-device button { width: 34px; height: 32px; border: 0; border-radius: 9px; background: transparent; color: var(--le-muted); display: grid; place-items: center; cursor: pointer; }
.le-device button.on { background: var(--le-card); color: #2563eb; box-shadow: 0 1px 4px rgba(15,23,42,.1); }

/* بدنه */
.le-body { flex: 1; min-height: 0; display: grid; grid-template-columns: 290px 1fr 340px; }
.le-palette, .le-inspector { min-height: 0; display: flex; flex-direction: column; background: var(--le-card); }
.le-palette { border-left: 1px solid var(--le-border); }
.le-inspector { border-right: 1px solid var(--le-border); }
.le-sheet-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 12px 14px; border-bottom: 1px solid var(--le-border); font-size: 14px; }
.le-sheet-head .le-ibtn { display: none; }
.le-palette__scroll, .le-inspector__scroll { flex: 1; overflow-y: auto; padding: 12px 14px; overscroll-behavior: contain; }
.le-palette__group { display: grid; gap: 6px; margin-bottom: 14px; }
.le-palette__group h4 { margin: 2px 0; font-size: 11.5px; color: var(--le-muted); font-weight: 700; }
.le-tool { display: flex; align-items: center; gap: 10px; width: 100%; padding: 9px 10px; border: 1px solid var(--le-border); border-radius: 14px; background: var(--le-card); color: inherit; font: inherit; text-align: right; cursor: pointer; transition: border-color .15s, transform .15s, box-shadow .15s; }
.le-tool:hover { border-color: #93c5fd; box-shadow: 0 6px 16px rgba(37,99,235,.08); }
.le-tool:active { transform: scale(.985); }
.le-tool__ic { width: 38px; height: 38px; flex: 0 0 38px; border-radius: 11px; display: grid; place-items: center; background: #eff6ff; color: #2563eb; }
.le-tool__txt { flex: 1; min-width: 0; display: grid; gap: 1px; }
.le-tool__txt b { font-size: 13px; }
.le-tool__txt b em { font-style: normal; font-size: 10px; font-weight: 600; color: #b45309; background: #fef3c7; border-radius: 99px; padding: 1px 6px; margin-right: 4px; }
.le-tool__txt small { font-size: 11px; color: var(--le-muted); line-height: 1.7; }
.le-tool__plus { color: #94a3b8; }
.le-tool.locked { opacity: .55; filter: grayscale(.8); }

/* بوم */
.le-canvas { min-width: 0; overflow-y: auto; padding: 18px 16px 120px; overscroll-behavior: contain; }
.le-frame { margin: 0 auto; min-height: 100%; container-type: inline-size; box-shadow: 0 20px 60px rgba(15,23,42,.12); border-radius: 26px; overflow: hidden; padding-bottom: 24px; transition: max-width .3s; }
.le-frame.d-mobile { max-width: 410px; }
.le-frame { position: relative; }
.le-frame__bg { position: absolute; inset: 0; z-index: 0; background: top center/cover no-repeat; pointer-events: none; }
.le-frame > :not(.le-frame__bg) { position: relative; z-index: 1; }
.le-frame.d-desktop { max-width: 1040px; border-radius: 14px; }

.le-c-wrap { position: relative; }
.le-c { position: relative; box-sizing: border-box; outline: 1.5px dashed transparent; outline-offset: -1.5px; transition: outline-color .15s; }
.le-c-wrap:first-child .le-c { margin-top: 0 !important; }
.le-c:hover { outline-color: #bfdbfe; }
.le-c.sel { outline: 2px solid #2563eb; }
.le-c__bar { position: absolute; z-index: 6; top: 6px; left: 6px; display: none; align-items: center; gap: 2px; padding: 3px; border-radius: 11px; background: rgba(15,23,42,.88); color: #fff; box-shadow: 0 8px 20px rgba(0,0,0,.2); }
.le-c:hover > .le-c__bar, .le-c.sel > .le-c__bar { display: flex; }
.le-c__bar button, .le-c__drag { width: 28px; height: 28px; border: 0; border-radius: 8px; background: transparent; color: #fff; display: grid; place-items: center; cursor: pointer; padding: 0; }
.le-c__bar button:hover { background: rgba(255,255,255,.14); }
.le-c__bar button:disabled { opacity: .35; }
.le-c__bar .danger { color: #fca5a5; }
.le-c__drag { cursor: grab; touch-action: none; }
.le-c__name { font-size: 11px; padding: 0 6px; cursor: pointer; white-space: nowrap; }
.le-c__grid { display: grid; gap: 14px; }
.is-split .le-c__grid { grid-template-columns: var(--cols, 1fr 1fr); }
@container (max-width: 640px) {
  .is-split.stack .le-c__grid { grid-template-columns: 1fr; }
  .is-split.stack.rev .le-col:first-child { order: 2; }
}
@container (min-width: 900px) { .le-c:not(.bleed) { margin-inline: 16px; } }
.le-col { min-width: 0; border-radius: 12px; }
.is-split .le-col { outline: 1px dashed rgba(148,163,184,.35); outline-offset: 3px; }
.le-col.target { outline: 2px dashed #2563eb; outline-offset: 3px; }
.le-col__list { display: grid; gap: 12px; min-height: 44px; }
.le-col__add { display: flex; align-items: center; justify-content: center; gap: 5px; margin: 0 auto 0 0; border: 1px dashed #cbd5e1; border-radius: 99px; padding: 5px 12px; background: rgba(255,255,255,.7); color: #64748b; font: inherit; font-size: 11.5px; cursor: pointer; opacity: .75; }
.le-col__add:hover { opacity: 1; border-color: #93c5fd; color: #2563eb; }
.le-col__add.empty { margin: 0; width: 100%; padding: 22px 10px; border-radius: 14px; opacity: 1; background: rgba(239,246,255,.6); color: #2563eb; border-color: #93c5fd; }

.le-el { position: relative; min-width: 0; border-radius: 6px; outline: 1.5px solid transparent; outline-offset: 3px; cursor: pointer; }
.le-el:hover { outline-color: #bfdbfe; }
.le-el.sel { outline: 2px solid #2563eb; }
.le-el :deep(a), .le-el :deep(iframe) { pointer-events: none; }
.le-el__bar { position: absolute; z-index: 8; top: calc(100% + 6px); right: 0; display: flex; align-items: center; gap: 2px; padding: 3px; border-radius: 10px; background: #2563eb; color: #fff; box-shadow: 0 8px 18px rgba(37,99,235,.3); }
.le-el__bar b { font-size: 11px; padding: 0 6px; white-space: nowrap; }
.le-el__bar button, .le-el__bar .le-el__drag { width: 28px; height: 28px; border: 0; border-radius: 7px; background: transparent; color: #fff; display: grid; place-items: center; cursor: pointer; padding: 0; }
.le-el__bar button:disabled { opacity: .4; }
.le-el__bar .danger { color: #fecaca; }
.le-el__drag { cursor: grab; touch-action: none; }
.le-el__drag--ghost { position: absolute; z-index: 6; top: 4px; left: 4px; width: 26px; height: 26px; border-radius: 8px; background: rgba(15,23,42,.7); color: #fff; display: none; place-items: center; }
.le-el:hover > .le-el__drag--ghost { display: grid; }
.le-ghost { opacity: .4; outline: 2px dashed #2563eb !important; }

.le-add { position: relative; z-index: 4; height: 0; display: flex; justify-content: center; }
.le-add__plus { position: absolute; top: -12px; width: 24px; height: 24px; border-radius: 50%; border: 1px solid #cbd5e1; background: #f1f5f9; color: #64748b; display: grid; place-items: center; cursor: pointer; padding: 0; opacity: .85; box-shadow: 0 2px 6px rgba(15,23,42,.08); transition: transform .15s; }
.le-add__plus:hover { transform: scale(1.15); color: #2563eb; border-color: #93c5fd; opacity: 1; }
.le-add.open { height: auto; padding: 12px; }
.le-add--end { height: auto; padding: 22px 12px 8px; }
.le-add__choice { width: 100%; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; padding: 12px; border-radius: 16px; background: #fff; border: 1.5px dashed #93c5fd; color: #334155; box-shadow: 0 10px 24px rgba(37,99,235,.08); }
.le-add__choice span { width: 100%; text-align: center; font-size: 12.5px; color: #64748b; }
.le-add__choice button { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #e2e8f0; border-radius: 12px; padding: 10px 14px; background: #f8fafc; color: #0f172a; font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; }
.le-add__choice button:hover { border-color: #2563eb; color: #2563eb; background: #eff6ff; }
.le-add__choice .x { padding: 10px; }

.le-dock, .le-backdrop, .show-sm { display: none; }

/* پیش‌نمایش */
.le-preview { position: fixed; inset: 0; z-index: 10030; display: flex; flex-direction: column; background: #0f172a; font-family: Vazir, sans-serif; }
.le-preview header { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 12px; color: #fff; }
.le-preview header .le-device { background: rgba(255,255,255,.08); }
.le-preview header .le-device button.on { background: #fff; }
.le-preview header .le-ibtn { background: rgba(255,255,255,.08); border-color: transparent; color: #fff; }
.le-preview__stage { flex: 1; min-height: 0; display: flex; justify-content: center; padding: 0 12px 16px; }
.le-preview__device { position: relative; width: 100%; height: 100%; overflow: hidden; border-radius: 30px; background: #fff; transform: translateZ(0); box-shadow: 0 0 0 8px #1e293b, 0 30px 80px rgba(0,0,0,.5); transition: max-width .3s; }
.le-preview__device.d-mobile { max-width: 400px; }
.le-preview__device.d-desktop { max-width: 1200px; border-radius: 14px; }
.le-preview__scroll { position: absolute; inset: 0; overflow-y: auto; }

/* تبلت و موبایل: پنل‌ها به شیت پایین تبدیل می‌شوند */
@media (max-width: 1279px) { .le-body { grid-template-columns: 250px 1fr 310px; } }
@media (max-width: 1023px) {
  .hide-sm { display: none !important; }
  .show-sm { display: grid; }
  .le-body { grid-template-columns: 1fr; }
  .le-canvas { padding: 0 0 96px; }
  .le-frame, .le-frame.d-mobile, .le-frame.d-desktop { max-width: none; border-radius: 0; box-shadow: none; }
  .le-palette, .le-inspector { position: fixed; z-index: 30; left: 0; right: 0; bottom: 0; max-height: 78vh; border: 0; border-radius: 24px 24px 0 0; box-shadow: 0 -18px 50px rgba(15,23,42,.22); transform: translateY(105%); transition: transform .3s cubic-bezier(.2,.8,.2,1); }
  .le-palette.open, .le-inspector.open { transform: none; }
  .le-inspector { height: 70vh; }
  .le-sheet-head { padding-top: 16px; position: relative; }
  .le-sheet-head::before { content: ''; position: absolute; top: 6px; left: 50%; transform: translateX(-50%); width: 40px; height: 4px; border-radius: 9px; background: #cbd5e1; }
  .le-sheet-head .le-ibtn { display: grid; }
  .le-palette__scroll { padding-bottom: calc(20px + env(safe-area-inset-bottom)); }
  .le-palette__group { grid-template-columns: 1fr 1fr; }
  .le-palette__group h4 { grid-column: 1 / -1; }
  .le-tool { flex-direction: column; text-align: center; gap: 6px; padding: 12px 8px; }
  .le-tool__txt small { display: none; }
  .le-tool__plus { display: none; }
  .le-inspector__scroll { padding-bottom: calc(24px + env(safe-area-inset-bottom)); }
  .le-backdrop { display: block; position: fixed; inset: 0; z-index: 29; background: rgba(15,23,42,.35); }
  .le-dock { display: grid; grid-template-columns: repeat(4, 1fr); position: fixed; z-index: 20; left: 10px; right: 10px; bottom: calc(10px + env(safe-area-inset-bottom)); padding: 6px; border-radius: 20px; background: var(--le-card); border: 1px solid var(--le-border); box-shadow: 0 14px 34px rgba(15,23,42,.18); }
  .le-dock button { display: grid; justify-items: center; gap: 2px; border: 0; border-radius: 14px; padding: 7px 2px; background: transparent; color: var(--le-muted); font: inherit; font-size: 11px; font-weight: 700; cursor: pointer; }
  .le-dock button:first-child { background: #2563eb; color: #fff; }
  .le-dock button.on { color: #2563eb; }
  .le-dock button:disabled { opacity: .4; }
  .le-c__bar { display: flex; opacity: 0; pointer-events: none; }
  .le-c.sel > .le-c__bar { opacity: 1; pointer-events: auto; }
  .le-c:hover { outline-color: transparent; }
  .le-c.sel { outline: 2px solid #2563eb; }
  .le-el:hover { outline-color: transparent; }
  .le-el.sel { outline: 2px solid #2563eb; }
  .le-add__plus { width: 28px; height: 28px; top: -14px; opacity: 1; }
  .le-preview__stage { padding: 0; }
  .le-preview__device, .le-preview__device.d-mobile { max-width: none; border-radius: 0; box-shadow: none; }
}
@media (max-width: 480px) {
  .hide-xs { display: none !important; }
  .le-top { padding: 8px; gap: 6px; }
  .le-btn { padding: 0 12px; }
}
</style>
