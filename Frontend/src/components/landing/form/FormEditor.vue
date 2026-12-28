<template>
  <div class="fe" :class="{ 'is-dark': dark }" dir="rtl">
    <!-- نوار بالا: راست = تب‌ها، چپ = ذخیره / پیش‌نمایش / آمار / پیامک -->
    <header class="fe-top">
      <button type="button" class="fe-ib" title="بازگشت به فهرست" aria-label="بازگشت" @click="requestBack"><LIcon name="back" :size="20" /></button>
      <div class="fe-tabs" role="tablist">
        <button type="button" role="tab" :class="{ on: tab === 'design' }" @click="tab = 'design'"><LIcon name="pages" :size="16" /> طراحی فرم</button>
        <button type="button" role="tab" :class="{ on: tab === 'responses' }" @click="tab = 'responses'"><LIcon name="list" :size="16" /> پاسخ‌ها</button>
      </div>
      <button type="button" class="fe-title" title="تنظیمات فرم" @click="selectSettings">
        <strong>{{ page.title || 'بدون نام' }}</strong>
        <small :class="statusClass">{{ statusText }}</small>
      </button>
      <div class="fe-top__tools">
        <button v-if="canEdit" type="button" class="fe-ib" :class="{ on: sel.kind === 'settings' && tab === 'design' }" title="تنظیمات فرم" aria-label="تنظیمات" @click="selectSettings"><LIcon name="gear" :size="19" /></button>
        <button type="button" class="fe-ib" title="ارسال پیامک" aria-label="ارسال پیامک" @click="$emit('open-sms', page)"><LIcon name="sms" :size="19" /></button>
        <button type="button" class="fe-ib hide-xs" title="آمار بازدید و تکمیل" aria-label="آمار" @click="$emit('open-stats', page)"><LIcon name="chart" :size="19" /></button>
        <button type="button" class="fe-btn ghost" title="پیش‌نمایش" @click="previewOpen = true"><LIcon name="eye" :size="17" /><span class="hide-xs">پیش‌نمایش</span></button>
        <button v-if="canEdit" type="button" class="fe-btn primary" :disabled="saving || !dirty" @click="save()"><LIcon :name="saving ? 'clock' : 'save'" :size="17" /><span>{{ saving ? 'ذخیره…' : 'ذخیره' }}</span></button>
      </div>
    </header>

    <FormResponses v-if="tab === 'responses'" :page="page" :dark="dark" />

    <div v-else-if="!canEdit" class="fe-readonly">
      <p><LIcon name="lock" :size="16" /> دسترسی شما به این فرم «مشاهده» است؛ طراحی قابل ویرایش نیست.</p>
      <div class="fe-readonly__frame"><FormRenderer :content="page.content" :settings="page.settings" mode="preview" /></div>
    </div>

    <div v-else class="fe-body">
      <!-- ابزارها (راست) -->
      <aside class="fe-palette" :class="{ open: sheet === 'palette' }" aria-label="ابزارها">
        <div class="fe-sheet-head">
          <b>{{ insertAt ? 'افزودن زیر المان انتخاب‌شده' : 'ابزارها' }}</b>
          <button type="button" class="fe-ib sm" aria-label="بستن" @click="sheet = null"><LIcon name="close" :size="18" /></button>
        </div>
        <div class="fe-palette__scroll">
          <p class="fe-tip">روی ابزار بزنید یا آن را داخل صفحه بکشید.</p>
          <section v-for="g in FORM_GROUPS" :key="g.key" class="fe-pg">
            <h4>{{ g.label }}</h4>
            <draggable
              :list="paletteByGroup[g.key]"
              item-key="type"
              :group="{ name: 'fe-el', pull: 'clone', put: false }"
              :sort="false"
              :clone="(def) => createFormElement(def.type)"
              class="fe-pg__list"
              @end="onPaletteDrop"
            >
              <template #item="{ element: def }">
                <button type="button" class="fe-tool" @click="addElement(def.type)">
                  <span class="fe-tool__ic"><LIcon :name="def.icon" :size="19" /></span>
                  <span class="fe-tool__tx"><b>{{ def.label }}</b><small>{{ def.hint }}</small></span>
                </button>
              </template>
            </draggable>
          </section>
        </div>
      </aside>

      <!-- بوم -->
      <main class="fe-canvas" @click="selectSettings(false)">
        <div class="fe-frame" :class="`tpl-${page.settings.template === 'line' ? 'line' : 'box'}`" :style="frameStyle">
          <div v-if="page.settings.bgImage" class="fe-frame__bg" :style="{ backgroundImage: `url('${page.settings.bgImage}')`, opacity: (page.settings.bgOpacity ?? 35) / 100 }"></div>
          <draggable v-model="pages" item-key="id" handle=".fe-page__drag" :animation="200" ghost-class="fe-ghost" class="fe-pages">
            <template #item="{ element: pg, index: pi }">
              <section class="fe-page" :class="{ sel: sel.kind === 'page' && sel.pid === pg.id }" @click.stop="selectPage(pg)">
                <header class="fe-page__bar" @click.stop="selectPage(pg)">
                  <span class="fe-page__drag" title="جابه‌جایی صفحه"><LIcon name="drag" :size="15" /></span>
                  <input v-model="pg.title" class="fe-page__name" maxlength="120" :aria-label="`نام صفحهٔ ${pi + 1}`" @click.stop>
                  <button type="button" title="کپی صفحه" aria-label="کپی صفحه" @click.stop="duplicatePage(pi)"><LIcon name="copy" :size="15" /></button>
                  <button type="button" class="danger" title="حذف صفحه" aria-label="حذف صفحه" :disabled="pages.length < 2" @click.stop="removePage(pi)"><LIcon name="trash" :size="15" /></button>
                </header>

                <draggable
                  :list="pg.elements"
                  item-key="id"
                  group="fe-el"
                  handle=".fe-el__drag"
                  :animation="180"
                  ghost-class="fe-ghost"
                  class="fe-els"
                  :data-pid="pg.id"
                  @add="onAdded(pg, $event)"
                >
                  <template #item="{ element: el, index: ei }">
                    <div :id="`fe-${el.id}`" class="fe-el" :class="[`t-${el.type}`, { sel: sel.eid === el.id, 'is-hidden': el.props.hidden }]" @click.stop="selectElement(pg, el)">
                      <div class="fe-el__tools" @click.stop>
                        <span class="fe-el__drag" title="جابه‌جایی"><LIcon name="drag" :size="14" /></span>
                        <button
                          v-if="isQuestion(el.type)"
                          type="button"
                          class="star"
                          :class="{ on: el.props.required }"
                          :title="el.props.required ? 'الزامی — برای اختیاری‌کردن بزنید' : 'اختیاری — برای الزامی‌کردن بزنید'"
                          aria-label="الزامی"
                          @click="el.props.required = !el.props.required"
                        ><LIcon name="star" :size="14" /></button>
                        <button type="button" title="تکثیر" aria-label="تکثیر" @click="duplicateElement(pg, ei)"><LIcon name="copy" :size="14" /></button>
                        <button
                          type="button"
                          class="eye"
                          :class="{ off: el.props.hidden }"
                          :title="el.props.hidden ? 'در فرم منتشرشده پنهان است — برای نمایش بزنید' : 'نمایش داده می‌شود — برای پنهان‌کردن موقت بزنید'"
                          :aria-label="el.props.hidden ? 'نمایش در فرم' : 'پنهان‌کردن از فرم'"
                          :aria-pressed="!!el.props.hidden"
                          @click="el.props.hidden = !el.props.hidden"
                        ><LIcon :name="el.props.hidden ? 'eyeOff' : 'eye'" :size="14" /></button>
                        <button type="button" class="danger" title="حذف" aria-label="حذف" @click="removeElement(pg, ei)"><LIcon name="trash" :size="14" /></button>
                      </div>
                      <span v-if="el.props.hidden" class="fe-el__hidden"><LIcon name="eyeOff" :size="13" /> پنهان از فرم منتشرشده</span>
                      <FormField :element="el" mode="edit" :template="page.settings.template" :quiz="!!page.settings.quiz" />
                      <button type="button" class="fe-el__add" title="افزودن آیتم بعدی" aria-label="افزودن آیتم بعدی" @click.stop="openInsert(pg, ei)"><LIcon name="plus" :size="14" /></button>
                      <div v-if="quick && quick.eid === el.id" class="fe-quick" @click.stop>
                        <button v-for="def in FORM_ELEMENTS" :key="def.type" type="button" @click="addElement(def.type, { pid: pg.id, index: ei + 1 })"><LIcon :name="def.icon" :size="16" /><span>{{ def.label }}</span></button>
                        <button type="button" class="x" aria-label="بستن" @click="quick = null"><LIcon name="close" :size="15" /></button>
                      </div>
                    </div>
                  </template>
                  <template #footer>
                    <button v-if="!pg.elements.length" type="button" class="fe-empty" @click.stop="openInsert(pg, -1)">
                      <LIcon name="plus" :size="16" /> ابزار را اینجا بکشید یا برای افزودن بزنید
                    </button>
                    <div v-if="quick && quick.pid === pg.id && quick.eid === null" class="fe-quick" @click.stop>
                      <button v-for="def in FORM_ELEMENTS" :key="def.type" type="button" @click="addElement(def.type, { pid: pg.id, index: 0 })"><LIcon :name="def.icon" :size="16" /><span>{{ def.label }}</span></button>
                      <button type="button" class="x" aria-label="بستن" @click="quick = null"><LIcon name="close" :size="15" /></button>
                    </div>
                  </template>
                </draggable>

                <!-- دکمه‌های این صفحه (برای تنظیم روی آن بزنید) -->
                <div class="fe-nav" :style="{ justifyContent: { right: 'flex-start', left: 'flex-end', center: 'center' }[pg.nav.align || 'center'] }" title="تنظیم دکمه‌های این صفحه" @click.stop="selectPage(pg)">
                  <span v-if="pi > 0" class="fe-nav__btn ghost" :style="navStyle(pg, true)">{{ pg.nav.prevText || 'مرحلهٔ قبل' }}</span>
                  <span v-if="page.settings.autoAdvance && pi < pages.length - 1" class="fe-nav__auto">بعد از پاسخ، خودکار به مرحلهٔ بعد می‌رود</span>
                  <span v-else class="fe-nav__btn" :style="navStyle(pg)">{{ pi === pages.length - 1 ? (pg.nav.submitText || 'ارسال') : (pg.nav.nextText || 'مرحلهٔ بعد') }}</span>
                </div>
              </section>
            </template>
            <template #footer>
              <button type="button" class="fe-addpage" @click.stop="addPage"><LIcon name="plus" :size="16" /> افزودن صفحهٔ جدید</button>
            </template>
          </draggable>
        </div>
      </main>

      <!-- تنظیمات (چپ) -->
      <aside class="fe-inspector" :class="{ open: sheet === 'inspector' }" aria-label="تنظیمات">
        <div class="fe-sheet-head">
          <b>{{ inspectorTitle }}</b>
          <button type="button" class="fe-ib sm" aria-label="بستن" @click="sheet = null"><LIcon name="close" :size="18" /></button>
        </div>
        <div class="fe-inspector__scroll">
          <LandingInspector
            v-if="sel.kind === 'element' && selectedElement && ['cover', 'image'].includes(selectedElement.type)"
            :key="`li-${sel.eid}`"
            kind="element"
            :target="selectedElement"
            :page="page"
            :context="context"
          />
          <FormInspector
            v-if="!(sel.kind === 'element' && selectedElement && ['cover', 'image'].includes(selectedElement.type)) || selectedElement?.type === 'cover'"
            :key="`fi-${sel.kind}-${sel.eid || sel.pid || 'settings'}`"
            :kind="sel.kind"
            :target="sel.kind === 'element' ? selectedElement : selectedPage"
            :page="page"
            :context="context"
            :is-first-page="selectedPageIndex === 0"
            @copy-link="copyLink"
            @open-qr="$emit('open-qr', page)"
          />
        </div>
      </aside>
    </div>

    <!-- نوار پایین موبایل -->
    <nav v-if="tab === 'design' && canEdit" class="fe-dock">
      <button type="button" @click="sheet = 'palette'"><LIcon name="plus" :size="20" /><span>ابزار</span></button>
      <button type="button" @click="addPage"><LIcon name="pages" :size="20" /><span>صفحه</span></button>
      <button type="button" :class="{ on: sheet === 'inspector' }" @click="sheet = 'inspector'"><LIcon name="gear" :size="20" /><span>تنظیمات</span></button>
    </nav>
    <div v-if="sheet" class="fe-backdrop" @click="sheet = null"></div>

    <!-- پیش‌نمایش -->
    <Teleport to="body">
      <div v-if="previewOpen" class="fe-preview" dir="rtl">
        <header>
          <b>پیش‌نمایش فرم</b>
          <button type="button" class="fe-ib" aria-label="بستن پیش‌نمایش" @click="previewOpen = false"><LIcon name="close" :size="20" /></button>
        </header>
        <div class="fe-preview__device">
          <div class="le-preview__scroll fr-scroll">
            <FormRenderer :key="previewKey" :content="page.content" :settings="page.settings" mode="preview" in-device :submit="previewSubmit" />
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
import LIcon from '../LIcon.vue'
import LandingInspector from '../LandingInspector.vue'
import { hideAppChrome, showAppChrome } from '../chrome'
import { clone, landingUrl, uid } from '../schema'
import FormField from './FormField.vue'
import FormInspector from './FormInspector.vue'
import FormRenderer from './FormRenderer.vue'
import FormResponses from './FormResponses.vue'
import { FORM_ELEMENTS, FORM_GROUPS, createFormElement, createFormPage, defaultFormSettings, defaultNav, formDef, formVars, isQuestion, reidPage, splitPagesForAutoAdvance } from './formSchema'

