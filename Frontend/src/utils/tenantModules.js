import { reactive } from "vue";

// ماژول‌های فعال کلینیک برای همهٔ کامپوننت‌ها. تا وقتی فهرست از سرور نرسیده (null) چیزی پنهان نمی‌شود؛
// محدودیت واقعی دسترسی همیشه سمت سرور است.
export const tenantModules = reactive({ ids: null });

export function setTenantModules(ids) {
  tenantModules.ids = Array.isArray(ids) ? [...ids] : null;
}

export function moduleOn(key) {
  return tenantModules.ids === null || tenantModules.ids.includes(key);
}

// بدون ماژول «تفکیک مشتریان» سطح‌های خودکار دیده نمی‌شوند؛ علامت «دردسرساز» دستی است و می‌ماند.
export function visibleCustomerLevel(level) {
  const known = ["problematic", "blue", "silver", "gold"].includes(level) ? level : "silver";
  return known === "problematic" || moduleOn("customer_segmentation") ? known : "silver";
}
