<template>
  <section v-if="authLoading" class="central-loading">در حال بررسی ورود...</section>

  <CentralLogin
    v-else-if="!admin"
    :loading="loginLoading"
    :error="loginError"
    @login="login"
    @quick-authenticated="onQuickAuthenticated"
  />

  <CentralLayout
    v-else
    :active-tab="activeTab"
    :admin="admin"
    :loading="loading || billingSaving || saving"
    :open-service-question-count="openServiceQuestionCount"
    :lawyer-count="lawyerSummary.unread_questions + lawyerSummary.pending_consultations"
    @change-tab="changeCentralTab"
    @refresh="refreshAll"
    @logout="logout"
  >
    <CentralDashboard
      v-if="activeTab === 'dashboard'"
      :tenants="tenants"
      :billing-plans="billingPlans"
      :service-tickets="serviceTickets"
      @open-service-tickets="activeTab = 'serviceTickets'"
    />

    <CentralPackages
      v-else-if="activeTab === 'packages' || activeTab === 'discounts'"
      :mode="activeTab"
      :plans="billingPlans"
      :user-pricing="userPricing"
      :discount-codes="discountCodes"
      :saving="billingSaving"
      :error="billingError"
      @save-plan="savePlan"
      @delete-plan="deletePlan"
      @save-user-pricing="saveUserPricing"
      @save-discount="saveDiscount"
      @delete-discount="deleteDiscount"
    />

    <CentralModules
      v-else-if="activeTab === 'modules'"
      v-model="modules"
      :saving="modulesSaving"
      :message="modulesMessage"
      :error="modulesError"
      @save="saveModulesCatalog"
      @reload="loadModulesCatalog"
    />

    <CentralStorage
      v-else-if="activeTab === 'storage'"
      :packages="storagePackages"
      :orders="storageOrders"
      :saving="saving"
      :error="storageError"
      :message="storageMessage"
      @save-package="saveStoragePackage"
      @decide-order="decideStorageOrder"
      @renew-order="renewStorageOrder"
    />

    <CentralStoreTerms
      v-else-if="activeTab === 'storeTerms'"
      :terms="storeTerms"
      :saving="billingSaving"
      :error="billingError"
      :message="billingMessage"
      @save="saveStoreTerms"
    />

    <CentralServiceTickets
      v-else-if="activeTab === 'serviceTickets'"
      :tickets="serviceTickets"
      :reset-key="serviceTicketsResetKey"
      @answer-ticket="answerServiceTicket"
      @update-ticket-status="updateServiceTicketStatus"
    />

    <CentralLawyerAssistant v-else-if="activeTab === 'lawyer'" @changed="loadLawyerSummary" />
    <CentralPodcast v-else-if="activeTab === 'podcast'" :can-edit-content="adminCan(admin, 'podcast')" :can-edit-settings="adminCan(admin, 'podcast_settings')" />
    <CentralUsers v-else-if="activeTab === 'users'" :admin-id="admin.id" />
    <CentralCalendar v-else-if="activeTab === 'calendar'" />
    <CentralAi v-else-if="activeTab === 'ai'" />
    <CentralAppVersion v-else-if="activeTab === 'appVersion'" />

    <CentralTenantManager
      v-else
      :mode="activeTab"
      :tenants="tenants"
      :plans="billingPlans"
      :user-pricing="userPricing"
      :modules="modules"
      :saving="saving"
      :error="error"
      :message="message"
      :provision="provision"
      @create-tenant="createTenant"
      @retry-provision="retryProvision"
      @update-tenant="updateTenant"
      @approve-subscription="approveSubscription"
      @reject-subscription="rejectSubscription"
      @add-domain="addDomain"
      @remove-domain="removeDomain"
      @seed-demo-data="seedDemoData"
      @reconcile-storage="reconcileStorage"
      @delete-tenant="deleteTenant"
    />
  </CentralLayout>
</template>

