<template>
  <div class="pc-ui pc-manager" dir="rtl">
    <nav class="pc-tabs" aria-label="بخش‌های مدیریت پادکست">
      <button v-for="item in TABS" :key="item.key" type="button" :aria-pressed="tab === item.key" @click="tab = item.key">{{ item.label }}</button>
    </nav>
    <p v-if="error" ref="errorBox" class="pc-error" role="alert">{{ error }}</p>
    <p v-if="message" class="pc-message" role="status">{{ message }}</p>

    <!-- فرم اپیزود -->
    <form v-if="tab === 'episodes' && episodeForm" class="pc-form" @submit.prevent="saveEpisode">
      <h2>{{ episodeForm.id ? `ویرایش اپیزود ${faNumber(episodeForm.number)}` : 'اپیزود جدید' }}</h2>
      <label>شمارهٔ اپیزود<input v-model.number="episodeForm.number" type="number" min="1" max="999999" required></label>
      <label>عنوان<input v-model="episodeForm.title" maxlength="200" required></label>
      <label class="wide">موضوع یا توضیح کوتاه
        <input v-model="episodeForm.summary" maxlength="300" required>
        <small>زیر عنوان در فهرست، و در نتیجهٔ جست‌وجوی گوگل دیده می‌شود؛ یک جملهٔ گویا با موضوع پزشکی بنویسید.</small>
      </label>
      <label class="wide">توضیحات کامل
        <textarea v-model="episodeForm.description" rows="10" maxlength="60000"></textarea>
        <small>برای تیتر، اول خط <bdi dir="ltr">##</bdi> و برای فهرست، اول خط - بگذارید. پیوند: <bdi dir="ltr">[متن](https://example.ir)</bdi></small>
      </label>
      <label class="wide">لینک منبع
        <input v-model.trim="episodeForm.source_url" type="url" dir="ltr" maxlength="2000" placeholder="https://">
        <small>اختیاری؛ در صفحهٔ اپیزود با عنوان «مشاهدهٔ منبع» نمایش داده می‌شود.</small>
      </label>

      <div class="pc-field">
        <span>فایل صوتی</span>
        <label class="pc-file" :class="{ disabled: uploading }">{{ uploading ? 'در حال بارگذاری…' : episodeForm.audio_url || episodeForm.audio_token ? 'تغییر فایل صوتی' : 'انتخاب فایل صوتی' }}
          <input type="file" :accept="AUDIO_ACCEPT" :disabled="uploading" @change="pickAudio">
        </label>
        <template v-if="uploading"><progress :value="uploadProgress" max="1"></progress><small>{{ faNumber(Math.round(uploadProgress * 100)) }}٪ <button type="button" class="pc-link" @click="cancelUpload">لغو</button></small></template>
        <small v-else-if="episodeForm.audio_token">{{ audioName }} بارگذاری شد؛ با ذخیرهٔ اپیزود ثبت می‌شود.</small>
        <audio v-else-if="episodeForm.audio_url" controls preload="none" :src="episodeForm.audio_url"></audio>
        <small v-else>MP3، M4A، AAC، OGG یا WAV تا ۴۰۰ مگابایت</small>
      </div>
      <label>مدت فایل صوتی
        <input v-model="episodeForm.duration" dir="ltr" placeholder="۵۳:۱۷" inputmode="numeric">
        <small>از فایل خوانده می‌شود؛ در صورت نیاز اصلاح کنید.</small>
      </label>

      <div class="pc-field">
        <span>تصویر کاور</span>
        <img v-if="episodeForm.cover_preview" class="pc-cover" :src="episodeForm.cover_preview" alt="پیش‌نمایش کاور">
        <label class="pc-file">{{ episodeForm.cover_preview ? 'تغییر کاور' : 'انتخاب کاور' }}<input type="file" :accept="IMAGE_ACCEPT" @change="pickCover"></label>
        <small>تصویر مربعی؛ اگر مربع نباشد از وسط بریده می‌شود.</small>
      </div>
      <fieldset class="pc-field">
        <legend>تگ‌های تخصص و موضوع</legend>
        <div class="pc-checks"><label v-for="tag in tags" :key="tag.id"><input v-model="episodeForm.tag_ids" type="checkbox" :value="tag.id">{{ tag.name }}</label></div>
        <div class="pc-inline"><input v-model="newTag" maxlength="80" placeholder="تگ جدید، مثلاً ارتوپدی" aria-label="نام تگ جدید" @keydown.enter.prevent="addTag(true)"><button type="button" class="pc-secondary" :disabled="busy || !newTag.trim()" @click="addTag(true)">افزودن</button></div>
      </fieldset>

      <fieldset class="pc-field">
        <legend>وضعیت</legend>
        <div class="pc-checks">
          <label><input v-model="episodeForm.status" type="radio" value="draft">پیش‌نویس</label>
          <label><input v-model="episodeForm.status" type="radio" value="published">انتشار در تاریخ زیر</label>
        </div>
      </fieldset>
      <div class="pc-field">
        <span>تاریخ انتشار</span>
        <DatePicker v-model="episodeForm.published_at" type="datetime" format="YYYY-MM-DD HH:mm" display-format="jYYYY/jMM/jDD HH:mm" append-to="body" placeholder="انتخاب تاریخ و ساعت" />
        <small>تاریخ آینده یعنی اپیزود همان موقع خودکار منتشر می‌شود.</small>
      </div>
      <div class="wide pc-actions">
        <button type="submit" class="pc-primary" :disabled="busy || uploading">{{ busy ? 'در حال ذخیره…' : 'ذخیرهٔ اپیزود' }}</button>
        <button type="button" class="pc-secondary" :disabled="busy" @click="closeEpisode">انصراف</button>
      </div>
    </form>

    <!-- فهرست اپیزودها -->
    <section v-else-if="tab === 'episodes'">
      <div class="pc-toolbar">
        <button type="button" class="pc-primary" @click="editEpisode(null)">اپیزود جدید</button>
        <input v-model="query" type="search" maxlength="100" placeholder="جست‌وجوی اپیزود…" aria-label="جست‌وجوی اپیزود">
      </div>
      <ul class="pc-admin-list">
        <li v-for="item in episodes" :key="item.id">
          <img v-if="item.cover_url" class="pc-cover" :src="item.cover_url" alt="" loading="lazy"><span v-else class="pc-cover"></span>
          <div>
            <strong>{{ faNumber(item.number) }}. {{ item.title }}</strong>
            <PodcastMeta :episode="item" />
          </div>
          <span class="pc-state" :class="`is-${item.state}`">{{ EPISODE_STATES[item.state] }}</span>
          <div class="pc-actions">
            <button type="button" class="pc-secondary" @click="editEpisode(item)">ویرایش</button>
            <button type="button" class="pc-link pc-danger" :disabled="busy" @click="removeEpisode(item)">حذف</button>
          </div>
        </li>
      </ul>
      <p v-if="!episodes.length" class="pc-note">{{ loading ? 'در حال دریافت…' : query.trim() ? 'اپیزودی پیدا نشد.' : 'اولین اپیزود را با دکمهٔ «اپیزود جدید» ثبت کنید.' }}</p>
      <button v-if="page < lastPage" type="button" class="pc-secondary pc-more" :disabled="loading" @click="load(page + 1)">اپیزودهای بیشتر</button>
    </section>

    <!-- تگ‌ها -->
    <section v-else-if="tab === 'tags'">
      <form class="pc-toolbar" @submit.prevent="addTag(false)">
        <input v-model="newTag" maxlength="80" placeholder="تگ جدید، مثلاً ارتوپدی" aria-label="نام تگ جدید">
        <button type="submit" class="pc-primary" :disabled="busy || !newTag.trim()">افزودن تگ</button>
      </form>
      <ul class="pc-admin-list pc-tag-list">
        <li v-for="tag in tags" :key="tag.id">
          <div><strong>{{ tag.name }}</strong><small>{{ tag.episodes_count ? `${faNumber(tag.episodes_count)} اپیزود` : 'بدون اپیزود' }}</small></div>
          <div class="pc-actions">
            <button type="button" class="pc-secondary" :disabled="busy" @click="renameTag(tag)">تغییر نام</button>
            <button v-if="!tag.episodes_count" type="button" class="pc-link pc-danger" :disabled="busy" @click="removeTag(tag)">حذف</button>
          </div>
        </li>
      </ul>
    </section>

    <!-- آمار شنیدن -->
    <PodcastStats v-else-if="tab === 'stats'" :api="api" />

    <!-- فرم بنر -->
    <form v-else-if="bannerForm" class="pc-form" @submit.prevent="saveBanner">
      <h2>{{ bannerForm.id ? 'ویرایش بنر' : 'بنر جدید' }}</h2>
      <div class="pc-field wide">
        <span>تصویر بنر</span>
        <span v-if="bannerForm.image_preview" class="pc-banner"><img :src="bannerForm.image_preview" alt="پیش‌نمایش بنر"></span>
        <label class="pc-file">{{ bannerForm.image_preview ? 'تغییر تصویر' : 'انتخاب تصویر' }}<input type="file" :accept="IMAGE_ACCEPT" @change="pickBannerImage"></label>
        <small>مستطیل افقی و کشیده؛ پیشنهاد: ۱۲۰۰ در ۲۰۰ پیکسل با نوشتهٔ درشت.</small>
      </div>
      <label class="wide">عنوان بنر<input v-model="bannerForm.title" maxlength="150" required><small>برای شناسایی در فهرست و برای کاربران نابینا.</small></label>
      <fieldset class="pc-field">
        <legend>مقصد کلیک</legend>
        <div class="pc-checks">
          <label><input v-model="bannerForm.target" type="radio" value="episode">یک اپیزود</label>
          <label><input v-model="bannerForm.target" type="radio" value="url">نشانی دیگر</label>
        </div>
      </fieldset>
      <label v-if="bannerForm.target === 'episode'">اپیزود
        <select v-model="bannerForm.episode_id" required>
          <option :value="null" disabled>انتخاب کنید</option>
          <option v-for="item in episodeOptions" :key="item.id" :value="item.id">{{ faNumber(item.number) }}. {{ item.title }}</option>
        </select>
      </label>
      <label v-else>نشانی<input v-model.trim="bannerForm.url" class="pc-ltr" type="url" maxlength="1000" placeholder="https://" required></label>
      <div class="pc-field">
        <span>شروع نمایش</span>
        <DatePicker v-model="bannerForm.starts_at" type="datetime" format="YYYY-MM-DD HH:mm" display-format="jYYYY/jMM/jDD HH:mm" append-to="body" placeholder="انتخاب تاریخ و ساعت" />
      </div>
      <div class="pc-field">
        <span>مدت نمایش</span>
        <div class="pc-inline">
          <input v-model.number="bannerForm.duration" type="number" min="1" :max="bannerForm.unit === 24 ? 365 : 8760" required aria-label="مدت نمایش">
          <select v-model.number="bannerForm.unit" aria-label="واحد مدت"><option :value="24">روز</option><option :value="1">ساعت</option></select>
        </div>
        <small v-if="bannerEnd">پایان خودکار: {{ bannerEnd }}</small>
      </div>
      <label class="pc-check wide"><input v-model="bannerForm.enabled" type="checkbox">بنر روشن باشد</label>
      <div class="wide pc-actions">
        <button type="submit" class="pc-primary" :disabled="busy">{{ busy ? 'در حال ذخیره…' : 'ذخیرهٔ بنر' }}</button>
        <button type="button" class="pc-secondary" :disabled="busy" @click="closeBanner">انصراف</button>
      </div>
    </form>

    <!-- فهرست بنرها -->
    <section v-else>
      <div class="pc-toolbar"><button type="button" class="pc-primary" @click="editBanner(null)">بنر جدید</button></div>
      <p class="pc-note-small">بنر بالای برنامهٔ مراکزی که پادکست برایشان باز است دیده می‌شود. اگر چند بنر هم‌زمان فعال باشند، بنری که دیرتر شروع شده نمایش داده می‌شود.</p>
      <ul class="pc-admin-list pc-banner-list">
        <li v-for="item in banners" :key="item.id">
          <span class="pc-banner"><img :src="item.image_url" :alt="item.title" loading="lazy"></span>
          <div>
            <strong>{{ item.title }}</strong>
            <small dir="auto">{{ item.target_label }}</small>
            <small>{{ faDateTime(item.starts_at) }} تا {{ faDateTime(item.ends_at) }}</small>
          </div>
          <span class="pc-state" :class="`is-${item.state}`">{{ BANNER_STATES[item.state] }}</span>
          <div class="pc-actions">
            <button type="button" class="pc-secondary" @click="editBanner(item)">ویرایش</button>
            <button type="button" class="pc-link pc-danger" :disabled="busy" @click="removeBanner(item)">حذف</button>
          </div>
        </li>
      </ul>
      <p v-if="!banners.length && !loading" class="pc-note">هنوز بنری ثبت نشده است.</p>
    </section>
  </div>
