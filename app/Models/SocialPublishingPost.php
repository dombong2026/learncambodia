<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SocialPublishingPost extends Model
{
    protected $fillable = ['public_id', 'batch_id', 'video_asset_id', 'social_publishing_page_id', 'created_by', 'published_by', 'body', 'photos', 'video', 'scheduled_at', 'status', 'remote_id', 'attempted_at', 'published_at'];

    protected function casts(): array
    {
        return ['photos' => 'array', 'video' => 'array', 'scheduled_at' => 'datetime', 'attempted_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function revision(): string
    {
        if ($this->video) return hash('sha256', $this->body."\nvideo\n".json_encode($this->video, JSON_THROW_ON_ERROR));
        return $this->photos ? hash('sha256', $this->body."\n".json_encode($this->photos, JSON_THROW_ON_ERROR)) : hash('sha256', $this->body);
    }

    public function publishedUrl(): ?string
    {
        if ($this->status!=='published' || !is_string($this->remote_id)) return null;
        $id=$this->remote_id;
        if ($this->page->provider==='facebook') {
            if ($this->video && preg_match('/\A[0-9]{1,30}\z/',$id)) return 'https://www.facebook.com/watch/?v='.$id;
            if (preg_match('/\A'.preg_quote($this->page->page_id,'/').'_[0-9]+\z/',$id)) {
                return 'https://www.facebook.com/'.$this->page->page_id.'/posts/'.explode('_',$id,2)[1];
            }
        }
        if (in_array($this->page->provider,['linkedin','linkedin-member'],true) && preg_match('/\Aurn:li:(share|ugcPost):[0-9]+\z/',$id)) {
            return 'https://www.linkedin.com/feed/update/'.rawurlencode($id).'/';
        }
        return null;
    }

    public function scopeManageableBy($query, $userId)
    {
        return $query->whereHas('page',fn ($page)=>$page->manageableBy($userId));
    }

    public function getRouteKeyName(): string { return 'public_id'; }

    public function page(): BelongsTo
    {
        return $this->belongsTo(SocialPublishingPage::class, 'social_publishing_page_id');
    }
}
