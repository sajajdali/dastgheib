<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class PodcastEpisode extends Model
{
    // داخل درخواست‌های کلینیک هم باید از دیتابیس مرکزی خوانده شود.
    use CentralConnection;
    use SoftDeletes;

    protected $table = 'central_podcast_episodes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'audio_size' => 'integer',
            'duration_seconds' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PodcastTag::class, 'central_podcast_episode_tag', 'episode_id', 'tag_id')->orderBy('name');
    }

    /** منتشرشده و زمان انتشارش رسیده. */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now());
    }

    public function isLive(): bool
    {
        return $this->publicationState() === 'published';
    }

    /** @return 'draft'|'scheduled'|'published' */
    public function publicationState(): string
    {
        if ($this->status !== 'published' || ! $this->published_at) {
            return 'draft';
        }

        return $this->published_at->isFuture() ? 'scheduled' : 'published';
    }
}
