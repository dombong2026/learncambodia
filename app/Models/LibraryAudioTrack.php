<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class LibraryAudioTrack extends Model
{
    public const MIMES = ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/ogg', 'audio/mp4', 'audio/webm'];

    protected $fillable = ['lesson', 'position', 'title', 'media_id'];

    public function media(): BelongsTo
    {
        return $this->belongsTo(EditorMedia::class);
    }
}