</template>

<script setup>
import axios from "axios";
import moment from "moment-jalaali";
import DatePicker from "vue3-persian-datetime-picker";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";
import PodcastMeta from "./PodcastMeta.vue";
import PodcastStats from "./PodcastStats.vue";
import { AUDIO_ACCEPT, BANNER_STATES, EPISODE_STATES, IMAGE_ACCEPT, clock, faDateTime, faNumber, parseClock, readAudioDuration, requestMessage, uploadAudio } from "../../utils/podcast";
import "./podcast.css";

const props = defineProps({
  api: { type: String, required: true },
});

const TABS = [{ key: "episodes", label: "اپیزودها" }, { key: "tags", label: "تگ‌ها" }, { key: "banners", label: "بنرها" }, { key: "stats", label: "آمار شنیدن" }];
const tab = ref("episodes");
const episodes = ref([]);
const episodeOptions = ref([]);
const tags = ref([]);
const banners = ref([]);
const nextNumber = ref(1);
const page = ref(1);
const lastPage = ref(1);
const query = ref("");
const loading = ref(true);
const busy = ref(false);
const error = ref("");
const message = ref("");
const errorBox = ref(null);
const newTag = ref("");
const episodeForm = ref(null);
const audioName = ref("");
const uploading = ref(false);
const uploadProgress = ref(0);
const bannerForm = ref(null);
let uploadAbort = null;
let coverFile = null;
let bannerFile = null;
let searchTimer = 0;
let listRequest = 0;

