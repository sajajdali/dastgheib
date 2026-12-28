<template>
  <main class="lawyer-page" :class="{ 'is-dark': dark, 'is-chat': view === 'chat' }" dir="rtl">
    <div class="lw-cover">
      <img src="/lawyer/cover.svg" alt="ترازوی عدالت، چکش قاضی و کتاب‌های قانون">
      <div class="lw-cover-copy">
        <h1>وکیل‌یار</h1>
        <p>پرسش و مشاورهٔ حقوقی برای مرکز شما</p>
      </div>
    </div>

    <nav class="lw-tabs" aria-label="بخش‌های وکیل‌یار">
      <button type="button" :class="{ active: view === 'chat' }" @click="open('chat')">گفت‌وگو با وکیل</button>
      <button type="button" :class="{ active: view === 'consult' }" @click="open('consult')">مشاورهٔ تلفنی</button>
      <button type="button" :class="{ active: view === 'requests' }" @click="open('requests')">
        درخواست‌های من
        <b v-if="unreadRequests && view !== 'requests'">{{ faNumber(unreadRequests) }}</b>
      </button>
    </nav>

    <p v-if="loadError" class="lw-alert" role="alert">
      {{ loadError }} <button type="button" @click="load()">تلاش دوباره</button>
    </p>
    <div v-if="!data && !loadError" class="lw-loading">در حال دریافت اطلاعات…</div>

    <!-- گفت‌وگو -->
    <section v-if="data && view === 'chat'" class="lw-chat">
      <div ref="thread" class="lw-thread" aria-live="polite">
        <article class="lw-bubble from-lawyer lw-intro">
          <small>وکیل‌یار</small>
          <p>{{ data.settings.intro }}</p>
          <p class="lw-intro-quota">هر مرکز در ماه {{ faNumber(quota.limit) }} پرسش رایگان دارد.</p>
        </article>

        <article
          v-for="message in data.messages"
          :key="message.id"
          class="lw-bubble"
          :class="message.sender === 'lawyer' ? 'from-lawyer' : 'from-clinic'"
        >
          <small>{{ message.sender === 'lawyer' ? 'وکیل مجموعه' : message.user_name || 'مرکز' }}</small>
          <div v-if="message.images.length" class="lw-images">
            <button v-for="url in message.images" :key="url" type="button" aria-label="نمایش عکس" @click="lightbox = url">
              <img :src="url" alt="عکس پیوست" loading="lazy" @load="keepAtBottom">
            </button>
          </div>
          <p v-if="message.body" dir="auto">{{ message.body }}</p>
          <time>{{ faDateTime(message.created_at) }}</time>
        </article>

        <div v-if="waitingForAnswer" class="lw-note">پرسش شما ثبت شد؛ پاسخ وکیل همین‌جا نمایش داده می‌شود.</div>
        <div v-else-if="quota.free_reply" class="lw-note">وکیل توضیح بیشتری خواسته است؛ پاسخ شما از سهمیهٔ رایگان کم نمی‌کند.</div>

        <aside v-if="!quota.can_send" class="lw-quota-end">
          <strong>اعتبار پرسش‌های رایگان شما در این ماه به پایان رسیده است</strong>
          <button type="button" class="lw-primary" @click="open('consult')">دریافت مشاورهٔ تلفنی اختصاصی با وکیل</button>
        </aside>
      </div>

      <form v-if="quota.can_send" class="lw-composer" @submit.prevent="send">
        <p v-if="sendError" class="lw-alert" role="alert">{{ sendError }}</p>
        <div v-if="images.length" class="lw-previews">
          <span v-for="(image, index) in images" :key="image.url">
            <img :src="image.url" alt="پیش‌نمایش عکس">
            <button type="button" aria-label="حذف عکس" @click="removeImage(index)">×</button>
          </span>
        </div>
        <div class="lw-composer-row">
          <label class="lw-icon-button" title="ارسال عکس" :class="{ disabled: sending }">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3"/><circle cx="8.5" cy="10" r="1.6"/><path d="M5 17l5-4.5 3 2.5 3-3 3.5 4"/></svg>
            <span class="lw-sr">ارسال عکس</span>
            <input type="file" :accept="IMAGE_ACCEPT" multiple :disabled="sending" @change="addImages">
          </label>
          <textarea
            ref="input"
            v-model="body"
            rows="1"
            maxlength="5000"
            :disabled="sending"
            aria-label="متن پرسش حقوقی"
            placeholder="پرسش حقوقی شما…"
            @input="growInput"
          ></textarea>
          <button type="submit" class="lw-send" :disabled="sending || (!body.trim() && !images.length)">{{ sending ? 'در حال ارسال…' : 'ارسال' }}</button>
        </div>
        <small class="lw-remaining">
          {{ quota.free_reply ? 'این پاسخ رایگان است.' : `${faNumber(quota.remaining)} پرسش رایگان از این ماه مانده؛ هر پیام یک پرسش است.` }}
        </small>
      </form>
    </section>

    <!-- معرفی و ثبت درخواست مشاوره -->
    <section v-else-if="data && view === 'consult'" class="lw-card lw-consult">
      <h2>مشاورهٔ تلفنی اختصاصی با وکیل</h2>
      <p v-for="text in consultText" :key="text">{{ text }}</p>

      <div class="lw-summary">
        <div><span>مبلغ مشاوره</span><strong>{{ faNumber(data.settings.price) }} تومان</strong></div>
        <div><span>مدت مشاوره</span><strong>{{ faNumber(data.settings.duration_minutes) }} دقیقه</strong></div>
        <button v-if="!showPayment" type="button" class="lw-primary" @click="startPayment">پرداخت و ثبت درخواست</button>
      </div>

      <div v-if="showPayment" ref="payment" class="lw-payment">
        <h3>۱. پرداخت هزینه</h3>
        <template v-if="data.settings.payment_ready">
          <p>{{ data.settings.payment_guide }}</p>
          <dl class="lw-account">
            <template v-if="data.settings.card_number">
              <dt>شماره کارت</dt>
              <dd><bdi class="lw-code" dir="ltr">{{ cardNumber }}</bdi><button type="button" @click="copy('card', data.settings.card_number)">{{ copied === 'card' ? 'کپی شد' : 'کپی' }}</button></dd>
            </template>
            <template v-if="data.settings.iban">
              <dt>شماره شبا</dt>
              <dd><bdi class="lw-code" dir="ltr">{{ data.settings.iban }}</bdi><button type="button" @click="copy('iban', data.settings.iban)">{{ copied === 'iban' ? 'کپی شد' : 'کپی' }}</button></dd>
            </template>
            <template v-if="data.settings.card_holder"><dt>به نام</dt><dd>{{ data.settings.card_holder }}</dd></template>
            <template v-if="data.settings.bank_name"><dt>بانک</dt><dd>{{ data.settings.bank_name }}</dd></template>
            <dt>مبلغ</dt><dd>{{ faNumber(data.settings.price) }} تومان</dd>
          </dl>

          <h3>۲. اطلاعات متقاضی و فیش</h3>
          <form class="lw-form" @submit.prevent="submitRequest">
            <label>نام<input v-model.trim="form.first_name" type="text" maxlength="100" autocomplete="given-name" required></label>
            <label>نام خانوادگی<input v-model.trim="form.last_name" type="text" maxlength="100" autocomplete="family-name" required></label>
            <label class="wide">شماره تماس<input v-model.trim="form.phone" type="tel" inputmode="tel" dir="ltr" maxlength="16" autocomplete="tel" placeholder="09…" required></label>
            <label class="wide">توضیح موضوع مشاوره<textarea v-model.trim="form.subject" rows="4" maxlength="5000" required></textarea></label>
            <label class="wide lw-receipt" :class="{ filled: receipt }">
              <img v-if="receipt" :src="receipt.url" alt="پیش‌نمایش فیش">
              <span>{{ receipt ? 'برای تغییر تصویر فیش بزنید' : 'انتخاب تصویر فیش پرداخت' }}</span>
              <small>JPG، PNG یا WebP تا ۱۰ مگابایت</small>
              <input type="file" :accept="IMAGE_ACCEPT" @change="pickReceipt">
            </label>
            <p v-if="formError" class="lw-alert wide" role="alert">{{ formError }}</p>
            <button type="submit" class="lw-primary wide" :disabled="submitting">{{ submitting ? 'در حال ارسال…' : 'ارسال درخواست و فیش' }}</button>
          </form>
        </template>
        <p v-else class="lw-alert">اطلاعات پرداخت هنوز توسط مجموعه ثبت نشده است. لطفاً کمی بعد دوباره سر بزنید.</p>
      </div>
    </section>

    <!-- درخواست‌ها -->
    <section v-else-if="data && view === 'requests'" class="lw-requests">
      <p v-if="submittedMessage" class="lw-success" role="status">{{ submittedMessage }}</p>
      <article v-for="item in data.consultations" :key="item.id" class="lw-card lw-request">
        <div class="lw-request-head">
          <strong>درخواست شمارهٔ {{ faNumber(item.id) }}</strong>
          <span class="lw-status" :class="`is-${item.status}`">{{ LAWYER_STATUS[item.status] }}</span>
        </div>
        <div v-if="item.scheduled_at" class="lw-when" :class="{ muted: item.status !== 'scheduled' }">
          <span>زمان مشاوره</span><b>{{ faDateTime(item.scheduled_at, true) }}</b>
        </div>
        <p v-if="item.status === 'expired'" class="lw-alert">اعتبار این جلسه به پایان رسیده است. تعیین زمان جدید فقط با تأیید مجموعه ممکن است.</p>
        <p v-if="item.admin_note" class="lw-admin-note"><b>توضیح مجموعه:</b> {{ item.admin_note }}</p>
        <dl>
          <dt>متقاضی</dt><dd>{{ item.first_name }} {{ item.last_name }}</dd>
          <dt>شماره تماس</dt><dd><bdi dir="ltr">{{ item.phone }}</bdi></dd>
          <dt>هزینه و مدت</dt><dd>{{ faNumber(item.price) }} تومان، {{ faNumber(item.duration_minutes) }} دقیقه</dd>
          <dt>پرداخت</dt><dd>{{ item.payment_confirmed_at ? `تأیید شده در ${faDateTime(item.payment_confirmed_at)}` : item.status === 'rejected' ? 'تأیید نشد' : 'در انتظار بررسی' }}</dd>
          <dt>موضوع</dt><dd class="lw-subject">{{ item.subject }}</dd>
        </dl>
        <footer>
          <time>ثبت: {{ faDateTime(item.created_at) }}</time>
          <button type="button" @click="lightbox = item.receipt_url">مشاهدهٔ فیش</button>
        </footer>
      </article>
      <div v-if="!data.consultations.length" class="lw-card lw-empty">
        <p>هنوز درخواست مشاوره‌ای ثبت نکرده‌اید.</p>
        <button type="button" class="lw-primary" @click="open('consult')">درخواست مشاورهٔ تلفنی</button>
      </div>
    </section>

    <Teleport to="body">
      <button v-if="lightbox" type="button" class="lw-lightbox" aria-label="بستن عکس" @click="lightbox = ''"><img :src="lightbox" alt="نمایش عکس"></button>
    </Teleport>
  </main>
