<template>
  <div class="central-view central-stack cla" dir="rtl">
    <nav class="cla-tabs">
      <button v-for="item in tabs" :key="item.key" type="button" :class="{ active: tab === item.key }" @click="tab = item.key">
        {{ item.label }}<b v-if="item.count">{{ faNumber(item.count) }}</b>
      </button>
    </nav>
    <p v-if="error" class="central-error" role="alert">{{ error }}</p>
    <p v-if="message" class="central-message" role="status">{{ message }}</p>

    <!-- پرسش‌ها -->
    <section v-if="tab === 'questions'" class="central-panel cla-chat" :class="{ open: thread }">
      <aside class="cla-threads">
        <button v-for="item in threads" :key="item.tenant_id" type="button" :class="{ active: thread?.tenant_id === item.tenant_id }" @click="openThread(item)">
          <span><strong>{{ item.tenant_name }}</strong><b v-if="item.unread">{{ faNumber(item.unread) }}</b></span>
          <small>{{ item.last_message.sender === 'lawyer' ? 'شما: ' : '' }}{{ item.last_message.body || 'عکس' }}</small>
        </button>
        <p v-if="!threads.length && !loading" class="central-empty">هنوز پرسشی از مراکز نرسیده است.</p>
      </aside>
      <div v-if="thread" class="cla-thread">
        <header>
          <strong>{{ thread.tenant_name }}</strong>
          <button type="button" class="central-button secondary compact cla-back" @click="thread = null">بازگشت</button>
        </header>
        <div ref="messagesBox" class="cla-messages">
          <article v-for="item in messages" :key="item.id" :class="item.sender">
            <small>{{ item.sender === 'lawyer' ? item.user_name || 'وکیل مجموعه' : item.user_name || 'مرکز' }}، {{ faDateTime(item.created_at) }}</small>
            <div v-if="item.images.length" class="cla-images"><button v-for="url in item.images" :key="url" type="button" aria-label="نمایش عکس" @click="lightbox = url"><img :src="url" alt="عکس پیوست"></button></div>
            <p v-if="item.body" dir="auto">{{ item.body }}</p>
            <em v-if="item.allows_reply">توضیح بیشتر خواسته شد (پاسخ مرکز رایگان است)</em>
          </article>
        </div>
        <form @submit.prevent="answer">
          <textarea v-model="draft" class="central-input" rows="3" maxlength="10000" aria-label="پاسخ وکیل" placeholder="پاسخ وکیل…"></textarea>
          <label class="cla-check"><input v-model="allowsReply" type="checkbox"> برای پاسخ به توضیح بیشتری نیاز دارم؛ پیام بعدی مرکز از سهمیه کم نشود</label>
          <footer>
            <label class="cla-file">{{ files.length ? `${faNumber(files.length)} عکس انتخاب شد` : 'افزودن عکس' }}<input type="file" :accept="IMAGE_ACCEPT" multiple @change="pickFiles"></label>
            <button class="central-button" type="submit" :disabled="busy || (!draft.trim() && !files.length)">{{ busy ? 'در حال ارسال…' : 'ارسال پاسخ' }}</button>
          </footer>
        </form>
      </div>
      <p v-else class="central-empty cla-placeholder">یک مرکز را برای مشاهدهٔ گفت‌وگو انتخاب کنید.</p>
    </section>

    <!-- درخواست‌های مشاوره -->
    <section v-else-if="tab === 'requests'" class="central-stack">
      <select v-model="statusFilter" class="central-select cla-filter" aria-label="فیلتر وضعیت">
        <option value="">همهٔ وضعیت‌ها</option>
        <option v-for="(label, key) in LAWYER_STATUS" :key="key" :value="key">{{ label }}</option>
      </select>
      <article v-for="item in filteredRequests" :key="item.id" class="central-panel cla-request">
        <header>
          <div><strong>{{ item.first_name }} {{ item.last_name }}</strong><small>{{ item.tenant_name }}، درخواست {{ faNumber(item.id) }}، {{ faDateTime(item.created_at) }}</small></div>
          <span class="cla-status" :class="item.status">{{ LAWYER_STATUS[item.status] }}</span>
        </header>
        <div class="cla-request-body">
          <button type="button" class="cla-receipt" @click="lightbox = item.receipt_url"><img :src="item.receipt_url" alt="تصویر فیش پرداخت" loading="lazy"><span>مشاهدهٔ فیش</span></button>
          <dl>
            <dt>شماره تماس</dt><dd><a :href="`tel:${item.phone}`"><bdi dir="ltr">{{ item.phone }}</bdi></a></dd>
            <dt>مبلغ و مدت</dt><dd>{{ faNumber(item.price) }} تومان، {{ faNumber(item.duration_minutes) }} دقیقه</dd>
            <dt>تأیید پرداخت</dt><dd>{{ item.payment_confirmed_at ? `${item.payment_confirmed_by || 'مدیر'}، ${faDateTime(item.payment_confirmed_at)}` : 'هنوز تأیید نشده' }}</dd>
            <dt>زمان مشاوره</dt><dd>{{ item.scheduled_at ? faDateTime(item.scheduled_at, true) : 'تعیین نشده' }}</dd>
            <dt>موضوع</dt><dd class="cla-subject">{{ item.subject }}</dd>
          </dl>
        </div>

        <label class="central-form-label">توضیح برای متقاضی
          <textarea v-model="edits[item.id].note" class="central-input" rows="2" maxlength="2000" placeholder="مثلاً هماهنگی تماس یا دلیل رد"></textarea>
        </label>
        <div v-if="['confirmed', 'scheduled', 'expired'].includes(item.status)" class="cla-schedule">
          <div class="central-form-label">{{ item.status === 'confirmed' ? 'تاریخ و ساعت توافق‌شده' : 'تاریخ و ساعت جدید' }}
            <DatePicker v-model="edits[item.id].date" type="datetime" format="YYYY-MM-DD HH:mm" display-format="jYYYY/jMM/jDD HH:mm" :min="now" input-class="central-input" append-to="body" placeholder="انتخاب تاریخ و ساعت" />
          </div>
          <button class="central-button" type="button" :disabled="busy || !edits[item.id].date" @click="decide(item, 'schedule')">{{ { confirmed: 'ثبت زمان مشاوره', scheduled: 'تغییر زمان', expired: 'فعال‌سازی مجدد با زمان جدید' }[item.status] }}</button>
        </div>
        <footer>
          <button v-if="['pending', 'rejected'].includes(item.status)" class="central-button" type="button" :disabled="busy" @click="decide(item, 'confirm_payment')">تأیید پرداخت</button>
          <button v-if="['scheduled', 'expired'].includes(item.status)" class="central-button" type="button" :disabled="busy" @click="decide(item, 'done')">مشاوره انجام شد</button>
          <button class="central-button secondary" type="button" :disabled="busy || edits[item.id].note === (item.admin_note || '')" @click="decide(item, 'note')">ذخیرهٔ توضیح</button>
          <button v-if="item.status === 'scheduled'" class="central-button danger" type="button" :disabled="busy" @click="decide(item, 'expire')">منقضی کردن</button>
          <button v-if="['pending', 'confirmed'].includes(item.status)" class="central-button danger" type="button" :disabled="busy" @click="decide(item, 'reject')">رد درخواست</button>
        </footer>
        <details><summary>تاریخچه</summary>
          <ol><li v-for="(event, index) in item.history" :key="index">{{ LAWYER_EVENTS[event.event] || event.event }}<template v-if="event.scheduled_at"> ({{ faDateTime(event.scheduled_at) }})</template><small>{{ event.by || 'خودکار' }}، {{ faDateTime(event.at) }}</small></li></ol>
        </details>
      </article>
      <p v-if="!filteredRequests.length && !loading" class="central-panel central-empty">درخواستی برای نمایش وجود ندارد.</p>
    </section>

    <!-- تنظیمات -->
    <form v-else class="central-panel cla-settings" @submit.prevent="saveSettings">
      <p v-if="!settings.card_number && !settings.iban" class="central-error wide">تا شماره کارت یا شبا ثبت نشود، مراکز نمی‌توانند درخواست مشاوره بفرستند.</p>
      <label class="central-form-label wide">متن معرفی ابتدای گفت‌وگو<textarea v-model="settings.intro" class="central-input" rows="5" maxlength="3000" required></textarea></label>
      <label class="central-form-label">پرسش رایگان هر مرکز در ماه<input v-model.number="settings.monthly_quota" class="central-input" type="number" min="0" max="100" required></label>
      <label class="central-form-label">مدت مشاوره (دقیقه)<input v-model.number="settings.duration_minutes" class="central-input" type="number" min="5" max="480" required></label>
      <label class="central-form-label">هزینهٔ مشاوره (تومان)<input v-model.number="settings.price" class="central-input" type="number" min="0" required><small>{{ faNumber(settings.price) }} تومان</small></label>
      <label class="central-form-label">نام صاحب حساب<input v-model.trim="settings.card_holder" class="central-input" maxlength="150"></label>
      <label class="central-form-label">شماره کارت<input v-model="settings.card_number" class="central-input" dir="ltr" inputmode="numeric" maxlength="24"></label>
      <label class="central-form-label">شماره شبا<input v-model="settings.iban" class="central-input" dir="ltr" maxlength="34" placeholder="IR…"></label>
      <label class="central-form-label">نام بانک<input v-model.trim="settings.bank_name" class="central-input" maxlength="100"></label>
      <label class="central-form-label wide">راهنمای پرداخت<textarea v-model="settings.payment_guide" class="central-input" rows="3" maxlength="3000"></textarea></label>
      <div class="wide"><button class="central-button" type="submit" :disabled="busy">{{ busy ? 'در حال ذخیره…' : 'ذخیرهٔ تنظیمات' }}</button></div>
    </form>

    <Teleport to="body"><button v-if="lightbox" type="button" class="cla-lightbox" aria-label="بستن عکس" @click="lightbox = ''"><img :src="lightbox" alt="نمایش عکس"></button></Teleport>
  </div>