const now = () => moment().format("YYYY-MM-DD HH:mm");

const bannerEnd = computed(() => {
  const { starts_at: start, duration, unit } = bannerForm.value;
  return start && duration > 0 ? moment(start, "YYYY-MM-DD HH:mm").add(duration * unit, "hours").format("jYYYY/jMM/jDD، HH:mm") : "";
});

async function load(nextPage = 1) {
  const request = ++listRequest;
  loading.value = true;
  try {
    const { data } = await axios.get(props.api, { params: { q: query.value.trim() || undefined, page: nextPage } });
    if (request !== listRequest) return;
    episodes.value = nextPage === 1 ? data.episodes : [...episodes.value, ...data.episodes];
    page.value = data.page;
    lastPage.value = data.last_page;
    nextNumber.value = data.next_number;
    tags.value = data.tags;
    banners.value = data.banners;
    episodeOptions.value = data.episode_options;
  } catch (e) {
    if (request === listRequest) showError(requestMessage(e, "دریافت اطلاعات پادکست انجام نشد."));
  } finally {
    if (request === listRequest) loading.value = false;
  }
}

function showError(text) {
  message.value = "";
  error.value = text;
  nextTick(() => errorBox.value?.scrollIntoView({ block: "center", behavior: "smooth" }));
}

