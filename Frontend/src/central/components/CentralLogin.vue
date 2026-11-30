<template>
  <main class="central-login">
    <form class="central-login-card" @submit.prevent="submit">
      <div class="central-login-brand">
        <div class="central-logo">ک</div>
        <strong>پنل کلینیک‌یار</strong>
        <span>ورود مدیر کل سیستم</span>
      </div>

      <div class="central-form-stack">
        <label class="central-form-label">
          ایمیل مدیر کل
          <input v-model.trim="form.email" class="central-input central-ltr" type="email" autocomplete="username" required />
        </label>

        <label class="central-form-label">
          رمز عبور
          <div class="central-password-field">
            <input
              v-model="form.password"
              class="central-input"
              :type="showPassword ? 'text' : 'password'"
              autocomplete="current-password"
              placeholder="••••••••"
              required
            />
            <button class="central-plain-button" type="button" @click="showPassword = !showPassword">
              {{ showPassword ? "مخفی" : "نمایش" }}
            </button>
          </div>
        </label>

        <p v-if="localError || error" class="central-error">{{ localError || error }}</p>
        <button class="central-button" type="submit" :disabled="loading || quickLoading">
          {{ loading ? "در حال ورود..." : "ورود به پنل" }}
        </button>

        <button
          v-if="quickLoginAvailable"
          class="central-quick-login-button"
          type="button"
          :disabled="loading || quickLoading"
          @click="quickLogin"
        >
          {{ quickLoading ? "در حال ورود..." : "ورود سریع با مدیر مرکزی" }}
        </button>
      </div>

      <div class="central-login-footer">
        دسترسی این صفحه ویژه مدیر کل سیستم است
      </div>
    </form>
  </main>
</template>

<script setup>
import { onMounted, reactive, ref } from "vue";
import axios from "axios";

defineProps({
  loading: { type: Boolean, default: false },
  error: { type: String, default: "" },
});

const emit = defineEmits(["login", "quick-authenticated"]);

const form = reactive({
  email: "",
  password: "",
  remember: true,
});
const showPassword = ref(false);
const localError = ref("");
const quickLoading = ref(false);

function isLocalDemoHost() {
  const host = String(window.location.hostname || "").toLowerCase();
  return host === "localhost" || host === "127.0.0.1" || host.endsWith(".localhost");
}

const quickLoginAvailable = ref(isLocalDemoHost());

async function checkQuickLogin() {
  if (isLocalDemoHost()) {
    quickLoginAvailable.value = true;
  }
  try {
    const { data } = await axios.get("/central-api/quick-login");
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
  localError.value = "";
  try {
    const { data } = await axios.post("/central-api/quick-login");
    emit("quick-authenticated", data.admin);
  } catch (requestError) {
    localError.value = requestError.response?.data?.message || "ورود سریع انجام نشد.";
  } finally {
    quickLoading.value = false;
  }
}

function submit() {
  localError.value = "";
  emit("login", { ...form });
}

onMounted(checkQuickLogin);
</script>
