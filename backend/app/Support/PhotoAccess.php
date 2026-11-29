<?php

namespace App\Support;

use App\Models\PatientMedia;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * محدودیت‌های ماژول عکس‌ها برای هر نقش:
 *  - بدون photos.unconsented ⇒ فقط تصاویر دارای رضایت استفاده.
 *  - بدون photos.all_types   ⇒ فقط تصاویر علامت‌خورده به‌عنوان «برترین‌ها».
 * هر دو محدودیت با هم جمع می‌شوند. برای کاربری که ماژول عکس‌ها را ندارد
 * (فقط عکس‌های پروفایل بیمار را می‌بیند) این محدودیت‌ها اعمال نمی‌شود.
 */
class PhotoAccess
{
    public static function restricted(?User $user): bool
    {
        return (bool) $user?->can('photos.view')
            && (! $user->can('photos.unconsented') || ! $user->can('photos.all_types'));
    }

    public static function scope(Builder $query, ?User $user): Builder
    {
        if (! $user?->can('photos.view')) return $query;
        if (! $user->can('photos.unconsented')) {
            $query->where(fn ($q) => $q->where('usage_consent', true)->orWhereNull('usage_consent'));
        }
        if (! $user->can('photos.all_types')) {
            $query->where('is_featured', true);
        }

        return $query;
    }

    /** دانلود: مجوز «دانلود تصاویر»؛ کاربر بدون ماژول عکس‌ها با مجوز ویرایش عکس‌های پرونده. */
    public static function canDownload(?User $user): bool
    {
        if (! $user) return false;
        if ($user->can('photos.download')) return true;

        return ! $user->can('photos.view') && $user->can('patients.profile.photos.edit');
    }

    public static function allows(PatientMedia $media, ?User $user): bool
    {
        if (! $user?->can('photos.view') || $media->media_type !== 'image') return true;
        if (! $user->can('photos.unconsented') && $media->usage_consent === false) return false;
        if (! $user->can('photos.all_types') && ! $media->is_featured) return false;

        return true;
    }
}
