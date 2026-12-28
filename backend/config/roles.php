<?php

/*
|--------------------------------------------------------------------------
| کاتالوگ سلسله‌مراتبی دسترسی‌ها
|--------------------------------------------------------------------------
| هر ماژول یک مجوز اصلی (permission) دارد؛ تا وقتی روشن نشود اجزای داخلی آن
| قابل تنظیم نیستند. انواع آیتم‌ها:
|   toggle  : یک مجوز مستقل (عملیات یا نمایش).
|   level   : دو مجوز «مشاهده» و «ویرایش»؛ ویرایش بدون مشاهده معنا ندارد.
|   choice  : انتخاب یک حالت از چند حالت (مثلاً همه / فقط مربوط به خود / غیرفعال).
|   section : گروه‌بندی آیتم‌ها؛ با requires فقط وقتی فعال است که آن مجوز باشد.
| همهٔ نام‌ها مجوزهای Spatie روی guard «web» هستند و در دیتابیس هر tenant ساخته می‌شوند.
*/

$level = fn (string $base, string $label, ?string $view = null, ?string $edit = null, ?string $feature = null) => [
    'type' => 'level',
    'label' => $label,
    'view' => $view ?? "{$base}.view",
    'edit' => $edit ?? "{$base}.edit",
    // ماژولی که باید برای کلینیک فعال باشد؛ بدون آن مجوز در سرور و صفحهٔ نقش‌ها بی‌اثر است.
    ...($feature ? ['feature' => $feature] : []),
];
$toggle = fn (string $name, string $label, ?string $feature = null) => [
    'type' => 'toggle', 'name' => $name, 'label' => $label, ...($feature ? ['feature' => $feature] : []),
];
$columns = fn (string $prefix, array $items, array $features = []) => array_map(
    fn (string $key, string $label) => $level("{$prefix}.{$key}", $label, feature: $features[$key] ?? null),
    array_keys($items),
    array_values($items),
);