/** یک کار ذخیره یا حذف؛ خطا نمایش داده می‌شود و فرم باز می‌ماند. */
async function run(action, fallback) {
  busy.value = true;
  error.value = "";
  message.value = "";
  try {
    const { data } = await action();
    message.value = data.message || "";
    return data;
  } catch (e) {
    showError(requestMessage(e, fallback));
    return null;
  } finally {
    busy.value = false;
  }
}

// ------------------------------------------------------------ episodes

function editEpisode(item) {
  error.value = ""; message.value = ""; audioName.value = "";
  coverFile = null;
  episodeForm.value = item ? {
    id: item.id, number: item.number, title: item.title, summary: item.summary, description: item.description || "", source_url: item.source_url || "",
    duration: item.duration_seconds ? clock(item.duration_seconds) : "", status: item.status, published_at: item.published_input || now(),
    tag_ids: item.tags.map((tag) => tag.id), audio_url: item.audio_url, audio_token: "", cover_preview: item.cover_url || "",
  } : {
    id: null, number: nextNumber.value, title: "", summary: "", description: "", source_url: "", duration: "", status: "draft", published_at: now(),
    tag_ids: [], audio_url: "", audio_token: "", cover_preview: "",
  };
  window.scrollTo(0, 0);
}

function closeEpisode() {
  uploadAbort?.abort();
  releasePreview(episodeForm.value?.cover_preview);
  episodeForm.value = null;
}