<script setup>
import axios from "axios";
import Swal from "sweetalert2";
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import CentralDashboard from "../central/components/CentralDashboard.vue";
import CentralLayout from "../central/components/CentralLayout.vue";
import CentralLogin from "../central/components/CentralLogin.vue";
import CentralModules from "../central/components/CentralModules.vue";
import CentralPackages from "../central/components/CentralPackages.vue";
import CentralServiceTickets from "../central/components/CentralServiceTickets.vue";
import CentralLawyerAssistant from "../central/components/CentralLawyerAssistant.vue";
import CentralPodcast from "../central/components/CentralPodcast.vue";
import CentralUsers from "../central/components/CentralUsers.vue";
import { adminCan, canOpenTab } from "../central/data/permissions";
import CentralCalendar from "../central/components/CentralCalendar.vue";
import CentralAi from "../central/components/CentralAi.vue";
import CentralAppVersion from "../central/components/CentralAppVersion.vue";
import CentralStorage from "../central/components/CentralStorage.vue";
import CentralStoreTerms from "../central/components/CentralStoreTerms.vue";
import CentralTenantManager from "../central/components/CentralTenantManager.vue";
import "../central/styles/central-admin.css";

const admin = ref(null);
const authLoading = ref(true);
const loginLoading = ref(false);
const tenants = ref([]);
const billingPlans = ref([]);
const storagePackages = ref([]);
const storageOrders = ref([]);
const storageError = ref("");
const storageMessage = ref("");
const userPricing = ref({ included_users: 1, extra_user_price: 0 });
const discountCodes = ref([]);
const storeTerms = ref(null);
const serviceTickets = ref([]);
// فقط از دیتابیس مرکزی پر می‌شود؛ خالی یعنی قیمت‌ها دریافت نشده و ذخیره هم مجاز نیست.
const modules = ref([]);
const modulesSaving = ref(false);
const modulesMessage = ref("");
const modulesError = ref("");
const activeTab = ref("dashboard");
const serviceTicketsResetKey = ref(0);
const loading = ref(false);
const saving = ref(false);
const provision = ref(null);
let provisionPollTimer = 0;
const billingSaving = ref(false);
const loginError = ref("");
const error = ref("");
const billingError = ref("");
const billingMessage = ref("");
const message = ref("");
const openServiceQuestionCount = computed(() => serviceTickets.value.filter((ticket) => ticket.status === "open").length);

function changeCentralTab(tab) {
  if (tab === "serviceTickets") serviceTicketsResetKey.value += 1;
  activeTab.value = tab;
}

function normalizeModule(module) {
  const aliases = {
    chat: "patients",
    staffEval: "resources",
    tasks: "followups",
    campaign: "automation",
    aiReport: "beauty",
  };
  const id = String(module.id || Date.now()).trim();

  return {
    id: aliases[id] || id,
    name: String(module.name || "").trim(),
    price: Number(module.price || 0),
    periods: normalizeModulePeriods(module),
    enabled: module.enabled !== false,
    store_visible: module.store_visible !== false,
    store_locked: module.store_locked === true,
  };
}

function normalizeModulePeriods(module) {
  if (Array.isArray(module.periods) && module.periods.length) {
    return module.periods.map((period) => ({
      key: String(period.key || "one_time"),
      label: String(period.label || period.key || "یک‌باره"),
      price: Number(period.price || 0),
    }));
  }

  return [{ key: "one_time", label: "یک‌باره", price: Number(module.price || 0) }];
}

function uniqueModules(nextModules) {
  const seen = new Set();
  return nextModules.filter((module) => {
    if (seen.has(module.id)) return false;
    seen.add(module.id);
    return true;
  });
}

function responseMessage(requestError, fallback) {
  const errors = requestError.response?.data?.errors;
  if (errors) return Object.values(errors).flat().filter(Boolean).join(" ");
  return requestError.response?.data?.message || fallback;
}

function formatMoney(value) {
  const amount = Number(value || 0);
  return amount === 0 ? "رایگان" : `${amount.toLocaleString("fa-IR")} تومان`;
}

const TABS = ["dashboard", "podcast", "sites", "packages", "storage", "discounts", "storeTerms", "modules", "ai", "appVersion", "serviceTickets", "lawyer", "calendar"];

// کاربر محدود از اولین بخش مجازش شروع می‌کند، نه از داشبوردی که به آن دسترسی ندارد.
function enterPanel(nextAdmin) {
  admin.value = nextAdmin;
  if (!canOpenTab(nextAdmin, activeTab.value)) {
    activeTab.value = TABS.find((tab) => canOpenTab(nextAdmin, tab)) || "dashboard";
  }
}

