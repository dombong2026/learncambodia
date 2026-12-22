<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BugReport extends Model
{
    public const CATEGORIES = ['technical', 'content', 'accessibility', 'other'];
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const STATUSES = ['open', 'in_progress', 'resolved', 'closed'];

    protected $fillable = ['category', 'description', 'page_url'];
}
