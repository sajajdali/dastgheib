<template>
  <main class="login-page" dir="rtl">
    <div class="login-decoration decoration-one"></div>
    <div class="login-decoration decoration-two"></div>

    <section class="login-card">
      <div class="brand-mark" :class="{ 'has-logo': !!effectiveBrandLogo }">
        <img v-if="effectiveBrandLogo" :src="effectiveBrandLogo" :alt="brandAlt" />
        <span v-else>د</span>
      </div>
      <div class="login-heading">
        <span class="eyebrow">سامانه مدیریت کلینیک</span>
        <h1>ورود به سیستم crm مدیریت کلینیک های زیبایی</h1>
        <p>برای دسترسی به پنل، اطلاعات حساب کاربری خود را وارد کنید.</p>
      </div>

      <form @submit.prevent="submitLogin">
        <label class="login-label" for="login">نام کاربری، موبایل یا ایمیل</label>
        <div class="input-wrap">
          <span class="input-icon">●</span>
          <input
            id="login"
            ref="loginInput"
            v-model.trim="form.login"
            type="text"
            autocomplete="username"
            placeholder="مثلاً 09123456789"
            required
          />
        </div>

        <label class="login-label" for="password">رمز عبور</label>
        <div class="input-wrap">
          <span class="input-icon lock-icon">◆</span>
          <input
            id="password"
            v-model="form.password"
            :type="showPassword ? 'text' : 'password'"
            autocomplete="current-password"
            placeholder="رمز عبور"
            required
          />
          <button class="password-toggle" type="button" @click="showPassword = !showPassword">
            {{ showPassword ? 'پنهان' : 'نمایش' }}
          </button>
        </div>

        <div class="login-options">
          <label class="remember-option">
            <input v-model="form.remember" type="checkbox" />
            <span>مرا به خاطر بسپار</span>
          </label>
        </div>

        <label class="login-label" for="captcha">تایید امنیتی</label>
        <div class="captcha-box" :class="{ invalid: captchaError }">
          <span class="captcha-question">{{ captcha.question }}</span>
          <span class="captcha-divider" aria-hidden="true"></span>
          <input
            id="captcha"
            v-model.trim="captcha.answer"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            placeholder="پاسخ"
            @input="captchaError = ''"
          />
          <button type="button" title="تازه‌سازی کپچا" aria-label="تازه‌سازی کپچا" @click="refreshCaptcha">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M20 12a8 8 0 0 1-13.5 5.8M4 12A8 8 0 0 1 17.5 6.2" />
              <path d="M17 3v4h-4M7 21v-4h4" />
            </svg>
          </button>
        </div>
        <div v-if="captchaError" class="captcha-error" role="alert">{{ captchaError }}</div>

        <div v-if="error" class="login-error" role="alert">{{ error }}</div>

        <button class="login-button" type="submit" :disabled="loading">
          <span v-if="loading" class="button-spinner"></span>
          {{ loading ? 'در حال ورود...' : 'ورود به سامانه' }}
        </button>

        <button v-if="quickLoginAvailable" class="quick-login-button" type="button" :disabled="loading || quickLoading" @click="quickLogin">
          <span v-if="quickLoading" class="button-spinner"></span>
          {{ quickLoading ? 'در حال ورود...' : 'ورود سریع با مدیر کل' }}
        </button>

      </form>

      <div class="login-footer">دسترسی شما بر اساس نقش سازمانی کنترل می‌شود.</div>
    </section>
  </main>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import axios from "axios";
import { brandMeta, normalizeBrand, resolveBrandLogo } from "../utils/branding";

const props = defineProps({
  defaultBrand: { type: String, default: "salak" },
  brandLogo: { type: String, default: "" },
  clinicLogo: { type: String, default: "" },
});

const emit = defineEmits(["authenticated"]);
const BACKEND_URL = "";

const effectiveBrandLogo = computed(() => resolveBrandLogo({
  clinicLogo: props.clinicLogo,
  defaultBrand: props.defaultBrand,
}) || String(props.brandLogo || "").trim());
const brandAlt = computed(() => brandMeta(normalizeBrand(props.defaultBrand)).alt);

const form = reactive({ login: "", password: "", remember: false });
const captcha = reactive({ question: "", expected: "", answer: "" });
const loading = ref(false);
const error = ref("");
const captchaError = ref("");
const showPassword = ref(false);
const loginInput = ref(null);