async function checkAuth() {
  authLoading.value = true;
  try {
    const { data } = await axios.get("/central-api/me");
    enterPanel(data.admin);
    await refreshAll();
  } catch {
    admin.value = null;
  } finally {
    authLoading.value = false;
  }
}

async function login(payload) {
  loginLoading.value = true;
  loginError.value = "";
  try {
    const { data } = await axios.post("/central-api/login", payload);
    enterPanel(data.admin);
    await refreshAll();
  } catch (requestError) {
    loginError.value = responseMessage(requestError, "ورود انجام نشد.");
  } finally {
    loginLoading.value = false;
  }
}

async function onQuickAuthenticated(nextAdmin) {
  loginError.value = "";
  enterPanel(nextAdmin);
  await refreshAll();
}

async function logout() {
  try {
    await axios.post("/central-api/logout");
  } catch {
    // خروج سمت رابط کاربری حتی اگر session سمت سرور قبلا منقضی شده باشد انجام می‌شود.
  }
  stopProvisionPoll();
  provision.value = null;
  admin.value = null;
  tenants.value = [];
  billingPlans.value = [];
  storeTerms.value = null;
}

async function refreshAll() {
  await Promise.allSettled([
    loadBilling(), loadStoreTerms(), loadModulesCatalog(), loadTenants(), loadServiceTickets(), loadStorage(), loadLawyerSummary(),
  ]);
}

async function loadModulesCatalog() {
  if (!adminCan(admin.value, "modules", "sites")) return;
  modulesError.value = "";
  try {
    const { data } = await axios.get("/central-api/modules");
    const next = Array.isArray(data.modules) ? data.modules.map(normalizeModule) : [];
    modules.value = uniqueModules(next);
    try {
      localStorage.removeItem("central-system-features");
    } catch {
      //
    }
  } catch (requestError) {
    if (requestError.response?.status === 401) admin.value = null;
    modules.value = [];
    modulesError.value = responseMessage(requestError, "دریافت قیمت امکانات انجام نشد.");
  }
}

async function saveModulesCatalog(nextModules) {
  modulesSaving.value = true;
  modulesError.value = "";
  modulesMessage.value = "";
  const payload = uniqueModules((Array.isArray(nextModules) ? nextModules : modules.value).map(normalizeModule));
  try {
    const { data } = await axios.put("/central-api/modules", { modules: payload });
    modules.value = Array.isArray(data.modules) ? data.modules.map(normalizeModule) : payload;
    modulesMessage.value = data.message || "قیمت امکانات ذخیره شد.";
    try {
      localStorage.removeItem("central-system-features");
    } catch {
      //
    }
  } catch (requestError) {
    // تغییر ذخیره‌نشده روی صفحه نمی‌ماند؛ قیمت‌های واقعی دوباره از سرور خوانده می‌شوند.
    await loadModulesCatalog();
    modulesError.value = responseMessage(requestError, "ذخیره قیمت امکانات انجام نشد.");
  } finally {
    modulesSaving.value = false;
  }
}

async function loadStorage() {
  if (!adminCan(admin.value, "storage")) return;
  try {
    const { data } = await axios.get('/central-api/storage');
    storagePackages.value = data.packages || [];
    storageOrders.value = data.orders || [];
  } catch (requestError) {
    storageError.value = responseMessage(requestError, 'دریافت بسته‌های فضا انجام نشد.');
  }
}

async function saveStoragePackage({ id, payload }) {
  saving.value = true; storageError.value = ''; storageMessage.value = '';
  try {
    if (id) await axios.patch(`/central-api/storage/packages/${id}`, payload);
    else await axios.post('/central-api/storage/packages', payload);
    await loadStorage(); storageMessage.value = 'بسته ذخیره شد.';
  } catch (e) { storageError.value = responseMessage(e, 'ذخیره بسته انجام نشد.'); }
  finally { saving.value = false; }
}

async function decideStorageOrder({ order, status }) {
  if (status === 'active' && !window.confirm(`پرداخت بسته ${order.package_name} برای ${order.tenant_id} تأیید شده است؟`)) return;
  saving.value = true; storageError.value = ''; storageMessage.value = '';
  try {
    await axios.patch(`/central-api/storage/orders/${order.id}`, { status });
    await Promise.all([loadStorage(), loadTenants()]);
    storageMessage.value = status === 'active' ? 'فضای خریداری‌شده فعال شد.' : 'درخواست رد شد.';
  } catch (e) { storageError.value = responseMessage(e, 'بررسی درخواست انجام نشد.'); }
  finally { saving.value = false; }
}

