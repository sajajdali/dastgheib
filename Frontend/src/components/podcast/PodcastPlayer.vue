<template>
  <div class="pc-player" role="group" aria-label="پخش‌کنندهٔ صدا">
    <audio
      ref="audio"
      :src="src"
      preload="metadata"
      @loadedmetadata="onMetadata"
      @timeupdate="onTime"
      @play="playing = true"
      @pause="onPause"
      @waiting="buffering = true"
      @playing="buffering = false"
      @canplay="buffering = false"
      @seeking="listening?.seeked(audio?.currentTime ?? 0)"
      @ended="onEnded"
      @error="failed = true"
    ></audio>
    <p v-if="failed" class="pc-error" role="alert">
      فایل صوتی پخش نشد. اتصال را بررسی کنید.
      <button type="button" class="pc-link" @click="retry">تلاش دوباره</button>
    </p>
    <template v-else>
      <input
        type="range"
        min="0"
        :max="duration || 1"
        step="1"
        :value="position"
        :style="{ '--played': `${duration ? (position / duration) * 100 : 0}%` }"
        aria-label="جابه‌جایی در صدا"
        :aria-valuetext="`${clock(position)} از ${clock(duration)}`"
        @input="seek(Number($event.target.value))"
      >
      <div class="pc-player-times" dir="ltr"><span>{{ clock(position) }}</span><span>{{ clock(duration) }}</span></div>
      <div class="pc-player-buttons" dir="ltr">
        <button type="button" class="pc-skip" aria-label="۱۵ ثانیه عقب" @click="seek(position - 15)">۱۵−</button>
        <button type="button" class="pc-play" :aria-label="playing ? 'توقف' : 'پخش'" :aria-busy="buffering && playing" @click="toggle">
          <svg v-if="playing" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14M16 5v14" stroke-width="4"/></svg>
          <svg v-else viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z" fill="currentColor"/></svg>
        </button>
        <button type="button" class="pc-skip" aria-label="۱۵ ثانیه جلو" @click="seek(position + 15)">۱۵+</button>
      </div>
      <div class="pc-speeds" role="group" aria-label="سرعت پخش">
        <span>سرعت پخش</span>
        <button v-for="value in SPEEDS" :key="value" type="button" :aria-pressed="speed === value" :aria-label="`${value.toLocaleString('fa-IR')} برابر`" @click="setSpeed(value)">{{ value.toLocaleString('fa-IR') }}×</button>
      </div>
    </template>
  </div>
</template>

<script setup>
import axios from "axios";
import { onBeforeUnmount, onMounted, ref } from "vue";
import { clock, newUuid } from "../../utils/podcast";
import { createListening } from "../../utils/podcastListening";

const props = defineProps({ src: { type: String, required: true }, fallbackDuration: { type: Number, default: 0 },
  // نشانی ثبت آمار شنیدن؛ خالی یعنی شمرده نشود.
  listenUrl: { type: String, default: "" },
});

const SPEEDS = [1, 1.5, 2];
const audio = ref(null);
const playing = ref(false);
const buffering = ref(false);
const failed = ref(false);
const position = ref(0);
const duration = ref(props.fallbackDuration);
const speed = ref(1);

// رویدادهای صدا ممکن است پس از بسته شدن صفحه برسند و آن‌وقت audio.value خالی است.
function onMetadata() {
  if (!audio.value) return;
  if (Number.isFinite(audio.value.duration)) duration.value = Math.floor(audio.value.duration);
  audio.value.playbackRate = speed.value;
}

function onTime() {
  if (!audio.value) return;
  position.value = Math.floor(audio.value.currentTime);
  if (playing.value && !audio.value.seeking) listening?.tick(audio.value.currentTime, audio.value.duration || props.fallbackDuration);
}

// آمار نباید شنیدن را مختل کند: خطایش نمایش داده نمی‌شود و گزارش بعدی همان عدد تجمعی را دارد.
const listening = props.listenUrl ? createListening((data) => { axios.post(props.listenUrl, data).catch(() => {}); }, newUuid) : null;

function onPause() {
  playing.value = false;
  listening?.report();
}

function onEnded() {
  playing.value = false;
  listening?.finish();
}

function onHidden() {
  if (document.hidden) listening?.report();
}

onMounted(() => document.addEventListener("visibilitychange", onHidden));
onBeforeUnmount(() => {
  document.removeEventListener("visibilitychange", onHidden);
  listening?.report();
});

async function toggle() {
  if (playing.value) return audio.value.pause();
  try {
    await audio.value.play();
  } catch (error) {
    if (error.name !== "AbortError") failed.value = true;
  }
}

function seek(seconds) {
  const next = Math.min(Math.max(0, seconds), duration.value || 0);
  audio.value.currentTime = next;
  position.value = next;
}

function setSpeed(value) {
  speed.value = value;
  if (audio.value) audio.value.playbackRate = value;
}

function retry() {
  failed.value = false;
  audio.value.load();
}
</script>
