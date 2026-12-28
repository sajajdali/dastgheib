<template>
  <!-- چیدمان -->
  <div v-if="type === 'title'" class="ff-title" :style="{ textAlign: p.align || 'right' }">
    <h2 :style="{ fontSize: `${Number(p.size || 22)}px`, color: p.color || undefined }">{{ p.text }}</h2>
    <p v-if="p.sub">{{ p.sub }}</p>
  </div>

  <div v-else-if="type === 'divider'" class="ff-div" :class="`s-${p.style || 'solid'}`" :style="{ '--d-color': p.color || '#cbd5e1', '--d-th': `${Number(p.thickness || 1)}px`, margin: `${Number(p.space ?? 18)}px 0` }">
    <span v-if="p.style === 'dots'">•&nbsp;•&nbsp;•</span>
  </div>

  <LandingElement v-else-if="type === 'cover' || type === 'image'" :element="element" />

  <div v-else-if="type === 'link'" class="ff-link" :style="{ textAlign: p.align || 'center' }">
    <a
      :href="mode === 'edit' ? undefined : safe(p.url)"
      :target="p.newTab !== false ? '_blank' : undefined"
      rel="noopener"
      :style="{ background: p.color || 'var(--f-accent)', color: p.textColor || '#fff', borderRadius: `${Number(p.radius ?? 12)}px` }"
      @click="mode === 'edit' && $event.preventDefault()"
    ><LIcon name="link" :size="16" /> {{ p.text || 'لینک' }}</a>
  </div>

  <!-- سؤال‌ها -->
  <div v-else class="ff-q" :class="[`tpl-${template}`, { err: !!error }]" :data-qid="element.id">
    <label class="ff-label">
      <span>{{ p.label || 'سؤال بدون عنوان' }}</span>
      <b v-if="p.required" class="ff-req" title="الزامی">*</b>
    </label>
    <p v-if="p.help" class="ff-help">{{ p.help }}</p>

    <input v-if="type === 'short'" class="ff-in" type="text" :value="modelValue" :placeholder="p.placeholder" maxlength="500" enterkeyhint="done" @input="set($event.target.value)" @keydown.enter.prevent="$emit('commit')">

    <textarea v-else-if="type === 'long'" class="ff-in" :rows="Number(p.rows || 4)" :value="modelValue" :placeholder="p.placeholder" maxlength="5000" @input="set($event.target.value)"></textarea>

    <input v-else-if="type === 'phone'" class="ff-in ltr" type="tel" inputmode="tel" dir="ltr" :value="modelValue" :placeholder="p.placeholder" maxlength="16" enterkeyhint="done" @input="set($event.target.value)" @keydown.enter.prevent="$emit('commit')">

    <div v-else-if="type === 'date'" class="ff-date">
      <DatePicker
        :model-value="modelValue || ''"
        format="jYYYY/jMM/jDD"
        display-format="jYYYY/jMM/jDD"
        input-class="ff-in"
        :placeholder="p.placeholder"
        :disabled="mode === 'edit'"
        auto-submit
        color="var(--f-accent)"
        @update:model-value="set($event)"
      />
    </div>

    <input v-else-if="type === 'time'" class="ff-in ltr" type="time" dir="ltr" :value="modelValue" @input="set($event.target.value)">

    <!-- گزینه‌ای -->
    <template v-else-if="type === 'choice'">
      <select v-if="p.mode === 'select'" class="ff-in" :value="(modelValue || [])[0] || ''" :class="optClass((modelValue || [])[0])" @change="set($event.target.value ? [$event.target.value] : [])">
        <option value="" disabled>{{ p.placeholder || 'انتخاب کنید' }}</option>
        <option v-for="o in p.options" :key="o.id" :value="o.id">{{ o.label }}</option>
      </select>
      <div v-else class="ff-opts">
        <label v-for="o in p.options" :key="o.id" class="ff-opt" :class="[{ on: has(o.id) }, optClass(o.id)]">
          <input :type="p.mode === 'checkbox' ? 'checkbox' : 'radio'" :name="element.id" :checked="has(o.id)" @change="toggle(o.id)">
          <i class="ff-mark" :class="p.mode === 'checkbox' ? 'sq' : 'rd'"></i>
          <span>{{ o.label }}</span>
          <em v-if="review && review.correct && review.correct.includes(o.id)" class="ff-ok">پاسخ درست</em>
        </label>
      </div>
      <small v-if="editHint" class="ff-quiz-note">آزمون: {{ editHint }}</small>
    </template>

    <div v-else-if="type === 'rating'" class="ff-stars" dir="rtl">
      <button
        v-for="n in Math.max(1, Math.min(10, Number(p.max || 5)))"
        :key="n"
        type="button"
        :class="{ on: Number(modelValue || 0) >= n }"
        :style="{ '--star': p.color || '#f59e0b' }"
        :aria-label="`${n} ستاره`"
        @click="set(Number(modelValue) === n ? null : n)"
      ><LIcon name="star" :size="26" /></button>
    </div>

    <!-- فایل -->
    <div v-else-if="type === 'file'" class="ff-file">
      <button type="button" class="ff-in ff-pick" :disabled="busy" @click="pickFiles">
        <LIcon name="upload" :size="18" />
        <span>{{ busy ? 'در حال آماده‌سازی…' : (p.placeholder || 'انتخاب فایل') }}</span>
        <small>{{ acceptLabel }} — حداکثر {{ fa(p.maxMb || 5) }} مگابایت{{ Number(p.maxFiles || 1) > 1 ? ` — تا ${fa(p.maxFiles)} فایل` : '' }}</small>
      </button>
      <ul v-if="files.length" class="ff-files">
        <li v-for="(f, i) in files" :key="i">
          <img v-if="f.preview" :src="f.preview" alt="">
          <LIcon v-else name="pages" :size="18" />
          <span>{{ f.file.name }}</span>
          <small>{{ kb(f.file.size) }}</small>
          <button type="button" aria-label="حذف فایل" @click="removeFile(i)"><LIcon name="trash" :size="15" /></button>
        </li>
      </ul>
    </div>

    <!-- صوت -->
    <div v-else-if="type === 'audio'" class="ff-audio">
      <audio v-if="p.guideUrl" ref="guide" :src="p.guideUrl" controls preload="metadata" :autoplay="mode === 'public' && p.autoplay"></audio>
      <template v-if="p.record !== false">
        <div class="ff-rec">
          <button v-if="!recording" type="button" class="ff-rec__btn" @click="startRec"><LIcon name="mic" :size="18" /> {{ recUrl ? 'ضبط دوباره' : 'شروع ضبط صدا' }}</button>
          <button v-else type="button" class="ff-rec__btn stop" @click="stopRec"><LIcon name="stop" :size="16" /> توقف — {{ fa(recSeconds) }} ثانیه</button>
          <button v-if="recUrl && !recording" type="button" class="ff-rec__rm" aria-label="حذف ضبط" @click="clearRec"><LIcon name="trash" :size="15" /></button>
        </div>
        <audio v-if="recUrl" :src="recUrl" controls></audio>
        <small v-if="recError" class="ff-errtxt">{{ recError }}</small>
      </template>
    </div>

    <!-- امضا -->
    <div v-else-if="type === 'signature'" class="ff-sign">
      <canvas
        ref="pad"
        class="ff-in"
        @pointerdown="padDown"
        @pointermove="padMove"
        @pointerup="padUp"
        @pointerleave="padUp"
      ></canvas>
      <span v-if="!modelValue" class="ff-sign__ph">{{ p.placeholder || 'اینجا امضا کنید' }}</span>
      <button v-if="modelValue" type="button" class="ff-sign__clear" @click="clearPad"><LIcon name="trash" :size="14" /> پاک کردن</button>
    </div>

    <small v-if="error" class="ff-errtxt">{{ error }}</small>
  </div>