async function renewStorageOrder(order) {
  if (!window.confirm(`تمدید یک ماههٔ بسته ${order.package_name} برای ${order.tenant_id} تأیید شده است؟`)) return;
  saving.value = true; storageError.value = '';
  try {
    await axios.post(`/central-api/storage/orders/${order.id}/renew`);
    await Promise.all([loadStorage(), loadTenants()]);
    storageMessage.value = 'بسته یک ماه تمدید شد.';
  } catch (e) { storageError.value = responseMessage(e, 'تمدید بسته انجام نشد.'); }
  finally { saving.value = false; }
}

async function loadBilling() {
  if (!adminCan(admin.value, "packages", "discounts", "sites", "dashboard")) return;
  billingError.value = "";
  try {
    const { data } = await axios.get("/central-api/billing");
    billingPlans.value = data.plans || [];
    userPricing.value = data.user_pricing || { included_users: 1, extra_user_price: 0 };
    discountCodes.value = data.discount_codes || [];
  } catch (requestError) {
    if (requestError.response?.status === 401) admin.value = null;
    billingError.value = responseMessage(requestError, "دریافت اطلاعات مالی انجام نشد.");
  }
}

async function loadStoreTerms() {
  if (!adminCan(admin.value, "storeTerms")) return;
  billingError.value = "";
  try {
    const { data } = await axios.get("/central-api/store-terms");
    storeTerms.value = data.terms || null;
  } catch (requestError) {
    if (requestError.response?.status === 401) admin.value = null;
    billingError.value = responseMessage(requestError, "دریافت قوانین فروشگاه انجام نشد.");
  }
}

async function loadTenants() {
  if (!adminCan(admin.value, "sites", "dashboard")) return;
  loading.value = true;
  error.value = "";
  try {
    const { data } = await axios.get("/central-api/tenants");
    tenants.value = data.tenants || [];
    const activeProvision = (data.provisions || []).find((item) => item.status === "queued" || item.status === "running" || item.status === "failed");
    if (activeProvision && !saving.value) {
      provision.value = activeProvision;
      if (activeProvision.status !== "failed") {
        activeTab.value = "newsite";
        watchProvision(activeProvision.id);
      }
    }
  } catch (requestError) {
    if (requestError.response?.status === 401) admin.value = null;
    error.value = responseMessage(requestError, "دریافت لیست سیستم‌ها انجام نشد.");
  } finally {
    loading.value = false;
  }
}

// پرسش و درخواست تازهٔ وکیل‌یار: نشان منو و اعلان، در هر بخشی از پنل که مدیر باشد.
const lawyerSummary = ref({ unread_questions: 0, pending_consultations: 0 });
let lawyerSummaryReady = false;
async function loadLawyerSummary() {
  if (!adminCan(admin.value, "lawyer")) return;
  try {
    const { data } = await axios.get("/central-api/lawyer-assistant/summary");
    const previous = lawyerSummary.value;
    lawyerSummary.value = data;
    if (lawyerSummaryReady) {
      const title = data.pending_consultations > previous.pending_consultations
        ? "درخواست مشاورهٔ تلفنی جدید رسید"
        : data.unread_questions > previous.unread_questions ? "پرسش حقوقی جدید رسید" : "";
      if (title) Swal.fire({ toast: true, position: "top", icon: "info", title, timer: 6000, showConfirmButton: false });
    }
    lawyerSummaryReady = true;
  } catch {
    // نشان اختیاری است و بار بعد دوباره خوانده می‌شود.
  }
}
const lawyerTimer = window.setInterval(() => { if (!document.hidden) loadLawyerSummary(); }, 60000);
onBeforeUnmount(() => window.clearInterval(lawyerTimer));

async function loadServiceTickets() {
  if (!adminCan(admin.value, "serviceTickets", "dashboard")) return;
  try {
    const { data } = await axios.get("/central-api/service-tickets");
    serviceTickets.value = data.tickets || [];
  } catch (requestError) {
    if (requestError.response?.status === 401) admin.value = null;
    serviceTickets.value = [];
  }
}

