<template>
  <Teleport to="body">
    <div class="fur-overlay" dir="rtl" @click.self="$emit('close')">
      <section class="fur" role="dialog" aria-modal="true" aria-label="مکالمات ضبط‌شده">
        <header>
          <div><strong>مکالمات ضبط‌شده</strong><span>{{ name || 'مخاطب' }}<template v-if="phone"> · <bdi>{{ phone }}</bdi></template></span></div>
          <button type="button" aria-label="بستن" @click="$emit('close')">×</button>
        </header>
        <p v-if="demo" class="fur-demo">این تماس‌ها نمونه هستند و فقط در نسخهٔ دمو نمایش داده می‌شوند.</p>
        <p v-if="loading" class="fur-state">در حال دریافت مکالمات…</p>
        <p v-else-if="error" class="fur-state err">{{ error }} <button type="button" @click="load">تلاش دوباره</button></p>
        <p v-else-if="!calls.length" class="fur-state">برای این شماره مکالمهٔ ضبط‌شده‌ای پیدا نشد.</p>
        <ul v-else>
          <li v-for="call in calls" :key="call.id" :class="{ on: currentId === call.id }">
            <button type="button" class="fur-play" :aria-label="isPlaying(call) ? 'توقف پخش' : 'پخش مکالمه'" @click="toggle(call)">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path v-if="isPlaying(call)" d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/><path v-else d="M8 5v14l11-7z"/></svg>
            </button>
            <div class="fur-info">
              <div class="fur-line">
                <b>{{ dateTime(call.started_at) }}</b>
                <em v-if="call.direction" :class="call.direction">{{ call.direction === 'outbound' ? 'خروجی' : 'ورودی' }}</em>
                <span><bdi>{{ call.phone || phone }}</bdi></span>
                <span>{{ [call.agent, call.extension && `داخلی ${fa(call.extension)}`].filter(Boolean).join(' · ') || 'بدون نام اپراتور' }}</span>
              </div>
              <div class="fur-seek">
                <time>{{ clock(currentId === call.id ? position : 0) }}</time>
                <input type="range" dir="ltr" min="0" :max="length(call)" step="0.1" :value="currentId === call.id ? position : 0" aria-label="جلو و عقب بردن مکالمه" @input="seek(call, $event.target.value)" />
                <time>{{ clock(length(call)) }}</time>
              </div>
              <p v-if="failedId === call.id" class="fur-fail">{{ failMessage }}</p>
            </div>
          </li>
        </ul>
        <audio ref="audio" preload="metadata" @timeupdate="position = $refs.audio?.currentTime || 0" @loadedmetadata="onMeta" @play="playing = true" @pause="playing = false" @ended="position = 0" @error="onError"></audio>
      </section>
    </div>
  </Teleport>
</template>

<script>
import axios from 'axios';
import moment from 'moment-jalaali';

export default {
  name: 'FollowupRecordings',
  props: {
    rowId: { type: String, required: true },
    name: { type: String, default: '' },
    phone: { type: String, default: '' },
  },
  emits: ['close'],
  data: () => ({ calls: [], demo: false, loading: true, error: '', currentId: null, playing: false, position: 0, realLength: 0, failedId: null, failMessage: '' }),
  mounted() { this.load(); window.addEventListener('keydown', this.onKey); },
  beforeUnmount() { this.$refs.audio?.pause(); window.removeEventListener('keydown', this.onKey); },
  methods: {
    onKey(event) { if (event.key === 'Escape') this.$emit('close'); },
    async load() {
      this.loading = true; this.error = '';
      try {
        const { data } = await axios.get('/api/followups/board/recordings', { params: { row_id: this.rowId } });
        this.calls = data.calls || []; this.demo = Boolean(data.demo && this.calls.some(call => String(call.id).startsWith('demo-')));
      } catch (error) {
        this.error = error.response?.data?.message || 'دریافت مکالمات انجام نشد.';
      } finally { this.loading = false; }
    },
    isPlaying(call) { return this.playing && this.currentId === call.id; },
    select(call) {
      const audio = this.$refs.audio;
      if (this.currentId === call.id && !this.failedId) return audio;
      this.currentId = call.id; this.position = 0; this.realLength = 0; this.failedId = null;
      audio.src = call.audio;
      return audio;
    },
    toggle(call) {
      if (this.isPlaying(call)) { this.$refs.audio.pause(); return; }
      // خطای پخش را رویداد error گزارش می‌کند؛ رد شدن play هنگام عوض کردن سریع تماس خطا نیست.
      this.select(call).play().catch(() => {});
    },
    seek(call, value) {
      const audio = this.select(call);
      const target = Number(value);
      this.position = target;
      if (audio.readyState >= 1) audio.currentTime = target;
      else audio.addEventListener('loadedmetadata', () => { audio.currentTime = target; }, { once: true });
    },
    onMeta() { const value = this.$refs.audio.duration; this.realLength = Number.isFinite(value) ? value : 0; },
    async onError() {
      const call = this.calls.find(item => item.id === this.currentId);
      if (!call) return;
      this.playing = false; this.failedId = call.id; this.failMessage = 'پخش این مکالمه انجام نشد.';
      try {
        const response = await fetch(call.audio, { headers: { Accept: 'application/json', Range: 'bytes=0-0' }, credentials: 'same-origin' });
        if (!response.ok) this.failMessage = (await response.json()).message || this.failMessage;
      } catch { /* همان پیام کلی می‌ماند */ }
    },
    length(call) { return Math.max(0.1, (this.currentId === call.id && this.realLength) || Number(call.duration) || 0); },
    clock(seconds) { const s = Math.round(Number(seconds) || 0); return this.fa(`${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`); },
    fa(value) { return String(value).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]); },
    dateTime(value) { const at = moment(value); return value && at.isValid() ? this.fa(at.format('jYYYY/jMM/jDD HH:mm')) : '—'; },
  },
};
</script>

