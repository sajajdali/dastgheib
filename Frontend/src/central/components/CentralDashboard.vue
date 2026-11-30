<template>
  <div class="central-view">
    <section class="central-stats-grid">
      <article
        v-for="stat in stats"
        :key="stat.label"
        class="central-stat-card"
        :style="{ '--stat-color': stat.color, '--icon-bg': stat.iconBg, '--accent': stat.accent }"
      >
        <div class="central-stat-head">
          <span>{{ stat.label }}</span>
          <div class="central-stat-icon">{{ stat.icon }}</div>
        </div>
        <div class="central-stat-value">{{ formatNumber(stat.value) }}</div>
      </article>
    </section>

    <section v-if="openServiceQuestions.length" class="central-panel central-open-questions">
      <div class="central-panel-head">
        <div>
          <div class="central-section-title">سوالات جدید سرویس</div>
          <div class="central-section-subtitle">سوالات باز کلینیک‌ها که هنوز پاسخ نگرفته‌اند</div>
        </div>
        <button class="central-button" type="button" @click="$emit('open-service-tickets')">مشاهده همه</button>
      </div>

      <div class="central-list">
        <article v-for="question in openServiceQuestions" :key="question.id" class="central-list-row central-question-row">
          <div class="central-row-main">
            <div class="central-row-icon">؟</div>
            <div>
              <div class="central-row-title">{{ question.subject }}</div>
              <div class="central-small">
                {{ question.tenant_name || question.tenant_id }} · {{ question.user_name || "مدیر کلینیک" }} · {{ formatDate(question.created_at) }}
              </div>
            </div>
          </div>
          <span class="central-badge" style="--badge-color:#c2410c;--badge-bg:#fff7ed">باز</span>
        </article>
      </div>
    </section>

    <section class="central-panel">
      <div class="central-panel-head">
        <div>
          <div class="central-section-title">موعد اشتراک سایت‌ها</div>
          <div class="central-section-subtitle">باقی‌مانده تا پایان بسته زمانی هر سایت — نزدیک‌ترین موعد اول</div>
        </div>
        <div class="central-filters">
          <button
            v-for="filter in expiryFilters"
            :key="filter.key"
            class="central-filter"
            :class="{ active: activeFilter === filter.key }"
            type="button"
            @click="activeFilter = filter.key"
          >
            {{ filter.label }}
            <span class="central-filter-count">{{ filterCounts[filter.key] || 0 }}</span>
          </button>
        </div>
      </div>

      <div v-if="filteredExpiryTenants.length" class="central-list">
        <article v-for="tenant in filteredExpiryTenants" :key="tenant.id" class="central-list-row">
          <div class="central-row-main">
            <div class="central-row-icon" :style="{ background: tenant.urgency.bg, color: tenant.urgency.color }">
              {{ tenant.name.charAt(0) }}
            </div>
            <div>
              <div class="central-row-title">{{ tenant.name }}</div>
              <div class="central-small">
                <span class="central-ltr">{{ tenant.primaryDomain || tenant.id }}</span>
                <span> · {{ tenant.planName || "بدون بسته" }}</span>
                <span v-if="tenant.expiresAtLabel"> · پایان: {{ tenant.expiresAtLabel }}</span>
              </div>
            </div>
          </div>
          <span class="central-badge" :style="{ '--badge-color': tenant.urgency.color, '--badge-bg': tenant.urgency.bg }">
            {{ tenant.remainingLabel }}
          </span>
        </article>
      </div>

      <div v-else class="central-empty">سایتی در این فیلتر نیست.</div>
    </section>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { EXPIRY_FILTERS } from "../data/modules";

const props = defineProps({
  tenants: { type: Array, default: () => [] },
  billingPlans: { type: Array, default: () => [] },
  serviceTickets: { type: Array, default: () => [] },
});

defineEmits(["open-service-tickets"]);

const SOON_LIMIT = 7;
const activeFilter = ref("all");
const expiryFilters = EXPIRY_FILTERS;

const activeTenants = computed(() => props.tenants.filter((tenant) => tenant.status === "active"));
const inactiveTenants = computed(() => props.tenants.length - activeTenants.value.length);
const openServiceQuestions = computed(() => props.serviceTickets
  .filter((ticket) => ticket.status === "open")
  .slice(0, 5));

const stats = computed(() => [
  { label: "کل سایت‌ها", value: props.tenants.length, color: "#0f766e", accent: "linear-gradient(90deg,#2dd4bf,#0f766e)", iconBg: "#ecfdf9", icon: "◆" },
  { label: "فعال", value: activeTenants.value.length, color: "#15803d", accent: "linear-gradient(90deg,#4ade80,#15803d)", iconBg: "#f0fdf4", icon: "✓" },
  { label: "غیرفعال", value: inactiveTenants.value, color: "#dc2626", accent: "linear-gradient(90deg,#f87171,#dc2626)", iconBg: "#fef2f2", icon: "×" },
  { label: "بسته‌های زمانی", value: props.billingPlans.length, color: "#7c3aed", accent: "linear-gradient(90deg,#c4b5fd,#7c3aed)", iconBg: "#f5f3ff", icon: "▤" },
]);