return [
    'modules' => [
        [
            'key' => 'patients',
            'label' => 'پرونده‌های بیماران',
            'feature' => 'patients',
            'permission' => 'patients.view',
            'items' => [
                $toggle('patients.search', 'جست‌وجوی بیماران'),
                $toggle('patients.open', 'باز کردن پرونده (پس از جست‌وجو)'),
                $toggle('patients.create', 'تشکیل پرونده'),
                $toggle('patients.update', 'ویرایش پرونده'),
                $toggle('patients.delete', 'حذف پرونده'),
                $toggle('patients.view_phone', 'مشاهده شماره تماس بیماران'),
                [
                    'type' => 'section',
                    'label' => 'بخش‌های پروفایل مراجعه‌کننده',
                    'requires' => 'patients.open',
                    'items' => [
                        ['type' => 'level', 'label' => 'کیف پول (ویرایش = عملیات مالی و تغییرات)', 'view' => 'patients.wallet.view', 'edit' => 'patients.wallet', 'feature' => 'wallet'],
                        $level('patients.profile.photos', 'عکس‌ها و ابزارهای آن', feature: 'gallery'),
                        $toggle('patients.profile.beauty', 'ورود به پروندهٔ زیبایار', 'beauty'),
                        $level('patients.profile.followups', 'پیگیری‌های مراجعه‌کننده', feature: 'followups'),
                        $level('patients.profile.prescriptions', 'نسخهٔ الکترونیک (ویرایش = نوشتن نسخه)', feature: 'electronic_prescription'),
                        $toggle('patients.profile.summary', 'گزارش کلی (تعداد مراجعات و مبالغ پرداختی)'),
                        $toggle('patients.profile.auto_reports', 'اطلاعات و گزارش‌های خودکار پرونده'),
                        $toggle('patients.profile.services', 'سوابق خدمات'),
                        $toggle('patients.profile.forms', 'فرم‌ها و پاسخ‌های مشتری', 'forms'),
                        $toggle('patients.profile.satisfaction', 'اطلاعات رضایت‌مندی', 'satisfaction'),
                    ],
                ],
            ],
        ],
        [
            'key' => 'appointments',
            'label' => 'نوبت‌دهی',
            'feature' => 'booking',
            'permission' => 'appointments.view',
            'items' => [
                [
                    'type' => 'section',
                    'label' => 'نماها',
                    'items' => [
                        $toggle('appointments.table.view', 'نمای جدولی'),
                        $toggle('appointments.timeline.view', 'نمای تایم‌لاین'),
                    ],
                ],
                [
                    'type' => 'section',
                    'label' => 'نمای جدولی',
                    'requires' => 'appointments.table.view',
                    'items' => [
                        $toggle('appointments.create', 'افزودن نوبت'),
                        $toggle('appointments.update', 'ویرایش اطلاعات نوبت'),
                        $toggle('appointments.delete', 'حذف نوبت'),
                        $toggle('appointments.sms', 'ارسال پیامک'),
                        $toggle('appointments.day_report', 'نمودار و گزارش هر روز'),
                        $toggle('appointments.daily_income', 'نمایش درآمد روزانه'),
                        $toggle('appointments.daily_profit', 'نمایش سود روزانه'),
                        $toggle('appointments.monthly_summary', 'خلاصهٔ مالی ماه (بالای صفحه)'),
                        ['type' => 'level', 'label' => 'گفت‌وگو / یادداشت پزشک در ستون توضیحات (ویرایش = نوشتن پیام)', 'view' => 'appointments.notes.view', 'edit' => 'appointments.notes.write'],
                    ],
                ],
                [
                    'type' => 'section',
                    'label' => 'ستون‌های جدول نوبت‌دهی',
                    'requires' => 'appointments.table.view',
                    'items' => $columns('appointments.columns', [
                        'name' => 'نام مراجعه‌کننده',
                        'gender' => 'جنسیت',
                        'phone' => 'شماره تماس',
                        'file_number' => 'شماره پرونده',
                        'time' => 'ساعت',
                        'status' => 'وضعیت',
                        'source' => 'نحوهٔ آشنایی',
                        'description' => 'توضیحات',
                        'done' => 'انجام کار',
                        'services' => 'خدمات',
                        'payment_link' => 'لینک پرداخت',
                        'appointment_sms' => 'پیامک وقت‌دهی',
                        'info_sms' => 'پیامک اطلاعات',
                        'amount' => 'مبلغ و اطلاعات مالی',
                        'photo_status' => 'وضعیت عکس قبل و بعد',
                    ], ['photo_status' => 'gallery']),
                ],
                [
                    'type' => 'section',
                    'label' => 'نمای تایم‌لاین',
                    'requires' => 'appointments.timeline.view',
                    'items' => [
                        $toggle('appointments.timeline.create', 'افزودن نوبت'),
                        $toggle('appointments.timeline.update', 'تغییر اطلاعات نوبت'),
                        $toggle('appointments.timeline.phone', 'نمایش شماره تماس بیماران'),
                    ],
                ],
                [
                    'type' => 'choice',
                    'key' => 'past_appointments',
                    'label' => 'نوبت‌های روزهای گذشته',
                    'options' => [
                        ['label' => 'مشاهده و ویرایش', 'permissions' => ['appointments.past_view', 'appointments.past_update']],
                        ['label' => 'فقط مشاهده', 'permissions' => ['appointments.past_view']],
                        ['label' => 'عدم مشاهده', 'permissions' => []],
                    ],
                ],
                $toggle('appointments.finalized_services_update', 'ویرایش خدمات ثبت نهایی‌شده'),
            ],
        ],
        [
            'key' => 'followups',
            'label' => 'پیگیری و کمپین‌ها',
            'feature' => 'followups',
            'permission' => 'followups.view',
            'items' => [
                $toggle('followups.sections.campaigns', 'مشاهدهٔ کمپین‌ها'),
                $toggle('followups.sections.missed', 'مشاهدهٔ عدم پیگیری'),
                [
                    'type' => 'section',
                    'label' => 'مراکز',
                    'requires' => 'followups.sections.centers',
                    'items' => [
                        $toggle('followups.sections.centers', 'مشاهدهٔ مراکز'),
                        $toggle('followups.centers.general', 'پیگیری کلی'),
                        $toggle('followups.centers.waiting', 'در انتظار وقت'),
                        $toggle('followups.centers.period', 'دوره پیگیری خدمات'),
                        $toggle('followups.centers.booking', 'پیگیری نوبت‌ها'),
                        $toggle('followups.centers.landing', 'پیگیری لندینگ', 'service_landing'),
                    ],
                ],
                $toggle('followups.filters', 'فیلترها'),
                $toggle('followups.campaigns', 'ایجاد کمپین'),
                $toggle('followups.archive.view', 'مشاهدهٔ آرشیو'),
                [
                    'type' => 'section',
                    'label' => 'فهرست کمپین‌ها',
                    'items' => [
                        $toggle('followups.campaigns.stats', 'آمار کمپین (پاسخ‌داده، پاسخ‌نداده و سایر شاخص‌ها)'),
                        $toggle('followups.campaign_cost', 'مبلغ، هزینه و شاخص‌های مالی کمپین'),
                        $toggle('followups.campaigns.edit', 'ویرایش کمپین'),
                        $toggle('followups.campaigns.archive', 'آرشیو کردن کمپین'),
                        $toggle('followups.campaigns.delete', 'حذف کمپین'),
                    ],
                ],
                [
                    'type' => 'section',
                    'label' => 'جدول کمپین، مراکز و عدم پیگیری',
                    'items' => [
                        ['type' => 'level', 'label' => 'دسترسی کلی به جدول', 'view' => 'followups.table.view', 'edit' => 'followups.update'],
                        $toggle('followups.create', 'افزودن ردیف (دکمهٔ «+»)'),
                        $toggle('followups.rows.delete', 'حذف ردیف (دکمهٔ «−»)'),
                        $toggle('followups.sms', 'ارسال پیامک'),
                        $toggle('followups.auto_assign', 'فعال‌سازی و تنظیم تقسیم خودکار بین مشاوران'),
                        $toggle('followups.export', 'خروجی اکسل'),
                        $toggle('followups.recordings', 'پخش مکالمات ضبط‌شده', 'voip'),
                        $toggle('followups.photo_preview', 'مشاهدهٔ عکس مراجعه‌کننده در پیش‌نمایش‌ها'),
                    ],
                ],
                [
                    'type' => 'section',
                    'label' => 'ستون‌های جدول پیگیری',
                    'requires' => 'followups.table.view',
                    'items' => $columns('followups.columns', [
                        'full_name' => 'نام',
                        'phone' => 'شماره تماس',
                        'history' => 'سابقه',
                        'contact_date' => 'تاریخ و ساعت تماس',
                        'follow_up_date' => 'تاریخ پیگیری',
                        'gender' => 'جنسیت',
                        'consultant' => 'مشاور',
                        'source' => 'نحوهٔ آشنایی',
                        'subsection' => 'بخش',
                        'status' => 'وضعیت',
                        'description' => 'توضیحات',
                        'reason' => 'علت',
                        'landing_sms' => 'پیامک لندینگ',
                        'automatic_sms' => 'پیامک اتوماتیک',
                        'appointment' => 'نوبت‌دهی',
                        'interest' => 'تمایل',
                    ], ['landing_sms' => 'service_landing', 'automatic_sms' => 'auto_sms']),
                ],
            ],
        ],
        [
            'key' => 'beauty',
            'label' => 'زیبایار',
            'feature' => 'beauty',
            'permission' => 'beauty.view',
            'items' => [
                $toggle('beauty.create', 'تشکیل پرونده'),
                ['type' => 'level', 'label' => 'پروندهٔ زیبایار (ویرایش = نقطه‌گذاری و تغییر پرونده)', 'view' => 'beauty.records.view', 'edit' => 'beauty.manage'],
                $toggle('beauty.phone', 'نمایش شماره تماس'),
            ],
        ],
        [
            'key' => 'photos',
            'label' => 'عکس‌ها و جست‌وجوی تصاویر',
            'feature' => 'gallery',
            'permission' => 'photos.view',
            'items' => [
                [
                    'type' => 'choice',
                    'key' => 'photos_consent',
                    'label' => 'رضایت استفاده',
                    'options' => [
                        ['label' => 'همهٔ تصاویر مجاز', 'permissions' => ['photos.unconsented']],
                        ['label' => 'فقط تصاویر دارای رضایت استفاده', 'permissions' => []],
                    ],
                ],
                [
                    'type' => 'choice',
                    'key' => 'photos_featured',
                    'label' => 'نوع تصاویر',
                    'options' => [
                        ['label' => 'همهٔ انواع تصاویر', 'permissions' => ['photos.all_types']],
                        ['label' => 'فقط «برترین‌ها»', 'permissions' => []],
                    ],
                ],
                $toggle('photos.download', 'دانلود تصاویر'),
            ],
        ],
        [
            'key' => 'reports',
            'label' => 'گزارش‌ها',
            'feature' => 'report',
            'permission' => 'reports.view',
            'items' => [
                [
                    'type' => 'section',
                    'label' => 'داشبورد',
                    'items' => [
                        $toggle('reports.dashboard.view', 'دسترسی به داشبورد'),
                        $toggle('reports.financial', 'گزارش مالی'),
                        $toggle('reports.appointments', 'گزارش نوبت‌دهی'),
                        $toggle('reports.marketing', 'گزارش تبلیغات'),
                        $toggle('reports.staff', 'گزارش پرسنل'),
                        $toggle('reports.doctors', 'گزارش پزشکان'),
                        $toggle('reports.debtors', 'گزارش بدهکاران'),
                        $toggle('reports.dashboard.export', 'خروجی اکسل از داشبوردها و فهرست مشتریان'),
                    ],
                ],
                [
                    'type' => 'section',
                    'label' => 'گزارش‌ساز',
                    'items' => [
                        $toggle('reports.builder.view', 'دسترسی به گزارش‌ساز'),
                        $toggle('reports.builder.saved', 'استفاده از گزارش‌های ذخیره‌شده'),
                        $toggle('reports.builder.create', 'ساخت گزارش جدید (ابزارها و فیلترها)'),
                    ],
                ],
                $toggle('reports.export', 'خروجی اکسل گزارش‌ساز'),
            ],
        ],
        [
            'key' => 'inventory',
            'label' => 'مدیریت خدمات و انبار',
            'feature' => 'inventory',
            'permission' => 'inventory.view',
            'items' => [
                $toggle('inventory.update', 'ویرایش کلی اطلاعات (نام، توضیح و تنظیمات عمومی)'),
                $level('inventory.section_commission', 'پورسانت بخش‌ها و زیربخش‌ها'),
                $level('inventory.item_commission', 'پورسانت کلی هر کالا یا خدمت'),
                $level('inventory.price', 'قیمت کالا یا خدمت'),
                ['type' => 'level', 'label' => 'هزینهٔ مواد مصرفی', 'view' => 'inventory.cost', 'edit' => 'inventory.cost.edit'],
                $level('inventory.stock', 'موجودی انبار'),
                $level('inventory.min_stock', 'حداقل موجودی'),
                $level('inventory.booking', 'تنظیم وقت‌دهی خدمت'),
                $toggle('inventory.sections.create', 'ایجاد بخش'),
                $toggle('inventory.subsections.create', 'ایجاد زیربخش'),
                $toggle('inventory.create', 'افزودن ردیف جدید کالا یا خدمت'),
                $toggle('inventory.delete', 'حذف کالا یا خدمت'),
            ],
        ],
        [
            'key' => 'services',
            'label' => 'خدمت‌یاب',
            'feature' => 'finder',
            'permission' => 'services.view',
            'items' => [
                $toggle('services.manage', 'مدیریت خدمات'),
            ],
        ],
        [
            'key' => 'staff_tasks',
            'label' => 'مدیریت وظایف',
            'feature' => 'staff_tasks',
            'permission' => 'staff_tasks.view',
            'items' => [
                [
                    'type' => 'choice',
                    'key' => 'staff_tasks_scope',
                    'label' => 'دامنهٔ مشاهده',
                    'options' => [
                        ['label' => 'وظایف همهٔ افراد', 'permissions' => ['staff_tasks.view_all']],
                        ['label' => 'فقط وظایف خود کاربر', 'permissions' => []],
                    ],
                ],
                $toggle('staff_tasks.manage', 'ایجاد و ویرایش وظیفه'),
                $toggle('staff_tasks.settings', 'تنظیمات بالای صفحه و وضعیت‌ها'),
                $toggle('staff_tasks.delete', 'حذف وظیفه'),
                $toggle('staff_tasks.report', 'مشاهدهٔ گزارش'),
                $toggle('staff_tasks.export', 'خروجی اکسل'),
            ],
        ],
        [
            'key' => 'landing',
            'label' => 'لندینگ‌ساز',
            'feature' => 'service_landing',
            'permission' => 'landing.view',
            'items' => [
                $toggle('landing.manage', 'ساخت، ویرایش و حذف صفحه'),
                $toggle('landing.leads', 'پیگیری لندینگ (لیدهای فرم)'),
                $toggle('landing.report', 'گزارش آمار صفحه'),
            ],
        ],
        [
            'key' => 'care',
            'label' => 'مراقبت‌ها',
            'feature' => 'care_sms',
            'permission' => 'care.view',
            'items' => [
                $toggle('care.manage', 'ساخت، ویرایش و حذف صفحهٔ مراقبتی'),
            ],
        ],
        [
            'key' => 'forms',
            'label' => 'فرم‌ساز',
            'feature' => 'forms',
            'permission' => 'forms.view',
            'items' => [
                $toggle('forms.manage', 'ساخت فرم جدید'),
                $toggle('forms.all', 'دسترسی کامل به همهٔ فرم‌ها و پاسخ‌ها'),
            ],
        ],
        [
            'key' => 'lawyer_assistant',
            'label' => 'وکیل‌یار',
            'feature' => 'lawyer_assistant',
            'permission' => 'lawyer_assistant.use',
            'items' => [],
        ],
        [
            'key' => 'medical_podcast',
            'label' => 'پادکست پزشکی',
            'feature' => 'medical_podcast',
            'permission' => 'podcast.view',
            'items' => [],
        ],
        [
            'key' => 'leads',
            'label' => 'سرنخ‌ها و اعلان‌های صفحهٔ اول',
            'feature' => 'leads',
            'permission' => null,
            'items' => [
                [
                    'type' => 'choice',
                    'key' => 'leads_scope',
                    'label' => 'دسترسی به سرنخ‌ها',
                    'options' => [
                        ['label' => 'مشاهدهٔ همهٔ سرنخ‌ها', 'permissions' => ['leads.view', 'leads.view_all']],
                        ['label' => 'فقط سرنخ‌های مرتبط با خود کاربر', 'permissions' => ['leads.view']],
                        ['label' => 'غیرفعال', 'permissions' => []],
                    ],
                ],
            ],
        ],
        [
            'key' => 'voip',
            'label' => 'تماس‌های ورودی VoIP',
            'feature' => 'voip',
            'permission' => null,
            'items' => [
                [
                    'type' => 'choice',
                    'key' => 'voip_incoming',
                    'label' => 'نمایش پنجرهٔ تماس ورودی',
                    'options' => [
                        ['label' => 'همهٔ تماس‌ها', 'permissions' => ['voip.incoming.view', 'voip.incoming.all']],
                        ['label' => 'فقط تماس مشتریانی که مشاور مسئولشان خود کاربر است', 'permissions' => ['voip.incoming.view']],
                        ['label' => 'غیرفعال', 'permissions' => []],
                    ],
                ],
            ],
        ],
        [
            'key' => 'payroll',
            'label' => 'حقوق، تسویه و گزارش شخصی',
            'feature' => 'payroll',
            'permission' => null,
            'items' => [
                $toggle('payroll.view', 'ورود به حقوق و تسویه'),
                $toggle('personal_report.view', 'مشاهدهٔ گزارش شخصی خود'),
                $toggle('personal_report.details', 'جزئیات مالی گزارش شخصی'),
                $toggle('employee_portal.leave_request', 'ثبت درخواست مرخصی'),
                $toggle('employee_portal.advance_request', 'ثبت درخواست مساعده'),
                $toggle('employee_portal.message', 'ارسال پیام به مدیریت'),
                $toggle('employee_portal.manage', 'مدیریت درخواست‌ها و ارتباط کارکنان'),
                $toggle('employee_portal.templates_manage', 'مدیریت قالب گزارش شخصی'),
                $toggle('employee_portal.adjustments_manage', 'مدیریت پاداش و کسورات'),
            ],
        ],
        [
            'key' => 'attendance',
            'label' => 'حضور و غیاب',
            'feature' => 'attendance',
            'permission' => 'attendance.view',
            'items' => [
                $toggle('attendance.clock', 'ثبت ورود و خروج'),
                $toggle('attendance.manage', 'مدیریت حضور و غیاب'),
            ],
        ],
        [
            'key' => 'automatic_sms',
            'label' => 'پیامک‌های خودکار',
            'feature' => 'auto_sms',
            'permission' => 'automatic_sms.view',
            'items' => [
                $toggle('automatic_sms.manage', 'ایجاد و ویرایش سناریوها'),
            ],
        ],
        [
            'key' => 'tickets',
            'label' => 'تیکت‌ها',
            'feature' => 'tickets',
            'permission' => 'tickets.view',
            'items' => [
                $toggle('tickets.create', 'ثبت تیکت'),
                $toggle('tickets.update', 'ویرایش تیکت'),
                $toggle('tickets.close', 'بستن تیکت'),
                $toggle('tickets.delete', 'حذف تیکت'),
            ],
        ],
        [
            'key' => 'bills',
            'label' => 'هزینه‌ها',
            'feature' => 'bills',
            'permission' => 'bills.view',
            'items' => [
                $toggle('bills.manage', 'مدیریت هزینه‌ها'),
            ],
        ],
        [
            'key' => 'group_chat',
            'label' => 'چت گروهی',
            'feature' => 'group_chat',
            'permission' => 'group_chat.view',
            'items' => [
                $toggle('group_chat.send', 'ارسال پیام متنی، صوتی و تصویری'),
                $toggle('group_chat.edit', 'ویرایش پیام‌های خود'),
                $toggle('group_chat.delete', 'حذف پیام‌های خود'),
                $toggle('group_chat.moderate', 'حذف پیام‌های دیگران (مدیریت چت)'),
            ],
        ],
        [
            'key' => 'general',
            'label' => 'ابزارهای عمومی سامانه',
            'feature' => null,
            'permission' => null,
            'items' => [
                $toggle('assistant.use', 'دستیار هوش مصنوعی'),
                $toggle('assistant.manage', 'تنظیم مدل و محدودیت دستیار'),
                $toggle('assistant.usage_report', 'گزارش مصرف هوش مصنوعی'),
                $toggle('assistant.usage.view', 'گزارش مصرف همهٔ کاربران'),
                $toggle('presence.view', 'فهرست افراد آنلاین بالای صفحه'),
                $toggle('store.view', 'فروشگاه'),
                $toggle('service_status.view', 'وضعیت سرویس و اشتراک'),
                $toggle('activity_logs.view', 'سوابق فعالیت'),
                $toggle('profile.edit', 'ویرایش پروفایل شخصی'),
            ],
        ],
        [
            'key' => 'resources',
            'label' => 'منابع',
            'feature' => 'resources',
            'permission' => 'resources.view',
            'items' => [
                $toggle('resources.doctors', 'مدیریت پزشکان'),
                $toggle('resources.staff', 'مدیریت پرسنل'),
                $toggle('resources.offices', 'مدیریت مطب‌ها'),
                $toggle('resources.channels', 'مدیریت کانال‌ها'),
            ],
        ],
        [
            'key' => 'settings',
            'label' => 'تنظیمات سامانه',
            'feature' => null,
            'permission' => 'settings.view',
            'items' => [
                [
                    'type' => 'section',
                    'label' => 'تب تنظیمات داخلی',
                    'items' => [
                        $level('settings.internal', 'ورود به تب تنظیمات داخلی'),
                        $level('settings.internal.profile', 'فیلدهای پرونده'),
                        $level('settings.internal.company', 'اطلاعات مجموعه'),
                        $level('settings.internal.appointment_columns', 'ستون‌های نوبت‌دهی'),
                        $level('settings.internal.birthday_sms', 'پیامک خودکار تولد و عدم مراجعه'),
                        $level('settings.internal.wallet', 'کیف پول مشتری و پاداش معرف', feature: 'wallet'),
                        $level('settings.internal.schedule', 'برنامهٔ کاری مجموعه'),
                        ['type' => 'level', 'label' => 'تعریف و مدیریت کاربران دیگر', 'view' => 'settings.users.view', 'edit' => 'settings.users'],
                        $level('settings.internal.customer_levels', 'دسته‌بندی خودکار مشتری‌ها', feature: 'customer_segmentation'),
                    ],
                ],
                $level('settings.sms', 'تب پیامک'),
                $level('settings.payment', 'تب پرداخت'),
                ['type' => 'level', 'label' => 'تب رضایت‌مندی', 'view' => 'settings.satisfaction.view', 'edit' => 'settings.satisfaction.edit', 'feature' => 'satisfaction'],
                $level('settings.voip', 'تب ارتباط با VoIP', feature: 'voip'),
                ['type' => 'level', 'label' => 'تب نقش‌ها', 'view' => 'roles.view', 'edit' => 'roles.manage'],
                $toggle('roles.assign', 'تخصیص نقش به کاربران'),
                $level('settings.storage', 'تب فضای ذخیره‌سازی'),
                ['type' => 'level', 'label' => 'تب منابع', 'view' => 'settings.resources.view', 'edit' => 'settings.resources.edit'],
            ],
        ],
    ],

    /*
    | مجوزهای قدیمی که پس از مهاجرت به کاتالوگ جدید حذف شده‌اند (فقط برای مستندسازی).
    */
    'legacy' => [
        'patients.hide_phone',
        'appointments.income',
        'settings.manage',
    ],
];
