<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class PodcastTag extends Model
{
    use CentralConnection;

    protected $table = 'central_podcast_tags';

    protected $fillable = ['name'];

    public function episodes(): BelongsToMany
    {
        return $this->belongsToMany(PodcastEpisode::class, 'central_podcast_episode_tag', 'tag_id', 'episode_id');
    }
}