async function answerServiceTicket({ ticket, answer, attachment }) {
  const payload = new FormData();
  payload.append("answer", answer || "");
  payload.append("status", "answered");
  if (attachment) payload.append("answer_attachment", attachment);
  const { data } = await axios.post(`/central-api/service-tickets/${ticket.id}`, payload, {
    headers: { "X-HTTP-Method-Override": "PATCH" },
  });
  replaceServiceTicket(data.ticket);
}

async function updateServiceTicketStatus({ ticket, status }) {
  const { data } = await axios.patch(`/central-api/service-tickets/${ticket.id}`, {
    answer: ticket.answer || "",
    status,
  });
  replaceServiceTicket(data.ticket);
}

function replaceServiceTicket(nextTicket) {
  const index = serviceTickets.value.findIndex((ticket) => ticket.id === nextTicket.id);
  if (index >= 0) serviceTickets.value.splice(index, 1, nextTicket);
}

async function savePlan({ id, payload, done }) {
  billingSaving.value = true;
  billingError.value = "";
  try {
    if (id) {
      await axios.patch(`/central-api/billing/plans/${id}`, payload);
    } else {
      await axios.post("/central-api/billing/plans", payload);
    }
    done?.();
    await loadBilling();
  } catch (requestError) {
    billingError.value = responseMessage(requestError, "ذخیره بسته انجام نشد.");
  } finally {
    billingSaving.value = false;
  }
}

async function deletePlan(plan) {
  if (!window.confirm(`بسته ${plan.name} حذف شود؟`)) return;
  billingSaving.value = true;
  billingError.value = "";
  try {
    await axios.delete(`/central-api/billing/plans/${plan.id}`);
    await loadBilling();
  } catch (requestError) {
    billingError.value = responseMessage(requestError, "حذف بسته انجام نشد.");
  } finally {
    billingSaving.value = false;
  }
}

async function saveUserPricing(payload) {
  billingSaving.value = true;
  billingError.value = "";
  try {
    const { data } = await axios.patch("/central-api/billing/user-pricing", payload);
    userPricing.value = data.user_pricing;
  } catch (requestError) {
    billingError.value = responseMessage(requestError, "ذخیره تعرفه کاربر انجام نشد.");
  } finally {
    billingSaving.value = false;
  }
}

async function saveDiscount({ id, payload, done }) {
  billingSaving.value = true;
  billingError.value = "";
  try {
    if (id) {
      await axios.patch(`/central-api/billing/discounts/${id}`, payload);
    } else {
      await axios.post("/central-api/billing/discounts", payload);
    }
    done?.();
    await loadBilling();
  } catch (requestError) {
    billingError.value = responseMessage(requestError, "ذخیره کد تخفیف انجام نشد.");
  } finally {
    billingSaving.value = false;
  }
}

async function deleteDiscount(discount) {
  if (!window.confirm(`کد ${discount.code} حذف شود؟`)) return;
  billingSaving.value = true;
  billingError.value = "";
  try {
    await axios.delete(`/central-api/billing/discounts/${discount.id}`);
    await loadBilling();
  } catch (requestError) {
    billingError.value = responseMessage(requestError, "حذف کد تخفیف انجام نشد.");
  } finally {
    billingSaving.value = false;
  }
}

async function saveStoreTerms(payload) {
  billingSaving.value = true;
  billingError.value = "";
  billingMessage.value = "";
  try {
    const { data } = await axios.patch("/central-api/store-terms", payload);
    storeTerms.value = data.terms;
    billingMessage.value = data.message || "قوانین ذخیره شد.";
  } catch (requestError) {
    billingError.value = responseMessage(requestError, "ذخیره قوانین انجام نشد.");
  } finally {
    billingSaving.value = false;
  }
}

function stopProvisionPoll() {
  if (provisionPollTimer) {
    window.clearTimeout(provisionPollTimer);
    provisionPollTimer = 0;
  }
}

async function finishProvision(nextProvision) {
  provision.value = nextProvision;
  message.value = "سایت جدید ساخته شد.";
  error.value = "";
  activeTab.value = "sites";
  await loadTenants();
  provision.value = null;
}