async function submitLogin() {
  if (!validateCaptcha()) return;

  loading.value = true;
  error.value = "";

  try {
    await axios.get(`${BACKEND_URL}/csrf-cookie`);
    const { data } = await axios.post(`${BACKEND_URL}/login`, form);
    form.password = "";
    emit("authenticated", data.user);
  } catch (requestError) {
    const validationErrors = requestError.response?.data?.errors;
    error.value = validationErrors
      ? Object.values(validationErrors).flat()[0]
      : requestError.response?.data?.message || "ارتباط با سرور برقرار نشد.";
  } finally {
    loading.value = false;
    refreshCaptcha();
  }
}

// روی لوکال (localhost / *.localhost) دکمه همیشه دیده شود؛ پروب سرور نباید آن را پنهان کند.
// روی سایر hostها فقط وقتی سرور available=true بدهد.
function isLocalDemoHost() {
  const host = String(window.location.hostname || "").toLowerCase();
  return host === "localhost" || host === "127.0.0.1" || host.endsWith(".localhost");
}

const quickLoginAvailable = ref(isLocalDemoHost());
const quickLoading = ref(false);

async function checkQuickLogin() {
  if (isLocalDemoHost()) {
    quickLoginAvailable.value = true;
  }
  try {
    const { data } = await axios.get(`${BACKEND_URL}/quick-login`);
    if (isLocalDemoHost()) {
      quickLoginAvailable.value = true;
      return;
    }
    quickLoginAvailable.value = Boolean(data?.available);
  } catch {
    if (!isLocalDemoHost()) quickLoginAvailable.value = false;
  }
}

async function quickLogin() {
  quickLoading.value = true;
  error.value = "";
  try {
    await axios.get(`${BACKEND_URL}/csrf-cookie`);
    const { data } = await axios.post(`${BACKEND_URL}/quick-login`);
    emit("authenticated", data.user);
  } catch (requestError) {
    error.value = requestError.response?.data?.message || "ورود سریع انجام نشد.";
  } finally {
    quickLoading.value = false;
  }
}

function refreshCaptcha() {
  const a = Math.floor(Math.random() * 8) + 2;
  const b = Math.floor(Math.random() * 7) + 3;
  captcha.question = `${toPersianDigits(a)} + ${toPersianDigits(b)}`;
  captcha.expected = String(a + b);
  captcha.answer = "";
  captchaError.value = "";
}

function validateCaptcha() {
  const normalized = String(captcha.answer || "")
    .replace(/[۰-۹]/g, char => String("۰۱۲۳۴۵۶۷۸۹".indexOf(char)))
    .replace(/[٠-٩]/g, char => String("٠١٢٣٤٥٦٧٨٩".indexOf(char)))
    .trim();

  if (normalized !== captcha.expected) {
    captchaError.value = "پاسخ کد امنیتی درست نیست.";
    return false;
  }

  captchaError.value = "";
  return true;
}

function toPersianDigits(value) {
  return String(value).replace(/\d/g, digit => "۰۱۲۳۴۵۶۷۸۹"[digit]);
}

onMounted(() => {
  refreshCaptcha();
  checkQuickLogin();
  loginInput.value?.focus();
});
</script>