</template>

<script setup>
import axios from "axios";
import moment from "moment-jalaali";
import DatePicker from "vue3-persian-datetime-picker";
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from "vue";
import { IMAGE_ACCEPT, LAWYER_EVENTS, LAWYER_STATUS, faDateTime, faNumber, imageProblem, requestMessage } from "../../utils/lawyerAssistant";

const emit = defineEmits(["changed"]);
const API = "/central-api/lawyer-assistant";

const tab = ref("questions");
const threads = ref([]);
const requests = ref([]);
const settings = ref({});
const edits = reactive({});
const thread = ref(null);
const messages = ref([]);
const messagesBox = ref(null);
const draft = ref("");
const allowsReply = ref(false);
const files = ref([]);
const statusFilter = ref("");
const lightbox = ref("");
const error = ref("");
const message = ref("");
const loading = ref(true);
const busy = ref(false);
const now = moment().format("YYYY-MM-DD HH:mm");
let timer = 0;

const tabs = computed(() => [
  { key: "questions", label: "پرسش‌های مراکز", count: threads.value.reduce((sum, item) => sum + item.unread, 0) },
  { key: "requests", label: "درخواست‌های مشاوره", count: requests.value.filter((item) => item.status === "pending").length },
  { key: "settings", label: "تنظیمات و حساب", count: 0 },
]);
const filteredRequests = computed(() => requests.value.filter((item) => !statusFilter.value || item.status === statusFilter.value));

