export { CENTRAL_MODULES } from "./store-modules";

export const EXPIRY_FILTERS = [
  { key: "all", label: "همه", match: "all" },
  { key: "expired", label: "منقضی‌شده", match: "expired" },
  { key: "soon", label: "رو به اتمام", match: "soon", limit: 7 },
  { key: "active", label: "فعال", match: "active" },
];