</template>

<script setup>
import axios from "axios";
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from "vue";
import { IMAGE_ACCEPT, LAWYER_STATUS, faDateTime, faNumber, imageProblem, requestMessage } from "../utils/lawyerAssistant";

defineProps({ dark: { type: Boolean, default: false } });

const API = "/api/lawyer-assistant";
const MAX_IMAGES = 5;

const data = ref(null);
const loadError = ref("");
const view = ref("chat");
const thread = ref(null);
const input = ref(null);
const payment = ref(null);
const body = ref("");
const images = ref([]);
const sending = ref(false);
const sendError = ref("");
const showPayment = ref(false);
const form = reactive({ first_name: "", last_name: "", phone: "", subject: "" });
const receipt = ref(null);
const submitting = ref(false);
const formError = ref("");
const submittedMessage = ref("");
const lightbox = ref("");
const copied = ref("");
let timer = 0;

const quota = computed(() => data.value.quota);
const waitingForAnswer = computed(() => data.value.messages.at(-1)?.sender === "clinic");
const unreadRequests = computed(() => (data.value?.consultations || []).filter((item) => item.clinic_unread).length);
const cardNumber = computed(() => data.value.settings.card_number.replace(/(\d{4})(?=\d)/g, "$1 "));
const consultText = computed(() => [
  `شما با پرداخت هزینهٔ مشاوره، امکان برقراری یک تماس تلفنی مستقیم با وکیل مجموعه را به مدت ${faNumber(data.value.settings.duration_minutes)} دقیقه خواهید داشت. در این جلسه می‌توانید مسائل، ابهامات و چالش‌های حقوقی خود را مطرح کرده و پاسخ و راهنمایی تخصصی دریافت کنید.`,
  "زمان تماس با هماهنگی قبلی و تعیین وقت مشخص می‌شود. موضوع مشاوره می‌تواند شامل مسائل حقوقی مرتبط با فعالیت پزشکی، کلینیک، قراردادها، مسئولیت‌های قانونی، شکایات و سایر موضوعات حقوقی باشد.",
  "لطفاً پیش از شروع تماس، سؤالات و مدارک مرتبط خود را آماده کنید. زمان مشاوره از لحظهٔ شروع تماس محاسبه می‌شود. بررسی اسناد و پرونده‌های حقوقی ممکن است مستلزم توافق جداگانه باشد.",
  "خدمت مشاورهٔ خریداری‌شده صرفاً در تاریخ تعیین‌شده معتبر است. در صورت استفاده نکردن از مشاوره در تاریخ مقرر، اعتبار آن به‌صورت خودکار منقضی می‌شود و امکان استفاده در روزهای بعد یا انتقال به تاریخ دیگر وجود ندارد؛ مگر با هماهنگی و تأیید مجموعه.",
  "این جلسه صرفاً برای ارائهٔ مشاورهٔ حقوقی است و به معنای پذیرش وکالت یا تعهد به پیگیری قضایی پرونده نخواهد بود.",
  "با ثبت پرداخت، درخواست مشاورهٔ شما نهایی می‌شود و هماهنگی زمان تماس انجام خواهد شد.",
]);