function resetEdit(item) {
  edits[item.id] = { note: item.admin_note || "", date: "" };
}

async function load(silent = false) {
  try {
    const { data } = await axios.get(API);
    threads.value = data.threads;
    // متن نیمه‌کارهٔ مدیر با به‌روزرسانی خودکار پاک نمی‌شود.
    data.consultations.forEach((item) => { if (!edits[item.id]) resetEdit(item); });
    requests.value = data.consultations;
    if (!silent) {
      settings.value = data.settings;
      error.value = "";
    }
  } catch (e) {
    if (!silent) error.value = requestMessage(e, "دریافت اطلاعات وکیل‌یار انجام نشد.");
  } finally {
    loading.value = false;
  }
}

async function openThread(item) {
  if (thread.value?.tenant_id !== item.tenant_id) {
    draft.value = ""; files.value = []; allowsReply.value = false; messages.value = [];
  }
  thread.value = item;
  await loadThread(item.tenant_id);
}

async function loadThread(tenantId, silent = false) {
  try {
    const { data } = await axios.get(`${API}/threads/${encodeURIComponent(tenantId)}`);
    if (thread.value?.tenant_id !== tenantId) return;
    const isNew = data.messages.at(-1)?.id !== messages.value.at(-1)?.id;
    messages.value = data.messages;
    const row = threads.value.find((item) => item.tenant_id === tenantId);
    if (row) row.unread = 0;
    emit("changed");
    if (isNew) nextTick(() => { if (messagesBox.value) messagesBox.value.scrollTop = messagesBox.value.scrollHeight; });
  } catch (e) {
    if (!silent) error.value = requestMessage(e, "دریافت گفت‌وگو انجام نشد.");
  }
}