async function pollProvision(id) {
  const { data } = await axios.get(`/central-api/tenants/provisions/${id}`);
  provision.value = data.provision;
  if (data.provision.status === "completed") {
    await finishProvision(data.provision);
    return true;
  }
  if (data.provision.status === "failed") {
    error.value = data.provision.error || "ساخت سایت انجام نشد.";
    saving.value = false;
    return true;
  }
  return false;
}

function watchProvision(id) {
  stopProvisionPoll();
  saving.value = true;
  const tick = async () => {
    try {
      const done = await pollProvision(id);
      if (!done) provisionPollTimer = window.setTimeout(tick, 1500);
      else if (provision.value?.status === "completed") saving.value = false;
    } catch (requestError) {
      error.value = responseMessage(requestError, "پیگیری ساخت سایت قطع شد؛ دوباره تلاش می‌شود.");
      provisionPollTimer = window.setTimeout(tick, 2500);
    }
  };
  tick();
}

async function createTenant(payload) {
  saving.value = true;
  message.value = "";
  error.value = "";
  provision.value = null;
  stopProvisionPoll();
  try {
    const { data } = await axios.post("/central-api/tenants", payload);
    provision.value = data.provision;
    if (!data.provision?.id) {
      throw new Error("شناسه پیگیری ساخت سایت دریافت نشد.");
    }
    watchProvision(data.provision.id);
  } catch (requestError) {
    error.value = responseMessage(requestError, "ساخت سایت انجام نشد.");
    saving.value = false;
  }
}

async function retryProvision() {
  if (!provision.value?.id) return;
  saving.value = true;
  error.value = "";
  message.value = "";
  try {
    const { data } = await axios.post(`/central-api/tenants/provisions/${provision.value.id}/retry`);
    provision.value = data.provision;
    watchProvision(data.provision.id);
  } catch (requestError) {
    error.value = responseMessage(requestError, "تلاش دوباره برای ساخت سایت انجام نشد.");
    saving.value = false;
  }
}

async function reconcileStorage(tenant) {
  saving.value = true; error.value = '';
  try {
    const { data } = await axios.post(`/central-api/storage/tenants/${tenant.id}/reconcile`);
    replaceTenant({ ...tenant, storage: data.storage });
    message.value = `فضای سایت ${tenant.name || tenant.id} بازشماری شد.`;
  } catch (e) { error.value = responseMessage(e, 'بازشماری فضا انجام نشد.'); }
  finally { saving.value = false; }
}

async function updateTenant({ tenant, payload }) {
  error.value = "";
  saving.value = true;
  try {
    const { data } = await axios.patch(`/central-api/tenants/${tenant.id}`, payload);
    replaceTenant(data.tenant);
  } catch (requestError) {
    error.value = responseMessage(requestError, "به‌روزرسانی انجام نشد.");
    await loadTenants();
  } finally {
    saving.value = false;
  }
}

async function approveSubscription(tenant) {
  const request = tenant.subscription?.pending_renewal;
  if (!request || !window.confirm(`پرداخت ${formatMoney(request.price)} برای تمدید ${tenant.name || tenant.id} تأیید شده است؟`)) return;
  saving.value = true;
  error.value = "";
  try {
    const { data } = await axios.post(`/central-api/subscriptions/${request.id}/approve`);
    replaceTenant(data.tenant);
    message.value = data.message;
  } catch (requestError) {
    error.value = responseMessage(requestError, "تأیید تمدید انجام نشد.");
  } finally {
    saving.value = false;
  }
}

async function rejectSubscription(tenant) {
  const request = tenant.subscription?.pending_renewal;
  if (!request || !window.confirm(`درخواست تمدید ${tenant.name || tenant.id} رد شود؟`)) return;
  saving.value = true;
  error.value = "";
  try {
    const { data } = await axios.post(`/central-api/subscriptions/${request.id}/reject`);
    replaceTenant(data.tenant);
    message.value = data.message;
  } catch (requestError) {
    error.value = responseMessage(requestError, "رد درخواست انجام نشد.");
  } finally {
    saving.value = false;
  }
}

