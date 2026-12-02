<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestGroup extends Model
{
    protected $fillable = [
        'study_group_id',
        'name',
        'weight_percent',
        'sort_order',
    ];

    protected $casts = [
        'study_group_id' => 'integer',
        'weight_percent' => 'integer',
        'sort_order' => 'integer',
    ];

    public function studyGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class);
    }

    public function quests(): HasMany
    {
        return $this->hasMany(Quest::class)->where('quest_type', Quest::TYPE_MAIN);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Total bobot seluruh kelompok pada satu kelas.
     */
    public static function weightTotalForStudyGroup(int $studyGroupId): int
    {
        return (int) static::query()
            ->where('study_group_id', $studyGroupId)
            ->sum('weight_percent');
    }
}