<style scoped>
.fur-overlay{position:fixed;inset:0;z-index:2147483600;display:grid;place-items:center;padding:16px;background:rgba(15,23,42,.5)}
.fur{display:flex;flex-direction:column;gap:12px;width:min(620px,100%);max-height:86dvh;padding:16px;border-radius:16px;background:#fff;color:#0f172a;font-family:Vazir,sans-serif}
.fur header{display:flex;align-items:center;justify-content:space-between;gap:12px}
.fur header strong{display:block;font-size:15px}.fur header span{color:#64748b;font-size:12px}
.fur header button{width:36px;height:36px;border:0;border-radius:10px;background:#f1f5f9;color:#334155;font-size:22px;line-height:1;cursor:pointer}
.fur p{margin:0;font-size:12px;line-height:1.8}
.fur-demo{padding:8px 10px;border-radius:10px;background:#f1f5f9;color:#475569}
.fur-state{padding:28px 10px;text-align:center;color:#64748b}.fur-state.err,.fur .fur-fail{color:#b91c1c}
.fur-state button{border:0;background:none;color:#2563eb;font:inherit;cursor:pointer;text-decoration:underline}
.fur ul{display:grid;gap:8px;margin:0;padding:0;overflow-y:auto;list-style:none}
.fur li{display:flex;align-items:center;gap:12px;padding:12px;border:1px solid #e2e8f0;border-radius:12px}
.fur li.on{border-color:#93c5fd;background:#f8fbff}
.fur-play{flex:0 0 42px;height:42px;display:grid;place-items:center;border:0;border-radius:50%;background:#2563eb;color:#fff;cursor:pointer}
.fur-play:hover{background:#1d4ed8}.fur-play svg{width:20px;height:20px;fill:currentColor}
.fur-info{flex:1;min-width:0}
.fur-line{display:flex;align-items:center;gap:4px 10px;flex-wrap:wrap;font-size:12px;color:#475569}.fur-line b{color:#0f172a}
.fur-line em{padding:2px 8px;border-radius:999px;font-style:normal;font-size:11px;font-weight:700}
.fur-line em.inbound{background:#ecfdf5;color:#047857}.fur-line em.outbound{background:#eff6ff;color:#1d4ed8}
.fur-seek{display:flex;align-items:center;gap:8px;margin-top:8px;direction:ltr;font-size:11px;color:#64748b;font-variant-numeric:tabular-nums}
.fur-seek input{direction:ltr!important;flex:1;min-width:0;accent-color:#2563eb;cursor:pointer}
</style>

<style>
body.dark .fur{background:#1b2436;color:#e8edf6}body.dark .fur li{background:#202b40;border-color:#3a465c}
body.dark .fur-demo{background:#26324a;color:#cdd6e6}body.dark .fur header button{background:#2b374e;color:#e8edf6}body.dark .fur header span,body.dark .fur-line span,body.dark .fur-seek,body.dark .fur-state{color:#b6c2d6}
</style>
