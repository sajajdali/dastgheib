<template>
  <div class="lp-video" :style="{ borderRadius: `${p.radius ?? 14}px`, aspectRatio: p.ratio || '16/9' }">
    <template v-if="p.source === 'link'">
      <iframe v-if="embed && lp.mode !== 'edit'" :src="embed" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy" title="ویدیو" @load="onIframe"></iframe>
      <div v-else-if="embed" class="lp-video__ph"><LIcon name="play" :size="34" /><span>ویدیوی لینک‌شده (در پیش‌نمایش پخش می‌شود)</span></div>
      <div v-else class="lp-video__ph"><LIcon name="video" :size="34" /><span>لینک آپارات یا یوتیوب را وارد کنید</span></div>
    </template>
    <template v-else>
      <video
        v-if="p.url"
        ref="video"
        :src="p.url"
        :poster="p.poster || undefined"
        playsinline
        webkit-playsinline
        controls
        preload="metadata"
        :loop="p.loop"
        :muted="muted"
        @play="onPlay"
        @volumechange="muted = $refs.video?.muted"
      ></video>
      <div v-else class="lp-video__ph"><LIcon name="video" :size="34" /><span>فایل ویدیو را آپلود کنید</span></div>
      <button v-if="p.url && muted && autoplays" type="button" class="lp-video__unmute" @click="unmute">
        <LIcon name="audio" :size="15" /> صدا را روشن کنید
      </button>
    </template>
  </div>
</template>

<script>
import LIcon from '../LIcon.vue'
import { videoEmbed } from '../schema'

export default {
  name: 'VideoEl',
  components: { LIcon },
  inject: { lp: { default: () => ({ mode: 'public' }) } },
  props: { p: { type: Object, required: true }, eid: { type: String, default: '' } },
  data: () => ({ muted: false, tracked: false }),
  computed: {
    autoplays() { return this.lp.mode !== 'edit' && this.p.autoplay && this.lp.autoplayOwner === this.eid },
    embed() { return videoEmbed(this.p.link, this.autoplays) },
  },
  mounted() {
    window.addEventListener('lp-media-play', this.onOtherPlay)
    if (this.autoplays && this.$refs.video) {
      this.muted = true // مرورگرهای موبایل فقط ویدیوی بی‌صدا را خودکار پخش می‌کنند
      this.$nextTick(() => this.$refs.video?.play().catch(() => {}))
    }
  },
  beforeUnmount() { window.removeEventListener('lp-media-play', this.onOtherPlay) },
  methods: {
    onPlay() {
      window.dispatchEvent(new CustomEvent('lp-media-play', { detail: this.eid }))
      if (!this.tracked && this.lp.mode === 'public') { this.tracked = true; this.lp.track?.('video_play') }
    },
    onIframe() {
      if (this.autoplays && !this.tracked && this.lp.mode === 'public') { this.tracked = true; this.lp.track?.('video_play') }
    },
    onOtherPlay(e) { if (e.detail !== this.eid && this.$refs.video && !this.$refs.video.paused) this.$refs.video.pause() },
    unmute() {
      const v = this.$refs.video
      if (!v) return
      v.muted = false
      this.muted = false
      v.play().catch(() => {})
    },
  },
}
</script>

<style scoped>
.lp-video { position: relative; overflow: hidden; background: #0f172a; box-shadow: 0 10px 30px rgba(15, 23, 42, .14); }
.lp-video video, .lp-video iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; object-fit: cover; background: #000; }
.lp-video__ph { position: absolute; inset: 0; display: grid; place-items: center; align-content: center; gap: 8px; color: #94a3b8; font-size: 13px; text-align: center; padding: 12px; }
.lp-video__unmute { position: absolute; top: 10px; right: 10px; z-index: 2; display: inline-flex; align-items: center; gap: 6px; border: 0; border-radius: 99px; padding: 7px 12px; background: rgba(15, 23, 42, .72); color: #fff; font: inherit; font-size: 12px; backdrop-filter: blur(6px); cursor: pointer; }
</style>
