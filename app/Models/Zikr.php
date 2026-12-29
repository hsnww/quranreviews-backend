<?php

namespace App\Models;

use App\Enums\AzkarCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Zikr extends Model
{
    protected $table = 'azkar';

    protected $fillable = [
        'category', 'text', 'count', 'note', 'virtue', 'source', 'prayers', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'category' => AzkarCategory::class,
        'prayers' => 'array',
        'count' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Zikr $zikr) {
            // تخصيص الصلوات لا معنى له في غير أذكار بعد الصلاة، ولا إن شمل الخمس كلها.
            $prayers = $zikr->category === AzkarCategory::Prayer ? ($zikr->prayers ?? []) : [];
            $zikr->prayers = in_array(count($prayers), [0, count(PrayerLog::PRAYERS)], true)
                ? null
                : array_values(array_intersect(PrayerLog::PRAYERS, $prayers));

            // الجديد، وما نُقل إلى باب آخر، يأتي في آخر بابه.
            if ($zikr->sort_order === null || ($zikr->exists && $zikr->isDirty('category'))) {
                $zikr->sort_order = static::where('category', $zikr->category)->max('sort_order') + 1;
            }
        });
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