async function load(silent = false) {
  try {
    const { data: next } = await axios.get(API);
    const isNew = !data.value || next.messages.at(-1)?.id !== data.value.messages.at(-1)?.id;
    data.value = next;
    loadError.value = "";
    if (view.value === "chat" && isNew) {
      markRead("messages");
      scrollToEnd();
    }
  } catch (error) {
    if (!silent || !data.value) loadError.value = requestMessage(error, "دریافت اطلاعات وکیل‌یار انجام نشد.");
  }
}

async function markRead(type) {
  try {
    await axios.post(`${API}/read`, { type });
    window.dispatchEvent(new Event("app:lawyer-read"));
  } catch {
    // نشانِ خوانده‌نشده بار بعد پاک می‌شود.
  }
}

function open(next) {
  if (view.value === "requests") {
    submittedMessage.value = "";
    data.value?.consultations.forEach((item) => { item.clinic_unread = false; });
  }
  view.value = next;
  if (next === "chat") {
    markRead("messages");
    scrollToEnd();
  } else if (next === "requests") {
    markRead("consultations");
  }
}

function scrollToEnd() {
  nextTick(() => { if (thread.value) thread.value.scrollTop = thread.value.scrollHeight; });
}

function keepAtBottom() {
  const el = thread.value;
  if (el && el.scrollHeight - el.scrollTop - el.clientHeight < 400) el.scrollTop = el.scrollHeight;
}

