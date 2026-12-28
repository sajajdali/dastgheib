// کمک‌تابع خواندن مجوزهای کاربر در کامپوننت‌ها.
// سطح‌ها: base.view / base.edit؛ «ویرایش» همیشه «مشاهده» را هم شامل می‌شود.
export function access(permissions) {
  const set = new Set(Array.isArray(permissions) ? permissions : []);
  const has = (name) => set.has(name);
  const level = (base, view = `${base}.view`, edit = `${base}.edit`) => {
    if (set.has(edit)) return "edit";
    return set.has(view) ? "view" : "none";
  };
  return {
    has,
    any: (...names) => names.some(has),
    all: (...names) => names.every(has),
    level,
    view: (base, view, edit) => level(base, view, edit) !== "none",
    edit: (base, view, edit) => level(base, view, edit) === "edit",
  };
}

// ستون‌های جدول نوبت‌دهی و پیگیری؛ کلید با نام مجوز در config/roles.php یکسان است.
export const APPOINTMENT_COLUMNS = [
  "name", "gender", "phone", "file_number", "time", "status", "source", "description", "done",
  "services", "payment_link", "appointment_sms", "info_sms", "amount", "photo_status",
];

export const FOLLOWUP_COLUMNS = [
  "full_name", "phone", "history", "contact_date", "follow_up_date", "gender", "consultant", "source",
  "subsection", "status", "description", "reason", "landing_sms", "automatic_sms", "appointment", "interest",
];

export function columnAccess(permissions, prefix, keys) {
  const can = access(permissions);
  return Object.fromEntries(keys.map(key => [key, can.level(`${prefix}.${key}`)]));
}

// مجوز ورود به هر صفحهٔ اصلی (منو، تغییر صفحه و بازگردانی آخرین صفحه همه از همین نقشه می‌خوانند).
export const PAGE_PERMISSIONS = {
  Parvande: "patients.view",
  Photos: "photos.view",
  Vaghtdahi: "appointments.view",
  Peygiri: "followups.view",
  ServiceFollowups: "followups.view",
  Notif: "followups.view",
  Gozaresh: "reports.view",
  ActivityLogs: "activity_logs.view",
  AiUsage: "assistant.usage_report",
  Anbar: "inventory.view",
  dermatracker: "beauty.view",
  Ticket: "tickets.view",
  Products: "services.view",
  Automation: "automation.view",
  Bills: "bills.view",
  HRtimes: "attendance.view",
  Payroll: "payroll.view",
  StaffTasks: "staff_tasks.view",
  Landing: "landing.view",
  Care: "care.view",
  Forms: "forms.view",
  LawyerAssistant: "lawyer_assistant.use",
  Podcast: "podcast.view",
  AutomaticSms: "automatic_sms.view",
  Store: "store.view",
  Setting: "settings.view",
  Satisfaction: "settings.satisfaction.view",
  Storage: "settings.storage.view",
  ServiceStatus: "service_status.view",
  ServiceTickets: "service_status.view",
  Profile: "profile.edit",
};

export function canOpenPage(permissions, page) {
  const required = PAGE_PERMISSIONS[page];
  if (!required) return true;
  const can = access(permissions);
  if (!can.has(required)) return false;
  // نوبت‌دهی: دست‌کم یکی از دو نمای جدولی یا تایم‌لاین باید فعال باشد.
  if (page === "Vaghtdahi") return can.any("appointments.table.view", "appointments.timeline.view");
  return true;
}
