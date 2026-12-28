<template>
  <!-- داخل فضای خالی سمت چپ نوار بالا؛ اگر جا نباشد، یک ردیف زیر منو -->
  <Teleport v-if="banner" to=".menu" :disabled="!inline">
    <component
      :is="banner.url ? 'a' : 'button'"
      class="pc-banner"
      :class="{ 'is-inline': inline }"
      :style="inline ? { left: `${left}px`, width: `${width}px` } : null"
      v-bind="banner.url ? { href: banner.url, target: '_blank', rel: 'noopener noreferrer' } : { type: 'button' }"
      :title="banner.title"
      @click="open"
    >
      <img :src="banner.image_url" :alt="banner.title" @error="banner = null">
      <span v-if="!inline" class="pc-banner-title" aria-hidden="true">{{ banner.title }}</span>
    </component>
  </Teleport>
</template>

<script setup>
import axios from "axios";
import { nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import "./podcast.css";

const emit = defineEmits(["open-episode"]);

const MAX_WIDTH = 276;
const MIN_WIDTH = 150;
const REFRESH_MS = 5 * 60 * 1000;
const banner = ref(null);
const inline = ref(false);
const left = ref(8);
const width = ref(MAX_WIDTH);
let timer = 0;
let endsAt = 0;
let resizeObserver = null;
let itemsObserver = null;

async function refresh() {
  window.clearTimeout(timer);
  let wait = REFRESH_MS;
  try {
    const { data } = await axios.get("/api/podcast/banner");
    banner.value = data.banner;
    // با تمام شدن زمان نمایش، بدون تازه کردن صفحه کنار می‌رود.
    endsAt = data.banner ? performance.now() + data.seconds_left * 1000 : 0;
    if (data.banner) wait = Math.min(wait, data.seconds_left * 1000 + 500);
    await nextTick();
    measure();
  } catch {
    // بنر اختیاری است؛ خطای شبکه نباید بالای برنامه دیده شود، ولی بنر تمام‌شده هم نباید بماند.
    if (banner.value && performance.now() >= endsAt) banner.value = null;
    else if (banner.value) wait = Math.min(wait, endsAt - performance.now() + 500);
  }
  timer = window.setTimeout(refresh, wait);
}

function measure() {
  const menu = document.querySelector(".menu");
  const last = menu?.querySelector(".close-btn");
  if (!last) return;
  const menuLeft = menu.getBoundingClientRect().left;
  // در نمای تمام‌عرض، دکمهٔ اعلان روی گوشهٔ چپ نوار می‌نشیند؛ بنر از کنار آن شروع می‌شود.
  const bell = document.querySelector(".epn-bell")?.getBoundingClientRect();
  left.value = Math.max(8, bell ? Math.ceil(bell.right - menuLeft) + 10 : 0);
  const free = Math.floor(last.getBoundingClientRect().left - menuLeft - left.value - 8);
  width.value = Math.min(MAX_WIDTH, free);
  inline.value = free >= MIN_WIDTH;
}

function open() {
  if (!banner.value.url) emit("open-episode", banner.value.episode_id);
}

function onVisible() {
  if (!document.hidden) refresh();
}

onMounted(() => {
  refresh();
  document.addEventListener("visibilitychange", onVisible);
  window.addEventListener("app:podcast-banner", refresh);
  const menu = document.querySelector(".menu");
  if (!menu) return;
  resizeObserver = new ResizeObserver(measure);
  resizeObserver.observe(menu);
  // گزینه‌های نوار با دسترسی و عرض صفحه کم و زیاد می‌شوند.
  itemsObserver = new MutationObserver(measure);
  itemsObserver.observe(menu.querySelector(".menu-items"), { childList: true });
});
onBeforeUnmount(() => {
  window.clearTimeout(timer);
  document.removeEventListener("visibilitychange", onVisible);
  window.removeEventListener("app:podcast-banner", refresh);
  resizeObserver?.disconnect();
  itemsObserver?.disconnect();
});
</script>