function growInput() {
  const el = input.value;
  if (!el) return;
  el.style.height = "auto";
  el.style.height = `${Math.min(el.scrollHeight + 2, 140)}px`;
}

function addImages(event) {
  sendError.value = "";
  for (const file of event.target.files || []) {
    const problem = images.value.length >= MAX_IMAGES ? "در هر پیام حداکثر ۵ عکس بفرستید." : imageProblem(file);
    if (problem) { sendError.value = problem; break; }
    images.value.push({ file, url: URL.createObjectURL(file) });
  }
  event.target.value = "";
}

function removeImage(index) {
  URL.revokeObjectURL(images.value[index].url);
  images.value.splice(index, 1);
}

async function send() {
  if (sending.value) return;
  sending.value = true;
  sendError.value = "";
  const payload = new FormData();
  payload.append("body", body.value.trim());
  images.value.forEach((image) => payload.append("images[]", image.file));
  try {
    const { data: result } = await axios.post(`${API}/messages`, payload);
    data.value.messages.push(result.message);
    data.value.quota = result.quota;
    body.value = "";
    images.value.forEach((image) => URL.revokeObjectURL(image.url));
    images.value = [];
    nextTick(growInput);
    scrollToEnd();
  } catch (error) {
    sendError.value = requestMessage(error, "پیام ارسال نشد. متن شما باقی مانده است؛ دوباره تلاش کنید.");
    if (error.response?.data?.errors?.quota) load(true);
  } finally {
    sending.value = false;
  }
}

