<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SurveyResponse extends Model
{
    protected $fillable = [
        'uuid',
        'doop_news_post_id',
        'user_id',
        'answers_json',
        'sus_score',
        'submitted_at',
    ];

    protected $casts = [
        'answers_json' => 'array',
        'sus_score' => 'float',
        'submitted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (SurveyResponse $response): void {
            $response->uuid = $response->uuid ?: (string) Str::uuid();
        });
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(DoopNewsPost::class, 'doop_news_post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
