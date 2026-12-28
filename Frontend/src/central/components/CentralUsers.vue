<template>
  <div class="central-view central-stack" dir="rtl">
    <header class="central-page-intro">
      <div>
        <div class="central-section-title">کاربران پنل</div>
        <div class="central-section-subtitle">هر کاربر با ایمیل و رمز خودش وارد همین پنل می‌شود و فقط بخش‌های مجازش را می‌بیند.</div>
      </div>
      <button v-if="!form" class="central-button" type="button" @click="edit(null)">کاربر جدید</button>
    </header>

    <p v-if="error" class="central-error" role="alert">{{ error }}</p>
    <p v-if="message" class="central-message" role="status">{{ message }}</p>

    <form v-if="form" class="central-panel cu-form" autocomplete="off" @submit.prevent="save">
      <h2>{{ form.id ? `ویرایش ${form.originalName}` : 'کاربر جدید' }}</h2>
      <label class="central-form-label">نام<input v-model.trim="form.name" class="central-input" maxlength="120" required></label>
      <label class="central-form-label">ایمیل ورود<input v-model.trim="form.email" class="central-input cu-ltr" type="email" maxlength="190" autocomplete="off" required></label>
      <label class="central-form-label">{{ form.id ? 'رمز جدید' : 'رمز عبور' }}
        <input v-model="form.password" class="central-input cu-ltr" type="password" minlength="8" maxlength="100" autocomplete="new-password" :required="!form.id">
        <small>{{ form.id ? 'اگر خالی بماند، رمز فعلی عوض نمی‌شود.' : 'دست‌کم ۸ نویسه' }}</small>
      </label>
      <label class="cu-check cu-active"><input v-model="form.is_active" type="checkbox" :disabled="isSelf">حساب فعال باشد</label>

      <fieldset>
        <legend>دسترسی</legend>
        <label class="cu-check"><input v-model="form.is_super" type="radio" :value="false" :disabled="isSelf">فقط بخش‌های انتخاب‌شده</label>
        <label class="cu-check"><input v-model="form.is_super" type="radio" :value="true" :disabled="isSelf">دسترسی کامل، همراه با مدیریت کاربران پنل</label>
        <small v-if="isSelf">دسترسی حساب خودتان را نمی‌توانید کم کنید.</small>
      </fieldset>
      <fieldset v-if="!form.is_super" class="cu-permissions">
        <legend>بخش‌های مجاز</legend>
        <label v-for="permission in permissions" :key="permission.key" class="cu-check"><input v-model="form.permissions" type="checkbox" :value="permission.key">{{ permission.label }}</label>
      </fieldset>

      <div class="cu-actions">
        <button class="central-button" type="submit" :disabled="busy">{{ busy ? 'در حال ذخیره…' : form.id ? 'ذخیرهٔ تغییرات' : 'ساخت کاربر' }}</button>
        <button class="central-button secondary" type="button" :disabled="busy" @click="form = null">انصراف</button>
      </div>
    </form>

    <section v-else class="central-panel cu-table">
      <table>
        <thead><tr><th>کاربر</th><th>دسترسی</th><th>وضعیت</th><th></th></tr></thead>
        <tbody>
          <tr v-for="user in users" :key="user.id" :class="{ off: !user.is_active }">
            <td><b>{{ user.name }}</b><small dir="ltr">{{ user.email }}</small></td>
            <td>{{ accessText(user) }}</td>
            <td>{{ user.is_active ? 'فعال' : 'غیرفعال' }}</td>
            <td><button class="central-button secondary compact" type="button" :aria-label="`ویرایش ${user.name}`" @click="edit(user)">ویرایش</button></td>
          </tr>
        </tbody>
      </table>
    </section>
  </div>
</template>

<script setup>
import axios from "axios";
import { computed, onMounted, ref } from "vue";
import { requestMessage } from "../../utils/podcast";

const props = defineProps({ adminId: { type: Number, required: true } });

const users = ref([]);
const permissions = ref([]);
const form = ref(null);
const busy = ref(false);
const error = ref("");
const message = ref("");
const isSelf = computed(() => form.value?.id === props.adminId);

function accessText(user) {
  if (user.is_super) return "دسترسی کامل";
  return permissions.value.filter((item) => user.permissions.includes(item.key)).map((item) => item.label).join("، ");
}

function edit(user) {
  error.value = ""; message.value = "";
  form.value = user
    ? { ...user, permissions: [...user.permissions], password: "", originalName: user.name }
    : { id: null, name: "", email: "", password: "", is_super: false, is_active: true, permissions: [] };
}

async function load() {
  try {
    const { data } = await axios.get("/central-api/admins");
    users.value = data.users;
    permissions.value = data.permissions;
  } catch (e) {
    error.value = requestMessage(e, "دریافت کاربران پنل انجام نشد.");
  }
}

async function save() {
  busy.value = true; error.value = ""; message.value = "";
  const { id, name, email, password, is_super, is_active, permissions: allowed } = form.value;
  const payload = { name, email, password: password || null, is_super, is_active, permissions: is_super ? [] : allowed };
  try {
    const { data } = id
      ? await axios.patch(`/central-api/admins/${id}`, payload)
      : await axios.post("/central-api/admins", payload);
    form.value = null;
    await load();
    message.value = data.message;
  } catch (e) {
    error.value = requestMessage(e, "ذخیرهٔ کاربر انجام نشد.");
  } finally {
    busy.value = false;
    window.scrollTo(0, 0);
    document.querySelector(".central-content")?.scrollTo(0, 0);
  }
}

onMounted(load);
</script>

<style scoped>
.cu-form{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.cu-form h2{grid-column:1/-1;margin:0;font-size:17px}
.cu-form fieldset{grid-column:1/-1;display:grid;gap:4px;min-width:0;margin:0;padding:12px 16px;border:1px solid var(--central-line);border-radius:12px}
.cu-form .cu-permissions{grid-template-columns:1fr 1fr;column-gap:20px}
.cu-form legend{padding:0 6px;font-weight:700}
.cu-form small{color:var(--central-muted);line-height:1.8}
.cu-check{display:flex;align-items:center;gap:9px;min-height:38px;cursor:pointer}
.cu-check input{flex:none;width:18px;height:18px;accent-color:var(--central-green)}
.cu-active{align-self:center}
.cu-ltr{direction:ltr!important;text-align:left!important}
.cu-actions{grid-column:1/-1;display:flex;gap:10px}
.cu-table{overflow-x:auto}
.cu-table table{width:100%;border-collapse:collapse;font-size:14px}
.cu-table :is(th,td){padding:12px 8px;border-bottom:1px solid var(--central-line);text-align:right;line-height:1.8}
.cu-table th{color:var(--central-muted);font-size:12.5px}
.cu-table small{display:block;color:var(--central-muted);text-align:right}
.cu-table .off{opacity:.6}
@media(max-width:800px){.cu-form,.cu-form .cu-permissions{grid-template-columns:1fr}}
</style>
