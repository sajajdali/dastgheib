<template>
  <li class="pc-row">
    <img v-if="episode.cover_url" class="pc-cover" :src="episode.cover_url" alt="" width="112" height="112" loading="lazy">
    <span v-else class="pc-cover" aria-hidden="true"></span>
    <div class="pc-row-body">
      <component :is="heading" class="pc-row-title">
        <button type="button" @click="$emit('open', episode.id)">
          <span class="pc-number"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M10 8.5v7l6-3.5z" fill="currentColor"/></svg>اپیزود {{ faNumber(episode.number) }}:</span>
          {{ episode.title }}
        </button>
      </component>
      <p class="pc-summary" :title="episode.summary">{{ episode.summary }}</p>
      <PodcastMeta :episode="episode" />
    </div>
  </li>
</template>

<script setup>
import PodcastMeta from "./PodcastMeta.vue";
import { faNumber } from "../../utils/podcast";

defineProps({ episode: { type: Object, required: true }, heading: { type: String, default: "h2" } });
defineEmits(["open"]);
</script>
