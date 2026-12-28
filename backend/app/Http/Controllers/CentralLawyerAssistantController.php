<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\LawyerAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** سمت وکیل و مسئول مجموعه در پنل مرکزی. */
class CentralLawyerAssistantController extends Controller
{
    private const FILES = '/central-api/lawyer-assistant/files';

    public function __construct(private readonly LawyerAssistantService $lawyer)
    {
    }

    public function index(): JsonResponse
    {
        $names = $this->tenantNames();
        $messages = $this->lawyer->db()->table('central_lawyer_messages');
        $unread = (clone $messages)->where('sender', 'clinic')->whereNull('read_at')
            ->groupBy('tenant_id')->selectRaw('tenant_id, count(*) as total')->pluck('total', 'tenant_id');
        $threads = (clone $messages)->whereIn('id', (clone $messages)->selectRaw('max(id)')->groupBy('tenant_id'))
            ->orderByDesc('id')->get()->map(fn ($last) => [
                'tenant_id' => $last->tenant_id,
                'tenant_name' => $names[$last->tenant_id] ?? $last->tenant_id,
                'last_message' => $this->lawyer->messageData($last, self::FILES),
                'unread' => (int) ($unread[$last->tenant_id] ?? 0),
            ]);

        return response()->json([
            'settings' => $this->lawyer->settings(),
            'threads' => $threads->values(),
            'consultations' => array_map(fn ($row) => $this->consultationData($row, $names), $this->lawyer->consultations()),
        ]);
    }

    public function summary(): JsonResponse
    {
        return response()->json([
            'unread_questions' => $this->lawyer->db()->table('central_lawyer_messages')->where('sender', 'clinic')->whereNull('read_at')->count(),
            'pending_consultations' => $this->lawyer->db()->table('central_lawyer_consultations')->where('status', 'pending')->count(),
        ]);
    }

    public function thread(string $tenant): JsonResponse
    {
        $this->lawyer->markRead($tenant, 'clinic');

        return response()->json([
            'messages' => array_map(fn ($message) => $this->lawyer->messageData($message, self::FILES), $this->lawyer->messages($tenant)),
            'quota' => $this->lawyer->quota($tenant),
        ]);
    }

    public function answer(Request $request, string $tenant): JsonResponse
    {
        abort_unless(Tenant::query()->whereKey($tenant)->exists(), 404);
        $data = $request->validate([
            'body' => ['nullable', 'required_without:images', 'string', 'max:10000'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'allows_reply' => ['nullable', 'boolean'],
        ], ['body.required_without' => 'متن پاسخ یا عکس را وارد کنید.', 'images.*.mimes' => 'فقط عکس JPG، PNG یا WebP پذیرفته می‌شود.']);
        $admin = $request->user('central');
        $message = $this->lawyer->answer($tenant, $admin?->id, $admin?->name, trim((string) ($data['body'] ?? '')),
            $request->file('images', []), (bool) ($data['allows_reply'] ?? false));

        return response()->json(['message' => $this->lawyer->messageData($message, self::FILES)], 201);
    }

    public function decide(Request $request, int $consultation): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:confirm_payment,schedule,done,expire,reject,note'],
            'scheduled_at' => ['nullable', 'required_if:action,schedule', 'date_format:Y-m-d H:i'],
            'note' => ['nullable', 'required_if:action,reject', 'string', 'max:2000'],
        ], [
            'scheduled_at.required_if' => 'تاریخ و ساعت مشاوره را انتخاب کنید.',
            'scheduled_at.date_format' => 'تاریخ و ساعت مشاوره معتبر نیست.',
            'note.required_if' => 'دلیل رد درخواست را بنویسید تا متقاضی ببیند.',
        ]);
        $row = $this->lawyer->decide($consultation, $data['action'], $request->user('central')?->name,
            $data['scheduled_at'] ?? null, $request->has('note') ? trim((string) ($data['note'] ?? '')) : null);

        return response()->json([
            'message' => 'درخواست به‌روزرسانی شد.',
            'consultation' => $this->consultationData($row, $this->tenantNames()),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'intro' => ['required', 'string', 'max:3000'],
            'monthly_quota' => ['required', 'integer', 'min:0', 'max:100'],
            'price' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'card_number' => ['nullable', 'regex:/^\d{16}$/'],
            'card_holder' => ['nullable', 'string', 'max:150'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'iban' => ['nullable', 'regex:/^IR\d{24}$/'],
            'payment_guide' => ['nullable', 'string', 'max:3000'],
        ], ['card_number.regex' => 'شماره کارت باید ۱۶ رقم باشد.', 'iban.regex' => 'شبا باید با IR شروع شود و ۲۴ رقم داشته باشد.']);

        return response()->json([
            'message' => 'تنظیمات وکیل‌یار ذخیره شد.',
            'settings' => $this->lawyer->saveSettings(array_map(fn ($value) => $value ?? '', $data)),
        ]);
    }

    public function messageFile(int $message, int $index): BinaryFileResponse
    {
        $row = $this->lawyer->message($message);
        abort_unless($row, 404);

        return $this->lawyer->imageResponse($this->lawyer->attachmentPath($row, $index));
    }

    public function receipt(int $consultation): BinaryFileResponse
    {
        $row = $this->lawyer->consultation($consultation);
        abort_unless($row, 404);

        return $this->lawyer->imageResponse($row->receipt_path);
    }

    private function consultationData(object $row, array $names): array
    {
        return [...$this->lawyer->consultationData($row, self::FILES), 'tenant_name' => $names[$row->tenant_id] ?? $row->tenant_id];
    }

    private function tenantNames(): array
    {
        return Tenant::query()->get()->mapWithKeys(fn (Tenant $tenant) => [$tenant->getTenantKey() => $tenant->name ?: $tenant->getTenantKey()])->all();
    }
}