async function pickAudio(event) {
  const file = event.target.files[0];
  event.target.value = "";
  if (!file) return;
  const form = episodeForm.value;
  error.value = "";
  uploading.value = true;
  uploadProgress.value = 0;
  const abort = new AbortController();
  uploadAbort = abort;
  try {
    const seconds = await readAudioDuration(file);
    const token = await uploadAudio(`${props.api}/audio-uploads`, file, { signal: abort.signal, onProgress: (value) => { uploadProgress.value = value; } });
    form.audio_token = token;
    form.duration = seconds ? clock(seconds) : "";
    audioName.value = file.name;
  } catch (e) {
    if (!axios.isCancel(e)) showError(requestMessage(e, "بارگذاری فایل صوتی کامل نشد؛ دوباره تلاش کنید."));
  } finally {
    if (uploadAbort === abort) uploading.value = false;
  }
}

function cancelUpload() {
  uploadAbort?.abort();
}

function pickCover(event) {
  const file = event.target.files[0];
  event.target.value = "";
  if (!file) return;
  releasePreview(episodeForm.value.cover_preview);
  coverFile = file;
  episodeForm.value.cover_preview = URL.createObjectURL(file);
}

async function saveEpisode() {
  const form = episodeForm.value;
  const seconds = form.duration ? parseClock(form.duration) : 0;
  if (seconds === null) return showError("مدت فایل صوتی را مثل ۵۳:۱۷ یا ۱:۱۹:۵۸ بنویسید.");
  const payload = new FormData();
  ["number", "title", "summary", "description", "source_url", "status", "published_at", "audio_token"].forEach((key) => payload.append(key, form[key] ?? ""));
  payload.append("duration_seconds", String(seconds));
  form.tag_ids.forEach((id) => payload.append("tag_ids[]", id));
  if (coverFile) payload.append("cover", coverFile);
  const saved = await run(() => axios.post(`${props.api}/episodes${form.id ? `/${form.id}` : ""}`, payload), "ذخیرهٔ اپیزود انجام نشد؛ اطلاعات فرم باقی مانده است.");
  if (!saved) return;
  closeEpisode();
  load();
}

async function removeEpisode(item) {
  if (!window.confirm(`اپیزود «${item.title}» از فهرست و صفحهٔ عمومی حذف شود؟`)) return;
  if (await run(() => axios.delete(`${props.api}/episodes/${item.id}`), "حذف اپیزود انجام نشد.")) load();
}

