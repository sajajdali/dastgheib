<template>
  <div class="pc-meta">
    <span title="مدت"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><bdi>{{ clock(episode.duration_seconds) }}</bdi></span>
    <span v-if="episode.tags.length" title="تگ"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><path d="M7.5 7.5h.01"/></svg>{{ episode.tags.map((tag) => tag.name).join('، ') }}</span>
    <time v-if="episode.published_at" :datetime="episode.published_at" title="تاریخ انتشار"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/></svg>{{ faDate(episode.published_jalali) }}</time>
  </div>
</template>

<script setup>
import { clock, faDate } from "../../utils/podcast";

defineProps({ episode: { type: Object, required: true } });
</script>
