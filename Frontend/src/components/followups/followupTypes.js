// رنگ و آیکون ثابت هر نوع پیگیری؛ دکمه‌های اصلی، فیلترها و برچسب جدول همه از همین‌جا می‌خوانند.
export const FOLLOWUP_TYPES = {
  campaign: { label: 'کمپین‌ها', tag: 'کمپین', color: '#2563eb', soft: '#eff6ff', path: 'M4 10v4h3l7 4V6l-7 4H4ZM17.5 9.2a4 4 0 0 1 0 5.6M7.5 14l1.2 5h2.3l-1-4' },
  general: { label: 'پیگیری کلی', tag: 'پیگیری کلی', color: '#15803d', soft: '#f0fdf4', path: 'M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1ZM3 7.5h3M3 12h3M3 16.5h3M12.5 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM9 16.5c.4-2 1.7-3 3.5-3s3.1 1 3.5 3' },
  waiting: { label: 'در انتظار وقت', tag: 'در انتظار وقت', color: '#c2410c', soft: '#fff7ed', path: 'M6 3h12M6 21h12M7.5 3v3.5c0 2.4 4.5 4 4.5 5.5s-4.5 3.1-4.5 5.5V21M16.5 3v3.5c0 2.4-4.5 4-4.5 5.5s4.5 3.1 4.5 5.5V21' },
  period: { label: 'دوره پیگیری خدمات', tag: 'دوره خدمات', color: '#0e7490', soft: '#ecfeff', path: 'M20 12a8 8 0 1 1-2.5-5.8M20 3.5v4.2h-4.2' },
  booking: { label: 'پیگیری نوبت‌ها', tag: 'نوبت', color: '#be185d', soft: '#fdf2f8', path: 'M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1ZM8 3v4M16 3v4M4 10h16' },
  landing: { label: 'پیگیری لندینگ', tag: 'لندینگ', color: '#7c3aed', soft: '#f5f3ff', path: 'M4 4.5h16a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-13a1 1 0 0 1 1-1ZM3 9h18M6 6.8h.01M8.5 6.8h.01M7 13h6M7 16h4' },
};

// «عدم پیگیری» نوع نیست ولی رنگ و آیکون خودش را دارد؛ قرمز فقط برای همین است.
export const MISSED_VIEW = { label: 'عدم پیگیری', color: '#dc2626', soft: '#fef2f2', path: 'M12 4 2.8 19.5h18.4L12 4ZM12 10v4.5M12 17.2h.01' };
export const CENTERS_VIEW = { label: 'مراکز', color: '#334155', soft: '#f1f5f9', path: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z' };

export const followupType = type => FOLLOWUP_TYPES[type] || FOLLOWUP_TYPES.general;

const VIEW_PERMISSIONS = { campaigns: 'followups.sections.campaigns', centers: 'followups.sections.centers', missed: 'followups.sections.missed' };
export const FOLLOWUP_VIEWS = [
  { key: 'campaigns', permission: VIEW_PERMISSIONS.campaigns, ...FOLLOWUP_TYPES.campaign },
  { key: 'centers', permission: VIEW_PERMISSIONS.centers, ...CENTERS_VIEW },
  { key: 'missed', permission: VIEW_PERMISSIONS.missed, ...MISSED_VIEW },
];
