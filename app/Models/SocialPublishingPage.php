<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class SocialPublishingPage extends Model
{
    protected $fillable = ['provider', 'page_id', 'name', 'access_token', 'verified_at', 'connected_by', 'token_expires_at'];
    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'verified_at' => 'datetime', 'token_expires_at' => 'datetime'];
    }

    public function scopeManageableBy($query, $userId)
    {
        return $query->where(fn ($q)=>$q->where('provider','!=','linkedin-member')
            ->orWhere(fn ($member)=>$member->where('provider','linkedin-member')->whereNotNull('connected_by')->where('connected_by',$userId)));
    }

    public function manageableBy($userId): bool
    {
        return $this->provider!=='linkedin-member' || ($userId!==null && $this->connected_by!==null && (string)$this->connected_by===(string)$userId);
    }

    public function destinationLabel(): string
    {
        return match ($this->provider) {
            'linkedin-member'=>'LinkedIn personal profile',
            'linkedin'=>'LinkedIn Page',
            default=>'Facebook Page',
        };
    }

    public function publishable(): bool
    {
        return $this->connected() && ($this->provider!=='linkedin-member' || config('social-publishing.linkedin_member_enabled'));
    }

    public function connected(): bool
    {
        return ($this->provider!=='linkedin-member' || ($this->connected_by!==null && $this->token_expires_at!==null))
            && $this->getRawOriginal('access_token') !== null && $this->verified_at !== null
            && ($this->token_expires_at === null || $this->token_expires_at->isFuture());
    }
}