// ------------------------------------------------------------ tags

async function addTag(select) {
  if (!newTag.value.trim()) return;
  const data = await run(() => axios.post(`${props.api}/tags`, { name: newTag.value }), "ذخیرهٔ تگ انجام نشد.");
  if (!data) return;
  tags.value = data.tags;
  newTag.value = "";
  if (select) episodeForm.value.tag_ids.push(data.tag.id);
}

async function renameTag(tag) {
  const name = window.prompt("نام تازهٔ تگ:", tag.name);
  if (!name?.trim() || name.trim() === tag.name) return;
  if (await run(() => axios.patch(`${props.api}/tags/${tag.id}`, { name }), "تغییر نام تگ انجام نشد.")) load();
}

async function removeTag(tag) {
  if (!window.confirm(`تگ «${tag.name}» حذف شود؟`)) return;
  const data = await run(() => axios.delete(`${props.api}/tags/${tag.id}`), "حذف تگ انجام نشد.");
  if (data) tags.value = data.tags;
}

// ------------------------------------------------------------ banners

function editBanner(item) {
  error.value = ""; message.value = "";
  bannerFile = null;
  const days = item && item.duration_hours % 24 === 0;
  bannerForm.value = item ? {
    id: item.id, title: item.title, target: item.url ? "url" : "episode", episode_id: item.episode_id, url: item.url || "",
    starts_at: item.starts_input, duration: days ? item.duration_hours / 24 : item.duration_hours, unit: days ? 24 : 1, enabled: item.enabled, image_preview: item.image_url,
  } : { id: null, title: "", target: "episode", episode_id: null, url: "", starts_at: now(), duration: 2, unit: 24, enabled: true, image_preview: "" };
  window.scrollTo(0, 0);
}

function closeBanner() {
  releasePreview(bannerForm.value?.image_preview);
  bannerForm.value = null;
}

function pickBannerImage(event) {
  const file = event.target.files[0];
  event.target.value = "";
  if (!file) return;
  releasePreview(bannerForm.value.image_preview);
  bannerFile = file;
  bannerForm.value.image_preview = URL.createObjectURL(file);
}

async function saveBanner() {
  const form = bannerForm.value;
  if (!form.id && !bannerFile) return showError("تصویر بنر را انتخاب کنید.");
  const payload = new FormData();
  payload.append("title", form.title);
  payload.append("target", form.target);
  payload.append(form.target === "url" ? "url" : "episode_id", (form.target === "url" ? form.url : form.episode_id) ?? "");
  payload.append("starts_at", form.starts_at || "");
  payload.append("duration_hours", String(form.duration * form.unit));
  payload.append("enabled", form.enabled ? "1" : "0");
  if (bannerFile) payload.append("image", bannerFile);
  const saved = await run(() => axios.post(`${props.api}/banners${form.id ? `/${form.id}` : ""}`, payload), "ذخیرهٔ بنر انجام نشد؛ اطلاعات فرم باقی مانده است.");
  if (!saved) return;
  closeBanner();
  load();
  window.dispatchEvent(new CustomEvent("app:podcast-banner"));
}

async function removeBanner(item) {
  if (!window.confirm(`بنر «${item.title}» حذف شود؟`)) return;
  if (!await run(() => axios.delete(`${props.api}/banners/${item.id}`), "حذف بنر انجام نشد.")) return;
  load();
  window.dispatchEvent(new CustomEvent("app:podcast-banner"));
}

function releasePreview(url) {
  if (url?.startsWith("blob:")) URL.revokeObjectURL(url);
}

watch(tab, () => { error.value = ""; message.value = ""; });
watch(query, () => {
  window.clearTimeout(searchTimer);
  searchTimer = window.setTimeout(() => load(), 350);
});
load();
onBeforeUnmount(() => {
  window.clearTimeout(searchTimer);
  uploadAbort?.abort();
  releasePreview(episodeForm.value?.cover_preview);
  releasePreview(bannerForm.value?.image_preview);
});
</script>
