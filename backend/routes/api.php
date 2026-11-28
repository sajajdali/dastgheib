<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Controllers
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\ContactController;
use App\Http\Controllers\Api\PatientController;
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
use App\Http\Controllers\Api\SettingController;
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
use App\Http\Controllers\Api\ReportWidgetController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\AppointmentScheduleMonthController;
use App\Http\Controllers\Api\SatisfactionController;
use App\Http\Controllers\Api\SatisfactionDocumentationController;
use App\Http\Controllers\Api\AiAssistantController;
use App\Http\Controllers\Api\AiUsageController;
use App\Http\Controllers\Api\GroupChatController;




/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/
//تنظیمات
Route::get('/public/satisfaction/{token}', [SatisfactionController::class, 'show'])->middleware('throttle:60,1');
Route::post('/public/satisfaction/{token}', [SatisfactionController::class, 'submit'])->middleware('throttle:10,1');
Route::get('/public/satisfaction/integration/swagger', [SatisfactionDocumentationController::class, 'index'])->middleware('throttle:60,1');
Route::get('/public/satisfaction/integration/openapi.json', [SatisfactionDocumentationController::class, 'spec'])->middleware('throttle:60,1');
Route::get('/connectivity', fn () => response()->json(['online' => true]))->middleware('throttle:120,1,connectivity');
Route::middleware(['auth', 'tenant.subscription', \App\Http\Middleware\EnforceTenantStorageQuota::class])->group(function () {
Route::middleware(['permission:assistant.use', \App\Http\Middleware\EnsureTenantAssistantEnabled::class])->prefix('assistant')->group(function () {
    Route::get('/settings', [AiAssistantController::class, 'settings']);
    Route::put('/settings', [AiAssistantController::class, 'updateSettings'])->middleware('permission:assistant.manage');
    Route::get('/balance', [AiUsageController::class, 'balance']);
    Route::post('/lists', [AiAssistantController::class, 'listPage'])->middleware('throttle:60,1,assistant-lists');
    Route::get('/usage/summary', [AiUsageController::class, 'summary']);
    Route::get('/usage/grouped', [AiUsageController::class, 'grouped']);
    Route::get('/usage/requests', [AiUsageController::class, 'requests']);
    Route::get('/usage/options', [AiUsageController::class, 'options']);
    Route::get('/usage/export', [AiUsageController::class, 'export'])->middleware('throttle:10,1,assistant-export');
    Route::get('/wallet/transactions', [AiUsageController::class, 'transactions']);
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
Route::get('/storage/status', [StorageQuotaController::class, 'status']);
Route::get('/storage', [StorageQuotaController::class, 'show'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/storage/database', [StorageQuotaController::class, 'database'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/storage/orders', [StorageQuotaController::class, 'order'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/auth/user', [AuthController::class, 'user']);
Route::put('/auth/user', [AuthController::class, 'updateUser']);
Route::post('/auth/user/photo', [AuthController::class, 'uploadUserPhoto']);
Route::delete('/auth/user/photo', [AuthController::class, 'deleteUserPhoto']);
Route::get('/subscription', [TenantSubscriptionController::class, 'show']);
Route::post('/subscription/renew', [TenantSubscriptionController::class, 'renew'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/store/terms', [StoreCheckoutController::class, 'terms']);
Route::get('/store/modules', [StoreCheckoutController::class, 'modules']);
Route::post('/store/checkout', [StoreCheckoutController::class, 'checkout']);
Route::get('/service-tickets', [CentralServiceTicketController::class, 'tenantIndex']);
Route::post('/service-tickets', [CentralServiceTicketController::class, 'tenantStore'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/settings', [SettingController::class, 'index']);
Route::get('/settings/patient-photos', [PatientPhotoSettingsController::class, 'show'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/settings/patient-photos', [PatientPhotoSettingsController::class, 'update'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/settings/satisfaction', [SatisfactionController::class, 'updateSettings'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/settings/satisfaction/integration', [SatisfactionController::class, 'updateIntegration'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/settings/voip', [VoipIntegrationController::class, 'show'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/settings/voip', [VoipIntegrationController::class, 'update'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/settings/voip/token', [VoipIntegrationController::class, 'generate'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/settings/voip/incoming-calls', [VoipIntegrationController::class, 'updateIncomingCalls'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/settings/voip/incoming-calls', [VoipCallEventController::class, 'index'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/settings/voip/incoming-calls/users', [VoipIntegrationController::class, 'incomingCallUsers'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/settings/voip/incoming-calls/users/{user}', [VoipIntegrationController::class, 'updateIncomingCallUser'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/voip/incoming-calls/live', [VoipCallEventController::class, 'live'])->middleware('permission:patients.view');
Route::get('/patients/{patient}/satisfaction', [SatisfactionController::class, 'patientResponses'])->middleware('permission:patients.view');
Route::get('/calendar/events', [CalendarController::class, 'index']);
Route::put('/calendar/overrides/{date}', [CalendarController::class, 'saveOverride'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/settings/internal', [SettingController::class, 'saveInternalSettings'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/settings/clinic-schedule/disable-preview', [SettingController::class, 'previewClinicScheduleDisable'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/settings/report-targets', [SettingController::class, 'saveReportTargets'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/settings/company-logo', [SettingController::class, 'uploadCompanyLogo'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/settings/attendance-status', [SettingController::class, 'saveAttendanceStatus'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/settings/users/{user}/photo', [SettingController::class, 'uploadUserPhoto'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::delete('/settings/users/{user}', [SettingController::class, 'destroyUser'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/settings/sms', [SettingController::class, 'saveSmsSettings'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/automatic-sms-scenarios', [AutomaticSmsScenarioController::class, 'index'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/automatic-sms-projects', [AutomaticSmsScenarioController::class, 'storeProject'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/automatic-sms-projects/{automaticSmsProject}', [AutomaticSmsScenarioController::class, 'updateProject'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::delete('/automatic-sms-projects/{automaticSmsProject}', [AutomaticSmsScenarioController::class, 'destroyProject'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/automatic-sms-scenarios', [AutomaticSmsScenarioController::class, 'store'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/automatic-sms-scenarios/{automaticSmsScenario}', [AutomaticSmsScenarioController::class, 'update'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::delete('/automatic-sms-scenarios/{automaticSmsScenario}', [AutomaticSmsScenarioController::class, 'destroy'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::patch('/appointments/{appointment}/automatic-sms/{automaticSms}', [AppointmentAutomaticSmsController::class, 'update'])->middleware('permission:appointments.update');
// پیامک اتوماتیک از پیگیری فعال می‌شود و هنگام ثبت نوبت قابل خاموش کردن است.
Route::get('/followup-automatic-sms/scenarios', [FollowupAutomaticSmsController::class, 'scenarios'])->middleware('permission:followups.view');
Route::get('/followup-automatic-sms', [FollowupAutomaticSmsController::class, 'index'])->middleware('permission:followups.view');
Route::put('/followup-automatic-sms', [FollowupAutomaticSmsController::class, 'sync'])->middleware('permission:followups.view');
Route::get('/followup-automatic-sms/person', [FollowupAutomaticSmsController::class, 'person'])->middleware('permission:followups.view|appointments.view');
Route::patch('/followup-automatic-sms/enrollments/{enrollmentKey}', [FollowupAutomaticSmsController::class, 'toggle'])->middleware('permission:followups.view|appointments.create|appointments.update');
// وضعیت «انجام کار» نوبت‌هایی که از ستون «ثبت نوبت» پیگیری گرفته شده‌اند.
// تقسیم خودکار شماره‌های paste‌شده بین مشاوران.
Route::get('/followups/auto-assign', [FollowupAutoAssignController::class, 'show'])->middleware('permission:followups.view');
Route::put('/followups/auto-assign', [FollowupAutoAssignController::class, 'update'])->middleware('permission:followups.view');
Route::post('/followups/appointment-statuses', [FollowupAppointmentStatusController::class, 'index'])->middleware('permission:followups.view');
Route::post('/sms/completion', [CompletionSmsController::class, 'send']);
Route::post('/sms/payment-link', [CompletionSmsController::class, 'sendPaymentLink']);
Route::post('/sms/appointment', [CompletionSmsController::class, 'sendAppointment']);
Route::post('/sms/landing', [CompletionSmsController::class, 'sendLanding'])->middleware('permission:followups.view');
Route::post('/settings/access', [SettingController::class, 'saveAccessSettings'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::get('/activity-logs', [ActivityLogController::class, 'index'])->middleware('permission:activity_logs.view');
Route::post('/report-builder/reports', [DynamicReportController::class, 'store'])->middleware('permission:reports.view');
Route::get('/report-builder/options', [DynamicReportController::class, 'options'])->middleware('permission:reports.view');
Route::get('/report-builder/reports/{dynamicReport}', [DynamicReportController::class, 'show'])->middleware('permission:reports.view');
Route::get('/report-builder/reports/{dynamicReport}/rows', [DynamicReportController::class, 'rows'])->middleware('permission:reports.view');
Route::get('/report-builder/reports/{dynamicReport}/export', [DynamicReportController::class, 'export'])->middleware('permission:reports.view');
Route::get('/report-builder/templates', [ReportBuilderTemplateController::class, 'index'])->middleware('permission:reports.view');
Route::post('/report-builder/templates', [ReportBuilderTemplateController::class, 'store'])->middleware('permission:reports.view');
Route::post('/report-builder/templates/migrate', [ReportBuilderTemplateController::class, 'migrate'])->middleware('permission:reports.view');
Route::put('/report-builder/templates/{reportBuilderTemplate}', [ReportBuilderTemplateController::class, 'update'])->middleware('permission:reports.view');
Route::delete('/report-builder/templates/{reportBuilderTemplate}', [ReportBuilderTemplateController::class, 'destroy'])->middleware('permission:reports.view');

// نقش‌ها و دسترسی‌ها
Route::get('/roles', [RoleController::class, 'index'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::post('/roles', [RoleController::class, 'store'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');
Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('role:مدیر سیستم|مدیر کل|super admin|super-admin');


//کیف پول 
Route::post('/patients/{id}/wallet/deposit', [PatientController::class, 'depositWallet']);
Route::post('/patients/{id}/wallet/withdraw', [PatientController::class, 'withdrawWallet']);
Route::get('/patients/{patient}/wallet/transactions', [PatientController::class, 'walletTransactions']);
Route::post('/appointments/{appointment}/settle-debt-with-wallet', [AppointmentController::class, 'settleDebtWithWallet']);
Route::delete('/patients/{patient}/wallet/deposits/{transaction}', [PatientController::class, 'deleteBookingDeposit']);
Route::delete('/patients/{patient}/wallet/referral-rewards/{transaction}', [PatientController::class, 'deleteReferralReward']);
Route::delete('/patients/{patient}/wallet/transactions/{transaction}', [PatientController::class, 'deleteWalletDeposit']);

// بیماران
Route::get('/patients/next-file-number', [PatientController::class, 'nextFileNumber'])->middleware('permission:patients.create');
Route::get('/patients/check-duplicate', [PatientController::class, 'checkDuplicate'])->middleware('permission:patients.create');
Route::post('/patients', [PatientController::class, 'store'])->middleware('permission:patients.create');
Route::get('/patients/find-by-phone/{phone}', [PatientController::class, 'findByPhone']);
Route::get('/patients/upcoming-birthdays', [PatientController::class, 'upcomingBirthdays'])->middleware('permission:patients.view');
Route::get('/patients/search', [PatientController::class, 'search'])->middleware('permission:patients.view');
Route::put('/patients/{id}', [PatientController::class, 'update'])->middleware('permission:patients.update');
Route::delete('/patients/{patient}', [PatientController::class, 'destroy'])->middleware('permission:patients.delete');
Route::patch('/patients/{patient}/customer-level', [PatientController::class, 'updateCustomerLevel'])->middleware('permission:patients.update');
Route::post('/patients/{patient}/profile-photo', [PatientController::class, 'uploadProfilePhoto']);
Route::get('/patients/{patient}/media', [PatientMediaController::class, 'index']);
Route::post('/patients/{patient}/media/folders', [PatientMediaController::class, 'storeFolder']);
Route::get('/patients/{patient}/media/folders/{folder}/summary', [PatientMediaController::class, 'folderSummary']);
Route::delete('/patients/{patient}/media/folders/{folder}', [PatientMediaController::class, 'destroyFolder']);
Route::post('/patients/{patient}/media/files', [PatientMediaController::class, 'storeFiles']);
Route::get('/patients/{patient}/media/files/{media}/download', [PatientMediaController::class, 'download']);
Route::patch('/patients/{patient}/media/files/{media}', [PatientMediaController::class, 'update']);
Route::post('/patients/{patient}/media/files/{media}', [PatientMediaController::class, 'update']);
Route::delete('/patients/{patient}/media/files/{media}', [PatientMediaController::class, 'destroy']);
Route::get('/photo-comparisons', [PhotoComparisonController::class, 'index'])->middleware('permission:photos.view');
Route::get('/beauty/context', [BeautyAnnotationController::class, 'context']);
Route::get('/beauty/problems', [BeautyAnnotationController::class, 'problems']);
Route::post('/beauty/problems', [BeautyAnnotationController::class, 'saveProblems']);
Route::get('/beauty/annotations/overdue', [BeautyAnnotationController::class, 'overdue']);
Route::get('/beauty/annotations', [BeautyAnnotationController::class, 'index']);
Route::get('/patients/{patient}/beauty', [BeautyAnnotationController::class, 'show']);
Route::post('/patients/{patient}/beauty/annotations', [BeautyAnnotationController::class, 'store']);
Route::patch('/patients/{patient}/beauty/annotations/{annotation}', [BeautyAnnotationController::class, 'update']);
Route::delete('/patients/{patient}/beauty/annotations/{annotation}', [BeautyAnnotationController::class, 'destroy']);

// خدمات
Route::post('/services', [ServiceController::class, 'store']);
Route::get('/appointments/patient-history', [AppointmentController::class, 'patientHistory']);

// منابع انسانی
Route::get('/doctors', [HumanResourceController::class, 'getDoctors'])->middleware('permission:resources.view|appointments.view|attendance.view');
Route::post('/doctors', [HumanResourceController::class, 'saveDoctors'])->middleware('permission:resources.doctors');
Route::post('/doctors/{doctor}/photo', [HumanResourceController::class, 'uploadDoctorPhoto'])->middleware('permission:resources.doctors');

Route::get('/staff', [HumanResourceController::class, 'getStaff']);
Route::post('/staff', [HumanResourceController::class, 'saveStaff']);
Route::post('/staff/{staff}/photo', [HumanResourceController::class, 'uploadStaffPhoto']);
Route::get('/attendance/months', [AttendanceMonthController::class, 'index'])->middleware('permission:attendance.view|attendance.manage');
Route::post('/attendance/months', [AttendanceMonthController::class, 'store'])->middleware('permission:attendance.view|attendance.manage');
Route::patch('/attendance/months/{attendanceMonth}', [AttendanceMonthController::class, 'update'])->middleware('permission:attendance.view|attendance.manage');
Route::delete('/attendance/months/{attendanceMonth}', [AttendanceMonthController::class, 'destroy'])->middleware('permission:attendance.manage');
Route::apiResource('tickets', TicketController::class)->only(['index', 'store', 'update', 'destroy']);
Route::get('/personal-report', [PersonalReportController::class, 'show'])->middleware('permission:personal_report.view');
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
Route::get('/clinic-report/cancellation-rate', [ClinicReportController::class, 'cancellationRate'])->middleware('permission:reports.view');
Route::get('/clinic-report/expenses', [ClinicReportController::class, 'expenses'])->middleware('permission:reports.view');
Route::get('/reports/dashboard', [ClinicReportController::class, 'dashboard'])->middleware('permission:reports.view');
Route::get('/reports/widgets/customer-segments', [ReportWidgetController::class, 'customerSegments'])->middleware('permission:reports.view');
Route::post('/reports/widgets/customer-segments/calculate', [ReportWidgetController::class, 'calculateCustomerSegments'])->middleware('permission:reports.view');
Route::get('/reports/widgets/dashboard-summary', [ReportWidgetController::class, 'dashboardSummary'])->middleware('permission:reports.view');
Route::post('/reports/widgets/dashboard-summary/calculate', [ReportWidgetController::class, 'calculateDashboardSummary'])->middleware('permission:reports.view');
Route::get('/reports/widgets/staff-income/roster', [ReportWidgetController::class, 'staffIncomeRoster'])->middleware('permission:reports.view');
Route::get('/reports/widgets/staff-income', [ReportWidgetController::class, 'staffIncome'])->middleware('permission:reports.view');
Route::post('/reports/widgets/staff-income/calculate', [ReportWidgetController::class, 'calculateStaffIncome'])->middleware('permission:reports.view');
Route::get('/reports/widgets/advertising-roi', [ReportWidgetController::class, 'advertisingRoi'])->middleware('permission:reports.view');
Route::post('/reports/widgets/advertising-roi/calculate', [ReportWidgetController::class, 'calculateAdvertisingRoi'])->middleware('permission:reports.view');
Route::get('/reports/widgets/loyalty', [ReportWidgetController::class, 'loyalty'])->middleware('permission:reports.view');
Route::post('/reports/widgets/loyalty/calculate', [ReportWidgetController::class, 'calculateLoyalty'])->middleware('permission:reports.view');
Route::get('/reports/widgets/cancellation-rate', [ReportWidgetController::class, 'cancellationRate'])->middleware('permission:reports.view');
Route::post('/reports/widgets/cancellation-rate/calculate', [ReportWidgetController::class, 'calculateCancellationRate'])->middleware('permission:reports.view');
Route::get('/reports/widgets/photo-analysis', [ReportWidgetController::class, 'photoAnalysis'])->middleware('permission:reports.view');
Route::post('/reports/widgets/photo-analysis/calculate', [ReportWidgetController::class, 'calculatePhotoAnalysis'])->middleware('permission:reports.view');
Route::get('/reports/widgets/expenses', [ReportWidgetController::class, 'expenses'])->middleware('permission:reports.view');
Route::post('/reports/widgets/expenses/calculate', [ReportWidgetController::class, 'calculateExpenses'])->middleware('permission:reports.view');
Route::get('/reports/widgets/customer-acquisition', [ReportWidgetController::class, 'customerAcquisition'])->middleware('permission:reports.view');
Route::post('/reports/widgets/customer-acquisition/calculate', [ReportWidgetController::class, 'calculateCustomerAcquisition'])->middleware('permission:reports.view');
Route::get('/reports/widgets/campaign-performance', [ReportWidgetController::class, 'campaignPerformance'])->middleware('permission:reports.view');
Route::post('/reports/widgets/campaign-performance/calculate', [ReportWidgetController::class, 'calculateCampaignPerformance'])->middleware('permission:reports.view');
Route::get('/reports/widgets/advertising-channels', [ReportWidgetController::class, 'advertisingChannels'])->middleware('permission:reports.view');
Route::post('/reports/widgets/advertising-channels/calculate', [ReportWidgetController::class, 'calculateAdvertisingChannels'])->middleware('permission:reports.view');
Route::get('/reports/widgets/doctor-performance', [ReportWidgetController::class, 'doctorPerformance'])->middleware('permission:reports.view');
Route::post('/reports/widgets/doctor-performance/calculate', [ReportWidgetController::class, 'calculateDoctorPerformance'])->middleware('permission:reports.view');
Route::get('/reports/widgets/age-statistics', [ReportWidgetController::class, 'ageStatistics'])->middleware('permission:reports.view');
Route::post('/reports/widgets/age-statistics/calculate', [ReportWidgetController::class, 'calculateAgeStatistics'])->middleware('permission:reports.view');
Route::get('/reports/widgets/city-statistics', [ReportWidgetController::class, 'cityStatistics'])->middleware('permission:reports.view');
Route::post('/reports/widgets/city-statistics/calculate', [ReportWidgetController::class, 'calculateCityStatistics'])->middleware('permission:reports.view');
Route::get('/reports/widgets/top-services', [ReportWidgetController::class, 'topServices'])->middleware('permission:reports.view');
Route::post('/reports/widgets/top-services/calculate', [ReportWidgetController::class, 'calculateTopServices'])->middleware('permission:reports.view');
Route::get('/reports/widgets/staff-appointments', [ReportWidgetController::class, 'staffAppointments'])->middleware('permission:reports.view');
Route::post('/reports/widgets/staff-appointments/calculate', [ReportWidgetController::class, 'calculateStaffAppointments'])->middleware('permission:reports.view');
Route::get('/reports/widgets/satisfaction', [ReportWidgetController::class, 'satisfaction'])->middleware('permission:reports.view');
Route::post('/reports/widgets/satisfaction/calculate', [ReportWidgetController::class, 'calculateSatisfaction'])->middleware('permission:reports.view');
Route::get('/reports/drilldown/{metric}', [ClinicReportController::class, 'drilldown'])->middleware('permission:reports.view');
Route::get('/reports/export', [ClinicReportController::class, 'export'])->middleware('permission:reports.view');
Route::get('/expenses/{expense}/attachment', [ExpenseController::class, 'attachment'])->middleware('permission:bills.view');
Route::apiResource('expenses', ExpenseController::class)->middleware('permission:bills.view');
Route::post('/campaigns/general', [CampaignController::class, 'general'])->middleware('permission:followups.view');
Route::get('/campaigns/subsections', [CampaignController::class, 'subsections'])->middleware('permission:followups.view');
Route::post('/campaigns/banners', [CampaignController::class, 'uploadBanner'])->middleware('permission:followups.view');
Route::get('/followups/alerts', [CampaignController::class, 'alerts'])->middleware('permission:followups.view');
Route::get('/followups/customers', [CampaignController::class, 'customers'])->middleware('permission:followups.view');
Route::get('/campaigns/{campaign}/leads', [CampaignController::class, 'leads'])->middleware('permission:followups.view');
Route::post('/campaigns/{campaign}/leads/sync', [CampaignController::class, 'syncLeads'])->middleware('permission:followups.view');
Route::apiResource('campaigns', CampaignController::class)->middleware('permission:followups.view');
Route::get('/payroll/resources', [PayrollReportController::class, 'resources'])->middleware('permission:payroll.view');
Route::get('/payroll/report', [PayrollReportController::class, 'show'])->middleware('permission:payroll.view');
Route::patch('/payroll/lines/{line}', [PayrollReportController::class, 'updateLine'])->middleware('permission:payroll.view');
Route::post('/payroll/lines/{line}/restore', [PayrollReportController::class, 'restoreLine'])->middleware('permission:payroll.view');
Route::delete('/payroll/lines/{line}', [PayrollReportController::class, 'destroyLine'])->middleware('permission:payroll.view');

Route::get('/staff-tasks/bootstrap', [StaffTaskController::class, 'bootstrap']);
Route::get('/staff-tasks/report', [StaffTaskController::class, 'report']);
Route::post('/staff-tasks/run-expiry', [StaffTaskController::class, 'runExpiry']);
Route::get('/staff-tasks/statuses', [StaffTaskController::class, 'statuses']);
Route::post('/staff-tasks/statuses', [StaffTaskController::class, 'storeStatus']);
Route::patch('/staff-tasks/statuses/{status}', [StaffTaskController::class, 'updateStatusDefinition']);
Route::delete('/staff-tasks/statuses/{status}', [StaffTaskController::class, 'destroyStatus']);
Route::patch('/staff-tasks/settings', [StaffTaskController::class, 'updateSettings']);
Route::get('/staff-tasks', [StaffTaskController::class, 'index']);
Route::post('/staff-tasks', [StaffTaskController::class, 'store']);
Route::get('/staff-tasks/{staffTask}', [StaffTaskController::class, 'show']);
Route::post('/staff-tasks/{staffTask}', [StaffTaskController::class, 'update']); // multipart-friendly update
Route::patch('/staff-tasks/{staffTask}', [StaffTaskController::class, 'update']);
Route::patch('/staff-tasks/{staffTask}/status', [StaffTaskController::class, 'updateStatus']);
Route::delete('/staff-tasks/{staffTask}', [StaffTaskController::class, 'destroy']);
Route::delete('/staff-tasks/{staffTask}/image', [StaffTaskController::class, 'destroyImage']);
Route::post('/staff-tasks/{staffTask}/voices', [StaffTaskController::class, 'addVoice']);
Route::delete('/staff-tasks/{staffTask}/voices/{voice}', [StaffTaskController::class, 'destroyVoice']);
Route::delete('/staff-tasks/{staffTask}/attachments/{attachment}', [StaffTaskController::class, 'destroyAttachment']);
Route::get('/payment-options', [HumanResourceController::class, 'getPaymentOptions']);
Route::post('/payment-options', [HumanResourceController::class, 'savePaymentOptions']);
Route::get('/service-tags', [HumanResourceController::class, 'getServiceTags'])->middleware('permission:resources.view|inventory.view|appointments.view|followups.view');
Route::post('/service-tags', [HumanResourceController::class, 'saveServiceTags'])->middleware('permission:resources.view|inventory.update');

// نوبت‌دهی
Route::get('/appointments', [AppointmentController::class, 'getAppointments'])->middleware('permission:appointments.view');
Route::get('/appointments/waiting-slot', [AppointmentController::class, 'waitingSlot'])->middleware('permission:followups.view|appointments.view');
Route::get('/appointment-schedule-months', [AppointmentScheduleMonthController::class, 'index'])->middleware('permission:appointments.view');
Route::post('/appointment-schedule-months', [AppointmentScheduleMonthController::class, 'store'])->middleware('permission:appointments.create|appointments.update');
Route::delete('/appointment-schedule-months/{month}', [AppointmentScheduleMonthController::class, 'destroy'])->middleware('permission:appointments.update');
Route::get('/appointments/hidden-days', [AppointmentController::class, 'hiddenDays'])->middleware('permission:appointments.view');
Route::get('/appointments/balance-audits', [AppointmentController::class, 'balanceAudits'])->middleware('permission:reports.financial');
Route::get('/appointments/{appointment}/financial-context', [AppointmentController::class, 'financialContext'])->middleware('permission:appointments.view');
Route::post('/appointments/{appointment}/financial-checkout', [AppointmentController::class, 'financialCheckout'])->middleware('permission:appointments.create|appointments.update');
Route::delete('/appointments/{appointment}/financial-payments/{transaction}', [AppointmentController::class, 'deleteFinancialPayment'])->middleware('permission:appointments.create|appointments.update');
Route::post('/appointments/{appointment}/settle-previous-debt', [AppointmentController::class, 'settlePreviousDebt'])->middleware('permission:appointments.create|appointments.update');
Route::post('/patients/{patient}/debt-payment', [AppointmentController::class, 'payPatientDebt'])->middleware('permission:appointments.create|appointments.update');
Route::post('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])->middleware('permission:appointments.update');
Route::post('/appointments/{appointment}/extend', [AppointmentController::class, 'extend'])->middleware('permission:appointments.update');
Route::patch('/appointments/{appointment}/photo-status', [AppointmentController::class, 'markPhotoTaken'])->middleware('permission:appointments.update|photos.view');
Route::post('/appointments/row', [AppointmentController::class, 'saveRow'])->middleware('permission:appointments.create|appointments.update');
Route::post('/appointments', [AppointmentController::class, 'saveAppointments'])->middleware('permission:appointments.create|appointments.update');
Route::get('/appointments/{appointment}/delete-preview', [AppointmentController::class, 'deletePreview'])->middleware('permission:appointments.update');
Route::delete('/appointments/{appointment}', [AppointmentController::class, 'destroy'])->middleware('permission:appointments.update');
Route::post('/appointments/single', [AppointmentController::class, 'storeSingle'])->middleware('permission:appointments.create|appointments.update');
Route::post('/appointments/hide-day', [AppointmentController::class, 'hideDay'])->middleware('permission:appointments.create|appointments.update');
Route::post('/appointments/restore-day', [AppointmentController::class, 'restoreDay'])->middleware('permission:appointments.create|appointments.update');
Route::get('/appointment-notes', [AppointmentNoteController::class, 'index']);
Route::post('/appointment-notes', [AppointmentNoteController::class, 'store']);
Route::delete('/appointment-notes/{message}', [AppointmentNoteController::class, 'destroy']);

// انبار
Route::get('/inventory', [InventoryController::class, 'index'])->middleware('permission:inventory.view|appointments.view');
Route::get('/inventory/context', [InventoryController::class, 'context'])->middleware('permission:inventory.view|appointments.view|resources.view');
Route::post('/inventory/addons', [InventoryController::class, 'storeAddonDefinitions'])->middleware('permission:inventory.create|inventory.update');
Route::post('/inventory', [InventoryController::class, 'store'])->middleware('permission:inventory.create|inventory.update');
Route::delete('/inventory/commissions', [InventoryController::class, 'destroyCommission'])->middleware('permission:inventory.update');
Route::post('/inventory/{inventory}/duplicate', [InventoryController::class, 'duplicate'])->middleware('permission:inventory.create|inventory.update');
Route::post('/inventory/adjust-stock', [InventoryController::class, 'adjustStock'])->middleware('permission:inventory.update');
Route::get('/inventory/{inventory}/movements', [InventoryController::class, 'movements'])->middleware('permission:inventory.view');
Route::get('/inventory/{inventory}/booking-settings', [InventoryBookingController::class, 'show'])->middleware('permission:inventory.view|appointments.view');
Route::put('/inventory/{inventory}/booking-settings', [InventoryBookingController::class, 'update'])->middleware('permission:inventory.update');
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
});
