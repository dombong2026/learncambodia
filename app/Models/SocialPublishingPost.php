<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SocialPublishingPost extends Model
{
    protected $fillable = ['public_id', 'social_publishing_page_id', 'created_by', 'published_by', 'body', 'status', 'remote_id', 'attempted_at', 'published_at'];

    protected function casts(): array
    {
        return ['attempted_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function getRouteKeyName(): string { return 'public_id'; }

    public function page(): BelongsTo
    {
        return $this->belongsTo(SocialPublishingPage::class, 'social_publishing_page_id');
    }
}
