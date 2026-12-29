<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** أبواب الأذكار. القيم يعرفها تطبيق الجوال ويربط بها مواعيد الظهور، فلا تُغيَّر. */
enum AzkarCategory: string implements HasLabel
{
    case Morning = 'morning';
    case Evening = 'evening';
    case Prayer = 'prayer';
    case Sleep = 'sleep';

    public function getLabel(): string
    {
        return match ($this) {
            self::Morning => 'أذكار الصباح',
            self::Evening => 'أذكار المساء',
            self::Prayer => 'أذكار بعد الصلاة',
            self::Sleep => 'أذكار النوم',
        };
    }
}
