<template>
  <div class="luf">
    <div v-if="modelValue" class="luf__preview" :class="kind">
      <img v-if="kind === 'image'" :src="modelValue" alt="">
      <video v-else-if="kind === 'video'" :src="modelValue" muted playsinline preload="metadata"></video>
      <span v-else><LIcon name="audio" :size="20" /> فایل صوتی بارگذاری شده</span>
      <button type="button" class="luf__rm" aria-label="حذف فایل" @click="$emit('update:modelValue', '')"><LIcon name="trash" :size="15" /></button>
    </div>
    <button type="button" class="luf__btn" :disabled="progress > 0" @click="upload">
      <LIcon name="upload" :size="17" />
      <span v-if="progress > 0">در حال آپلود… {{ progress.toLocaleString('fa-IR') }}٪</span>
      <span v-else>{{ modelValue ? 'جایگزینی فایل' : (label || 'آپلود فایل') }}</span>
      <i v-if="progress > 0" class="luf__bar" :style="{ width: `${progress}%` }"></i>
    </button>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'
import { pickAndUpload } from '../media'

export default {
  name: 'UploadField',
  components: { LIcon },
  props: { modelValue: { type: String, default: '' }, kind: { type: String, default: 'image' }, pageId: { type: [Number, String], required: true }, label: String },
  emits: ['update:modelValue', 'uploaded'],
  data: () => ({ progress: 0 }),
  methods: {
    async upload() {
      const res = await pickAndUpload(this.pageId, this.kind, (p) => { this.progress = p })
      this.progress = 0
      if (res?.url) {
        this.$emit('update:modelValue', res.url)
        this.$emit('uploaded', res)
      }
    },
  },
}
</script>

<style scoped>
.luf { display: grid; gap: 8px; }
.luf__preview { position: relative; border-radius: 12px; overflow: hidden; background: var(--le-soft, #f1f5f9); border: 1px solid var(--le-border, #e2e8f0); }
.luf__preview img, .luf__preview video { width: 100%; max-height: 150px; object-fit: cover; display: block; }
.luf__preview.audio span { display: flex; align-items: center; gap: 8px; padding: 12px; font-size: 12.5px; color: var(--le-muted, #475569); }
.luf__rm { position: absolute; top: 6px; left: 6px; width: 30px; height: 30px; border: 0; border-radius: 9px; background: rgba(255,255,255,.92); color: #dc2626; display: grid; place-items: center; cursor: pointer; }
.luf__btn { position: relative; overflow: hidden; display: flex; align-items: center; justify-content: center; gap: 7px; border: 1.5px dashed #93c5fd; border-radius: 12px; padding: 11px; background: #eff6ff; color: #1d4ed8; font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; }
.luf__btn:disabled { cursor: progress; }
.luf__bar { position: absolute; bottom: 0; right: 0; height: 3px; background: #2563eb; transition: width .2s; }
</style>
