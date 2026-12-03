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

    public function connected(): bool
    {
        return $this->getRawOriginal('access_token') !== null && $this->verified_at !== null
            && ($this->token_expires_at === null || $this->token_expires_at->isFuture());
    }
}
