<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Controllers
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\ContactController;
use App\Http\Controllers\Api\NoVisitSmsController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\PatientImportController;
use App\Http\Controllers\Api\PatientPrescriptionController;
use App\Http\Controllers\Api\PatientFileLandingController;
use App\Http\Controllers\Api\PatientMediaController;
use App\Http\Controllers\Api\PatientPhotoSettingsController;
use App\Http\Controllers\StorageQuotaController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\HumanResourceController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryBookingController;
use App\Http\Controllers\ServiceFollowupController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\FollowupBoardController;
use App\Http\Controllers\Api\VoipIntegrationController;
use App\Http\Controllers\Api\VoipCallEventController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CentralServiceTicketController;
use App\Http\Controllers\StoreCheckoutController;
use App\Http\Controllers\TenantSubscriptionController;
use App\Http\Controllers\Api\CompletionSmsController;
use App\Http\Controllers\Api\PhotoComparisonController;
use App\Http\Controllers\Api\BeautyAnnotationController;
use App\Http\Controllers\Api\AppointmentNoteController;
use App\Http\Controllers\Api\AppointmentDayNoteController;
use App\Http\Controllers\Api\AttendanceMonthController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\PersonalReportController;
use App\Http\Controllers\Api\EmployeePortalController;
use App\Http\Controllers\Api\PayrollReportController;
use App\Http\Controllers\Api\StaffTaskController;
use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AutomaticSmsScenarioController;
use App\Http\Controllers\Api\AppointmentAutomaticSmsController;
use App\Http\Controllers\Api\FollowupAutomaticSmsController;
use App\Http\Controllers\Api\FollowupAppointmentStatusController;
use App\Http\Controllers\Api\FollowupAutoAssignController;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\ClinicReportController;
use App\Http\Controllers\Api\DynamicReportController;
use App\Http\Controllers\Api\ReportBuilderTemplateController;
use App\Http\Controllers\Api\ReportModuleDashboardController;
use App\Http\Controllers\Api\ReportWidgetController;
use App\Http\Controllers\Api\DashboardAudienceController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\AppointmentScheduleMonthController;
use App\Http\Controllers\Api\SatisfactionController;
use App\Http\Controllers\Api\SatisfactionDocumentationController;
use App\Http\Controllers\Api\AiAssistantController;
use App\Http\Controllers\Api\AiUsageController;
use App\Http\Controllers\Api\GroupChatController;
use App\Http\Controllers\Api\LandingPageController;
use App\Http\Controllers\Api\LawyerAssistantController;
use App\Http\Controllers\Api\PodcastController;
use App\Http\Controllers\PodcastManageController;
use App\Http\Controllers\Api\PublicLandingController;




