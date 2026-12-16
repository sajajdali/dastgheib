const period = (key, label, price) => ({ key, label, price });
const oneTime = (price) => [period("one_time", "یک‌باره", price)];
const monthly = (price) => [period("monthly", "ماهانه", price)];
const moduleImage = (icon, color = "#2563eb") => {
  const svg = `
    <svg xmlns="http://www.w3.org/2000/svg" width="140" height="140" viewBox="0 0 140 140">
      <text x="70" y="76" text-anchor="middle" dominant-baseline="middle" font-size="112" font-family="Apple Color Emoji,Segoe UI Emoji,Noto Color Emoji,sans-serif">${icon}</text>
    </svg>`;
  return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg.replace(/\s+/g, " ").trim())}`;
};

const STORE_MODULES_RAW = [
  { key: "doctor_chat", title: "چت آنلاین پزشک", price: 1800000, periods: oneTime(1800000), category: "marketing", categoryLabel: "ارتباط با بیمار", icon: "🩺", color: "#2563eb", billing: "یک‌باره", comingSoon: true, description: "گفت‌وگوی آنلاین اختصاصی پزشک با مراجعه‌کننده‌ها.", longDescription: "چت آنلاین پزشک برای ارتباط سریع، ثبت گفتگو و پاسخ‌دهی مستقیم پزشک به مراجعه‌کننده طراحی شده است." },
  { key: "attendance", title: "حضور غیاب", price: 2800000, periods: oneTime(2800000), category: "operations", categoryLabel: "پرسنل", icon: "✅", color: "#16a34a", billing: "یک‌باره", description: "ثبت ورود و خروج و کنترل کارکرد پرسنل.", longDescription: "حضور غیاب برای مدیریت شیفت، ورود، خروج و گزارش کارکرد روزانه پرسنل استفاده می‌شود." },
  { key: "staff_evaluation", title: "ارزیابی پرسنل", price: 2900000, periods: oneTime(2900000), category: "operations", categoryLabel: "پرسنل", icon: "⭐", color: "#f97316", billing: "یک‌باره", comingSoon: true, description: "ارزیابی عملکرد و امتیازدهی به اعضای تیم.", longDescription: "ارزیابی پرسنل برای سنجش کیفیت پاسخگویی، نظم، فروش و عملکرد تیم در بازه‌های مختلف کاربرد دارد." },
  { key: "staff_tasks", title: "وظایف پرسنل", price: 3700000, periods: oneTime(3700000), category: "operations", categoryLabel: "مدیریت کار", icon: "📋", color: "#7c3aed", billing: "یک‌باره", description: "تعریف، پیگیری و کنترل وظایف داخلی پرسنل.", longDescription: "وظایف پرسنل برای سپردن کار، تعیین مسئول، زمان‌بندی و پیگیری انجام کارهای داخلی طراحی شده است." },
  { key: "employment_form", title: "فرم استخدام", price: 1500000, periods: oneTime(1500000), category: "operations", categoryLabel: "استخدام", icon: "🧾", color: "#0d9488", billing: "یک‌باره", comingSoon: true, image: "/store/employment-form.svg", description: "دریافت و مدیریت فرم‌های استخدامی پرسنل جدید.", longDescription: "فرم استخدام برای دریافت اطلاعات متقاضی، سوابق کاری، مهارت‌ها و پیگیری مراحل جذب نیرو در کلینیک طراحی می‌شود." },
  { key: "flowchart", title: "فلوچارت", price: 1900000, periods: oneTime(1900000), category: "operations", categoryLabel: "فرآیند", icon: "🔀", color: "#0ea5e9", billing: "یک‌باره", comingSoon: true, description: "طراحی و مدیریت مسیرهای کاری و درمانی.", longDescription: "فلوچارت برای ساخت مسیرهای کاری، گردش کار و مراحل خدمات کلینیک استفاده می‌شود." },
  { key: "booking", title: "وقت دهی آنلاین", price: 4500000, periods: oneTime(4500000), category: "marketing", categoryLabel: "رزرو", icon: "📅", color: "#ec4899", billing: "یک‌باره", description: "رزرو آنلاین نوبت توسط مشتری.", longDescription: "وقت‌دهی آنلاین مسیر رزرو را برای مشتری ساده می‌کند و ظرفیت‌های آزاد را به شکل کنترل‌شده نمایش می‌دهد." },
  { key: "wallet", title: "کیف پول مشتری", price: 2800000, periods: oneTime(2800000), category: "finance", categoryLabel: "پرداخت", icon: "👛", color: "#059669", billing: "یک‌باره", description: "مدیریت اعتبار و مانده حساب مشتری.", longDescription: "کیف پول مشتری برای شارژ حساب، برداشت، اعتبار هدیه و کنترل مانده مالی مراجعه‌کننده‌ها استفاده می‌شود." },
  { key: "gallery", title: "مدیریت عکس ها", price: 3800000, periods: oneTime(3800000), category: "operations", categoryLabel: "پرونده تصویری", icon: "🖼️", color: "#0284c7", billing: "یک‌باره", description: "آرشیو و دسته‌بندی عکس‌های مراجعه‌کننده‌ها.", longDescription: "مدیریت عکس‌ها برای پرونده تصویری، مقایسه قبل و بعد و نگهداری منظم تصاویر درمانی طراحی شده است." },
  { key: "finder", title: "خدمت یاب", price: 1900000, periods: oneTime(1900000), category: "operations", categoryLabel: "خدمات", icon: "🔎", color: "#14b8a6", billing: "یک‌باره", description: "تعریف و جستجوی سریع خدمات کلینیک.", longDescription: "خدمت‌یاب کمک می‌کند خدمات، گروه‌ها، پزشک مرتبط و تنظیمات اجرایی هر خدمت قابل مدیریت باشد." },
  { key: "report", title: "گزارش تخصصی", price: 2800000, periods: oneTime(2800000), category: "insight", categoryLabel: "گزارش", icon: "📊", color: "#8b5cf6", billing: "یک‌باره", description: "گزارش‌های مدیریتی دقیق‌تر و قابل تصمیم.", longDescription: "گزارش تخصصی برای تحلیل فروش، نوبت، پرسنل، کنسلی و تبدیل مشاوره به انجام کار کاربرد دارد." },
  { key: "inventory", title: "مدیریت خدمات", price: 2800000, periods: oneTime(2800000), category: "operations", categoryLabel: "خدمات", icon: "🏠", color: "#d97706", billing: "یک‌باره", description: "مدیریت خدمات، قیمت‌ها، موجودی و اتصال پزشکان به وقت‌دهی.", longDescription: "مدیریت خدمات برای تعریف خدمت، کنترل موجودی مواد مصرفی و اتصال خدمات به پزشکان و برنامه وقت‌دهی است." },
  { key: "bills", title: "هزینه ها", price: 1500000, periods: oneTime(1500000), category: "finance", categoryLabel: "هزینه‌ها", icon: "💵", color: "#ec4899", billing: "یک‌باره", description: "ثبت و پیگیری هزینه‌ها و پرداخت‌های دوره‌ای.", longDescription: "هزینه‌ها کمک می‌کند هزینه‌های ثابت، پرداخت‌های دوره‌ای و بدهی‌های مرکز فراموش نشوند." },
  { key: "leads", title: "سرنخ ها", price: 3400000, periods: oneTime(3400000), category: "marketing", categoryLabel: "پیگیری", icon: "👥", color: "#2563eb", billing: "یک‌باره", description: "مدیریت سرنخ‌ها و فرصت‌های فروش.", longDescription: "سرنخ‌ها اعلان‌ها و پیگیری‌های مهم کلینیک را در یک صفحه جمع می‌کند." },
  { key: "service_followups", title: "پیگیری خدمات", price: 1800000, periods: oneTime(1800000), category: "operations", categoryLabel: "خدمات", icon: "🗓️", color: "#0f766e", billing: "یک‌باره", description: "مدیریت سررسید و پیگیری‌های پس از انجام خدمت.", longDescription: "پیگیری خدمات سررسیدهای ایجادشده پس از انجام هر خدمت را در یک تقویم و فهرست قابل پیگیری نگهداری می‌کند." },
  { key: "sales_analysis", title: "تحلیل فروش", price: 1800000, periods: monthly(1800000), category: "insight", categoryLabel: "تحلیل", icon: "📈", color: "#22c55e", billing: "ماهانه", comingSoon: true, description: "تحلیل فروش ماهانه و روند درآمد.", longDescription: "تحلیل فروش برای بررسی روند درآمد، تبدیل سرنخ، عملکرد خدمات و تصمیم‌گیری مدیریتی استفاده می‌شود." },
  { key: "care_sms", title: "مراقبت‌ها", price: 1800000, periods: oneTime(1800000), category: "marketing", categoryLabel: "پس از درمان", icon: "💜", color: "#7c3aed", billing: "یک‌باره", description: "ساخت صفحه‌های مراقبتی و ارسال پیامکی آن بعد از انجام خدمت.", longDescription: "با ابزارهای کاور، عکس، ویدیو، صدا، متن، پرسش و پاسخ و دکمه صفحه‌های مراقبتی بسازید، برای هر خدمت یک صفحه انتخاب کنید و بعد از «انجام شد» لینکش را برای مراجعه‌کننده پیامک کنید." },
  { key: "payment_link", title: "لینک پرداخت", price: 2800000, periods: oneTime(2800000), category: "finance", categoryLabel: "پرداخت", icon: "🔗", color: "#4f46e5", billing: "یک‌باره", comingSoon: true, description: "ارسال لینک پرداخت برای مشتری.", longDescription: "لینک پرداخت امکان ارسال لینک امن پرداخت و پیگیری وضعیت پرداخت را فراهم می‌کند." },
  { key: "staff_exam", title: "آزمون پرسنل", price: 2300000, periods: oneTime(2300000), category: "operations", categoryLabel: "آموزش", icon: "📝", color: "#0f766e", billing: "یک‌باره", comingSoon: true, description: "طراحی آزمون و سنجش دانش پرسنل.", longDescription: "آزمون پرسنل برای ارزیابی آموزشی، سنجش مهارت و پیگیری نتیجه آزمون‌ها استفاده می‌شود." },
  { key: "voip", title: "سیستم وُیپ", price: 4800000, periods: oneTime(4800000), category: "marketing", categoryLabel: "تماس", icon: "☎️", color: "#6d28d9", billing: "یک‌باره", comingSoon: true, description: "اتصال و مدیریت تماس‌های VoIP.", longDescription: "سیستم ویپ برای ثبت تماس‌ها، مدیریت مکالمات و اتصال ارتباط تلفنی به پرونده مشتری طراحی شده است." },
  { key: "auto_sms", title: "پیامک خودکار", price: 1500000, periods: oneTime(1500000), category: "marketing", categoryLabel: "پیامک", icon: "✉️", color: "#f59e0b", billing: "یک‌باره", comingSoon: true, description: "ارسال خودکار پیامک بر اساس رویدادها.", longDescription: "پیامک خودکار برای ارسال پیام‌های زمان‌بندی‌شده، یادآوری و پاسخ‌های اتوماتیک کاربرد دارد." },
  { key: "gift_cards", title: "مدیریت کارت هدیه", price: 2500000, periods: oneTime(2500000), category: "finance", categoryLabel: "باشگاه مشتریان", icon: "🎁", color: "#ec4899", billing: "یک‌باره", comingSoon: true, description: "تعریف و مدیریت کارت هدیه.", longDescription: "مدیریت کارت هدیه برای صدور، مصرف، رهگیری و گزارش کارت‌های هدیه مشتریان استفاده می‌شود." },
  { key: "poll_box", title: "صندوق رای", price: 1800000, periods: oneTime(1800000), category: "marketing", categoryLabel: "نظرسنجی", icon: "🗳️", color: "#2563eb", billing: "یک‌باره", comingSoon: true, image: "/store/poll-box.svg", description: "ثبت رای و نظر مشتریان در چند کلیک.", longDescription: "صندوق رای برای ساخت نظرسنجی‌های ساده، جمع‌آوری رای مشتریان و بررسی سریع بازخوردها طراحی می‌شود." },
  { key: "heatmap", title: "نقشه حرارتی", price: 1200000, periods: oneTime(1200000), category: "insight", categoryLabel: "تحلیل", icon: "🌡️", color: "#14b8a6", billing: "یک‌باره", comingSoon: true, description: "نمایش نقاط داغ عملکرد و تعامل.", longDescription: "نقشه حرارتی برای تحلیل تمرکز مراجعه‌ها، تعامل‌ها یا شاخص‌های عملیاتی به شکل تصویری استفاده می‌شود." },
  { key: "service_recommendation", title: "پیشنهاد خدمت", price: 1200000, periods: oneTime(1200000), category: "insight", categoryLabel: "هوشمند", icon: "💡", color: "#f59e0b", billing: "یک‌باره", comingSoon: true, description: "پیشنهاد خدمات مناسب به مشتری.", longDescription: "پیشنهاد خدمت برای کمک به فروش مکمل و معرفی خدمت متناسب با سابقه مشتری استفاده می‌شود." },
  { key: "laser_booking", title: "نوبت دهی لیزر مو", price: 3800000, periods: oneTime(3800000), category: "marketing", categoryLabel: "رزرو تخصصی", icon: "〰️", color: "#0d9488", billing: "یک‌باره", comingSoon: true, description: "نوبت‌دهی اختصاصی خدمات لیزر مو.", longDescription: "نوبت‌دهی لیزر مو برای مدیریت جلسات، نواحی، زمان‌بندی و پیگیری مراجعه‌های لیزر طراحی شده است." },
  { key: "online_store", title: "فروشگاه آنلاین", price: 4800000, periods: oneTime(4800000), category: "finance", categoryLabel: "فروش آنلاین", icon: "🏪", color: "#e11d48", billing: "یک‌باره", comingSoon: true, description: "امکان ثبت سفارش آنلاین برای کاربران کلینیک.", longDescription: "فروشگاه آنلاین برای ثبت سفارش اینترنتی محصولات و خدمات توسط کاربران کلینیک در حال پیاده‌سازی است." },
  { key: "documents", title: "مدیریت اسناد", price: 1800000, periods: oneTime(1800000), category: "operations", categoryLabel: "اسناد", icon: "📁", color: "#2563eb", billing: "یک‌باره", comingSoon: true, description: "نگهداری و دسته‌بندی اسناد کلینیک.", longDescription: "مدیریت اسناد برای ثبت، دسته‌بندی، جستجو و نگهداری فایل‌ها و مدارک استفاده می‌شود." },
  { key: "service_landing", title: "لندینگ خدمات", price: 1100000, periods: oneTime(1100000), category: "marketing", categoryLabel: "هر ۴ صفحه", icon: "🖥️", color: "#0f766e", billing: "هر ۴ صفحه", description: "ساخت صفحه لندینگ برای هر خدمت.", longDescription: "لندینگ خدمات برای معرفی اختصاصی هر خدمت و تبدیل بازدیدکننده به سرنخ طراحی می‌شود." },
  { key: "satisfaction", title: "رضایت مندی", price: 3800000, periods: oneTime(3800000), category: "marketing", categoryLabel: "بازخورد", icon: "🙂", color: "#22c55e", billing: "یک‌باره", description: "ثبت و پیگیری رضایت مشتریان.", longDescription: "رضایت‌مندی برای جمع‌آوری بازخورد، بررسی تجربه مراجعه‌کننده و پیگیری کیفیت خدمات استفاده می‌شود." },
  { key: "tv_management", title: "مدیریت تلویزیون", price: 3500000, periods: oneTime(3500000), category: "operations", categoryLabel: "نمایشگر", icon: "📺", color: "#7c3aed", billing: "یک‌باره", comingSoon: true, description: "مدیریت محتوای تلویزیون و نمایشگر کلینیک.", longDescription: "مدیریت تلویزیون برای پخش محتوا، اطلاع‌رسانی و کنترل نمایشگرهای داخل مرکز کاربرد دارد." },
  { key: "user_access", title: "دسترسی کاربر", price: 1200000, periods: oneTime(1200000), category: "operations", categoryLabel: "هر ۲ نفر", icon: "🔐", color: "#0284c7", billing: "هر ۲ نفر", description: "افزایش ظرفیت دسترسی کاربران.", longDescription: "دسترسی کاربر برای افزودن ظرفیت استفاده پرسنل از سیستم، به ازای هر دو نفر، استفاده می‌شود." },
  { key: "device_rental", title: "مدیریت اجاره دستگاه", price: 1800000, periods: oneTime(1800000), category: "finance", categoryLabel: "اجاره", icon: "🧾", color: "#0d9488", billing: "یک‌باره", comingSoon: true, description: "ثبت و پیگیری اجاره دستگاه‌ها.", longDescription: "مدیریت اجاره دستگاه برای قراردادها، زمان‌بندی، پرداخت‌ها و وضعیت دستگاه‌های اجاره‌ای کاربرد دارد." },
  { key: "group_chat", title: "چت آنلاین گروهی", price: 2800000, periods: oneTime(2800000), category: "marketing", categoryLabel: "ارتباط تیمی", icon: "💬", color: "#6d28d9", billing: "یک‌باره", description: "گفت‌وگوی گروهی آنلاین برای هماهنگی تیم کلینیک.", longDescription: "چت آنلاین گروهی برای پیام‌رسانی متنی، صوتی و تصویری بین پرسنل کلینیک و هماهنگی روزمره تیم استفاده می‌شود." },
  { key: "organizations", title: "مدیریت ارگان ها", price: 3200000, periods: oneTime(3200000), category: "operations", categoryLabel: "قراردادها", icon: "🏢", color: "#0e7490", billing: "یک‌باره", comingSoon: true, description: "مدیریت ارگان‌ها، طرف قراردادها و سازمان‌ها.", longDescription: "مدیریت ارگان‌ها برای تعریف سازمان‌های طرف قرارداد، شرایط همکاری و ارتباط با مشتریان سازمانی کاربرد دارد." },
  { key: "customer_segmentation", title: "تفکیک مشتریان", price: 2500000, periods: oneTime(2500000), category: "insight", categoryLabel: "دسته‌بندی", icon: "🧩", color: "#f59e0b", billing: "یک‌باره", comingSoon: true, description: "دسته‌بندی مشتریان بر اساس رفتار و ویژگی‌ها.", longDescription: "تفکیک مشتریان برای ساخت گروه‌های هدف، تحلیل رفتار و اجرای کمپین‌های دقیق‌تر استفاده می‌شود." },
];

// تصاویر کارت‌های زیر از فایل مرجع ارسالی جدا شده‌اند؛ سایر ماژول‌ها آیکن پیش‌فرض خود را دارند.
const REFERENCE_IMAGE_MODULES = new Set([
  'doctor_chat', 'attendance', 'staff_evaluation', 'staff_tasks', 'flowchart', 'booking',
  'wallet', 'gallery', 'finder', 'report', 'inventory', 'bills', 'leads', 'sales_analysis',
  'care_sms', 'payment_link', 'staff_exam', 'voip', 'auto_sms', 'gift_cards', 'poll_box', 'service_followups',
  'heatmap', 'service_recommendation', 'laser_booking', 'online_store', 'documents',
  'service_landing', 'satisfaction', 'tv_management', 'user_access', 'device_rental',
  'group_chat', 'organizations', 'customer_segmentation',
]);

export const STORE_MODULES = STORE_MODULES_RAW.map((module) => ({
  ...module,
  image: REFERENCE_IMAGE_MODULES.has(module.key)
    ? `/store/modules/${module.key}.png`
    : (module.image || moduleImage(module.icon, module.color)),
}));

export const CENTRAL_MODULES = [...STORE_MODULES.map(({ key, title, price, periods, comingSoon }) => ({
  id: key,
  name: title,
  price,
  periods,
  enabled: !comingSoon,
})), {
  id: "ai_assistant",
  name: "دستیار هوش مصنوعی",
  price: 0,
  periods: oneTime(0),
  enabled: true,
}];
