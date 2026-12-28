<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class PodcastBanner extends Model
{
    use CentralConnection;
    use SoftDeletes;

    protected $table = 'central_podcast_banners';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(PodcastEpisode::class, 'episode_id');
    }

    /** در حال نمایش: روشن، داخل بازه، و مقصدی که کاربر بتواند بازش کند. */
    public function scopeShowing(Builder $query): void
    {
        $query->where('enabled', true)->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->where(fn (Builder $target) => $target->whereNotNull('url')
                ->orWhereHas('episode', fn (Builder $episode) => $episode->live()));
    }

    /** @return 'off'|'scheduled'|'ended'|'waiting'|'showing' */
    public function displayState(): string
    {
        return match (true) {
            ! $this->enabled => 'off',
            ! $this->ends_at->isFuture() => 'ended',
            $this->starts_at->isFuture() => 'scheduled',
            ! $this->url && ! $this->episode?->isLive() => 'waiting',
            default => 'showing',
        };
    }
}
