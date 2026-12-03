<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SocialPublishingPost extends Model
{
    protected $fillable = ['public_id', 'social_publishing_page_id', 'created_by', 'published_by', 'body', 'photos', 'video', 'scheduled_at', 'status', 'remote_id', 'attempted_at', 'published_at'];

    protected function casts(): array
    {
        return ['photos' => 'array', 'video' => 'array', 'scheduled_at' => 'datetime', 'attempted_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function revision(): string
    {
        if ($this->video) return hash('sha256', $this->body."\nvideo\n".json_encode($this->video, JSON_THROW_ON_ERROR));
        return $this->photos ? hash('sha256', $this->body."\n".json_encode($this->photos, JSON_THROW_ON_ERROR)) : hash('sha256', $this->body);
    }

    public function getRouteKeyName(): string { return 'public_id'; }

    public function page(): BelongsTo
    {
        return $this->belongsTo(SocialPublishingPage::class, 'social_publishing_page_id');
    }
}