const normalizedTenants = computed(() => props.tenants
  .map(normalizeTenantExpiry)
  .sort(compareBySoonestExpiry));

const filterCounts = computed(() => {
  const counts = { all: 0, expired: 0, soon: 0, active: 0 };
  for (const tenant of normalizedTenants.value) {
    counts.all += 1;
    if (matchesExpiryFilter(tenant, "expired")) counts.expired += 1;
    if (matchesExpiryFilter(tenant, "soon")) counts.soon += 1;
    if (matchesExpiryFilter(tenant, "active")) counts.active += 1;
  }
  return counts;
});

const filteredExpiryTenants = computed(() => {
  const selected = expiryFilters.find((filter) => filter.key === activeFilter.value);
  const match = selected?.match || "all";
  return normalizedTenants.value.filter((tenant) => matchesExpiryFilter(tenant, match, selected?.limit ?? SOON_LIMIT));
});

function matchesExpiryFilter(tenant, match, soonLimit = SOON_LIMIT) {
  if (match === "all") return true;
  if (match === "expired") return tenant.isExpired;
  if (match === "soon") return tenant.managed && !tenant.isExpired && tenant.daysLeft !== null && tenant.daysLeft <= soonLimit;
  if (match === "active") return tenant.managed && !tenant.isExpired && (tenant.daysLeft === null || tenant.daysLeft > soonLimit);
  return true;
}

function normalizeTenantExpiry(tenant) {
  const subscription = tenant.subscription || {};
  const managed = Boolean(subscription.managed);
  const isExpired = Boolean(subscription.is_expired);
  const daysRaw = subscription.days_remaining;
  const daysLeft = daysRaw === null || daysRaw === undefined || daysRaw === ""
    ? null
    : Math.max(0, Number(daysRaw));
  const expiresAt = subscription.expires_at || null;
  const expiresMs = expiresAt ? Date.parse(expiresAt) : Number.POSITIVE_INFINITY;

  return {
    ...tenant,
    name: tenant.name || tenant.id,
    primaryDomain: tenant.domains?.[0]?.domain,
    planName: subscription.plan_name || tenant.plan_name || null,
    managed,
    isExpired,
    daysLeft,
    expiresAt,
    expiresMs: Number.isFinite(expiresMs) ? expiresMs : Number.POSITIVE_INFINITY,
    expiresAtLabel: formatDate(expiresAt),
    remainingLabel: remainingLabel({ managed, isExpired, daysLeft }),
    urgency: urgency({ managed, isExpired, daysLeft }),
  };
}

function compareBySoonestExpiry(a, b) {
  // Managed timed subscriptions first (expired / soonest first); unmanaged last.
  const aRank = a.managed && a.expiresAt ? 0 : 1;
  const bRank = b.managed && b.expiresAt ? 0 : 1;
  if (aRank !== bRank) return aRank - bRank;
  if (a.expiresMs !== b.expiresMs) return a.expiresMs - b.expiresMs;
  return String(a.name || a.id).localeCompare(String(b.name || b.id), "fa");
}

function urgency({ managed, isExpired, daysLeft }) {
  if (!managed) return { color: "#64748b", bg: "#f8fafc" };
  if (isExpired || daysLeft === 0) return { color: "#dc2626", bg: "#fef2f2" };
  if (daysLeft !== null && daysLeft <= 3) return { color: "#ea580c", bg: "#fff7ed" };
  if (daysLeft !== null && daysLeft <= 7) return { color: "#d97706", bg: "#fffbeb" };
  return { color: "#15803d", bg: "#f0fdf4" };
}

function remainingLabel({ managed, isExpired, daysLeft }) {
  if (!managed) return "بدون اشتراک زمان‌دار";
  if (isExpired) return "منقضی شده";
  if (daysLeft === null) return "بدون تاریخ پایان";
  if (daysLeft === 0) return "امروز پایان";
  if (daysLeft === 1) return "فردا";
  return `${formatNumber(daysLeft)} روز مانده`;
}

function formatNumber(value) {
  return Number(value || 0).toLocaleString("fa-IR");
}

function formatDate(value) {
  if (!value) return "";
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return "";
  return date.toLocaleDateString("fa-IR-u-ca-persian", { year: "numeric", month: "long", day: "numeric" });
}
</script>

<style scoped>
.central-open-questions{border-color:#fed7aa;background:linear-gradient(135deg,#fff,#fff7ed)}.central-question-row{border-color:#ffedd5}.central-question-row .central-row-icon{background:#fff7ed;color:#c2410c}
.central-filter-count{margin-inline-start:6px;opacity:.85;font-weight:800}
.central-filter.active .central-filter-count{opacity:1}
</style>
