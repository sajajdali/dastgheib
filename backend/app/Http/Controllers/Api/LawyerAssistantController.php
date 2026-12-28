<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LawyerAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** سمت مرکز درمانی ماژول «وکیل‌یار». */
class LawyerAssistantController extends Controller
{
    private const FILES = '/api/lawyer-assistant/files';

    public function __construct(private readonly LawyerAssistantService $lawyer)
    {
    }

    public function show(): JsonResponse
    {
        $tenantId = (string) tenant('id');
        $settings = $this->lawyer->settings();

        return response()->json([
            'settings' => [...$settings, 'payment_ready' => $this->lawyer->paymentReady($settings)],
            'quota' => $this->lawyer->quota($tenantId),
            'messages' => array_map(fn ($message) => $this->lawyer->messageData($message, self::FILES), $this->lawyer->messages($tenantId)),
            'consultations' => $this->consultationList($tenantId),
        ]);
    }

    public function unread(): JsonResponse
    {
        $tenantId = (string) tenant('id');
        $this->lawyer->expireOverdue();

        return response()->json(['count' => $this->lawyer->db()->table('central_lawyer_messages')
            ->where('tenant_id', $tenantId)->where('sender', 'lawyer')->whereNull('read_at')->count()
            + $this->lawyer->db()->table('central_lawyer_consultations')
                ->where('tenant_id', $tenantId)->where('clinic_unread', true)->count()]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'in:messages,consultations']]);
        $tenantId = (string) tenant('id');
        $data['type'] === 'messages'
            ? $this->lawyer->markRead($tenantId, 'lawyer')
            : $this->lawyer->db()->table('central_lawyer_consultations')->where('tenant_id', $tenantId)->update(['clinic_unread' => false]);

        return response()->json(['ok' => true]);
    }

    public function storeMessage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'required_without:images', 'string', 'max:5000'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], ['body.required_without' => 'متن پرسش یا عکس را وارد کنید.', 'images.max' => 'در هر پیام حداکثر ۵ عکس بفرستید.',
            'images.*.mimes' => 'فقط عکس JPG، PNG یا WebP پذیرفته می‌شود.', 'images.*.max' => 'حجم هر عکس حداکثر ۱۰ مگابایت است.']);
        $tenantId = (string) tenant('id');
        $message = $this->lawyer->ask($tenantId, $request->user()?->id, $request->user()?->name,
            trim((string) ($data['body'] ?? '')), $request->file('images', []));

        return response()->json([
            'message' => $this->lawyer->messageData($message, self::FILES),
            'quota' => $this->lawyer->quota($tenantId),
        ], 201);
    }

    public function storeConsultation(Request $request): JsonResponse
    {
        $request->merge(['phone' => $this->englishDigits((string) $request->input('phone'))]);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^0\d{10}$/'],
            'subject' => ['required', 'string', 'max:5000'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'first_name.required' => 'نام را وارد کنید.',
            'last_name.required' => 'نام خانوادگی را وارد کنید.',
            'phone.required' => 'شماره تماس را وارد کنید.',
            'phone.regex' => 'شماره تماس باید ۱۱ رقم باشد و با صفر شروع شود.',
            'subject.required' => 'موضوع مشاوره را توضیح دهید.',
            'receipt.required' => 'تصویر فیش پرداخت را انتخاب کنید.',
            'receipt.mimes' => 'فیش باید عکس JPG، PNG یا WebP باشد.',
            'receipt.max' => 'حجم تصویر فیش حداکثر ۱۰ مگابایت است.',
        ]);
        abort_unless($this->lawyer->paymentReady($this->lawyer->settings()), 422, 'اطلاعات پرداخت هنوز توسط مجموعه ثبت نشده است.');
        $row = $this->lawyer->createConsultation((string) tenant('id'), $request->user()?->id, $request->user()?->name, $data, $request->file('receipt'));

        return response()->json([
            'message' => 'درخواست مشاورهٔ شما دریافت شد. پس از بررسی پرداخت، برای هماهنگی زمان تماس با شما ارتباط می‌گیریم.',
            'consultation' => $this->clinicData($row),
        ], 201);
    }

    public function messageFile(int $message, int $index): BinaryFileResponse
    {
        $row = $this->lawyer->message($message);
        abort_unless($row && $row->tenant_id === (string) tenant('id'), 404);

        return $this->lawyer->imageResponse($this->lawyer->attachmentPath($row, $index));
    }

    public function receipt(int $consultation): BinaryFileResponse
    {
        $row = $this->lawyer->consultation($consultation);
        abort_unless($row && $row->tenant_id === (string) tenant('id'), 404);

        return $this->lawyer->imageResponse($row->receipt_path);
    }

    private function consultationList(string $tenantId): array
    {
        return array_map(fn ($row) => $this->clinicData($row), $this->lawyer->consultations($tenantId));
    }

    private function clinicData(object $row): array
    {
        return $this->lawyer->consultationData($row, self::FILES);
    }

    private function englishDigits(string $value): string
    {
        return preg_replace('/[\s\-]+/', '', strtr($value, array_combine(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            [...range(0, 9), ...range(0, 9)],
        )));
    }
}
