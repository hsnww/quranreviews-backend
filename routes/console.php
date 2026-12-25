<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// حذف التوكنات المنتهية حتى لا ينتفخ جدول personal_access_tokens.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// طابور رسائل التحديثات: دفعة كل خمس دقائق في حدود الحد اليومي (CampaignSender).
Schedule::command('campaigns:send-batch')->everyFiveMinutes()->withoutOverlapping();
