<?php

namespace App\Filament\Resources\EmailCampaignResource\Pages;

use App\Filament\Resources\EmailCampaignResource;
use App\Services\CampaignSender;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListEmailCampaigns extends ListRecords
{
    protected static string $resource = EmailCampaignResource::class;

    public function getSubheading(): ?string
    {
        $s = app(CampaignSender::class);
        $pending = $s->pendingCount();
        $limit = max(1, $s->dailyLimit());
        $days = $pending > 0 ? (int) ceil(max(0, $pending - $s->remainingToday()) / $limit) + 1 : 0;

        return "أُرسل اليوم {$s->sentToday()} من {$s->dailyLimit()} (الحد اليومي)، وفي الطابور {$pending}"
            . ($pending > 0 ? "، وينتهي خلال {$days} يوم تقريبًا." : '.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('dailyLimit')
                ->label('الحد اليومي')
                ->icon('heroicon-o-adjustments-horizontal')
                ->color('gray')
                ->fillForm(fn () => ['limit' => app(CampaignSender::class)->dailyLimit()])
                ->form([
                    Forms\Components\TextInput::make('limit')
                        ->label('أقصى عدد لرسائل التحديثات يوميًا')
                        ->helperText('حد Brevo المجاني 300 يوميًا مشترك بين كل دوميناتك، ويشمل رسائل الاستعادة والتأكيد ومنصة الجداول.')
                        ->numeric()->integer()->minValue(0)->maxValue(CampaignSender::MAX_DAILY_LIMIT)->required(),
                ])
                ->action(function (array $data) {
                    app(CampaignSender::class)->setDailyLimit((int) $data['limit']);
                    Notification::make()->title('حُفظ الحد اليومي')->success()->send();
                }),
            Actions\CreateAction::make()->label('رسالة جديدة'),
        ];
    }
}
