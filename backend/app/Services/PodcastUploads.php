<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * فایل صوتی یک اپیزود یک‌ساعته از سقف آپلود معمول سرور بزرگ‌تر است؛ برای همین تکه‌تکه می‌رسد،
 * در uploads کنار هم می‌نشیند و موقع ذخیرهٔ اپیزود به پوشهٔ اصلی منتقل می‌شود.
 */
final class PodcastUploads
{
    public const MAX_AUDIO_BYTES = 400 * 1024 * 1024;

    private const AUDIO = [
        'mp3' => ['audio/mpeg', 'audio/mp3'],
        'm4a' => ['audio/mp4', 'audio/x-m4a', 'audio/m4a', 'video/mp4'],
        'aac' => ['audio/aac', 'audio/x-aac', 'audio/x-hx-aac-adts'],
        'ogg' => ['audio/ogg', 'application/ogg', 'video/ogg'],
        'wav' => ['audio/wav', 'audio/x-wav', 'audio/vnd.wave'],
    ];

    /** @return array{received: int, token: ?string} */
    public function appendAudio(string $uploadId, string $extension, int $offset, int $total, UploadedFile $chunk): array
    {
        $disk = Storage::disk(PodcastLibrary::DISK);
        $disk->makeDirectory('uploads');
        $part = "uploads/{$uploadId}.part";
        if ($offset === 0) {
            $this->purgeStaleParts();
            $disk->delete($part);
        }

        $handle = fopen($disk->path($part), 'cb+');
        try {
            flock($handle, LOCK_EX);
            $size = fstat($handle)['size'];
            // تکرار تکه‌ای که پاسخش در راه گم شده پذیرفته می‌شود؛ جاافتادن تکه نه.
            if ($size < $offset) {
                throw ValidationException::withMessages(['chunk' => 'بارگذاری فایل ناقص ماند؛ دوباره فایل را انتخاب کنید.']);
            }
            ftruncate($handle, $offset);
            fseek($handle, $offset);
            $source = fopen($chunk->getRealPath(), 'rb');
            stream_copy_to_stream($source, $handle);
            fclose($source);
            fflush($handle);
            $size = fstat($handle)['size'];
        } finally {
            fclose($handle);
        }

        if ($size > $total) {
            $disk->delete($part);
            throw ValidationException::withMessages(['chunk' => 'حجم فایل با مقدار اعلام‌شده یکی نیست؛ دوباره انتخاب کنید.']);
        }
        if ($size < $total) {
            return ['received' => $size, 'token' => null];
        }

        if (! $this->isAudio($disk->path($part), $extension)) {
            $disk->delete($part);
            throw ValidationException::withMessages(['audio' => 'این فایل صوتی معتبر نیست. فایل MP3، M4A، AAC، OGG یا WAV انتخاب کنید.']);
        }
        $token = "{$uploadId}.{$extension}";
        $disk->move($part, "uploads/{$token}");

        return ['received' => $size, 'token' => $token];
    }

    /** فایل کامل‌شده را به محل اصلی می‌برد. @return array{audio_path: string, audio_size: int} */
    public function claimAudio(string $token): array
    {
        $disk = Storage::disk(PodcastLibrary::DISK);
        if (! preg_match('/^[a-f0-9-]{36}\.[a-z0-9]{3}$/', $token) || ! $disk->exists("uploads/{$token}")) {
            throw ValidationException::withMessages(['audio_token' => 'فایل صوتی پیدا نشد؛ دوباره بارگذاری کنید.']);
        }
        $path = "audio/{$token}";
        $disk->move("uploads/{$token}", $path);

        return ['audio_path' => $path, 'audio_size' => $disk->size($path)];
    }

    /** کاور مربعی و سبک؛ عکس اصلی دوربین برای فهرست و اشتراک‌گذاری لازم نیست. */
    public function storeCover(UploadedFile $file): string
    {
        [$image, $width, $height] = $this->openImage($file, 'cover');
        $side = min($width, $height);
        $target = min(1200, $side);
        $canvas = imagecreatetruecolor($target, $target);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $target, $target, $side, $side);

        return $this->putJpeg($canvas, 'covers');
    }

    public function storeBanner(UploadedFile $file): string
    {
        [$image, $width, $height] = $this->openImage($file, 'image');
        if ($width < $height * 3) {
            throw ValidationException::withMessages(['image' => 'بنر باید افقی و کشیده باشد؛ عرض تصویر دست‌کم سه برابر ارتفاع آن (پیشنهاد: ۱۲۰۰ در ۲۰۰ پیکسل).']);
        }
        $target = min(1600, $width);
        $targetHeight = max(1, (int) round($height * $target / $width));
        $canvas = imagecreatetruecolor($target, $targetHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $target, $targetHeight, $width, $height);

        return $this->putJpeg($canvas, 'banners');
    }

    /** @return array{\GdImage, int, int} */
    private function openImage(UploadedFile $file, string $field): array
    {
        $size = @getimagesize($file->getRealPath());
        // سقف ابعاد، تا عکس فشردهٔ بسیار بزرگ حافظهٔ سرور را پر نکند.
        $image = $size && $size[0] * $size[1] <= 30_000_000 ? @imagecreatefromstring((string) file_get_contents($file->getRealPath())) : false;
        if (! $image) {
            throw ValidationException::withMessages([$field => 'تصویر خوانده نشد یا ابعاد آن بیش از حد بزرگ است.']);
        }

        return [$image, imagesx($image), imagesy($image)];
    }

    private function putJpeg(\GdImage $image, string $directory): string
    {
        ob_start();
        imagejpeg($image, null, 86);
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk(PodcastLibrary::DISK)->put($path, (string) ob_get_clean());

        return $path;
    }

    private function isAudio(string $path, string $extension): bool
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (in_array($mime, self::AUDIO[$extension] ?? [], true)) {
            return true;
        }
        // بعضی MP3های بدون برچسب ID3 را finfo نمی‌شناسد؛ نشانهٔ شروع فریم MPEG کافی است.
        $head = (string) file_get_contents($path, false, null, 0, 2);

        return $extension === 'mp3' && $mime === 'application/octet-stream'
            && strlen($head) === 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE6) === 0xE2;
    }

    /** @return array<int, string> */
    public static function audioExtensions(): array
    {
        return array_keys(self::AUDIO);
    }

    /** فقط تکه‌ها و بارگذاری‌های رهاشدهٔ موقت؛ فایل اپیزودها اینجا نیست. */
    private function purgeStaleParts(): void
    {
        $disk = Storage::disk(PodcastLibrary::DISK);
        foreach ($disk->files('uploads') as $file) {
            if ($disk->lastModified($file) < now()->subDays(3)->getTimestamp()) {
                $disk->delete($file);
            }
        }
    }
}
