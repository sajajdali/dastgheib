<template>
  <section class="pc-ui pc-page" :class="{ 'is-dark': dark }" dir="rtl">
    <!-- مدیریت محتوا -->
    <template v-if="view === 'manage'">
      <button type="button" class="pc-back" @click="closeManager">بازگشت به پادکست‌ها</button>
      <PodcastManager api="/api/podcast/manage" :dark="dark" />
    </template>

    <!-- صفحهٔ اپیزود -->
    <template v-else-if="view === 'episode'">
      <button type="button" class="pc-back" @click="backToList">همهٔ اپیزودها</button>
      <p v-if="episodeError" class="pc-error" role="alert">{{ episodeError }} <button type="button" class="pc-link" @click="openEpisode(episodeId)">تلاش دوباره</button></p>
      <p v-else-if="!current" class="pc-note" role="status">در حال دریافت اپیزود…</p>
      <article v-else>
        <div class="pc-hero">
          <img v-if="current.cover_url" :src="current.cover_url" :alt="`کاور ${current.title}`" width="220" height="220">
          <div>
            <p class="pc-number">اپیزود {{ faNumber(current.number) }}</p>
            <h1 ref="episodeTitle" tabindex="-1">{{ current.title }}</h1>
            <p class="pc-summary">{{ current.summary }}</p>
            <PodcastMeta :episode="current" />
          </div>
        </div>
        <PodcastPlayer v-if="current.audio_url" :key="current.id" :src="current.audio_url" :fallback-duration="current.duration_seconds" />
        <!-- HTML از سرور و بدون تگ خام یا پیوند ناامن می‌آید (PodcastLibrary::descriptionHtml) -->
        <div v-if="current.description_html.trim()" class="pc-text" v-html="current.description_html"></div>
        <button v-if="current.public_url" type="button" class="pc-secondary" @click="copyLink">{{ copied ? 'پیوند کپی شد' : 'کپی پیوند عمومی این اپیزود' }}</button>
        <section v-if="related.length" class="pc-related">
          <h2>اپیزودهای مرتبط</h2>
          <ul class="pc-rows"><PodcastRow v-for="item in related" :key="item.id" :episode="item" heading="h3" @open="openEpisode" /></ul>
        </section>
      </article>
    </template>

    <!-- فهرست -->
    <template v-else>
      <div class="pc-head">
        <h1>پادکست پزشکی</h1>
        <button v-if="canManage" type="button" class="pc-secondary" @click="view = 'manage'">مدیریت پادکست</button>
      </div>
      <div class="pc-search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
        <input v-model="query" type="search" maxlength="100" placeholder="جست‌وجو در پادکست‌ها…" aria-label="جست‌وجو در پادکست‌ها">
      </div>
      <div v-if="tags.length" class="pc-tags" role="group" aria-label="فیلتر بر اساس تگ">
        <button type="button" :aria-pressed="!activeTag" @click="selectTag(null)">همه</button>
        <button v-for="tag in tags" :key="tag.id" type="button" :aria-pressed="activeTag === tag.id" @click="selectTag(tag.id)">{{ tag.name }}</button>
      </div>
      <p v-if="listError" class="pc-error" role="alert">{{ listError }} <button type="button" class="pc-link" @click="load()">تلاش دوباره</button></p>
      <ul v-if="episodes.length" class="pc-rows" :aria-busy="loading"><PodcastRow v-for="item in episodes" :key="item.id" :episode="item" @open="openEpisode" /></ul>
      <p v-else-if="loading" class="pc-note" role="status">در حال دریافت اپیزودها…</p>
      <p v-else-if="!listError" class="pc-note">{{ query.trim() || activeTag ? 'اپیزودی با این جست‌وجو یا تگ پیدا نشد.' : 'هنوز اپیزودی منتشر نشده است.' }}</p>
      <button v-if="page < lastPage" type="button" class="pc-secondary pc-more" :disabled="loading" @click="load(page + 1)">{{ loading ? 'در حال دریافت…' : 'اپیزودهای بیشتر' }}</button>
    </template>
  </section>
</template>

<script setup>
import axios from "axios";
import { nextTick, onBeforeUnmount, ref, watch } from "vue";
import PodcastManager from "./PodcastManager.vue";
import PodcastMeta from "./PodcastMeta.vue";
import PodcastPlayer from "./PodcastPlayer.vue";
import PodcastRow from "./PodcastRow.vue";
import { faNumber, requestMessage } from "../../utils/podcast";
import "./podcast.css";

const props = defineProps({
  dark: { type: Boolean, default: false },
  // بنر بالای برنامه یک اپیزود را مستقیم باز می‌کند.
  openRequest: { type: Object, default: null },
});

const view = ref("list");
const episodes = ref([]);
const tags = ref([]);
const canManage = ref(false);
const query = ref("");
const activeTag = ref(null);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);
const listError = ref("");
const episodeId = ref(null);
const current = ref(null);
const related = ref([]);
const episodeError = ref("");
const episodeTitle = ref(null);
const copied = ref(false);
let listRequest = 0;
let searchTimer = 0;
let listScroll = 0;

async function load(nextPage = 1) {
  const request = ++listRequest;
  loading.value = true;
  try {
    const { data } = await axios.get("/api/podcast/episodes", { params: { q: query.value.trim() || undefined, tag: activeTag.value || undefined, page: nextPage } });
    if (request !== listRequest) return;
    episodes.value = nextPage === 1 ? data.episodes : [...episodes.value, ...data.episodes];
    tags.value = data.tags;
    canManage.value = data.can_manage;
    page.value = data.page;
    lastPage.value = data.last_page;
    listError.value = "";
  } catch (error) {
    if (request === listRequest) listError.value = requestMessage(error, "دریافت پادکست‌ها انجام نشد.");
  } finally {
    if (request === listRequest) loading.value = false;
  }
}

function selectTag(id) {
  activeTag.value = id;
  load();
}

async function openEpisode(id) {
  if (view.value === "list") listScroll = window.scrollY;
  view.value = "episode";
  episodeId.value = id;
  current.value = null;
  related.value = [];
  episodeError.value = "";
  copied.value = false;
  window.scrollTo(0, 0);
  try {
    const { data } = await axios.get(`/api/podcast/episodes/${id}`);
    if (episodeId.value !== id) return;
    current.value = data.episode;
    related.value = data.related;
    nextTick(() => episodeTitle.value?.focus({ preventScroll: true }));
  } catch (error) {
    if (episodeId.value !== id) return;
    episodeError.value = error.response?.status === 404 ? "این اپیزود دیگر در دسترس نیست." : requestMessage(error, "دریافت اپیزود انجام نشد.");
  }
}

function backToList() {
  view.value = "list";
  episodeId.value = null;
  current.value = null;
  if (!episodes.value.length) load();
  nextTick(() => window.scrollTo(0, listScroll));
}

function closeManager() {
  view.value = "list";
  load();
}

async function copyLink() {
  try {
    await navigator.clipboard.writeText(current.value.public_url);
    copied.value = true;
  } catch {
    window.prompt("پیوند عمومی این اپیزود:", current.value.public_url);
  }
}

watch(query, () => {
  window.clearTimeout(searchTimer);
  searchTimer = window.setTimeout(() => load(), 350);
});
watch(() => props.openRequest, (request) => { if (request?.id) openEpisode(request.id); }, { immediate: true });
load();
onBeforeUnmount(() => window.clearTimeout(searchTimer));
</script>