/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/
//تنظیمات
Route::get('/public/satisfaction/{token}', [SatisfactionController::class, 'show'])->middleware('throttle:60,1');
Route::post('/public/satisfaction/{token}', [SatisfactionController::class, 'submit'])->middleware('throttle:10,1');
Route::get('/public/patient-file/{token}', [PatientFileLandingController::class, 'show'])->where('token', '[A-Za-z0-9]{1,8}')->middleware('throttle:60,1');
Route::post('/public/patient-file/{token}', [PatientFileLandingController::class, 'submit'])->where('token', '[A-Za-z0-9]{1,8}')->middleware('throttle:10,1');
Route::get('/public/satisfaction/integration/swagger', [SatisfactionDocumentationController::class, 'index'])->middleware('throttle:60,1');
Route::get('/public/satisfaction/integration/openapi.json', [SatisfactionDocumentationController::class, 'spec'])->middleware('throttle:60,1');
// لندینگ عمومی (لینک کوتاه /l/{slug})
Route::get('/public/landing/{slug}', [PublicLandingController::class, 'show'])->where('slug', '[A-Za-z0-9]{3,16}')->middleware('throttle:120,1');
Route::post('/public/landing/{slug}/unlock', [PublicLandingController::class, 'unlock'])->where('slug', '[A-Za-z0-9]{3,16}')->middleware('throttle:20,1,landing-unlock');
Route::post('/public/landing/{slug}/track', [PublicLandingController::class, 'track'])->where('slug', '[A-Za-z0-9]{3,16}')->middleware('throttle:120,1,landing-track');
Route::post('/public/landing/{slug}/lead', [PublicLandingController::class, 'lead'])->where('slug', '[A-Za-z0-9]{3,16}')->middleware('throttle:6,1,landing-lead');
Route::post('/public/landing/{slug}/spin', [PublicLandingController::class, 'spin'])->where('slug', '[A-Za-z0-9]{3,16}')->middleware('throttle:6,1,landing-spin');
Route::post('/public/landing/{slug}/submit', [\App\Http\Controllers\Api\FormController::class, 'submitPublic'])->where('slug', '[A-Za-z0-9]{3,16}')->middleware('throttle:10,1,form-submit');
Route::get('/connectivity', fn () => response()->json(['online' => true]))->middleware('throttle:120,1,connectivity');
Route::get('/app-version', [\App\Http\Controllers\Api\AppVersionController::class, 'show'])->middleware('throttle:120,1,app-version');
Route::get('/public/branding', [\App\Http\Controllers\Api\PublicBrandingController::class, 'show'])->middleware('throttle:120,1,public-branding');
Route::middleware(['auth', 'tenant.subscription', \App\Http\Middleware\EnforceTenantStorageQuota::class])->group(function () {
Route::post('/app-version/report', [\App\Http\Controllers\Api\AppVersionController::class, 'report'])->middleware('throttle:30,1,app-version-report');
Route::middleware(['permission:assistant.use', \App\Http\Middleware\EnsureTenantAssistantEnabled::class])->prefix('assistant')->group(function () {
    Route::get('/settings', [AiAssistantController::class, 'settings']);
    Route::put('/settings', [AiAssistantController::class, 'updateSettings'])->middleware('permission:assistant.manage');
    Route::get('/balance', [AiUsageController::class, 'balance']);
    Route::post('/lists', [AiAssistantController::class, 'listPage'])->middleware('throttle:60,1,assistant-lists');
    Route::get('/usage/summary', [AiUsageController::class, 'summary'])->middleware('permission:assistant.usage_report');
    Route::get('/usage/grouped', [AiUsageController::class, 'grouped'])->middleware('permission:assistant.usage_report');
    Route::get('/usage/requests', [AiUsageController::class, 'requests'])->middleware('permission:assistant.usage_report');
    Route::get('/usage/options', [AiUsageController::class, 'options'])->middleware('permission:assistant.usage_report');
    Route::get('/usage/export', [AiUsageController::class, 'export'])->middleware(['permission:assistant.usage_report', 'throttle:10,1,assistant-export']);
    Route::get('/wallet/transactions', [AiUsageController::class, 'transactions'])->middleware('permission:assistant.usage_report');
    Route::get('/conversations', [AiAssistantController::class, 'conversations']);
    Route::get('/conversations/{conversation}', [AiAssistantController::class, 'show']);
    Route::delete('/conversations/{conversation}', [AiAssistantController::class, 'destroy']);
    Route::post('/messages', [AiAssistantController::class, 'message'])->middleware('throttle:20,1,assistant-messages');
    Route::post('/transcriptions', [AiAssistantController::class, 'transcribe'])->middleware('throttle:12,1,assistant-voice');
});
// چت آنلاین گروهی کلینیک: فقط برای کلینیک‌هایی که ماژول group_chat را دارند.
Route::middleware(['tenant.module:group_chat', 'permission:group_chat.view'])->prefix('group-chat')->group(function () {
    Route::get('/messages', [GroupChatController::class, 'index']);
    Route::get('/unread', [GroupChatController::class, 'unread']);
    Route::post('/read', [GroupChatController::class, 'markRead']);
    Route::post('/messages', [GroupChatController::class, 'store'])->middleware(['permission:group_chat.send', 'throttle:60,1,group-chat-send']);
    Route::patch('/messages/{message}', [GroupChatController::class, 'update'])->middleware('permission:group_chat.edit');
    Route::delete('/messages/{message}', [GroupChatController::class, 'destroy'])->middleware('permission:group_chat.delete|group_chat.moderate');
    Route::get('/messages/{message}/attachment', [GroupChatController::class, 'attachment']);
});
// وکیل‌یار: پرسش از وکیل مجموعه و درخواست مشاورهٔ تلفنی.
Route::middleware(['tenant.module:lawyer_assistant', 'permission:lawyer_assistant.use'])->prefix('lawyer-assistant')->group(function () {
    Route::get('/', [LawyerAssistantController::class, 'show']);
    Route::get('/unread', [LawyerAssistantController::class, 'unread']);
    Route::post('/read', [LawyerAssistantController::class, 'markRead']);
    Route::post('/messages', [LawyerAssistantController::class, 'storeMessage'])->middleware('throttle:20,1,lawyer-messages');
    Route::post('/consultations', [LawyerAssistantController::class, 'storeConsultation'])->middleware('throttle:6,1,lawyer-consultations');
    Route::get('/files/messages/{message}/{index}', [LawyerAssistantController::class, 'messageFile'])->whereNumber(['message', 'index']);
    Route::get('/files/receipts/{consultation}', [LawyerAssistantController::class, 'receipt'])->whereNumber('consultation');
});
// پادکست پزشکی: محتوای مشترک؛ مراکز فقط می‌شنوند و مدیریت فقط در پنل مرکزی است (routes/web.php).
Route::middleware(['tenant.module:medical_podcast', 'permission:podcast.view'])->prefix('podcast')->group(function () {
    Route::get('/episodes', [PodcastController::class, 'index']);
    Route::get('/episodes/{episode}', [PodcastController::class, 'show'])->whereNumber('episode');
    Route::post('/episodes/{episode}/listen', [PodcastController::class, 'listen'])->whereNumber('episode')->middleware('throttle:60,1');
    Route::get('/banner', [PodcastController::class, 'banner']);
    Route::get('/media/episodes/{episode}/{kind}', [PodcastController::class, 'media'])->whereNumber('episode')->whereIn('kind', ['audio', 'cover']);
    Route::get('/media/banners/{banner}/image', [PodcastController::class, 'bannerImage'])->whereNumber('banner');
});
// لندینگ‌ساز
Route::prefix('landing-pages')->group(function () {
    Route::get('/', [LandingPageController::class, 'index'])->middleware('permission:landing.view|care.view|forms.view');
    Route::post('/', [LandingPageController::class, 'store'])->middleware('permission:landing.manage|care.manage|forms.view');
    Route::post('/reorder', [LandingPageController::class, 'reorder'])->middleware('permission:landing.manage|care.manage|forms.view');
    Route::get('/form-users', [\App\Http\Controllers\Api\FormController::class, 'users'])->middleware('permission:forms.view');
    Route::get('/leads', [LandingPageController::class, 'leads'])->middleware('permission:landing.leads');
    Route::patch('/leads/{landingLead}', [LandingPageController::class, 'updateLead'])->middleware('permission:landing.leads');
    Route::delete('/leads/{landingLead}', [LandingPageController::class, 'destroyLead'])->middleware('permission:landing.manage');
    Route::get('/spins', [LandingPageController::class, 'spins'])->middleware('permission:landing.view|landing.leads');
    Route::patch('/spins/{landingWheelSpin}', [LandingPageController::class, 'redeemSpin'])->middleware('permission:landing.view|landing.leads');
    Route::get('/{landingPage}', [LandingPageController::class, 'show'])->middleware('permission:landing.view|care.view|forms.view');
    Route::put('/{landingPage}', [LandingPageController::class, 'update'])->middleware('permission:landing.manage|care.manage|forms.view');
    Route::delete('/{landingPage}', [LandingPageController::class, 'destroy'])->middleware('permission:landing.manage|care.manage|forms.view');
    Route::post('/{landingPage}/duplicate', [LandingPageController::class, 'duplicate'])->middleware('permission:landing.manage|care.manage|forms.view');
    Route::post('/{landingPage}/media', [LandingPageController::class, 'upload'])->middleware('permission:landing.manage|care.manage|forms.view');
    Route::get('/{landingPage}/access', [\App\Http\Controllers\Api\FormController::class, 'access'])->middleware('permission:forms.view');
    Route::put('/{landingPage}/access', [\App\Http\Controllers\Api\FormController::class, 'updateAccess'])->middleware('permission:forms.view');
    Route::get('/{landingPage}/responses', [\App\Http\Controllers\Api\FormController::class, 'responses'])->middleware('permission:forms.view');
    Route::delete('/{landingPage}/responses/{formResponse}', [\App\Http\Controllers\Api\FormController::class, 'destroyResponse'])->middleware('permission:forms.view');
    Route::put('/{landingPage}/offer', [LandingPageController::class, 'updateOffer'])->middleware('permission:landing.manage|care.manage|forms.view');
    Route::post('/{landingPage}/sms', [CompletionSmsController::class, 'sendPageLinks'])->middleware('permission:landing.view|care.view|forms.view');
    Route::get('/{landingPage}/stats', [LandingPageController::class, 'stats'])->middleware('permission:landing.report|care.view|forms.view');
});
// فرم داخلی: فقط با حساب کاربری و دسترسی «تکمیل» یا بالاتر (بدون نیاز به دسترسی بخش فرم‌ساز)
Route::get('/forms/fill/{slug}', [\App\Http\Controllers\Api\FormController::class, 'showInternal'])->where('slug', '[A-Za-z0-9]{3,16}');
Route::post('/forms/fill/{slug}', [\App\Http\Controllers\Api\FormController::class, 'submitInternal'])->where('slug', '[A-Za-z0-9]{3,16}')->middleware('throttle:10,1,form-fill');
Route::get('/storage/status', [StorageQuotaController::class, 'status']);
Route::get('/storage', [StorageQuotaController::class, 'show'])->middleware('permission:settings.storage.view');
Route::get('/storage/database', [StorageQuotaController::class, 'database'])->middleware('permission:settings.storage.view');
Route::post('/storage/orders', [StorageQuotaController::class, 'order'])->middleware('permission:settings.storage.edit');
Route::get('/auth/user', [AuthController::class, 'user']);
Route::put('/auth/user', [AuthController::class, 'updateUser'])->middleware('permission:profile.edit');
Route::post('/auth/user/photo', [AuthController::class, 'uploadUserPhoto'])->middleware('permission:profile.edit');
Route::delete('/auth/user/photo', [AuthController::class, 'deleteUserPhoto'])->middleware('permission:profile.edit');
Route::get('/subscription', [TenantSubscriptionController::class, 'show']);
Route::post('/subscription/renew', [TenantSubscriptionController::class, 'renew'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/store/terms', [StoreCheckoutController::class, 'terms']);
Route::get('/store/modules', [StoreCheckoutController::class, 'modules'])->middleware('permission:store.view');
Route::post('/store/checkout', [StoreCheckoutController::class, 'checkout'])->middleware('permission:store.view');
Route::get('/service-tickets', [CentralServiceTicketController::class, 'tenantIndex']);
Route::post('/service-tickets', [CentralServiceTicketController::class, 'tenantStore'])->middleware('permission:service_status.view');
Route::get('/settings', [SettingController::class, 'index']);
Route::get('/settings/patient-photos', [PatientPhotoSettingsController::class, 'show'])->middleware('permission:settings.internal.view');
Route::put('/settings/patient-photos', [PatientPhotoSettingsController::class, 'update'])->middleware('permission:settings.internal.profile.edit');
Route::put('/settings/satisfaction', [SatisfactionController::class, 'updateSettings'])->middleware('permission:settings.satisfaction.edit');
Route::put('/settings/satisfaction/integration', [SatisfactionController::class, 'updateIntegration'])->middleware('permission:settings.satisfaction.edit');
Route::get('/settings/voip', [VoipIntegrationController::class, 'show'])->middleware('permission:settings.voip.view');
Route::put('/settings/voip', [VoipIntegrationController::class, 'update'])->middleware('permission:settings.voip.edit');
Route::get('/settings/voip/recordings', [VoipIntegrationController::class, 'recordingServer'])->middleware('permission:settings.voip.view');
Route::put('/settings/voip/recordings', [VoipIntegrationController::class, 'updateRecordingServer'])->middleware('permission:settings.voip.edit');
Route::post('/settings/voip/token', [VoipIntegrationController::class, 'generate'])->middleware('permission:settings.voip.edit');
Route::put('/settings/voip/incoming-calls', [VoipIntegrationController::class, 'updateIncomingCalls'])->middleware('permission:settings.voip.edit');
Route::get('/settings/voip/incoming-calls', [VoipCallEventController::class, 'index'])->middleware('permission:settings.voip.view');
Route::get('/settings/voip/incoming-calls/users', [VoipIntegrationController::class, 'incomingCallUsers'])->middleware('permission:settings.voip.view');
Route::put('/settings/voip/incoming-calls/users/{user}', [VoipIntegrationController::class, 'updateIncomingCallUser'])->middleware('permission:settings.voip.edit');
Route::get('/voip/incoming-calls/live', [VoipCallEventController::class, 'live'])->middleware('permission:voip.incoming.view');
Route::get('/patients/{patient}/form-responses', [\App\Http\Controllers\Api\FormController::class, 'patientResponses'])->middleware('permission:patients.profile.forms');
Route::get('/patients/{patient}/satisfaction', [SatisfactionController::class, 'patientResponses'])->middleware('permission:patients.profile.satisfaction');
Route::get('/calendar/events', [CalendarController::class, 'index']);
Route::put('/calendar/overrides/{date}', [CalendarController::class, 'saveOverride'])->middleware('permission:settings.internal.schedule.edit');
Route::post('/settings/internal', [SettingController::class, 'saveInternalSettings'])->middleware('permission:settings.internal.edit');
Route::get('/settings/clinic-setup', [SettingController::class, 'clinicSetupStatus'])->middleware('permission:settings.view');
Route::post('/settings/clinic-setup/complete', [SettingController::class, 'completeClinicSetup'])->middleware('permission:settings.internal.edit');
Route::post('/settings/clinic-setup/reset', [SettingController::class, 'resetClinicSetup'])->middleware('permission:settings.internal.edit');
Route::post('/settings/clinic-schedule/disable-preview', [SettingController::class, 'previewClinicScheduleDisable'])->middleware('permission:settings.internal.schedule.view');
Route::post('/settings/report-targets', [SettingController::class, 'saveReportTargets'])->middleware('permission:settings.resources.edit');
Route::post('/settings/company-logo', [SettingController::class, 'uploadCompanyLogo'])->middleware('permission:settings.internal.company.edit');
Route::post('/settings/attendance-status', [SettingController::class, 'saveAttendanceStatus'])->middleware('permission:attendance.manage');
Route::post('/settings/users/{user}/photo', [SettingController::class, 'uploadUserPhoto'])->middleware('permission:settings.users');
Route::delete('/settings/users/{user}', [SettingController::class, 'destroyUser'])->middleware('permission:settings.users');
Route::get('/settings/no-visit-sms', [NoVisitSmsController::class, 'show'])->middleware('permission:settings.internal.birthday_sms.view');
Route::get('/settings/no-visit-sms/preview', [NoVisitSmsController::class, 'preview'])->middleware(['permission:settings.internal.birthday_sms.view', 'throttle:60,1']);
Route::put('/settings/no-visit-sms', [NoVisitSmsController::class, 'update'])->middleware(['permission:settings.internal.birthday_sms.edit', 'throttle:20,1']);
Route::post('/settings/sms', [SettingController::class, 'saveSmsSettings'])->middleware('permission:settings.sms.edit');
Route::get('/settings/sms/templates-status', [SettingController::class, 'smsTemplatesStatus'])->middleware('permission:settings.sms.view');
Route::post('/settings/sms/provision-templates', [SettingController::class, 'provisionSmsTemplates'])->middleware(['permission:settings.sms.edit', 'throttle:6,1']);
Route::post('/settings/sms/resubmit-template', [SettingController::class, 'resubmitSmsTemplate'])->middleware(['permission:settings.sms.edit', 'throttle:10,1']);
Route::post('/settings/sms/define-template', [SettingController::class, 'defineSmsTemplate'])->middleware(['permission:settings.sms.edit', 'throttle:20,1']);
Route::get('/automatic-sms-scenarios', [AutomaticSmsScenarioController::class, 'index'])->middleware('permission:automatic_sms.view');
Route::post('/automatic-sms-projects', [AutomaticSmsScenarioController::class, 'storeProject'])->middleware('permission:automatic_sms.manage');
Route::put('/automatic-sms-projects/{automaticSmsProject}', [AutomaticSmsScenarioController::class, 'updateProject'])->middleware('permission:automatic_sms.manage');
Route::delete('/automatic-sms-projects/{automaticSmsProject}', [AutomaticSmsScenarioController::class, 'destroyProject'])->middleware('permission:automatic_sms.manage');
Route::post('/automatic-sms-scenarios', [AutomaticSmsScenarioController::class, 'store'])->middleware('permission:automatic_sms.manage');
Route::put('/automatic-sms-scenarios/{automaticSmsScenario}', [AutomaticSmsScenarioController::class, 'update'])->middleware('permission:automatic_sms.manage');
Route::delete('/automatic-sms-scenarios/{automaticSmsScenario}', [AutomaticSmsScenarioController::class, 'destroy'])->middleware('permission:automatic_sms.manage');
Route::patch('/appointments/{appointment}/automatic-sms/{automaticSms}', [AppointmentAutomaticSmsController::class, 'update'])->middleware('permission:appointments.update|appointments.timeline.update');
// پیامک اتوماتیک از پیگیری فعال می‌شود و هنگام ثبت نوبت قابل خاموش کردن است.
Route::get('/followup-automatic-sms/scenarios', [FollowupAutomaticSmsController::class, 'scenarios'])->middleware('permission:followups.view');
Route::get('/followup-automatic-sms', [FollowupAutomaticSmsController::class, 'index'])->middleware('permission:followups.view');
Route::put('/followup-automatic-sms', [FollowupAutomaticSmsController::class, 'sync'])->middleware('permission:followups.columns.automatic_sms.edit');
Route::get('/followup-automatic-sms/person', [FollowupAutomaticSmsController::class, 'person'])->middleware('permission:followups.view|appointments.view');
Route::patch('/followup-automatic-sms/enrollments/{enrollmentKey}', [FollowupAutomaticSmsController::class, 'toggle'])->middleware('permission:followups.columns.automatic_sms.edit|appointments.create|appointments.update|appointments.timeline.create|appointments.timeline.update');
// وضعیت «انجام کار» نوبت‌هایی که از ستون «ثبت نوبت» پیگیری گرفته شده‌اند.
// تقسیم خودکار شماره‌های paste‌شده بین مشاوران.
Route::get('/followups/board/counts', [FollowupBoardController::class, 'counts'])->middleware('permission:followups.view');
Route::post('/followups/board/booked', [FollowupBoardController::class, 'booked'])->middleware('permission:followups.view');
Route::get('/followups/board/history', [FollowupBoardController::class, 'history'])->middleware('permission:followups.view');
Route::get('/followups/board/recordings', [FollowupBoardController::class, 'recordings'])->middleware(['tenant.module:voip', 'permission:followups.recordings']);
Route::get('/followups/recordings/{recording}/audio', [FollowupBoardController::class, 'recordingAudio'])->whereNumber('recording')->middleware(['tenant.module:voip', 'permission:followups.recordings']);
Route::get('/followups/board/{view}', [FollowupBoardController::class, 'index'])->whereIn('view', ['centers', 'missed'])->middleware('permission:followups.view');
Route::post('/followups/board/{view}/sync', [FollowupBoardController::class, 'sync'])->whereIn('view', ['centers', 'missed'])->middleware('permission:followups.view');
Route::post('/followups/board/{view}/distribute', [FollowupBoardController::class, 'distribute'])->whereIn('view', ['centers', 'missed'])->middleware('permission:followups.auto_assign');
Route::get('/followups/auto-assign', [FollowupAutoAssignController::class, 'show'])->middleware('permission:followups.view');
Route::put('/followups/auto-assign', [FollowupAutoAssignController::class, 'update'])->middleware('permission:followups.auto_assign');
Route::post('/followups/appointment-statuses', [FollowupAppointmentStatusController::class, 'index'])->middleware('permission:followups.view');
Route::post('/sms/completion', [CompletionSmsController::class, 'send'])->middleware('permission:appointments.sms');
Route::post('/sms/payment-link', [CompletionSmsController::class, 'sendPaymentLink'])->middleware('permission:appointments.columns.payment_link.edit|appointments.sms');
Route::post('/sms/appointment', [CompletionSmsController::class, 'sendAppointment'])->middleware('permission:appointments.sms|followups.sms');
// فرم/لندینگ‌هایی که برای ارسال از نوبت‌دهی و پیگیری تنظیم شده‌اند
Route::get('/page-offers', [CompletionSmsController::class, 'pageOffers'])->middleware('permission:appointments.sms|followups.view');
Route::post('/page-offers/{landingPage}/send', [CompletionSmsController::class, 'sendPageOffer'])->middleware('permission:appointments.sms|followups.view');
Route::post('/sms/patient-file-landing', [CompletionSmsController::class, 'sendPatientFileLanding'])->middleware('permission:appointments.sms');
Route::post('/patient-file-landing/link', [CompletionSmsController::class, 'patientFileLandingLink'])->middleware('permission:appointments.sms');
Route::get('/sms/landing-options', [CompletionSmsController::class, 'landingOptions'])->middleware('permission:followups.sms|followups.columns.landing_sms.edit|followups.view|landing.view|appointments.sms');
Route::post('/sms/landing', [CompletionSmsController::class, 'sendLanding'])->middleware('permission:followups.sms|followups.columns.landing_sms.edit|appointments.sms');
Route::post('/settings/access', [SettingController::class, 'saveAccessSettings'])->middleware('permission:settings.internal.edit');
Route::get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('permission:activity_logs.view');
Route::post('/report-builder/reports', [DynamicReportController::class, 'store'])->middleware('permission:reports.builder.view');
Route::get('/report-builder/options', [DynamicReportController::class, 'options'])->middleware('permission:reports.builder.view');
Route::get('/report-builder/reports/{dynamicReport}', [DynamicReportController::class, 'show'])->middleware('permission:reports.builder.view');
Route::get('/report-builder/reports/{dynamicReport}/rows', [DynamicReportController::class, 'rows'])->middleware('permission:reports.builder.view');
Route::get('/report-builder/reports/{dynamicReport}/export', [DynamicReportController::class, 'export'])->middleware('permission:reports.export');
Route::get('/report-builder/templates', [ReportBuilderTemplateController::class, 'index'])->middleware('permission:reports.builder.view');
Route::post('/report-builder/templates', [ReportBuilderTemplateController::class, 'store'])->middleware('permission:reports.builder.create');
Route::post('/report-builder/templates/migrate', [ReportBuilderTemplateController::class, 'migrate'])->middleware('permission:reports.builder.create');
Route::put('/report-builder/templates/{reportBuilderTemplate}', [ReportBuilderTemplateController::class, 'update'])->middleware('permission:reports.builder.create');
Route::delete('/report-builder/templates/{reportBuilderTemplate}', [ReportBuilderTemplateController::class, 'destroy'])->middleware('permission:reports.builder.create');

// نقش‌ها و دسترسی‌ها
Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view');
Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.manage');
Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.manage');
Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.manage');


//کیف پول 
Route::post('/patients/{id}/wallet/deposit', [PatientController::class, 'depositWallet'])->middleware('permission:patients.wallet');
Route::post('/patients/{id}/wallet/withdraw', [PatientController::class, 'withdrawWallet'])->middleware('permission:patients.wallet');
Route::get('/patients/{patient}/wallet/transactions', [PatientController::class, 'walletTransactions'])->middleware('permission:patients.wallet.view|appointments.columns.amount.view');
Route::post('/appointments/{appointment}/settle-debt-with-wallet', [AppointmentController::class, 'settleDebtWithWallet'])->middleware('permission:patients.wallet|appointments.columns.amount.edit');
Route::delete('/patients/{patient}/wallet/deposits/{transaction}', [PatientController::class, 'deleteBookingDeposit'])->middleware('permission:patients.wallet');
Route::delete('/patients/{patient}/wallet/referral-rewards/{transaction}', [PatientController::class, 'deleteReferralReward'])->middleware('permission:patients.wallet');
Route::delete('/patients/{patient}/wallet/transactions/{transaction}', [PatientController::class, 'deleteWalletDeposit'])->middleware('permission:patients.wallet');

// بیماران
Route::get('/patients/next-file-number', [PatientController::class, 'nextFileNumber'])->middleware('permission:patients.create');
Route::post('/patients/repair-file-number-sequence', [PatientController::class, 'repairFileNumberSequence'])->middleware('permission:patients.update');
Route::get('/patients/check-duplicate', [PatientController::class, 'checkDuplicate'])->middleware('permission:patients.create');
Route::post('/patients/import/analyze', [PatientImportController::class, 'analyze'])->middleware('permission:patients.create');
Route::post('/patients/import/validate', [PatientImportController::class, 'validateMapping'])->middleware('permission:patients.create');
Route::post('/patients/import/execute', [PatientImportController::class, 'execute'])->middleware('permission:patients.create');
Route::post('/patients', [PatientController::class, 'store'])->middleware('permission:patients.create');
Route::get('/patients/find-by-phone/{phone}', [PatientController::class, 'findByPhone']);
Route::get('/patients/upcoming-birthdays', [PatientController::class, 'upcomingBirthdays'])->middleware('permission:patients.view');
Route::get('/patients/search', [PatientController::class, 'search'])->middleware('permission:patients.search|appointments.create|appointments.timeline.create|followups.update|beauty.view|photos.view');
Route::put('/patients/{id}', [PatientController::class, 'update'])->middleware('permission:patients.update');
Route::delete('/patients/{patient}', [PatientController::class, 'destroy'])->middleware('permission:patients.delete');
Route::patch('/patients/{patient}/customer-level', [PatientController::class, 'updateCustomerLevel'])->middleware('permission:patients.update');
Route::post('/patients/{patient}/profile-photo', [PatientController::class, 'uploadProfilePhoto'])->middleware('permission:patients.update|patients.create');
Route::get('/patients/{patient}/media', [PatientMediaController::class, 'index'])->middleware('permission:patients.profile.photos.view|photos.view|beauty.records.view');
Route::post('/patients/{patient}/media/folders', [PatientMediaController::class, 'storeFolder'])->middleware('permission:patients.profile.photos.edit');
Route::get('/patients/{patient}/media/folders/{folder}/summary', [PatientMediaController::class, 'folderSummary'])->middleware('permission:patients.profile.photos.view|photos.view');
Route::delete('/patients/{patient}/media/folders/{folder}', [PatientMediaController::class, 'destroyFolder'])->middleware('permission:patients.profile.photos.edit');
Route::post('/patients/{patient}/media/files', [PatientMediaController::class, 'storeFiles'])->middleware('permission:patients.profile.photos.edit|beauty.manage');
Route::get('/patients/{patient}/media/files/{media}/download', [PatientMediaController::class, 'download'])->middleware('permission:photos.download|patients.profile.photos.edit');
Route::patch('/patients/{patient}/media/files/{media}', [PatientMediaController::class, 'update'])->middleware('permission:patients.profile.photos.edit');
Route::post('/patients/{patient}/media/files/{media}', [PatientMediaController::class, 'update'])->middleware('permission:patients.profile.photos.edit');
Route::delete('/patients/{patient}/media/files/{media}', [PatientMediaController::class, 'destroy'])->middleware('permission:patients.profile.photos.edit');
Route::get('/photo-comparisons', [PhotoComparisonController::class, 'index'])->middleware('permission:photos.view');
Route::get('/beauty/context', [BeautyAnnotationController::class, 'context'])->middleware('permission:beauty.view|patients.profile.beauty');
Route::get('/beauty/problems', [BeautyAnnotationController::class, 'problems'])->middleware('permission:beauty.view|patients.profile.beauty');
Route::post('/beauty/problems', [BeautyAnnotationController::class, 'saveProblems'])->middleware('permission:beauty.manage');
Route::get('/beauty/annotations/overdue', [BeautyAnnotationController::class, 'overdue'])->middleware('permission:beauty.view|leads.view');
Route::get('/beauty/annotations', [BeautyAnnotationController::class, 'index'])->middleware('permission:beauty.records.view');
Route::get('/patients/{patient}/beauty', [BeautyAnnotationController::class, 'show'])->middleware('permission:beauty.records.view|patients.profile.beauty');
Route::post('/patients/{patient}/beauty/annotations', [BeautyAnnotationController::class, 'store'])->middleware('permission:beauty.manage|beauty.create');
Route::patch('/patients/{patient}/beauty/annotations/{annotation}', [BeautyAnnotationController::class, 'update'])->middleware('permission:beauty.manage');
Route::delete('/patients/{patient}/beauty/annotations/{annotation}', [BeautyAnnotationController::class, 'destroy'])->middleware('permission:beauty.manage');

// خدمات
Route::post('/services', [ServiceController::class, 'store']);
Route::get('/appointments/patient-history', [AppointmentController::class, 'patientHistory'])->middleware('permission:patients.profile.services|appointments.view');

// منابع انسانی
Route::get('/doctors', [HumanResourceController::class, 'getDoctors'])->middleware('permission:resources.view|appointments.view|attendance.view');
Route::post('/doctors', [HumanResourceController::class, 'saveDoctors'])->middleware('permission:resources.doctors');
Route::post('/doctors/{doctor}/photo', [HumanResourceController::class, 'uploadDoctorPhoto'])->middleware('permission:resources.doctors');

Route::get('/staff', [HumanResourceController::class, 'getStaff']);
Route::post('/staff', [HumanResourceController::class, 'saveStaff'])->middleware('permission:resources.staff');
Route::post('/staff/{staff}/photo', [HumanResourceController::class, 'uploadStaffPhoto'])->middleware('permission:resources.staff');
Route::get('/attendance/months', [AttendanceMonthController::class, 'index'])->middleware('permission:attendance.view|attendance.manage');
Route::post('/attendance/months', [AttendanceMonthController::class, 'store'])->middleware('permission:attendance.view|attendance.manage');
Route::patch('/attendance/months/{attendanceMonth}', [AttendanceMonthController::class, 'update'])->middleware('permission:attendance.view|attendance.manage');
Route::delete('/attendance/months/{attendanceMonth}', [AttendanceMonthController::class, 'destroy'])->middleware('permission:attendance.manage');
Route::get('/tickets', [TicketController::class, 'index'])->middleware('permission:tickets.view');
Route::post('/tickets', [TicketController::class, 'store'])->middleware('permission:tickets.create');
Route::match(['put', 'patch'], '/tickets/{ticket}', [TicketController::class, 'update'])->middleware('permission:tickets.update|tickets.close');
Route::delete('/tickets/{ticket}', [TicketController::class, 'destroy'])->middleware('permission:tickets.delete');
// سرنخ‌های صفحهٔ اول (iframe): همه یا فقط موارد مربوط به خود کاربر.
Route::get('/leads/feed', \App\Http\Controllers\Api\LeadsFeedController::class)->middleware(['tenant.module:leads', 'permission:leads.view']);
Route::get('/personal-report', [PersonalReportController::class, 'show'])->middleware(['tenant.module:payroll', 'permission:personal_report.view']);
Route::middleware('tenant.module:payroll')->group(function () {
Route::get('/employee-portal/leaves', [EmployeePortalController::class, 'leaves']);
Route::post('/employee-portal/leaves', [EmployeePortalController::class, 'storeLeave']);
Route::patch('/employee-portal/leaves/{leave}/cancel', [EmployeePortalController::class, 'cancelLeave']);
Route::patch('/employee-portal/leaves/{leave}/review', [EmployeePortalController::class, 'reviewLeave']);
Route::get('/employee-portal/advances', [EmployeePortalController::class, 'advances']);
Route::post('/employee-portal/advances', [EmployeePortalController::class, 'storeAdvance']);
Route::patch('/employee-portal/advances/{advance}/cancel', [EmployeePortalController::class, 'cancelAdvance']);
Route::patch('/employee-portal/advances/{advance}/review', [EmployeePortalController::class, 'reviewAdvance']);
Route::get('/employee-portal/adjustments', [EmployeePortalController::class, 'adjustments']);
Route::post('/employee-portal/adjustments', [EmployeePortalController::class, 'storeAdjustment']);
Route::patch('/employee-portal/adjustments/{adjustment}', [EmployeePortalController::class, 'updateAdjustment']);
Route::delete('/employee-portal/adjustments/{adjustment}', [EmployeePortalController::class, 'destroyAdjustment']);
Route::get('/employee-portal/messages', [EmployeePortalController::class, 'messages']);
Route::post('/employee-portal/messages', [EmployeePortalController::class, 'storeMessage']);
Route::get('/employee-portal/notifications', [EmployeePortalController::class, 'notifications']);
Route::patch('/employee-portal/notifications/read-all', [EmployeePortalController::class, 'readAllNotifications']);
Route::patch('/employee-portal/notifications/{notification}/read', [EmployeePortalController::class, 'readNotification']);
Route::get('/employee-portal/report-columns', [EmployeePortalController::class, 'columnOptions']);
Route::put('/employee-portal/report-columns', [EmployeePortalController::class, 'saveColumns']);
});
Route::get('/clinic-report/cancellation-rate', [ClinicReportController::class, 'cancellationRate'])->middleware('permission:reports.dashboard.view');
Route::get('/clinic-report/expenses', [ClinicReportController::class, 'expenses'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/dashboard', [ClinicReportController::class, 'dashboard'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/customer-segments', [ReportWidgetController::class, 'customerSegments'])->middleware(['report.module:customer_segmentation', 'permission:reports.dashboard.view']);
Route::post('/reports/widgets/customer-segments/calculate', [ReportWidgetController::class, 'calculateCustomerSegments'])->middleware(['report.module:customer_segmentation', 'permission:reports.dashboard.view']);
Route::get('/reports/widgets/dashboard-summary', [ReportWidgetController::class, 'dashboardSummary'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/dashboard-summary/calculate', [ReportWidgetController::class, 'calculateDashboardSummary'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/customer-overview', [ReportWidgetController::class, 'customerOverview'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/customer-overview/calculate', [ReportWidgetController::class, 'calculateCustomerOverview'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/staff-income/roster', [ReportWidgetController::class, 'staffIncomeRoster'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/staff-income', [ReportWidgetController::class, 'staffIncome'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/staff-income/calculate', [ReportWidgetController::class, 'calculateStaffIncome'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/advertising-roi', [ReportWidgetController::class, 'advertisingRoi'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/advertising-roi/calculate', [ReportWidgetController::class, 'calculateAdvertisingRoi'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/loyalty', [ReportWidgetController::class, 'loyalty'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/loyalty/calculate', [ReportWidgetController::class, 'calculateLoyalty'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/cancellation-rate', [ReportWidgetController::class, 'cancellationRate'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/cancellation-rate/calculate', [ReportWidgetController::class, 'calculateCancellationRate'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/photo-analysis', [ReportWidgetController::class, 'photoAnalysis'])->middleware(['report.module:gallery', 'permission:reports.dashboard.view']);
Route::post('/reports/widgets/photo-analysis/calculate', [ReportWidgetController::class, 'calculatePhotoAnalysis'])->middleware(['report.module:gallery', 'permission:reports.dashboard.view']);
Route::get('/reports/widgets/expenses', [ReportWidgetController::class, 'expenses'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/expenses/calculate', [ReportWidgetController::class, 'calculateExpenses'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/customer-acquisition', [ReportWidgetController::class, 'customerAcquisition'])->middleware(['report.module:followups', 'permission:reports.dashboard.view']);
Route::post('/reports/widgets/customer-acquisition/calculate', [ReportWidgetController::class, 'calculateCustomerAcquisition'])->middleware(['report.module:followups', 'permission:reports.dashboard.view']);
Route::get('/reports/widgets/campaign-performance', [ReportWidgetController::class, 'campaignPerformance'])->middleware(['report.module:followups', 'permission:reports.dashboard.view']);
Route::post('/reports/widgets/campaign-performance/calculate', [ReportWidgetController::class, 'calculateCampaignPerformance'])->middleware(['report.module:followups', 'permission:reports.dashboard.view']);
Route::get('/reports/widgets/advertising-channels', [ReportWidgetController::class, 'advertisingChannels'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/advertising-channels/calculate', [ReportWidgetController::class, 'calculateAdvertisingChannels'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/doctor-performance', [ReportWidgetController::class, 'doctorPerformance'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/doctor-performance/calculate', [ReportWidgetController::class, 'calculateDoctorPerformance'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/age-statistics', [ReportWidgetController::class, 'ageStatistics'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/age-statistics/calculate', [ReportWidgetController::class, 'calculateAgeStatistics'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/city-statistics', [ReportWidgetController::class, 'cityStatistics'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/city-statistics/calculate', [ReportWidgetController::class, 'calculateCityStatistics'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/top-services', [ReportWidgetController::class, 'topServices'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/top-services/calculate', [ReportWidgetController::class, 'calculateTopServices'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/staff-appointments', [ReportWidgetController::class, 'staffAppointments'])->middleware('permission:reports.dashboard.view');
Route::post('/reports/widgets/staff-appointments/calculate', [ReportWidgetController::class, 'calculateStaffAppointments'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/widgets/satisfaction', [ReportWidgetController::class, 'satisfaction'])->middleware(['report.module:satisfaction', 'permission:reports.dashboard.view']);
Route::post('/reports/widgets/satisfaction/calculate', [ReportWidgetController::class, 'calculateSatisfaction'])->middleware(['report.module:satisfaction', 'permission:reports.dashboard.view']);
Route::get('/reports/widgets/satisfaction/responses', [ReportWidgetController::class, 'satisfactionParticipants'])->middleware(['report.module:satisfaction', 'permission:reports.dashboard.view']);
Route::get('/reports/widgets/satisfaction/responses/{response}', [ReportWidgetController::class, 'satisfactionParticipant'])->middleware(['report.module:satisfaction', 'permission:reports.dashboard.view']);
Route::get('/reports/widgets/lead-reasons', [ReportWidgetController::class, 'leadReasons'])->middleware(['report.module:followups', 'permission:reports.dashboard.view']);
Route::post('/reports/widgets/lead-reasons/calculate', [ReportWidgetController::class, 'calculateLeadReasons'])->middleware(['report.module:followups', 'permission:reports.dashboard.view']);
// داشبوردهای وابسته به ماژول: بدون ماژول فعال یا مجوز گزارش همان بخش، داده‌ای برنمی‌گردد.
Route::get('/reports/modules/tasks', [ReportModuleDashboardController::class, 'tasks'])->middleware(['tenant.module:staff_tasks', 'permission:reports.dashboard.view', 'permission:staff_tasks.report']);
Route::get('/reports/modules/landings', [ReportModuleDashboardController::class, 'landings'])->middleware(['tenant.module:service_landing', 'permission:reports.dashboard.view', 'permission:landing.report']);
Route::get('/reports/dashboards/{dashboard}/customers', [DashboardAudienceController::class, 'index'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/dashboards/{dashboard}/customers/export', [DashboardAudienceController::class, 'exportGroup'])->middleware(['permission:reports.dashboard.view', 'permission:reports.dashboard.export']);
Route::get('/reports/dashboards/{dashboard}/export', [DashboardAudienceController::class, 'export'])->middleware(['permission:reports.dashboard.view', 'permission:reports.dashboard.export']);
Route::get('/reports/drilldown/{metric}', [ClinicReportController::class, 'drilldown'])->middleware('permission:reports.dashboard.view');
Route::get('/reports/export', [ClinicReportController::class, 'export'])->middleware('permission:reports.export');
Route::get('/expenses/{expense}/attachment', [ExpenseController::class, 'attachment'])->middleware('permission:bills.view');
Route::apiResource('expenses', ExpenseController::class)->middleware('permission:bills.view');
Route::post('/campaigns/general', [CampaignController::class, 'general'])->middleware('permission:followups.view');
Route::get('/campaigns/subsections', [CampaignController::class, 'subsections'])->middleware('permission:followups.view');
Route::post('/campaigns/banners', [CampaignController::class, 'uploadBanner'])->middleware('permission:followups.campaigns|followups.campaigns.edit');
Route::get('/followups/alerts', [CampaignController::class, 'alerts'])->middleware('permission:followups.view');
Route::get('/followups/customers', [CampaignController::class, 'customers'])->middleware('permission:followups.filters');
Route::get('/campaigns/{campaign}/leads', [CampaignController::class, 'leads'])->middleware('permission:followups.view');
Route::post('/campaigns/{campaign}/leads/sync', [CampaignController::class, 'syncLeads'])->middleware('permission:followups.view');
Route::apiResource('campaigns', CampaignController::class)->middleware('permission:followups.view');
Route::get('/payroll/resources', [PayrollReportController::class, 'resources'])->middleware(['tenant.module:payroll', 'permission:payroll.view']);
Route::get('/payroll/report', [PayrollReportController::class, 'show'])->middleware(['tenant.module:payroll', 'permission:payroll.view']);
Route::patch('/payroll/lines/{line}', [PayrollReportController::class, 'updateLine'])->middleware(['tenant.module:payroll', 'permission:payroll.view']);
Route::post('/payroll/lines/{line}/restore', [PayrollReportController::class, 'restoreLine'])->middleware(['tenant.module:payroll', 'permission:payroll.view']);
Route::delete('/payroll/lines/{line}', [PayrollReportController::class, 'destroyLine'])->middleware(['tenant.module:payroll', 'permission:payroll.view']);

Route::get('/staff-tasks/bootstrap', [StaffTaskController::class, 'bootstrap'])->middleware('permission:staff_tasks.view');
Route::get('/staff-tasks/report', [StaffTaskController::class, 'report'])->middleware('permission:staff_tasks.report');
Route::post('/staff-tasks/run-expiry', [StaffTaskController::class, 'runExpiry'])->middleware('permission:staff_tasks.settings');
Route::get('/staff-tasks/statuses', [StaffTaskController::class, 'statuses'])->middleware('permission:staff_tasks.view');
Route::post('/staff-tasks/statuses', [StaffTaskController::class, 'storeStatus'])->middleware('permission:staff_tasks.settings');
Route::patch('/staff-tasks/statuses/{status}', [StaffTaskController::class, 'updateStatusDefinition'])->middleware('permission:staff_tasks.settings');
Route::delete('/staff-tasks/statuses/{status}', [StaffTaskController::class, 'destroyStatus'])->middleware('permission:staff_tasks.settings');
Route::patch('/staff-tasks/settings', [StaffTaskController::class, 'updateSettings'])->middleware('permission:staff_tasks.settings');
Route::get('/staff-tasks', [StaffTaskController::class, 'index'])->middleware('permission:staff_tasks.view');
Route::post('/staff-tasks', [StaffTaskController::class, 'store'])->middleware('permission:staff_tasks.manage');
Route::get('/staff-tasks/{staffTask}', [StaffTaskController::class, 'show'])->middleware('permission:staff_tasks.view');
Route::post('/staff-tasks/{staffTask}', [StaffTaskController::class, 'update'])->middleware('permission:staff_tasks.view'); // multipart-friendly update
Route::patch('/staff-tasks/{staffTask}', [StaffTaskController::class, 'update'])->middleware('permission:staff_tasks.view');
Route::patch('/staff-tasks/{staffTask}/status', [StaffTaskController::class, 'updateStatus'])->middleware('permission:staff_tasks.view');
Route::delete('/staff-tasks/{staffTask}', [StaffTaskController::class, 'destroy'])->middleware('permission:staff_tasks.delete');
Route::delete('/staff-tasks/{staffTask}/image', [StaffTaskController::class, 'destroyImage'])->middleware('permission:staff_tasks.view');
Route::post('/staff-tasks/{staffTask}/voices', [StaffTaskController::class, 'addVoice'])->middleware('permission:staff_tasks.view');
Route::delete('/staff-tasks/{staffTask}/voices/{voice}', [StaffTaskController::class, 'destroyVoice'])->middleware('permission:staff_tasks.view');
Route::delete('/staff-tasks/{staffTask}/attachments/{attachment}', [StaffTaskController::class, 'destroyAttachment'])->middleware('permission:staff_tasks.view');
Route::get('/payment-options', [HumanResourceController::class, 'getPaymentOptions']);
Route::post('/payment-options', [HumanResourceController::class, 'savePaymentOptions'])->middleware('permission:settings.payment.edit');
Route::get('/service-tags', [HumanResourceController::class, 'getServiceTags'])->middleware('permission:resources.view|inventory.view|appointments.view|followups.view');
Route::post('/service-tags', [HumanResourceController::class, 'saveServiceTags'])->middleware('permission:resources.view|inventory.update');

// نوبت‌دهی
Route::get('/appointments', [AppointmentController::class, 'getAppointments'])->middleware('permission:appointments.view');
Route::get('/appointments/waiting-slot', [AppointmentController::class, 'waitingSlot'])->middleware('permission:followups.view|appointments.view');
Route::get('/appointment-schedule-months', [AppointmentScheduleMonthController::class, 'index'])->middleware('permission:appointments.view');
Route::post('/appointment-schedule-months', [AppointmentScheduleMonthController::class, 'store'])->middleware('permission:appointments.create|appointments.update');
Route::delete('/appointment-schedule-months/{month}', [AppointmentScheduleMonthController::class, 'destroy'])->middleware('permission:appointments.update');
Route::get('/appointments/hidden-days', [AppointmentController::class, 'hiddenDays'])->middleware('permission:appointments.view');
Route::get('/appointments/extra-days', [AppointmentController::class, 'extraDays'])->middleware('permission:appointments.view');
Route::post('/appointments/extra-days', [AppointmentController::class, 'addExtraDay'])->middleware('permission:appointments.create|appointments.update');
Route::get('/appointments/balance-audits', [AppointmentController::class, 'balanceAudits'])->middleware('permission:reports.financial');
Route::get('/appointments/{appointment}/financial-context', [AppointmentController::class, 'financialContext'])->middleware('permission:appointments.columns.amount.view');
Route::post('/appointments/{appointment}/financial-checkout', [AppointmentController::class, 'financialCheckout'])->middleware('permission:appointments.columns.amount.edit');
Route::delete('/appointments/{appointment}/financial-payments/{transaction}', [AppointmentController::class, 'deleteFinancialPayment'])->middleware('permission:appointments.columns.amount.edit');
Route::post('/appointments/{appointment}/settle-previous-debt', [AppointmentController::class, 'settlePreviousDebt'])->middleware('permission:appointments.columns.amount.edit');
Route::post('/patients/{patient}/debt-payment', [AppointmentController::class, 'payPatientDebt'])->middleware('permission:appointments.columns.amount.edit|patients.wallet');
Route::post('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])->middleware('permission:appointments.update|appointments.timeline.update');
Route::post('/appointments/{appointment}/extend', [AppointmentController::class, 'extend'])->middleware('permission:appointments.update|appointments.timeline.update');
Route::patch('/appointments/{appointment}/photo-status', [AppointmentController::class, 'markPhotoTaken'])->middleware('permission:appointments.columns.photo_status.edit');
Route::post('/appointments/row', [AppointmentController::class, 'saveRow'])->middleware('permission:appointments.create|appointments.update|appointments.timeline.create|appointments.timeline.update');
Route::post('/appointments', [AppointmentController::class, 'saveAppointments'])->middleware('permission:appointments.create|appointments.update|appointments.timeline.create|appointments.timeline.update');
Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])->middleware('permission:appointments.view')->whereNumber('appointment');
Route::get('/appointments/{appointment}/delete-preview', [AppointmentController::class, 'deletePreview'])->middleware('permission:appointments.delete');
Route::delete('/appointments/{appointment}', [AppointmentController::class, 'destroy'])->middleware('permission:appointments.delete');
Route::post('/appointments/single', [AppointmentController::class, 'storeSingle'])->middleware('permission:appointments.create|appointments.update|appointments.timeline.create|appointments.timeline.update');
Route::post('/appointments/hide-day', [AppointmentController::class, 'hideDay'])->middleware('permission:appointments.create|appointments.update');
Route::post('/appointments/restore-day', [AppointmentController::class, 'restoreDay'])->middleware('permission:appointments.create|appointments.update');
Route::get('/appointment-notes/unread-count', [AppointmentNoteController::class, 'unreadCount'])->middleware('permission:appointments.notes.view');
Route::get('/appointment-notes', [AppointmentNoteController::class, 'index'])->middleware('permission:appointments.notes.view');
Route::post('/appointment-notes', [AppointmentNoteController::class, 'store'])->middleware('permission:appointments.notes.write');
Route::delete('/appointment-notes/{message}', [AppointmentNoteController::class, 'destroy'])->middleware('permission:appointments.notes.write');
Route::get('/appointment-day-notes', [AppointmentDayNoteController::class, 'show'])->middleware('permission:appointments.day_report');
Route::put('/appointment-day-notes', [AppointmentDayNoteController::class, 'upsert'])->middleware('permission:appointments.day_report');

Route::get('/patient-prescriptions', [PatientPrescriptionController::class, 'index'])->middleware('permission:patients.profile.prescriptions.view');
Route::post('/patient-prescriptions', [PatientPrescriptionController::class, 'store'])->middleware('permission:patients.profile.prescriptions.edit');
Route::post('/patient-prescriptions/item-sms', [CompletionSmsController::class, 'sendPrescriptionItem'])->middleware(['permission:patients.profile.prescriptions.edit|appointments.sms', 'throttle:30,1']);
Route::patch('/patient-prescriptions/{prescription}', [PatientPrescriptionController::class, 'update'])->middleware('permission:patients.profile.prescriptions.edit');
Route::delete('/patient-prescriptions/{prescription}', [PatientPrescriptionController::class, 'destroy'])->middleware('permission:patients.profile.prescriptions.edit');

// انبار
Route::get('/inventory', [InventoryController::class, 'index'])->middleware('permission:inventory.view|appointments.view');
Route::get('/inventory/context', [InventoryController::class, 'context'])->middleware('permission:inventory.view|appointments.view|resources.view');
Route::post('/inventory/addons', [InventoryController::class, 'storeAddonDefinitions'])->middleware('permission:inventory.create|inventory.update');
Route::post('/inventory', [InventoryController::class, 'store'])->middleware('permission:inventory.create|inventory.update');
Route::delete('/inventory/commissions', [InventoryController::class, 'destroyCommission'])->middleware('permission:inventory.item_commission.edit|inventory.section_commission.edit');
Route::post('/inventory/sections/{section}/bulk-price-increase', [InventoryController::class, 'bulkPriceIncrease'])->whereNumber('section')->middleware('permission:inventory.price.edit|inventory.cost.edit');
Route::get('/inventory/sections/{section}/bulk-price-increases', [InventoryController::class, 'bulkPriceIncreases'])->whereNumber('section')->middleware('permission:inventory.view');
Route::post('/inventory/{inventory}/duplicate', [InventoryController::class, 'duplicate'])->middleware('permission:inventory.create|inventory.update');
Route::post('/inventory/adjust-stock', [InventoryController::class, 'adjustStock'])->middleware('permission:inventory.stock.edit');
Route::get('/inventory/{inventory}/movements', [InventoryController::class, 'movements'])->middleware('permission:inventory.view');
Route::get('/inventory/{inventory}/booking-settings', [InventoryBookingController::class, 'show'])->middleware('permission:inventory.view|appointments.view');
Route::put('/inventory/{inventory}/booking-settings', [InventoryBookingController::class, 'update'])->middleware('permission:inventory.booking.edit');
Route::get('/inventory/{inventory}/booking-settings/effective', [InventoryBookingController::class, 'effective'])->middleware('permission:inventory.view|appointments.view');
Route::get('/service-followups', [ServiceFollowupController::class, 'index'])->middleware('permission:followups.view');
Route::post('/appointments/{appointment}/followups', [ServiceFollowupController::class, 'scheduleFromAppointment'])->middleware('permission:appointments.update|followups.view');
Route::patch('/service-followups/{serviceFollowup}', [ServiceFollowupController::class, 'update'])->middleware('permission:followups.view');

// تماس‌ها (FlwUp)
Route::get('/contacts', [ContactController::class, 'index']);
Route::post('/contacts', [ContactController::class, 'store']);

// کانال‌ها
Route::get('/channels', [ChannelController::class, 'index']);
Route::post('/channels', [ChannelController::class, 'store']);
Route::post('/channels/{channel}/icon', [ChannelController::class, 'uploadIcon']);
Route::delete('/channels/{id}', [ChannelController::class, 'destroy']);

// مطب‌ها
Route::get('/offices', [OfficeController::class, 'index'])->middleware('permission:resources.view|appointments.view|resources.offices');
Route::post('/offices', [OfficeController::class, 'store'])->middleware('permission:resources.offices');
Route::delete('/offices/{id}', [OfficeController::class, 'destroy'])->middleware('permission:resources.offices');
});