function startPayment() {
  showPayment.value = true;
  nextTick(() => payment.value?.scrollIntoView({ behavior: "smooth", block: "start" }));
}

function pickReceipt(event) {
  const file = event.target.files?.[0];
  event.target.value = "";
  if (!file) return;
  formError.value = imageProblem(file);
  if (formError.value) return;
  if (receipt.value) URL.revokeObjectURL(receipt.value.url);
  receipt.value = { file, url: URL.createObjectURL(file) };
}

async function submitRequest() {
  if (submitting.value) return;
  if (!receipt.value) { formError.value = "تصویر فیش پرداخت را انتخاب کنید."; return; }
  submitting.value = true;
  formError.value = "";
  const payload = new FormData();
  Object.entries(form).forEach(([key, value]) => payload.append(key, value));
  payload.append("receipt", receipt.value.file);
  try {
    const { data: result } = await axios.post(`${API}/consultations`, payload);
    data.value.consultations.unshift(result.consultation);
    Object.keys(form).forEach((key) => { form[key] = ""; });
    URL.revokeObjectURL(receipt.value.url);
    receipt.value = null;
    showPayment.value = false;
    open("requests");
    submittedMessage.value = result.message;
    window.scrollTo({ top: 0, behavior: "smooth" });
  } catch (error) {
    formError.value = requestMessage(error, "درخواست ثبت نشد. اطلاعات شما باقی مانده است؛ دوباره تلاش کنید.");
  } finally {
    submitting.value = false;
  }
}

async function copy(key, value) {
  try {
    await navigator.clipboard.writeText(value);
    copied.value = key;
    window.setTimeout(() => { copied.value = ""; }, 1800);
  } catch {
    // مرورگر اجازهٔ کپی نداد؛ شماره روی صفحه قابل انتخاب است.
  }
}

onMounted(() => {
  load();
  timer = window.setInterval(() => { if (!document.hidden && !sending.value && !submitting.value) load(true); }, 20000);
});

onBeforeUnmount(() => {
  window.clearInterval(timer);
  images.value.forEach((image) => URL.revokeObjectURL(image.url));
  if (receipt.value) URL.revokeObjectURL(receipt.value.url);
});
</script>