function pickFiles(event) {
  const picked = [...event.target.files].slice(0, 5);
  event.target.value = "";
  error.value = picked.map(imageProblem).find(Boolean) || "";
  if (!error.value) files.value = picked;
}

async function answer() {
  const tenantId = thread.value.tenant_id;
  busy.value = true; error.value = ""; message.value = "";
  const payload = new FormData();
  payload.append("body", draft.value.trim());
  payload.append("allows_reply", allowsReply.value ? "1" : "0");
  files.value.forEach((file) => payload.append("images[]", file));
  try {
    await axios.post(`${API}/threads/${encodeURIComponent(tenantId)}`, payload);
    draft.value = ""; files.value = []; allowsReply.value = false;
    await Promise.all([loadThread(tenantId), load(true)]);
  } catch (e) {
    error.value = requestMessage(e, "پاسخ ارسال نشد؛ متن شما باقی مانده است.");
  } finally {
    busy.value = false;
  }
}

async function decide(item, action) {
  const edit = edits[item.id];
  if (action === "reject" && !edit.note.trim()) { error.value = "دلیل رد درخواست را در «توضیح برای متقاضی» بنویسید."; return; }
  const question = { reject: "این درخواست رد شود؟", expire: "اعتبار این جلسه منقضی شود؟", confirm_payment: "پرداخت این درخواست را بررسی کرده‌اید و تأیید می‌کنید؟" }[action];
  if (question && !window.confirm(question)) return;
  busy.value = true; error.value = ""; message.value = "";
  try {
    const { data } = await axios.patch(`${API}/consultations/${item.id}`, { action, note: edit.note, scheduled_at: action === "schedule" ? edit.date : null });
    requests.value = requests.value.map((row) => (row.id === item.id ? data.consultation : row));
    resetEdit(data.consultation);
    message.value = data.message;
    emit("changed");
  } catch (e) {
    error.value = requestMessage(e, "تغییر درخواست انجام نشد.");
  } finally {
    busy.value = false;
  }
}

const latinDigits = (value) => String(value || "").replace(/[۰-۹]/g, (d) => "۰۱۲۳۴۵۶۷۸۹".indexOf(d)).replace(/[٠-٩]/g, (d) => "٠١٢٣٤٥٦٧٨٩".indexOf(d)).replace(/[\s-]/g, "");

async function saveSettings() {
  busy.value = true; error.value = ""; message.value = "";
  try {
    const { data } = await axios.put(`${API}/settings`, {
      ...settings.value,
      card_number: latinDigits(settings.value.card_number),
      iban: latinDigits(settings.value.iban).toUpperCase(),
    });
    settings.value = data.settings;
    message.value = data.message;
  } catch (e) {
    error.value = requestMessage(e, "ذخیرهٔ تنظیمات انجام نشد.");
  } finally {
    busy.value = false;
  }
}

onMounted(() => {
  load();
  timer = window.setInterval(() => {
    if (document.hidden || busy.value) return;
    load(true);
    if (tab.value === "questions" && thread.value) loadThread(thread.value.tenant_id, true);
  }, 20000);
});
onBeforeUnmount(() => window.clearInterval(timer));
</script>

