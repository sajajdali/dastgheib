<template>
  <Teleport to="body">
    <div class="lmod" dir="rtl" @click.self="$emit('close')">
      <section class="lmod__panel" :class="{ dark }">
        <div class="lmod__head">
          <b>QR کد «{{ page.title }}»</b>
          <button type="button" class="lmod__x" aria-label="بستن" @click="$emit('close')"><LIcon name="close" :size="18" /></button>
        </div>
        <div class="qr-box">
          <img v-if="dataUrl" :src="dataUrl" alt="QR">
          <span v-else>در حال ساخت…</span>
          <b dir="ltr">{{ shortUrl }}</b>
        </div>
        <label class="lmod__f"><span>متن زیر QR در چاپ</span><input v-model="caption" class="lmod__in" type="text" maxlength="80"></label>
        <div class="lmod__actions">
          <button type="button" class="lmod__btn" :disabled="!dataUrl" @click="download"><LIcon name="download" :size="16" /> دانلود عکس</button>
          <button type="button" class="lmod__btn primary" :disabled="!dataUrl" @click="print"><LIcon name="print" :size="16" /> چاپ</button>
        </div>
      </section>
    </div>
  </Teleport>
</template>

<script>
import QRCode from 'qrcode'
import LIcon from './LIcon.vue'
import { landingUrl } from './schema'
import './modal.css'

const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

export default {
  name: 'QrModal',
  components: { LIcon },
  props: { page: { type: Object, required: true }, dark: Boolean },
  emits: ['close'],
  data() { return { dataUrl: '', caption: this.page.title } },
  computed: {
    url() { return landingUrl(this.page.slug) },
    shortUrl() { return this.url.replace(/^https?:\/\//, '') },
  },
  async mounted() {
    this.dataUrl = await QRCode.toDataURL(this.url, { width: 640, margin: 2, errorCorrectionLevel: 'M' })
  },
  methods: {
    download() {
      const a = document.createElement('a')
      a.href = this.dataUrl
      a.download = `qr-${this.page.slug}.png`
      a.click()
    },
    print() {
      const w = window.open('', '_blank', 'width=600,height=760')
      if (!w) return
      w.document.write(`<!doctype html><html dir="rtl"><head><meta charset="utf-8"><title>${esc(this.page.title)}</title>
<style>body{font-family:Vazir,Tahoma,sans-serif;display:grid;place-items:center;min-height:95vh;margin:0;text-align:center}
img{width:320px;height:320px}h2{margin:12px 0 4px;font-size:22px}p{margin:0;font-family:monospace;font-size:14px;color:#475569}</style></head>
<body><div><img src="${this.dataUrl}" alt=""><h2>${esc(this.caption)}</h2><p dir="ltr">${esc(this.shortUrl)}</p></div>
<script>window.onload=function(){setTimeout(function(){window.print()},250)}<\/script></body></html>`)
      w.document.close()
    },
  },
}
</script>

<style scoped>
.qr-box { display: grid; justify-items: center; gap: 8px; padding: 14px; border-radius: 16px; background: #fff; color: #0f172a; border: 1px solid var(--border); }
.qr-box img { width: 240px; height: 240px; }
.qr-box b { font-family: ui-monospace, Menlo, monospace !important; font-size: 13px; }
</style>
