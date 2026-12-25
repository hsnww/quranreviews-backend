<?php

namespace App\Console\Commands;

use App\Services\CampaignSender;
use Illuminate\Console\Command;

class SendCampaignBatch extends Command
{
    protected $signature = 'campaigns:send-batch {--size=25}';
    protected $description = 'إرسال دفعة من طابور رسائل التحديثات دون تجاوز الحد اليومي';

    public function handle(CampaignSender $sender): int
    {
        $sent = $sender->sendBatch((int) $this->option('size'));
        $this->info("أُرسلت {$sent}، المتبقي في الطابور {$sender->pendingCount()}، والمتاح اليوم {$sender->remainingToday()}.");

        return self::SUCCESS;
    }
}