const AUTOSAVE_MS = 4000

export default {
  name: 'FormEditor',
  components: { draggable, LIcon, LandingInspector, FormField, FormInspector, FormRenderer, FormResponses },
  provide() { return { lp: { mode: 'edit', track: () => {}, autoplayOwner: '' } } },
  props: {
    initialPage: { type: Object, required: true },
    context: { type: Object, default: () => ({}) },
    dark: Boolean,
    initialTab: { type: String, default: 'design' },
  },
  emits: ['back', 'saved', 'open-stats', 'open-sms', 'open-qr'],
  data() {
    const page = clone(this.initialPage)
    page.settings = { ...defaultFormSettings(), ...(Array.isArray(page.settings) ? {} : page.settings || {}) }
    const pages = Array.isArray(page.content?.pages) && page.content.pages.length ? page.content.pages : [createFormPage(0)]
    pages.forEach((p) => { p.nav = { ...defaultNav(), ...(p.nav && !Array.isArray(p.nav) ? p.nav : {}) }; p.elements = p.elements || [] })
    page.content = { pages }
    page.password_protected = !!page.password_protected
    page.has_password = !!page.has_password
    page.passwordDraft = ''
    page.clearPassword = false
    return {
      FORM_ELEMENTS,
      FORM_GROUPS,
      page,
      tab: ['view'].includes(this.initialPage.my_level) ? 'responses' : this.initialTab,
      sel: { kind: 'settings', pid: null, eid: null },
      sheet: null,
      quick: null,
      insertAt: null,
      previewOpen: false,
      previewKey: 0,
      dirty: false,
      saving: false,
      savedAt: null,
      saveError: '',
      lastSnapshot: '',
      autosaveTimer: null,
    }
  },
  computed: {
    canEdit() { return ['edit', 'owner'].includes(this.page.my_level) },
    paletteByGroup() { return Object.fromEntries(FORM_GROUPS.map((g) => [g.key, FORM_ELEMENTS.filter((e) => e.group === g.key)])) },
    pages: {
      get() { return this.page.content.pages },
      set(v) { this.page.content.pages = v },
    },
    frameStyle() { return { ...formVars(this.page.settings), background: this.page.settings.bgColor || '#f5f7fb' } },
    selectedPage() { return this.pages.find((p) => p.id === this.sel.pid) || null },
    selectedPageIndex() { return this.pages.findIndex((p) => p.id === this.sel.pid) },
    selectedElement() {
      for (const p of this.pages) {
        const el = p.elements.find((e) => e.id === this.sel.eid)
        if (el) return el
      }
      return null
    },
    inspectorTitle() {
      if (this.sel.kind === 'element') return `تنظیمات ${formDef(this.selectedElement?.type)?.label || 'المان'}`
      if (this.sel.kind === 'page') return 'صفحه و دکمه‌های آن'
      return 'تنظیمات فرم'
    },
    statusText() {
      if (this.saving) return 'در حال ذخیره…'
      if (this.saveError) return this.saveError
      if (this.dirty) return this.page.settings.autosave ? 'تغییرات — ذخیرهٔ خودکار…' : 'تغییرات ذخیره نشده'
      if (this.savedAt) return `ذخیره شد ${this.savedAt}`
      return this.page.is_active ? 'فعال' : 'خاموش'
    },
    statusClass() { return { warn: this.dirty && !this.saving, err: !!this.saveError, ok: !this.dirty && this.savedAt } },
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
        clearTimeout(this.autosaveTimer)
        if (this.page.settings.autosave && this.canEdit) {
          this.autosaveTimer = setTimeout(() => { if (this.dirty) this.save(true) }, AUTOSAVE_MS)
        }
      },
    },
    'page.settings.autoAdvance'(on) {
      if (!on) return
      const before = this.pages.length
      this.keepOneQuestionPerPage()
      if (this.pages.length > before) this.toast('هر سؤال در صفحهٔ خودش قرار گرفت')
    },
    previewOpen(v) { if (v) this.previewKey += 1 },
  },
  created() { this.lastSnapshot = this.snapshot() },
  mounted() {
    hideAppChrome()
    window.addEventListener('keydown', this.onKey)
    window.addEventListener('beforeunload', this.onBeforeUnload)
  },
  beforeUnmount() {
    showAppChrome()
    window.removeEventListener('keydown', this.onKey)
    window.removeEventListener('beforeunload', this.onBeforeUnload)
    clearTimeout(this.autosaveTimer)
  },
  methods: {
    isQuestion,
    createFormElement,
    snapshot() {
      return JSON.stringify({
        title: this.page.title,
        content: this.page.content,
        settings: this.page.settings,
        is_active: this.page.is_active,
        password_protected: !!this.page.password_protected,
        passwordDraft: this.page.passwordDraft || '',
        clearPassword: !!this.page.clearPassword,
      })
    },
    /** در حالت خودکار، افزودن، کشیدن یا تکثیر سؤال هم نمی‌تواند دو سؤال را در یک صفحه نگه دارد. */
    keepOneQuestionPerPage() {
      if (!this.page.settings.autoAdvance) return
      const next = splitPagesForAutoAdvance(this.pages)
      if (next === this.pages) return
      this.pages = next
      if (this.sel.eid) this.sel = { ...this.sel, pid: next.find((p) => p.elements.some((e) => e.id === this.sel.eid))?.id || null }
      else if (this.sel.pid && !next.some((p) => p.id === this.sel.pid)) this.selectSettings(false)
    },
    isMobile() { return window.matchMedia('(max-width: 1023px)').matches },
    navStyle(pg, ghost = false) {
      const n = pg.nav || {}
      const color = n.color || this.page.settings.accent || '#2563eb'
      const pad = { sm: '7px 14px', md: '10px 20px', lg: '13px 28px' }[n.size || 'md']
      return { padding: pad, borderRadius: `${Number(n.radius ?? 12)}px`, background: ghost ? 'transparent' : color, color: ghost ? color : (n.textColor || '#fff'), borderColor: color }
    },

    // ---------------- انتخاب
    selectSettings(open = true) {
      this.quick = null
      this.sel = { kind: 'settings', pid: null, eid: null }
      if (open !== false && this.isMobile()) this.sheet = 'inspector'
    },
    selectPage(pg) {
      this.quick = null
      this.sel = { kind: 'page', pid: pg.id, eid: null }
      if (this.isMobile()) this.sheet = 'inspector'
    },
    selectElement(pg, el) {
      const again = this.sel.eid === el.id
      this.sel = { kind: 'element', pid: pg.id, eid: el.id }
      if (this.quick && this.quick.eid !== el.id) this.quick = null
      if (again && this.isMobile()) this.sheet = 'inspector'
    },
    openInsert(pg, ei) {
      this.quick = { pid: pg.id, eid: ei >= 0 ? pg.elements[ei].id : null }
    },

    // ---------------- صفحه
    addPage() {
      const pg = createFormPage(this.pages.length)
      const prevNav = this.pages[this.pages.length - 1]?.nav
      if (prevNav) pg.nav = { ...clone(prevNav) }
      this.pages.push(pg)
      this.selectPage(pg)
      this.$nextTick(() => this.$el.querySelector('.fe-addpage')?.scrollIntoView({ behavior: 'smooth', block: 'end' }))
    },
    duplicatePage(i) {
      const copy = reidPage(this.pages[i])
      copy.title = `${this.pages[i].title} (کپی)`
      this.pages.splice(i + 1, 0, copy)
      this.selectPage(copy)
    },
    async removePage(i) {
      if (this.pages.length < 2) return
      const pg = this.pages[i]
      if (pg.elements.length) {
        const res = await Swal.fire({ icon: 'warning', title: `حذف «${pg.title}»`, text: `${pg.elements.length.toLocaleString('fa-IR')} المان این صفحه هم حذف می‌شود.`, showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'انصراف', confirmButtonColor: '#dc2626', reverseButtons: true })
        if (!res.isConfirmed) return
      }
      this.pages.splice(i, 1)
      this.selectSettings(false)
    },

    // ---------------- المان
    targetForInsert() {
      if (this.sel.kind === 'element' && this.selectedElement) {
        const pg = this.pages.find((p) => p.id === this.sel.pid)
        return { pg, index: pg.elements.indexOf(this.selectedElement) + 1 }
      }
      const pg = this.selectedPage || this.pages[this.pages.length - 1]
      return { pg, index: pg.elements.length }
    },
    addElement(type, at = null) {
      let pg
      let index
      if (at) {
        pg = this.pages.find((p) => p.id === at.pid)
        index = at.index
      } else {
        ({ pg, index } = this.targetForInsert())
      }
      if (!pg) return
      const el = createFormElement(type)
      if (type === 'cover') index = 0
      pg.elements.splice(index, 0, el)
      this.quick = null
      this.sel = { kind: 'element', pid: pg.id, eid: el.id }
      if (isQuestion(type)) this.keepOneQuestionPerPage()
      this.sheet = this.isMobile() ? 'inspector' : null
      this.$nextTick(() => document.getElementById(`fe-${el.id}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }))
    },
    onAdded(pg, evt) {
      const el = pg.elements[evt.newIndex]
      if (el) this.sel = { kind: 'element', pid: pg.id, eid: el.id }
      this.$nextTick(() => { if (this.pages.some((p) => p.elements.filter((e) => isQuestion(e.type)).length > 1)) this.keepOneQuestionPerPage() })
    },
    onPaletteDrop() { this.sheet = null },
    duplicateElement(pg, i) {
      const src = pg.elements[i]
      const copy = { ...clone(src), id: uid('e') }
      if (copy.type === 'choice') {
        const map = {}
        copy.props.options = copy.props.options.map((o) => { const id = uid('o'); map[o.id] = id; return { ...o, id } })
        copy.props.correct = (copy.props.correct || []).map((c) => map[c]).filter(Boolean)
      }
      pg.elements.splice(i + 1, 0, copy)
      this.sel = { kind: 'element', pid: pg.id, eid: copy.id }
      if (isQuestion(copy.type)) this.keepOneQuestionPerPage()
    },
    removeElement(pg, i) {
      pg.elements.splice(i, 1)
      this.sel = { kind: 'page', pid: pg.id, eid: null }
      this.quick = null
    },

    // ---------------- ذخیره
    async save(silent = false) {
      if (this.saving || !this.canEdit) return false
      this.saving = true
      const snap = this.snapshot()
      try {
        const payload = {
          title: this.page.title || 'بدون نام',
          content: this.page.content,
          settings: this.page.settings,
          is_active: this.page.is_active,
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
        this.saveError = status === 409 ? 'نسخهٔ جدیدتری روی سرور است' : 'ذخیره نشد'
        if (!silent || status === 409) Swal.fire({ icon: status === 409 ? 'warning' : 'error', text: error.response?.data?.message || 'ذخیره انجام نشد.', confirmButtonText: 'باشه' })
        if (status === 409) this.page.settings.autosave = false
        return false
      } finally {
        this.saving = false
      }
    },
    async requestBack() {
      if (this.dirty && this.canEdit) {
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
    onBeforeUnload(e) { if (this.dirty && this.canEdit) { e.preventDefault(); e.returnValue = '' } },
    onKey(e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); this.save() }
      if (e.key === 'Escape') { this.previewOpen = false; this.sheet = null; this.quick = null }
    },
    async previewSubmit() {
      await new Promise((r) => setTimeout(r, 400))
      return { message: `${this.page.settings.thankYou || 'پاسخ شما ثبت شد.'}\n(پیش‌نمایش — پاسخی ذخیره نشد)` }
    },
    async copyLink() {
      const url = landingUrl(this.page.slug)
      try { await navigator.clipboard.writeText(url); this.toast('لینک کپی شد') } catch { window.prompt('لینک فرم:', url) }
    },
    toast(text) { Swal.fire({ toast: true, position: 'top', icon: 'success', title: text, showConfirmButton: false, timer: 1700 }) },
  },
}
</script>

<style scoped>
/* کنترل‌های مشترک لندینگ (Field و ToggleField) رنگشان را از ‎--le-*‎ می‌گیرند. */
.fe { --le-text: var(--text); --le-muted: var(--muted); --le-soft: var(--soft); --le-border: var(--border); --bg: #eef2f7; --card: #fff; --border: #e5e9f0; --soft: #f1f5f9; --text: #0f172a; --muted: #64748b;
  position: fixed; inset: 0; z-index: 1000; display: flex; flex-direction: column; background: var(--bg); color: var(--text); font-family: Vazir, sans-serif; }
.fe.is-dark { --bg: #121316; --card: #1a1c22; --border: #2c3038; --soft: #22252d; --text: #e8eaed; --muted: #a3aab5; }
.fe-top { display: flex; align-items: center; gap: 8px; padding: 10px 12px; background: var(--card); border-bottom: 1px solid var(--border); z-index: 5; }
.fe-tabs { display: flex; gap: 2px; padding: 3px; border-radius: 12px; background: var(--soft); }
.fe-tabs button { display: inline-flex; align-items: center; gap: 5px; height: 34px; padding: 0 12px; border: 0; border-radius: 9px; background: transparent; color: var(--muted); font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; white-space: nowrap; }
.fe-tabs button.on { background: var(--card); color: #2563eb; box-shadow: 0 1px 4px rgba(15,23,42,.1); }
.fe-title { flex: 1; min-width: 0; display: grid; text-align: right; border: 0; background: transparent; color: inherit; font: inherit; cursor: pointer; padding: 2px 6px; }
.fe-title strong { font-size: 14.5px; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.fe-title small { font-size: 11.5px; color: var(--muted); }
.fe-title small.warn { color: #d97706; } .fe-title small.err { color: #dc2626; } .fe-title small.ok { color: #16a34a; }
.fe-top__tools { display: flex; align-items: center; gap: 6px; }
.fe-ib { width: 40px; height: 40px; flex: 0 0 40px; border: 1px solid var(--border); border-radius: 12px; background: var(--card); color: var(--muted); display: grid; place-items: center; cursor: pointer; padding: 0; }
.fe-ib.sm { width: 34px; height: 34px; flex-basis: 34px; }
.fe-ib.on { color: #2563eb; border-color: #bfdbfe; background: #eff6ff; }
.fe-btn { height: 40px; display: inline-flex; align-items: center; gap: 6px; border-radius: 12px; padding: 0 14px; font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; border: 1px solid transparent; white-space: nowrap; }
.fe-btn.primary { background: #2563eb; color: #fff; }
.fe-btn.primary:disabled { background: #93c5fd; cursor: default; }
.fe-btn.ghost { background: var(--card); color: var(--text); border-color: var(--border); }

.fe-body { flex: 1; min-height: 0; display: grid; grid-template-columns: 280px 1fr 340px; }
.fe-palette, .fe-inspector { min-height: 0; display: flex; flex-direction: column; background: var(--card); }
.fe-palette { border-left: 1px solid var(--border); }
.fe-inspector { border-right: 1px solid var(--border); }
.fe-sheet-head { display: flex; align-items: center; justify-content: space-between; padding: 12px 14px; border-bottom: 1px solid var(--border); font-size: 14px; }
.fe-sheet-head .fe-ib { display: none; }
.fe-palette__scroll, .fe-inspector__scroll { flex: 1; overflow-y: auto; padding: 12px 14px; overscroll-behavior: contain; }
.fe-tip { margin: 0 0 10px; font-size: 11.5px; color: var(--muted); }
.fe-pg { margin-bottom: 12px; }
.fe-pg h4 { margin: 0 0 6px; font-size: 11.5px; color: var(--muted); }
.fe-pg__list { display: grid; gap: 6px; }
.fe-tool { display: flex; align-items: center; gap: 9px; width: 100%; padding: 8px 9px; border: 1px solid var(--border); border-radius: 13px; background: var(--card); color: inherit; font: inherit; text-align: right; cursor: grab; }
.fe-tool:hover { border-color: #93c5fd; box-shadow: 0 6px 16px rgba(37,99,235,.08); }
.fe-tool__ic { width: 36px; height: 36px; flex: 0 0 36px; border-radius: 10px; display: grid; place-items: center; background: #eff6ff; color: #2563eb; }
.fe-tool__tx { display: grid; min-width: 0; }
.fe-tool__tx b { font-size: 12.5px; }
.fe-tool__tx small { font-size: 10.5px; color: var(--muted); line-height: 1.6; }

.fe-canvas { min-width: 0; overflow-y: auto; padding: 18px 16px 120px; }
.fe-frame { position: relative; max-width: 680px; margin: 0 auto; min-height: 100%; padding: 18px 14px 28px; border-radius: 22px; box-shadow: 0 20px 60px rgba(15,23,42,.1); overflow: hidden; }
.fe-frame__bg { position: absolute; inset: 0; background: center/cover no-repeat; pointer-events: none; }
.fe-pages { position: relative; display: grid; gap: 18px; }
.fe-page { position: relative; display: grid; gap: 14px; padding: 12px 16px 16px; border-radius: 18px; background: var(--f-card, #fff); color: var(--f-text); outline: 1.5px dashed #cbd5e1; outline-offset: -1px; }
.fe-page.sel { outline: 2px solid #2563eb; }
.fe-page__bar { display: flex; align-items: center; gap: 4px; margin: 0 -6px; padding-bottom: 8px; border-bottom: 1px solid #eef2f7; }
.fe-page__drag { width: 28px; height: 28px; display: grid; place-items: center; color: #94a3b8; cursor: grab; touch-action: none; }
.fe-page__name { flex: 1; min-width: 0; border: 0; background: transparent; font: inherit; font-size: 13px; font-weight: 800; color: #334155; padding: 4px; border-radius: 8px; }
.fe-frame .fe-page__name { background: transparent !important; color: #334155 !important; }
.fe-frame .fe-page__name:focus { outline: 1.5px solid #93c5fd; background: #fff !important; }
.fe-page__bar button { width: 30px; height: 30px; border: 0; border-radius: 8px; background: transparent; color: #64748b; display: grid; place-items: center; cursor: pointer; }
.fe-page__bar button:hover { background: #f1f5f9; }
.fe-page__bar .danger { color: #dc2626; }
.fe-page__bar button:disabled { opacity: .3; cursor: default; }
.fe-els { display: grid; gap: 14px; min-height: 50px; }
.fe-el { position: relative; padding: 10px 10px 14px; border-radius: 12px; outline: 1.5px solid transparent; cursor: pointer; }
.fe-el:hover { outline-color: #bfdbfe; }
.fe-el.sel { outline: 2px solid #2563eb; }
.fe-el :deep(input), .fe-el :deep(textarea), .fe-el :deep(select), .fe-el :deep(canvas), .fe-el :deep(a), .fe-el :deep(.ff-opt), .fe-el :deep(.ff-stars button), .fe-el :deep(.ff-pick), .fe-el :deep(.ff-rec__btn), .fe-el :deep(audio) { pointer-events: none; }
.fe-el.t-cover { padding: 0; }
.fe-el__tools { position: absolute; z-index: 4; top: -12px; left: 8px; display: none; gap: 2px; padding: 3px; border-radius: 10px; background: #0f172a; box-shadow: 0 6px 16px rgba(0,0,0,.2); }
.fe-el:hover > .fe-el__tools, .fe-el.sel > .fe-el__tools { display: flex; }
.fe-el__tools button, .fe-el__drag { width: 26px; height: 26px; border: 0; border-radius: 7px; background: transparent; color: #fff; display: grid; place-items: center; cursor: pointer; padding: 0; }
.fe-el__drag { cursor: grab; touch-action: none; }
.fe-el__tools .star.on { color: #fbbf24; }
.fe-el__tools .star.on :deep(svg) { fill: #fbbf24; }
.fe-el__tools .eye.off { color: #fbbf24; }
.fe-el.is-hidden > :not(.fe-el__tools):not(.fe-el__hidden):not(.fe-el__add):not(.fe-quick) { opacity: .4; }
.fe-el__hidden { display: inline-flex; align-items: center; gap: 5px; margin-bottom: 6px; padding: 2px 9px; border-radius: 99px; background: #fef3c7; color: #92400e; font-size: 11px; font-weight: 700; }
.fe-nav__auto { padding: 8px 14px; border-radius: 99px; background: #eff6ff; color: #1d4ed8; font-size: 12px; font-weight: 700; }
.fe-el__tools .danger { color: #fca5a5; }
.fe-el__add { position: absolute; z-index: 3; bottom: -12px; left: 50%; transform: translateX(-50%); width: 24px; height: 24px; border-radius: 50%; border: 1px solid #93c5fd; background: #fff; color: #2563eb; display: none; place-items: center; cursor: pointer; padding: 0; box-shadow: 0 2px 8px rgba(37,99,235,.2); }
.fe-el:hover > .fe-el__add, .fe-el.sel > .fe-el__add { display: grid; }
.fe-quick { position: relative; z-index: 6; margin-top: 16px; display: flex; flex-wrap: wrap; gap: 6px; padding: 10px; border-radius: 14px; background: #fff; border: 1.5px dashed #93c5fd; box-shadow: 0 10px 24px rgba(37,99,235,.1); color: #0f172a; }
.fe-quick button { display: inline-flex; align-items: center; gap: 5px; border: 1px solid #e2e8f0; border-radius: 10px; padding: 6px 9px; background: #f8fafc; font: inherit; font-size: 12px; cursor: pointer; color: inherit; }
.fe-quick button:hover { border-color: #2563eb; color: #2563eb; }
.fe-quick .x { margin-inline-start: auto; }
.fe-empty { width: 100%; display: flex; align-items: center; justify-content: center; gap: 6px; padding: 22px 10px; border: 1.5px dashed #93c5fd; border-radius: 14px; background: rgba(239,246,255,.7); color: #2563eb; font: inherit; font-size: 12.5px; cursor: pointer; }
.fe-nav { display: flex; flex-wrap: wrap; gap: 8px; padding-top: 6px; cursor: pointer; }
.fe-nav__btn { border: 1.5px solid; font-size: 13.5px; font-weight: 800; }
.fe-addpage { width: 100%; display: flex; align-items: center; justify-content: center; gap: 6px; padding: 14px; border: 1.5px dashed #94a3b8; border-radius: 16px; background: rgba(255,255,255,.75); color: #334155; font: inherit; font-size: 13px; font-weight: 800; cursor: pointer; }
.fe-addpage:hover { border-color: #2563eb; color: #2563eb; }
.fe-ghost { opacity: .45; outline: 2px dashed #2563eb !important; }

.fe-readonly { flex: 1; overflow-y: auto; padding: 16px; }
.fe-readonly p { display: flex; align-items: center; gap: 6px; justify-content: center; margin: 0 0 12px; font-size: 13px; color: var(--muted); }
.fe-readonly__frame { max-width: 680px; margin: 0 auto; border-radius: 22px; overflow: hidden; }

.fe-dock, .fe-backdrop { display: none; }
.fe-preview { position: fixed; inset: 0; z-index: 10030; display: flex; flex-direction: column; background: #0f172a; font-family: Vazir, sans-serif; }
.fe-preview header { display: flex; align-items: center; justify-content: space-between; padding: 10px 12px; color: #fff; }
.fe-preview header .fe-ib { background: rgba(255,255,255,.08); border-color: transparent; color: #fff; }
.fe-preview__device { position: relative; flex: 1; width: 100%; max-width: 420px; margin: 0 auto 16px; overflow: hidden; border-radius: 30px; background: #fff; transform: translateZ(0); box-shadow: 0 0 0 8px #1e293b; }
.fe-preview__device .le-preview__scroll { position: absolute; inset: 0; overflow-y: auto; }

@media (max-width: 1279px) { .fe-body { grid-template-columns: 240px 1fr 310px; } }
@media (max-width: 1023px) {
  .fe-body { grid-template-columns: 1fr; }
  .fe-canvas { padding: 10px 8px 100px; }
  .fe-palette, .fe-inspector { position: fixed; z-index: 30; left: 0; right: 0; bottom: 0; max-height: 78vh; height: 70vh; border: 0; border-radius: 24px 24px 0 0; box-shadow: 0 -18px 50px rgba(15,23,42,.22); transform: translateY(105%); transition: transform .3s; }
  .fe-palette.open, .fe-inspector.open { transform: none; }
  .fe-sheet-head .fe-ib { display: grid; }
  .fe-backdrop { display: block; position: fixed; inset: 0; z-index: 29; background: rgba(15,23,42,.35); }
  .fe-dock { display: grid; grid-template-columns: repeat(3, 1fr); position: fixed; z-index: 20; left: 10px; right: 10px; bottom: calc(10px + env(safe-area-inset-bottom)); padding: 6px; border-radius: 20px; background: var(--card); border: 1px solid var(--border); box-shadow: 0 14px 34px rgba(15,23,42,.18); }
  .fe-dock button { display: grid; justify-items: center; gap: 2px; border: 0; border-radius: 14px; padding: 7px 2px; background: transparent; color: var(--muted); font: inherit; font-size: 11px; font-weight: 700; cursor: pointer; }
  .fe-dock button:first-child { background: #2563eb; color: #fff; }
  .fe-el__tools { display: flex; opacity: 0; pointer-events: none; }
  .fe-el.sel > .fe-el__tools { opacity: 1; pointer-events: auto; }
  .fe-el__add { display: grid; }
  .fe-top { flex-wrap: wrap; }
  .fe-tabs { order: 5; width: 100%; }
  .fe-tabs button { flex: 1; justify-content: center; }
  .fe-preview__device { max-width: none; margin: 0; border-radius: 0; box-shadow: none; }
}
@media (max-width: 520px) { .hide-xs { display: none !important; } .fe-btn { padding: 0 11px; } }
</style>