<style scoped>
.lawyer-page{--lw-bg:#fff;--lw-soft:#f4f6fa;--lw-line:#dfe5ee;--lw-ink:#14213d;--lw-muted:#5b6780;--lw-main:#1f3a6d;--lw-on-main:#fff;--lw-gold:#8a5d12;--lw-gold-soft:#fdf5e3;--lw-gold-line:#ecd6a5;max-width:900px;margin:0 auto;padding:12px;color:var(--lw-ink);text-align:right;box-sizing:border-box}
.lawyer-page.is-dark{--lw-bg:#1a1c22;--lw-soft:#121417;--lw-line:#2c3038;--lw-ink:#e8eaed;--lw-muted:#a6adb8;--lw-main:#9dbcf5;--lw-on-main:#10203f;--lw-gold:#f0cd85;--lw-gold-soft:#2c2617;--lw-gold-line:#544520}
.lawyer-page *{box-sizing:border-box}
.lawyer-page button{font:inherit;cursor:pointer}
.lawyer-page button:disabled{opacity:.55;cursor:not-allowed}
.lawyer-page :is(button,input,textarea,label):focus-visible{outline:2px solid var(--lw-main);outline-offset:2px}
.lw-cover{position:relative;height:190px;margin:0;padding:0;border-radius:18px;overflow:hidden;background:#12213f}
.lw-cover img{width:100%;height:100%;display:block;object-fit:cover;object-position:30% 55%}
.lw-cover-copy{position:absolute;inset:0;display:flex;flex-direction:column;justify-content:center;gap:6px;padding:0 30px;color:#fff;background:linear-gradient(to left,rgba(11,21,43,.88),rgba(11,21,43,.5) 36%,transparent 60%)}
.lw-cover h1{margin:0;font-size:30px;font-weight:900;color:#fff}
.lw-cover p{margin:0;font-size:14px;color:#e4ebf8}
.lw-tabs{display:flex;gap:4px;margin:12px 0;padding:4px;border-radius:14px;background:var(--lw-soft);border:1px solid var(--lw-line)}
.lw-tabs button{position:relative;flex:1;min-height:42px;padding:6px 8px;border:0;border-radius:10px;background:transparent;color:var(--lw-muted);font-size:13.5px;font-weight:700}
.lw-tabs button.active{background:var(--lw-main);color:var(--lw-on-main)}
.lw-tabs b{position:absolute;top:-7px;left:4px;display:grid;place-items:center;min-width:19px;height:19px;padding:0 5px;border-radius:99px;background:#dc2626;color:#fff;font-size:11px}
.lw-loading{padding:50px;text-align:center;color:var(--lw-muted)}
.lw-chat{display:flex;flex-direction:column;height:max(420px,calc(100dvh - 425px));border:1px solid var(--lw-line);border-radius:18px;overflow:hidden;background:var(--lw-bg)}
.lw-thread{flex:1;min-height:0;overflow-y:auto;overscroll-behavior:contain;display:flex;flex-direction:column;gap:10px;padding:16px;background:var(--lw-soft)}
.lw-bubble{max-width:min(78%,560px);padding:10px 14px;border-radius:16px;line-height:1.9;font-size:14px}
.lw-bubble p{margin:0;white-space:pre-line;overflow-wrap:anywhere;color:inherit}
.lw-bubble small{display:block;margin-bottom:2px;font-size:11.5px;font-weight:800;opacity:.8}
.lw-bubble time{display:block;margin-top:4px;font-size:11px;opacity:.75}
.from-clinic{align-self:flex-start;background:var(--lw-main);color:var(--lw-on-main);border-start-start-radius:4px}
.from-lawyer{align-self:flex-end;background:var(--lw-bg);color:var(--lw-ink);border:1px solid var(--lw-line);border-end-end-radius:4px}
.lw-bubble.lw-intro{align-self:stretch;max-width:none;border-radius:16px;background:var(--lw-gold-soft);border-color:var(--lw-gold-line)}
.lw-intro small,.lw-intro-quota{color:var(--lw-gold)!important}
.lw-bubble .lw-intro-quota{margin-top:6px;font-weight:800;font-size:13px}
.lw-images{display:flex;flex-wrap:wrap;gap:6px;margin:5px 0}
.lw-images button{padding:0;border:0;background:none;border-radius:10px;overflow:hidden}
.lw-images img{display:block;width:140px;height:140px;object-fit:cover}
.lw-note{align-self:center;padding:6px 14px;font-size:12.5px;color:var(--lw-muted);text-align:center}
.lw-quota-end{display:grid;gap:12px;justify-items:center;margin-top:6px;padding:18px;border:1px solid var(--lw-gold-line);border-radius:16px;background:var(--lw-gold-soft);text-align:center}
.lw-quota-end strong{color:var(--lw-gold);font-size:14.5px;line-height:1.8}
.lw-primary{min-height:46px;padding:10px 20px;border:0;border-radius:12px;background:var(--lw-main);color:var(--lw-on-main);font-weight:800;font-size:14px}
.lw-composer{padding:10px 12px;border-top:1px solid var(--lw-line);background:var(--lw-bg)}
.lw-composer-row{display:flex;align-items:flex-end;gap:8px}
.lw-composer textarea{flex:1;min-width:0;min-height:44px;max-height:140px;padding:10px 12px;border:1px solid var(--lw-line);border-radius:12px;background:var(--lw-soft);color:var(--lw-ink);font-size:16px;line-height:1.5;resize:none}
.lw-composer textarea::placeholder{white-space:nowrap}
.lw-icon-button{display:grid;place-items:center;flex:0 0 44px;height:44px;border:1px solid var(--lw-line);border-radius:12px;background:var(--lw-soft);cursor:pointer;color:var(--lw-main)}
.lw-icon-button svg{width:23px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
.lw-icon-button input,.lw-receipt input,.lw-sr{position:absolute;width:1px;height:1px;opacity:0;overflow:hidden;clip-path:inset(50%)}
.lw-send{flex:none;height:44px;padding:0 18px;border:0;border-radius:12px;background:var(--lw-main);color:var(--lw-on-main);font-weight:800}
.lw-remaining{display:block;margin-top:6px;font-size:12px;color:var(--lw-muted)}
.lw-previews{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:8px}
.lw-previews span{position:relative}
.lw-previews img{display:block;width:62px;height:62px;border-radius:10px;object-fit:cover}
.lw-previews button{position:absolute;top:-6px;left:-6px;width:24px;height:24px;padding:0;border:0;border-radius:50%;background:#dc2626;color:#fff;line-height:1}
.lw-card{padding:22px;border:1px solid var(--lw-line);border-radius:18px;background:var(--lw-bg)}
.lw-consult h2{margin:0 0 12px;font-size:20px;color:var(--lw-ink)}
.lw-consult h3{margin:0 0 8px;font-size:15.5px;color:var(--lw-ink)}
.lw-consult p{margin:0 0 12px;line-height:2.05;font-size:14px}
.lw-summary{display:flex;align-items:center;gap:26px;margin-top:18px;padding:16px 18px;border-radius:14px;background:var(--lw-gold-soft);border:1px solid var(--lw-gold-line)}
.lw-summary div{display:grid;gap:2px}
.lw-summary span{font-size:12.5px;color:var(--lw-muted)}
.lw-summary strong{font-size:19px;color:var(--lw-gold)}
.lw-summary .lw-primary{margin-inline-start:auto}
.lw-payment{margin-top:22px;padding-top:20px;border-top:1px solid var(--lw-line);scroll-margin-top:80px}
.lw-payment p{white-space:pre-line}
.lw-account{display:grid;grid-template-columns:auto 1fr;gap:10px 18px;margin:0 0 24px;padding:16px;border-radius:14px;background:var(--lw-soft);font-size:14px}
.lawyer-page dt{color:var(--lw-muted)}
.lawyer-page dd{margin:0;overflow-wrap:anywhere}
.lw-account dd{display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-weight:800}
.lw-code{font-size:15px}
.lw-account button{min-height:32px;padding:3px 12px;border:1px solid var(--lw-line);border-radius:8px;background:var(--lw-bg);color:var(--lw-main);font-size:12px}
.lw-form{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.lw-form .wide{grid-column:1/-1}
.lw-form label{display:grid;gap:6px;font-size:13px;font-weight:700}
.lw-form :is(input,textarea):not([type=file]){width:100%;min-height:44px;padding:10px 12px;border:1px solid var(--lw-line);border-radius:12px;background:var(--lw-soft);color:var(--lw-ink);font-size:16px}
.lw-form input[type=tel]{text-align:right}
.lw-receipt{position:relative;justify-items:center;padding:20px;border:1.5px dashed var(--lw-gold-line);border-radius:14px;background:var(--lw-gold-soft);cursor:pointer;text-align:center}
.lw-receipt:focus-within{outline:2px solid var(--lw-main);outline-offset:2px}
.lw-receipt img{max-width:100%;max-height:200px;border-radius:10px}
.lw-receipt small{font-weight:400;color:var(--lw-muted)}
.lw-alert{margin:0 0 10px;padding:10px 14px;border-radius:12px;background:#fdecec;color:#9b1c1c;font-size:13px;line-height:1.9}
.lw-alert button{border:0;background:none;color:inherit;text-decoration:underline}
.is-dark .lw-alert{background:#3a1c1e;color:#fca5a5}
.lw-success{margin:0;padding:14px 16px;border-radius:14px;background:#e5f6ec;color:#12603a;font-weight:700;line-height:1.9}
.is-dark .lw-success{background:#14352a;color:#86efac}
.lw-requests{display:grid;gap:12px}
.lw-request-head,.lw-request footer{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.lw-status{padding:4px 12px;border-radius:99px;font-size:12px;font-weight:800;background:#fff3d6;color:#7a4d06}
.lw-status.is-confirmed{background:#e3edff;color:#1e4391}.lw-status:is(.is-scheduled,.is-done){background:#dcf5e6;color:#12603a}.lw-status:is(.is-expired,.is-rejected){background:#fde4e4;color:#9b1c1c}
.lw-when{display:flex;gap:4px 12px;flex-wrap:wrap;margin-top:14px;padding:12px 14px;border-radius:12px;background:var(--lw-gold-soft);border:1px solid var(--lw-gold-line);color:var(--lw-gold)}
.lw-when.muted{background:var(--lw-soft);border-color:var(--lw-line);color:var(--lw-muted)}
.lw-request .lw-alert{margin:10px 0 0}
.lw-admin-note{margin:10px 0 0;padding:10px 14px;border-radius:12px;background:var(--lw-soft);font-size:13.5px;line-height:1.9;white-space:pre-line}
.lw-request dl{display:grid;grid-template-columns:auto 1fr;gap:8px 18px;margin:14px 0;font-size:13.5px}
.lw-subject{white-space:pre-line;line-height:1.9}
.lw-request footer{padding-top:12px;border-top:1px solid var(--lw-line);font-size:12px;color:var(--lw-muted)}
.lw-request footer button{min-height:36px;padding:4px 14px;border:1px solid var(--lw-line);border-radius:9px;background:var(--lw-soft);color:var(--lw-main);font-weight:700}
.lw-empty{display:grid;justify-items:center;gap:8px;padding:40px 20px;text-align:center}
.lw-lightbox{position:fixed;inset:0;z-index:2147483647;display:grid;place-items:center;padding:16px;border:0;background:rgba(5,10,22,.88);cursor:zoom-out}
.lw-lightbox img{max-width:100%;max-height:92dvh;object-fit:contain;border-radius:10px}
@media(max-width:640px){
  .lawyer-page{padding:0}
  .lw-cover{height:108px;border-radius:14px}
  .lw-cover img{object-position:24% 50%}
  .lw-cover-copy{padding:0 18px;background:linear-gradient(to left,rgba(11,21,43,.94) 30%,rgba(11,21,43,.55) 58%,transparent 72%)}
  .lw-cover h1{font-size:23px}.lw-cover p{font-size:12px}
  .lw-tabs{margin:8px 0}.lw-tabs button{font-size:12.5px;padding:6px 3px}
  .lw-chat{height:max(400px,calc(100dvh - 332px));border-radius:14px}
  .lw-thread{padding:12px 10px}
  .lw-bubble{max-width:88%}
  .lw-images img{width:112px;height:112px}
  .lw-card{padding:16px 14px;border-radius:14px}
  .lw-summary{display:grid;grid-template-columns:1fr 1fr;gap:14px;padding:14px}
  .lw-summary strong{font-size:16.5px}
  .lw-summary .lw-primary{grid-column:1/-1;width:100%;margin:0}
  .lw-form{grid-template-columns:1fr}
  .lw-account{grid-template-columns:1fr;gap:3px}.lw-account dd{margin-bottom:9px}
  .lw-code{font-size:14px}
}
</style>
