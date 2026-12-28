<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** یک بار گوش دادن به یک اپیزود. */
class PodcastPlay extends Model
{
    use CentralConnection;

    protected $table = 'central_podcast_plays';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['episode_id' => 'integer', 'user_id' => 'integer', 'seconds' => 'integer'];
    }
}