</template>

<script>
import DatePicker from 'vue3-persian-datetime-picker'
import LIcon from '../LIcon.vue'
import LandingElement from '../LandingElement.vue'
import { compressImage } from '../media'
import { safeHref } from '../schema'
import { FILE_ACCEPT } from './formSchema'

export default {
  name: 'FormField',
  components: { DatePicker, LIcon, LandingElement },
  props: {
    element: { type: Object, required: true },
    modelValue: { type: [String, Number, Array, Object, Blob], default: null },
    mode: { type: String, default: 'public' }, // edit | preview | public
    template: { type: String, default: 'box' },
    error: { type: String, default: '' },
    review: { type: Object, default: null }, // { is_correct, correct: [] } بعد از ارسال آزمون
    quiz: Boolean,
  },
  emits: ['update:modelValue', 'commit'],
  data: () => ({ busy: false, files: [], recording: false, recSeconds: 0, recUrl: '', recError: '', drawing: false, last: null }),
  computed: {
    type() { return this.element.type },
    p() { return this.element.props || {} },
    acceptLabel() {
      return (this.p.accept || ['image', 'pdf']).map((v) => FILE_ACCEPT.find((a) => a.value === v)?.label).filter(Boolean).join('، ')
    },
    editHint() {
      if (this.mode !== 'edit' || !this.quiz || this.type !== 'choice') return ''
      const correct = (this.p.correct || []).map((id) => this.p.options.find((o) => o.id === id)?.label).filter(Boolean)
      if (!correct.length) return 'پاسخ درست انتخاب نشده'
      return `درست: ${correct.join('، ')} — ${this.fa(this.p.points ?? 1)}+ / ${this.fa(this.p.penalty ?? 0)}−`
    },
  },
  mounted() {
    if (this.type === 'signature') this.$nextTick(this.setupPad)
  },
  beforeUnmount() {
    this.stopStream()
    this.files.forEach((f) => f.preview && URL.revokeObjectURL(f.preview))
    if (this.recUrl) URL.revokeObjectURL(this.recUrl)
  },
  methods: {
    fa(v) { return Number(v || 0).toLocaleString('fa-IR') },
    kb(b) { return b > 1024 * 1024 ? `${(b / 1024 / 1024).toLocaleString('fa-IR', { maximumFractionDigits: 1 })} مگابایت` : `${Math.ceil(b / 1024).toLocaleString('fa-IR')} کیلوبایت` },
    safe(url) { return safeHref(url) || undefined },
    set(v) { if (this.mode !== 'edit') this.$emit('update:modelValue', v) },
    has(id) { return Array.isArray(this.modelValue) && this.modelValue.includes(id) },
    toggle(id) {
      if (this.review) return
      if (this.p.mode === 'checkbox') {
        const cur = Array.isArray(this.modelValue) ? this.modelValue.slice() : []
        const i = cur.indexOf(id)
        if (i >= 0) cur.splice(i, 1); else cur.push(id)
        this.set(cur)
      } else {
        this.set([id])
      }
    },
    optClass(id) {
      if (!this.review || !id) return ''
      const correct = this.review.correct || []
      if (this.has(id)) return correct.includes(id) ? 'good' : 'bad'
      return correct.includes(id) ? 'missed' : ''
    },

    // ---------------- فایل
    pickFiles() {
      if (this.mode === 'edit') return
      const accept = (this.p.accept || ['image', 'pdf']).map((v) => FILE_ACCEPT.find((a) => a.value === v)?.accept).filter(Boolean).join(',')
      const input = document.createElement('input')
      input.type = 'file'
      input.accept = accept
      input.multiple = Number(this.p.maxFiles || 1) > 1
      input.addEventListener('change', () => this.addFiles(Array.from(input.files || [])))
      input.click()
    },
    async addFiles(list) {
      const max = Math.max(1, Number(this.p.maxFiles || 1))
      const limit = Number(this.p.maxMb || 5) * 1024 * 1024
      this.busy = true
      try {
        for (let file of list) {
          if (this.files.length >= max) {
            if (max === 1) this.files = []
            else break
          }
          if (this.p.resize !== false && /^image\/(jpeg|png|webp)$/i.test(file.type)) {
            try { file = await compressImage(file) } catch { /* فایل اصلی */ }
          }
          if (file.size > limit) {
            alert(`حجم «${file.name}» بیشتر از ${this.fa(this.p.maxMb || 5)} مگابایت است.`)
            continue
          }
          this.files.push({ file, preview: file.type.startsWith('image/') ? URL.createObjectURL(file) : '' })
        }
      } finally {
        this.busy = false
        this.$emit('update:modelValue', this.files.map((f) => f.file))
      }
    },
    removeFile(i) {
      const [f] = this.files.splice(i, 1)
      if (f?.preview) URL.revokeObjectURL(f.preview)
      this.$emit('update:modelValue', this.files.map((x) => x.file))
    },

    // ---------------- ضبط صدا
    async startRec() {
      if (this.mode === 'edit') return
      this.recError = ''
      if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') {
        this.recError = 'مرورگر شما ضبط صدا را پشتیبانی نمی‌کند.'
        return
      }
      try {
        this.stream = await navigator.mediaDevices.getUserMedia({ audio: true })
      } catch {
        this.recError = 'اجازهٔ دسترسی به میکروفون داده نشد.'
        return
      }
      this.$refs.guide?.pause?.()
      const chunks = []
      this.recorder = new MediaRecorder(this.stream)
      this.recorder.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data) }
      this.recorder.onstop = () => {
        const type = this.recorder.mimeType || 'audio/webm'
        const ext = type.includes('mp4') ? 'm4a' : type.includes('ogg') ? 'ogg' : 'webm'
        const file = new File(chunks, `voice.${ext}`, { type })
        if (this.recUrl) URL.revokeObjectURL(this.recUrl)
        this.recUrl = URL.createObjectURL(file)
        this.$emit('update:modelValue', [file])
        this.stopStream()
      }
      this.recorder.start()
      this.recording = true
      this.recSeconds = 0
      const max = Math.max(10, Number(this.p.maxSeconds || 120))
      this.recTimer = setInterval(() => {
        this.recSeconds += 1
        if (this.recSeconds >= max) this.stopRec()
      }, 1000)
    },
    stopRec() {
      clearInterval(this.recTimer)
      this.recording = false
      if (this.recorder?.state === 'recording') this.recorder.stop()
    },
    stopStream() {
      clearInterval(this.recTimer)
      this.stream?.getTracks().forEach((t) => t.stop())
      this.stream = null
    },
    clearRec() {
      if (this.recUrl) URL.revokeObjectURL(this.recUrl)
      this.recUrl = ''
      this.$emit('update:modelValue', null)
    },

    // ---------------- امضا
    setupPad() {
      const c = this.$refs.pad
      if (!c) return
      const ratio = window.devicePixelRatio || 1
      const w = c.clientWidth || 320
      const h = c.clientHeight || 170
      c.width = w * ratio
      c.height = h * ratio
      const ctx = c.getContext('2d')
      ctx.scale(ratio, ratio)
      ctx.lineCap = 'round'
      ctx.lineJoin = 'round'
      ctx.lineWidth = 2.4
      ctx.strokeStyle = this.p.penColor || '#0f172a'
      this.ctx = ctx
    },
    point(e) {
      const r = this.$refs.pad.getBoundingClientRect()
      return { x: e.clientX - r.left, y: e.clientY - r.top }
    },
    padDown(e) {
      if (this.mode === 'edit' || !this.ctx) return
      e.preventDefault()
      this.$refs.pad.setPointerCapture?.(e.pointerId)
      this.drawing = true
      this.last = this.point(e)
      this.ctx.beginPath()
      this.ctx.arc(this.last.x, this.last.y, 1.1, 0, Math.PI * 2)
      this.ctx.fillStyle = this.p.penColor || '#0f172a'
      this.ctx.fill()
    },
    padMove(e) {
      if (!this.drawing) return
      e.preventDefault()
      const pt = this.point(e)
      this.ctx.beginPath()
      this.ctx.moveTo(this.last.x, this.last.y)
      this.ctx.lineTo(pt.x, pt.y)
      this.ctx.stroke()
      this.last = pt
    },
    padUp() {
      if (!this.drawing) return
      this.drawing = false
      this.$emit('update:modelValue', this.$refs.pad.toDataURL('image/png'))
    },
    clearPad() {
      const c = this.$refs.pad
      this.ctx?.clearRect(0, 0, c.width, c.height)
      this.$emit('update:modelValue', null)
    },
  },
}
</script>