async function addDomain({ tenant, domain, done }) {
  error.value = "";
  try {
    const { data } = await axios.post(`/central-api/tenants/${tenant.id}/domains`, { domain });
    done?.();
    replaceTenant(data.tenant);
  } catch (requestError) {
    error.value = responseMessage(requestError, "افزودن دامنه انجام نشد.");
  }
}

async function removeDomain({ tenant, domain }) {
  if (!window.confirm(`دامنه ${domain.domain} حذف شود؟`)) return;
  error.value = "";
  try {
    const { data } = await axios.delete(`/central-api/tenants/${tenant.id}/domains/${domain.id}`);
    replaceTenant(data.tenant);
  } catch (requestError) {
    error.value = responseMessage(requestError, "حذف دامنه انجام نشد.");
  }
}

async function seedDemoData(tenant) {
  const siteLabel = tenant.name || tenant.id;
  const confirmation = await Swal.fire({
    icon: "warning",
    title: "ساخت دیتای تستی؟",
    html: `
      <div style="text-align:right;line-height:1.9;font-size:14px">
        <p>با تأیید، روی سایت <strong>${siteLabel}</strong> دیتای نمایشی کامل ساخته می‌شود.</p>
        <p><strong>بعد از تأیید چه اتفاقی می‌افتد؟</strong></p>
        <ul style="padding-inline-start:1.2em;margin:8px 0 0">
          <li>کاربر مدیر نمونه، پزشکان و پرسنل دمو اضافه یا به‌روزرسانی می‌شوند</li>
          <li>بیماران نمونه، نوبت‌های دمو، موجودی و حضور و غیاب ساخته می‌شود</li>
          <li>خطوط حقوق/کمیسیون نمونه برای ماه‌های دمو همگام می‌شود</li>
          <li>این عملیات برای محیط تست است و ممکن است داده‌های دموی قبلی را دوباره بنویسد یا گسترش دهد</li>
          <li>سایت یا دیتابیس حذف نمی‌شود، ولی محتوای نمایشی داخل همان سایت تغییر می‌کند</li>
        </ul>
        <p style="margin-top:12px;color:#b45309">فقط اگر عمداً می‌خواهید این سایت را با دادهٔ تستی پر کنید، ادامه دهید.</p>
      </div>
    `,
    showCancelButton: true,
    focusCancel: true,
    confirmButtonText: "بله، دیتای تستی ساخته شود",
    cancelButtonText: "انصراف",
    confirmButtonColor: "#0d6b63",
    cancelButtonColor: "#64748b",
    reverseButtons: true,
    width: 560,
  });
  if (!confirmation.isConfirmed) return;

  saving.value = true;
  error.value = "";
  message.value = "";
  try {
    const { data } = await axios.post(`/central-api/tenants/${tenant.id}/demo-data`);
    replaceTenant(data.tenant);
    const summary = data.summary || {};
    message.value = `${data.message || "دیتای تستی ساخته شد."} نوبت‌ها: ${summary.appointments || 0}، بیماران: ${summary.patients || 0}، ریزحقوق: ${summary.payroll_lines || 0}`;
    await Swal.fire({
      icon: "success",
      title: "دیتای تستی ساخته شد",
      text: message.value,
      confirmButtonText: "باشه",
      confirmButtonColor: "#0d6b63",
    });
  } catch (requestError) {
    error.value = responseMessage(requestError, "ساخت دیتای تستی انجام نشد.");
    await Swal.fire({
      icon: "error",
      title: "ساخت دیتای تستی انجام نشد",
      text: error.value,
      confirmButtonText: "باشه",
    });
  } finally {
    saving.value = false;
  }
}

async function deleteTenant(tenant) {
  if (!window.confirm(`سیستم ${tenant.name || tenant.id} و دیتابیس آن حذف شود؟`)) return;
  saving.value = true;
  error.value = "";
  try {
    await axios.delete(`/central-api/tenants/${tenant.id}`);
    tenants.value = tenants.value.filter((item) => item.id !== tenant.id);
  } catch (requestError) {
    error.value = responseMessage(requestError, "حذف سیستم انجام نشد.");
  } finally {
    saving.value = false;
  }
}

function replaceTenant(nextTenant) {
  const index = tenants.value.findIndex((tenant) => tenant.id === nextTenant.id);
  if (index >= 0) tenants.value.splice(index, 1, nextTenant);
}

onMounted(checkAuth);
</script>
