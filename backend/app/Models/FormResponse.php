<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormResponse extends Model
{
    protected $fillable = ['landing_page_id', 'user_id', 'patient_id', 'name', 'phone', 'answers', 'score', 'max_score', 'visitor'];

    protected $casts = [
        'answers' => 'array',
        'score' => 'float',
        'max_score' => 'float',
    ];

    public function landingPage(): BelongsTo { return $this->belongsTo(LandingPage::class); }
    public function patient(): BelongsTo { return $this->belongsTo(Patient::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    /** مسیر فایل‌های ذخیره‌شدهٔ این پاسخ (آپلود، ویس، امضا) برای پاک‌کردن همراه پاسخ. */
    public function storedPaths(): array
    {
        $paths = [];
        foreach (($this->answers ?? []) as $answer) {
            foreach (($answer['files'] ?? []) as $file) {
                if (! empty($file['path'])) {
                    $paths[] = (string) $file['path'];
                }
            }
        }

        return $paths;
    }
}
