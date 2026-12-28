<template>
  <!-- نوار پیمایش افقی همیشه‌پیدا برای موبایل؛ iOS و اندروید نوار خودشان را پنهان می‌کنند. -->
  <div
    v-show="overflowing"
    ref="track"
    class="h-scroll-track"
    dir="ltr"
    aria-hidden="true"
    @click.stop
    @pointerdown="startDrag"
    @pointermove="drag"
    @pointerup="dragging = false"
    @pointercancel="dragging = false"
  >
    <span class="h-scroll-rail"><span class="h-scroll-thumb" :class="{ active: dragging }" :style="{ width: `${size}%`, left: `${offset}%` }"></span></span>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from "vue";
import { scrollFraction, scrollLeftFor, thumbSize } from "../../utils/horizontalScroll";

const track = ref(null);
const overflowing = ref(false);
const dragging = ref(false);
const size = ref(100);
const offset = ref(0);
let target = null;
let rtl = false;
let resizeObserver = null;
let childObserver = null;

function update() {
  if (!target) return;
  overflowing.value = target.scrollWidth - target.clientWidth > 1;
  size.value = thumbSize(target.clientWidth, target.scrollWidth);
  offset.value = scrollFraction(target.scrollLeft, target.scrollWidth - target.clientWidth, rtl) * (100 - size.value);
}

function moveTo(clientX) {
  const rail = track.value.firstElementChild.getBoundingClientRect();
  const thumb = (rail.width * size.value) / 100;
  const free = rail.width - thumb;
  if (free <= 0) return;
  const fraction = Math.min(1, Math.max(0, (clientX - rail.left - thumb / 2) / free));
  target.scrollLeft = scrollLeftFor(fraction, target.scrollWidth - target.clientWidth, rtl);
}

function startDrag(event) {
  dragging.value = true;
  track.value.setPointerCapture(event.pointerId);
  moveTo(event.clientX);
}

function drag(event) {
  if (dragging.value) moveTo(event.clientX);
}

onMounted(() => {
  // همیشه بلافاصله بعد از ناحیهٔ قابل پیمایش قرار می‌گیرد.
  target = track.value.previousElementSibling;
  rtl = getComputedStyle(target).direction === "rtl";
  target.addEventListener("scroll", update, { passive: true });
  resizeObserver = new ResizeObserver(update);
  resizeObserver.observe(target);
  if (target.firstElementChild) resizeObserver.observe(target.firstElementChild);
  childObserver = new MutationObserver(update);
  childObserver.observe(target, { childList: true });
  update();
});
onBeforeUnmount(() => {
  target?.removeEventListener("scroll", update);
  resizeObserver?.disconnect();
  childObserver?.disconnect();
});
</script>

<style scoped>
.h-scroll-track { display: none; }
@media (max-width: 700px) {
  .h-scroll-track { display: block; flex: none; padding: 7px 12px; background: #f4f7fb; cursor: grab; touch-action: none; user-select: none; }
  .h-scroll-rail { position: relative; display: block; height: 10px; border-radius: 99px; background: #d5deea; }
  .h-scroll-thumb { position: absolute; inset-block: 0; border-radius: 99px; background: #2563eb; }
  .h-scroll-thumb.active { background: #1d4ed8; }
  :global(body.dark .h-scroll-track) { background: #1a1c22; }
  :global(body.dark .h-scroll-rail) { background: #363b46; }
  :global(body.dark .h-scroll-thumb) { background: #60a5fa; }
}
</style>
