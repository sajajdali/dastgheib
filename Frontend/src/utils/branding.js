/** دو برند پیش‌فرض محصول؛ لوگوی آپلودشدهٔ کلینیک بر هر دو غالب است. */
export const DEFAULT_BRAND = "salak";
export const BRAND_OPTIONS = ["salak", "neon"];

const BRAND_ASSETS = {
  salak: {
    emblem: "/assets/salak-teb-emblem.png",
    logo: "/assets/salak-teb-logo.png",
    label: "سلاک طب",
    alt: "سلاک طب پیشرو",
  },
  neon: {
    emblem: "/assets/neon-logo.png",
    logo: "/assets/neon-logo.png",
    label: "نئون",
    alt: "نئون",
  },
};

export function normalizeBrand(brand) {
  const value = String(brand || "").trim().toLowerCase();
  return BRAND_OPTIONS.includes(value) ? value : DEFAULT_BRAND;
}

export function brandMeta(brand) {
  return BRAND_ASSETS[normalizeBrand(brand)];
}

export function brandEmblemUrl(brand) {
  return brandMeta(brand).emblem;
}

export function brandLogoUrl(brand) {
  return brandMeta(brand).logo;
}

/** لوگوی مؤثر: آپلود سفارشی → برند پیش‌فرض انتخاب‌شده. */
export function resolveBrandLogo({ clinicLogo, defaultBrand } = {}) {
  const custom = String(clinicLogo || "").trim();
  if (custom) return custom;
  return brandEmblemUrl(defaultBrand);
}
