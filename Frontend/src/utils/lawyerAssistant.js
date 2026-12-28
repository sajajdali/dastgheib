// مشترک بین صفحهٔ وکیل‌یار مرکز و پنل مدیریت مرکزی.
export const LAWYER_STATUS = {
  pending: "در انتظار بررسی پرداخت",
  confirmed: "پرداخت تأیید شد؛ در انتظار تعیین وقت",
  scheduled: "وقت مشاوره تعیین شد",
  done: "مشاوره انجام شد",
  expired: "منقضی شده",
  rejected: "رد شده",
};

export const LAWYER_EVENTS = {
  submitted: "درخواست ثبت شد",
  confirm_payment: "پرداخت تأیید شد",
  scheduled: "وقت مشاوره تعیین شد",
  rescheduled: "زمان مشاوره تغییر کرد",
  reactivated: "با تأیید مجموعه دوباره فعال شد",
  expired: "اعتبار جلسه منقضی شد",
  done: "مشاوره انجام شد",
  reject: "درخواست رد شد",
  note: "توضیح مجموعه به‌روز شد",
};

export const faNumber = (value) => Number(value || 0).toLocaleString("fa-IR");

export const faDateTime = (value, withWeekday = false) => {
  if (!value) return "";
  const format = (options) => new Date(value).toLocaleString("fa-IR-u-ca-persian", { timeZone: "Asia/Tehran", ...options });
  const date = format({ year: "numeric", month: "long", day: "numeric", hour: "2-digit", minute: "2-digit" });
  return withWeekday ? `${format({ weekday: "long" })} ${date}` : date;
};

export const IMAGE_TYPES = ["image/jpeg", "image/png", "image/webp"];
export const IMAGE_ACCEPT = IMAGE_TYPES.join(",");
export const IMAGE_MAX_BYTES = 10 * 1024 * 1024;

export function imageProblem(file) {
  if (!IMAGE_TYPES.includes(file.type)) return "فقط عکس JPG، PNG یا WebP پذیرفته می‌شود.";
  if (file.size > IMAGE_MAX_BYTES) return "حجم هر عکس حداکثر ۱۰ مگابایت است.";
  return "";
}

export function requestMessage(error, fallback) {
  const errors = error.response?.data?.errors;
  if (errors) return Object.values(errors).flat().filter(Boolean).join(" ");
  return error.response?.data?.message || fallback;
}