<style scoped>
.cla-tabs{display:flex;gap:6px;flex-wrap:wrap}
.cla-tabs button{min-height:42px;padding:8px 16px;border:1px solid var(--central-line);border-radius:10px;background:var(--central-paper);color:var(--central-ink-soft);font-weight:700;cursor:pointer}
.cla-tabs button.active{background:var(--central-green);border-color:var(--central-green);color:#fff}
.cla-tabs b,.cla-threads b{display:inline-grid;place-items:center;min-width:21px;height:21px;margin-inline-start:7px;padding:0 6px;border-radius:99px;background:#dc2626;color:#fff;font-size:11px}
.cla-chat{display:grid;grid-template-columns:270px 1fr;height:max(480px,calc(100dvh - 230px));padding:0;overflow:hidden}
.cla-threads{overflow-y:auto;border-inline-end:1px solid var(--central-line)}
.cla-threads button{display:grid;gap:4px;width:100%;padding:13px 15px;border:0;border-bottom:1px solid var(--central-line);background:none;text-align:right;cursor:pointer;color:inherit}
.cla-threads button.active{background:var(--central-mint)}
.cla-threads span{display:flex;justify-content:space-between}
.cla-threads small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--central-muted)}
.cla-thread{display:flex;flex-direction:column;min-width:0;min-height:0}
.cla-thread>header{display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid var(--central-line)}
.cla-back{display:none}
.cla-messages{flex:1;min-height:0;overflow-y:auto;display:flex;flex-direction:column;gap:10px;padding:16px;background:var(--central-surface)}
.cla-messages article{max-width:78%;padding:10px 14px;border-radius:14px;line-height:1.9;font-size:14px;border:1px solid var(--central-line);background:#fff;align-self:flex-end}
.cla-messages article.lawyer{align-self:flex-start;background:var(--central-mint)}
.cla-messages p{margin:2px 0 0;white-space:pre-line;overflow-wrap:anywhere}
.cla-messages small,.cla-messages em{display:block;font-size:11.5px;color:#4f625e;font-style:normal}
.cla-images{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0}
.cla-images button{padding:0;border:0;background:none;cursor:pointer}
.cla-images img{display:block;width:120px;height:120px;object-fit:cover;border-radius:9px}
.cla-thread form{display:grid;gap:8px;padding:12px 16px;border-top:1px solid var(--central-line)}
.cla textarea.central-input{height:auto;padding:10px 12px;line-height:1.8;resize:vertical}
.cla-thread form footer{display:flex;justify-content:space-between;gap:10px}
.cla-check{display:flex;align-items:center;gap:8px;font-size:13px}
.cla-file{position:relative;display:inline-flex;align-items:center;padding:8px 14px;border:1px solid var(--central-line);border-radius:10px;font-size:13px;cursor:pointer}
.cla-file:focus-within{outline:2px solid var(--central-green)}
.cla-file input{position:absolute;width:1px;height:1px;opacity:0}
.cla-placeholder{align-self:center;justify-self:center}
.cla-filter{max-width:280px}
.cla-request{display:grid;gap:14px}
.cla-request>header{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap}
.cla-request header small{display:block;margin-top:3px;color:var(--central-muted)}
.cla-status{padding:5px 12px;border-radius:99px;font-size:12px;font-weight:800;background:#fff3d6;color:#7a4d06}
.cla-status.confirmed{background:#e3edff;color:#1e4391}.cla-status:is(.scheduled,.done){background:#dcf5e6;color:#12603a}.cla-status:is(.expired,.rejected){background:#fde4e4;color:#9b1c1c}
.cla-request-body{display:grid;grid-template-columns:130px 1fr;gap:18px}
.cla-receipt{align-self:start;display:grid;gap:5px;padding:0;border:0;background:none;color:var(--central-green);font-size:12px;cursor:pointer}
.cla-receipt img{width:130px;height:130px;object-fit:cover;border-radius:10px;border:1px solid var(--central-line)}
.cla-request dl{display:grid;grid-template-columns:auto 1fr;align-content:start;gap:8px 18px;margin:0;font-size:14px}
.cla-request dt{color:var(--central-muted)}.cla-request dd{margin:0;overflow-wrap:anywhere}
.cla-subject{white-space:pre-line;line-height:1.9}
.cla-schedule{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap}
.cla-request>footer{display:flex;gap:8px;flex-wrap:wrap}
.cla-request summary{cursor:pointer;font-size:13px;color:var(--central-muted)}
.cla-request li{margin:7px 0;font-size:13px}.cla-request li small{margin-inline-start:8px;color:var(--central-muted)}
.cla-settings{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.cla-settings .wide{grid-column:1/-1;margin:0}
.cla-lightbox{position:fixed;inset:0;z-index:2147483647;display:grid;place-items:center;padding:16px;border:0;background:rgba(5,10,22,.88);cursor:zoom-out}
.cla-lightbox img{max-width:100%;max-height:92dvh;object-fit:contain}
@media(max-width:800px){
  .cla-chat{grid-template-columns:1fr}
  .cla-chat.open .cla-threads,.cla-chat:not(.open) .cla-placeholder{display:none}
  .cla-threads{border:0}.cla-back{display:inline-flex}
  .cla-settings,.cla-request-body{grid-template-columns:1fr}
}
</style>