<style scoped>
.ff-title h2 { margin: 0 0 6px; font-weight: 900; line-height: 1.6; }
.ff-title p { margin: 0; font-size: 13.5px; opacity: .75; line-height: 1.9; white-space: pre-line; }
.ff-div { height: 0; border-top: var(--d-th) solid var(--d-color); }
.ff-div.s-dashed { border-top-style: dashed; }
.ff-div.s-dotted { border-top-style: dotted; }
.ff-div.s-double { border-top: calc(var(--d-th) * 3) double var(--d-color); }
.ff-div.s-gradient { border: 0; height: var(--d-th); background: linear-gradient(90deg, transparent, var(--d-color), transparent); }
.ff-div.s-space { border: 0; }
.ff-div.s-dots { border: 0; height: auto; text-align: center; color: var(--d-color); font-size: 18px; letter-spacing: 4px; }
.ff-link a { display: inline-flex; align-items: center; gap: 6px; padding: 11px 20px; font-weight: 800; font-size: 14px; text-decoration: none; box-shadow: 0 6px 16px rgba(15,23,42,.12); }

.ff-q { display: grid; gap: 7px; }
.ff-label { display: flex; align-items: baseline; gap: 4px; font-size: 14.5px; font-weight: 800; line-height: 1.8; }
.ff-req { color: #dc2626; font-size: 16px; }
.ff-help { margin: -4px 0 0; font-size: 12.5px; opacity: .7; line-height: 1.8; }
.ff-in { width: 100%; box-sizing: border-box; font: inherit; font-size: 14px; color: inherit; background: var(--f-input-bg); outline: none; transition: border-color .15s, box-shadow .15s; }
.ff-in.ltr { text-align: left; }
textarea.ff-in { resize: vertical; min-height: 70px; line-height: 1.9; }
select.ff-in { appearance: auto; }
.tpl-box .ff-in { border: 1.5px solid var(--f-input-border); border-radius: var(--f-radius); padding: 11px 13px; }
.tpl-line .ff-in { border: 0; border-bottom: 1.5px solid var(--f-input-border); border-radius: 0; padding: 9px 2px; background: transparent; }
.ff-in:focus { border-color: var(--f-accent); box-shadow: 0 3px 0 -1.5px var(--f-accent); }
.tpl-box .ff-in:focus { box-shadow: 0 0 0 3px color-mix(in srgb, var(--f-accent) 18%, transparent); }
.ff-q.err .ff-in, .ff-q.err .ff-opt { border-color: #dc2626; }
.ff-errtxt { color: #dc2626; font-size: 12px; font-weight: 700; }
/* فرم رنگ‌های خودش را دارد؛ استایل سراسری حالت تاریک نرم‌افزار (.dark input با !important) نباید روی آن بنشیند. */
.ff-in, .ff-q .ff-date :deep(input) { color: inherit !important; border-color: var(--f-input-border) !important; color-scheme: light; }
.tpl-box .ff-in, .tpl-box .ff-q .ff-date :deep(input) { background: var(--f-input-bg) !important; }
.tpl-line .ff-in, .tpl-line .ff-q .ff-date :deep(input) { background: transparent !important; }
.ff-in:focus, .ff-q .ff-date :deep(input:focus) { border-color: var(--f-accent) !important; }
.ff-q.err .ff-in, .ff-q.err .ff-date.ff-date :deep(input) { border-color: #dc2626 !important; }
.ff-date :deep(.vpd-input-group) { display: flex; }
.ff-date :deep(.vpd-input-group input) { width: 100%; }
.ff-date :deep(.vpd-icon-btn) { display: none; }
.tpl-box .ff-date :deep(input) { border: 1.5px solid var(--f-input-border); border-radius: var(--f-radius); padding: 11px 13px; background: var(--f-input-bg); font: inherit; color: inherit; }
.tpl-line .ff-date :deep(input) { border: 0; border-bottom: 1.5px solid var(--f-input-border); padding: 9px 2px; background: transparent; font: inherit; color: inherit; }

.ff-opts { display: grid; gap: 8px; }
.ff-opt { position: relative; display: flex; align-items: center; gap: 10px; padding: 10px 12px; cursor: pointer; font-size: 14px; line-height: 1.7; transition: border-color .15s, background .15s; }
.tpl-box .ff-opt { border: 1.5px solid var(--f-input-border); border-radius: var(--f-radius); background: var(--f-input-bg); }
.tpl-line .ff-opt { border-bottom: 1px solid var(--f-input-border); padding-inline: 2px; }
.ff-opt input { position: absolute; opacity: 0; pointer-events: none; }
.ff-mark { flex: 0 0 18px; width: 18px; height: 18px; border: 2px solid var(--f-input-border); background: #fff; display: grid; place-items: center; }
.ff-mark.rd { border-radius: 50%; }
.ff-mark.sq { border-radius: 5px; }
.ff-opt.on .ff-mark { border-color: var(--f-accent); background: var(--f-accent); box-shadow: inset 0 0 0 3px #fff; }
.ff-opt.on { border-color: var(--f-accent); }
.ff-opt.good { border-color: #16a34a !important; background: #f0fdf4 !important; color: #166534; }
.ff-opt.good .ff-mark { border-color: #16a34a; background: #16a34a; }
.ff-opt.bad { border-color: #dc2626 !important; background: #fef2f2 !important; color: #991b1b; }
.ff-opt.bad .ff-mark { border-color: #dc2626; background: #dc2626; }
.ff-opt.missed { border-color: #86efac !important; border-style: dashed !important; }
.ff-q select.ff-in.good { border-color: #16a34a !important; background: #f0fdf4 !important; }
.ff-q select.ff-in.bad { border-color: #dc2626 !important; background: #fef2f2 !important; }
.ff-ok { margin-inline-start: auto; font-style: normal; font-size: 11px; font-weight: 800; color: #16a34a; }
.ff-quiz-note { font-size: 11.5px; color: #7c3aed; background: #f5f3ff; border-radius: 8px; padding: 4px 8px; width: fit-content; }

.ff-stars { display: flex; flex-wrap: wrap; gap: 4px; }
.ff-stars button { border: 0; background: transparent; padding: 2px; color: #cbd5e1; cursor: pointer; transition: transform .12s; }
.ff-stars button.on { color: var(--star); }
.ff-stars button.on :deep(svg) { fill: var(--star); }
.ff-stars button:hover { transform: scale(1.12); }

.ff-pick { display: grid; justify-items: center; gap: 4px; padding: 18px 12px !important; border-style: dashed !important; cursor: pointer; text-align: center; color: inherit; }
.tpl-line .ff-pick { border: 1.5px dashed var(--f-input-border) !important; border-radius: 12px; }
.ff-pick small { font-size: 11.5px; opacity: .65; }
.ff-files { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.ff-files li { display: flex; align-items: center; gap: 8px; padding: 6px 8px; border-radius: 10px; background: rgba(148,163,184,.12); font-size: 12.5px; }
.ff-files img { width: 38px; height: 38px; border-radius: 8px; object-fit: cover; }
.ff-files span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ff-files small { opacity: .6; }
.ff-files button { border: 0; background: transparent; color: #dc2626; cursor: pointer; }

.ff-audio { display: grid; gap: 8px; }
.ff-audio audio { width: 100%; }
.ff-rec { display: flex; gap: 6px; }
.ff-rec__btn { flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 44px; border: 1.5px solid var(--f-accent); border-radius: var(--f-radius); background: var(--f-input-bg); color: var(--f-accent); font: inherit; font-size: 13.5px; font-weight: 800; cursor: pointer; }
.ff-rec__btn.stop { background: #dc2626; border-color: #dc2626; color: #fff; animation: ffPulse 1.2s infinite; }
.ff-rec__rm { width: 44px; border: 1px solid #fecaca; border-radius: var(--f-radius); background: #fff; color: #dc2626; cursor: pointer; }
@keyframes ffPulse { 50% { box-shadow: 0 0 0 6px rgba(220,38,38,.18); } }

.ff-sign { position: relative; }
.ff-sign canvas { display: block; height: 170px; padding: 0 !important; touch-action: none; cursor: crosshair; background: #fff; }
.tpl-line .ff-sign canvas { border: 1.5px dashed var(--f-input-border); border-radius: 12px; }
.ff-sign__ph { position: absolute; inset: 0; display: grid; place-items: center; pointer-events: none; opacity: .45; font-size: 13px; }
.ff-sign__clear { position: absolute; top: 8px; left: 8px; display: inline-flex; align-items: center; gap: 4px; border: 1px solid #e2e8f0; border-radius: 99px; padding: 4px 10px; background: #fff; color: #dc2626; font: inherit; font-size: 11.5px; cursor: pointer; }
</style>