<style scoped>
.login-page {
  /* تمام صفحه، بدون قاب فاصلهٔ #app دور آن */
  position: fixed;
  inset: 0;
  overflow-y: auto;
  min-height: 100vh;
  display: grid;
  place-items: center;
  overflow: hidden;
  padding: 24px;
  font-family: "Vazir", sans-serif;
  background:
    radial-gradient(circle at 15% 20%, rgba(59, 130, 246, .16), transparent 35%),
    radial-gradient(circle at 85% 80%, rgba(14, 165, 233, .13), transparent 36%),
    linear-gradient(145deg, #f6f9ff 0%, #eef4fb 100%);
}

.login-decoration { position:absolute; border-radius:50%; filter:blur(1px); pointer-events:none; }
.decoration-one { width:260px; height:260px; top:-110px; right:-70px; background:rgba(37,99,235,.09); }
.decoration-two { width:330px; height:330px; bottom:-180px; left:-100px; background:rgba(14,165,233,.08); }

.login-card {
  position: relative;
  z-index: 1;
  width: min(100%, 430px);
  padding: 34px;
  border: 1px solid rgba(255,255,255,.8);
  border-radius: 26px;
  background: rgba(255,255,255,.92);
  box-shadow: 0 25px 70px rgba(30,64,175,.12);
  backdrop-filter: blur(18px);
}

.brand-mark {
  width: 58px;
  height: 58px;
  display: grid;
  place-items: center;
  margin: 0 auto 18px;
  border-radius: 18px;
  color: #fff;
  background: linear-gradient(145deg, #2563eb, #0ea5e9);
  box-shadow: 0 12px 25px rgba(37,99,235,.25);
  font-size: 28px;
  font-weight: 900;
  overflow: hidden;
}
.brand-mark.has-logo {
  background: #fff;
  border: 1px solid #e2e8f0;
  box-shadow: 0 10px 22px rgba(15, 23, 42, .08);
}
.brand-mark img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  display: block;
}

.login-heading { text-align:center; margin-bottom:26px; }
.eyebrow { display:block; margin-bottom:6px; color:#2563eb; font-size:12px; font-weight:800; }
.login-heading h1 { margin:0 0 8px; color:#172033; font-size:25px; }
.login-heading p { margin:0; color:#7a8498; font-size:13px; line-height:1.9; }
.login-label { display:block; margin:15px 0 7px; color:#374151; font-size:13px; font-weight:800; }

.input-wrap { position:relative; }
.input-wrap input {
  width:100%;
  height:48px;
  padding:0 42px 0 62px;
  border:1px solid #dbe3ef;
  border-radius:13px;
  outline:none;
  background:#fbfdff;
  color:#1f2937;
  font-family:inherit;
  transition:.2s;
}
.input-wrap input:focus { border-color:#3b82f6; background:#fff; box-shadow:0 0 0 4px rgba(59,130,246,.1); }
.input-icon { position:absolute; z-index:1; top:50%; right:15px; transform:translateY(-50%); color:#60a5fa; font-size:10px; }
.lock-icon { transform:translateY(-50%) rotate(45deg); }
.password-toggle { position:absolute; top:50%; left:12px; transform:translateY(-50%); border:0; background:transparent; color:#2563eb; font-family:inherit; font-size:11px; cursor:pointer; }
.login-options { display:flex; justify-content:space-between; margin:15px 0; }
.remember-option { display:flex; align-items:center; gap:7px; color:#64748b; font-size:12px; cursor:pointer; }
.remember-option input { accent-color:#2563eb; }
.captcha-box {
  width: 100%;
  height: 48px;
  display: grid;
  grid-template-columns: 104px 1px minmax(0, 1fr) 38px;
  align-items: center;
  gap: 10px;
  margin-bottom: 13px;
  padding: 0 8px 0 7px;
  border: 1px solid #dbe3ef;
  border-radius: 13px;
  background: #fbfdff;
  transition: .2s;
}
.captcha-box.invalid {
  border-color: #fca5a5;
  background: #fff7f7;
}
.captcha-question {
  height: 100%;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: #1d4ed8;
  font-size: 16px;
  font-weight: 900;
  letter-spacing: 0;
  direction: ltr;
  user-select: none;
}
.captcha-divider {
  width: 1px;
  height: 24px;
  display: block;
  background: #dbe3ef;
}
.captcha-box button {
  width: 32px;
  height: 32px;
  display: grid;
  place-items: center;
  justify-self: end;
  border: 0;
  border-radius: 10px;
  background: transparent;
  color: #2563eb;
  cursor: pointer;
  transition: .18s;
}
.captcha-box button:hover {
  background: #eff6ff;
}
.captcha-box svg {
  width: 17px;
  height: 17px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.captcha-box input {
  width:100%;
  height: 44px;
  min-width: 0;
  padding: 0 2px;
  border: 0;
  background: transparent;
  color: #1f2937;
  font-family:inherit;
  font-size: 13px;
  font-weight: 800;
  text-align:right;
  outline:none;
}
.captcha-box:focus-within { border-color:#3b82f6; background:#fff; box-shadow:0 0 0 4px rgba(59,130,246,.1); }
.captcha-error { margin:-5px 0 10px; color:#be123c; font-size:11px; font-weight:800; }
.login-error { margin:0 0 13px; padding:10px 12px; border:1px solid #fecaca; border-radius:10px; background:#fff1f2; color:#be123c; font-size:12px; }

.login-button {
  width:100%;
  height:49px;
  display:flex;
  align-items:center;
  justify-content:center;
  gap:9px;
  border:0;
  border-radius:13px;
  color:#fff;
  background:linear-gradient(135deg,#2563eb,#0ea5e9);
  box-shadow:0 12px 24px rgba(37,99,235,.22);
  font-family:inherit;
  font-weight:800;
  cursor:pointer;
}
.login-button:disabled { opacity:.7; cursor:wait; }
.button-spinner { width:18px; height:18px; border:2px solid rgba(255,255,255,.4); border-top-color:#fff; border-radius:50%; animation:spin .7s linear infinite; }
.login-footer { margin-top:22px; padding-top:17px; border-top:1px solid #edf1f7; color:#94a3b8; text-align:center; font-size:11px; }
.quick-login-button {
  width:100%;
  height:44px;
  display:flex;
  align-items:center;
  justify-content:center;
  gap:9px;
  margin-top:10px;
  border:1px dashed #93c5fd;
  border-radius:13px;
  color:#1d4ed8;
  background:#eff6ff;
  font-family:inherit;
  font-size:13px;
  font-weight:800;
  cursor:pointer;
  transition:.18s;
}
.quick-login-button:hover { border-style:solid; background:#dbeafe; }
.quick-login-button:disabled { opacity:.7; cursor:wait; }
.quick-login-button .button-spinner { border-color:rgba(29,78,216,.25); border-top-color:#1d4ed8; }

@keyframes spin { to { transform:rotate(360deg); } }
@media (max-width:500px) {
  .login-page{padding:14px}
  .login-card{padding:25px 20px;border-radius:20px}
  .captcha-box{grid-template-columns:84px 1px minmax(0,1fr) 34px;gap:8px;padding:0 7px}
}
</style>

<style>
/* حالت شب صفحهٔ ورود: هم‌رنگ پالت تیرهٔ برنامه */
body.dark .login-page {
  background:
    radial-gradient(circle at 15% 20%, rgba(59, 130, 246, .12), transparent 35%),
    radial-gradient(circle at 85% 80%, rgba(14, 165, 233, .08), transparent 36%),
    linear-gradient(145deg, #121316 0%, #16181d 100%);
}
body.dark .login-page .decoration-one { background:rgba(37,99,235,.08); }
body.dark .login-page .decoration-two { background:rgba(14,165,233,.06); }
body.dark .login-page .login-card {
  border-color:#2c3038;
  background:rgba(26,28,34,.94);
  box-shadow:0 25px 70px rgba(0,0,0,.45);
}
body.dark .login-page .login-heading h1 { color:#f1f3f4; }
body.dark .login-page .login-heading p,
body.dark .login-page .remember-option { color:#9aa0a6; }
body.dark .login-page .eyebrow { color:#7fb0ff; }
body.dark .login-page .login-label { color:#c5cad3; }
body.dark .login-page .input-wrap input,
body.dark .login-page .captcha-box {
  border-color:#3a3f4a !important;
  background:#22252d !important;
  color:#e8eaed !important;
  -webkit-text-fill-color:#e8eaed;
}
body.dark .login-page .input-wrap input::placeholder,
body.dark .login-page .captcha-box input::placeholder { color:#7b818b; -webkit-text-fill-color:#7b818b; }
body.dark .login-page .input-wrap input:focus,
body.dark .login-page .captcha-box:focus-within {
  border-color:#4f8cff !important;
  background:#262a33 !important;
  box-shadow:0 0 0 4px rgba(79,140,255,.15);
}
body.dark .login-page .input-wrap input:-webkit-autofill {
  -webkit-box-shadow:0 0 0 40px #22252d inset;
  -webkit-text-fill-color:#e8eaed;
}
body.dark .login-page .captcha-box input {
  background:transparent !important;
  border:0 !important;
  color:#e8eaed !important;
  -webkit-text-fill-color:#e8eaed;
}
body.dark .login-page .captcha-question { color:#7fb0ff; }
body.dark .login-page .captcha-divider { background:#3a3f4a; }
body.dark .login-page .captcha-box button,
body.dark .login-page .password-toggle { color:#7fb0ff; background:transparent; }
body.dark .login-page .captcha-box button:hover { background:#2a2f3a; }
body.dark .login-page .captcha-box.invalid { border-color:#7f1d1d !important; background:#2a1a1d !important; }
body.dark .login-page .captcha-error { color:#fca5a5; }
body.dark .login-page .login-error { border-color:#6b2c2c; background:#3a1d1d; color:#fca5a5; }
body.dark .login-page .login-footer { border-top-color:#2c3038; color:#7b818b; }
body.dark .login-page .quick-login-button { border-color:#2f4a73; background:#1e2a3f; color:#93c5fd; }
body.dark .login-page .quick-login-button:hover { background:#23324b; }
</style>
