<?php

namespace App\Filament\Resources\EmailCampaignResource\Pages;

use App\Filament\Resources\EmailCampaignResource;
use App\Models\EmailCampaign;
use App\Services\CampaignSender;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditEmailCampaign extends EditRecord
{
    protected static string $resource = EmailCampaignResource::class;

    protected function getHeaderActions(): array
    {
        /** @var EmailCampaign $record */
        $record = $this->getRecord();
        $sender = app(CampaignSender::class);

        return [
            EmailCampaignResource::sendTestAction(),

            Actions\Action::make('start')
                ->label('بدء الإرسال')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->visible(fn () => $record->isDraft())
                ->requiresConfirmation()
                ->modalHeading('بدء إرسال الرسالة')
                ->modalDescription(fn () => 'ستدخل الرسالة الطابور لـ '
                    . $sender->audienceQuery($record->audience)->count()
                    . ' عضو، وتُرسل على دفعات بحد ' . $sender->dailyLimit()
                    . ' يوميًا. لا يمكن تعديل نصها بعد البدء. احفظ أي تعديل قبل البدء.')
                ->action(function () use ($record, $sender) {
                    $count = $sender->start($record);
                    Notification::make()->title("دخل الطابور {$count} مستلم")->success()->send();
                    $this->redirect(EmailCampaignResource::getUrl('edit', ['record' => $record]));
                }),

            Actions\Action::make('pause')
                ->label('إيقاف مؤقت')
                ->icon('heroicon-o-pause')
                ->color('danger')
                ->visible(fn () => $record->status === 'sending')
                ->requiresConfirmation()
                ->action(function () use ($record) {
                    $record->update(['status' => 'paused']);
                    $this->redirect(EmailCampaignResource::getUrl('edit', ['record' => $record]));
                }),

            Actions\Action::make('resume')
                ->label('استئناف')
                ->icon('heroicon-o-play')
                ->color('success')
                ->visible(fn () => $record->status === 'paused')
                ->action(function () use ($record, $sender) {
                    $record->update(['status' => 'sending']);
                    $sender->completeFinishedCampaigns();
                    $this->redirect(EmailCampaignResource::getUrl('edit', ['record' => $record]));
                }),

            Actions\Action::make('retryFailed')
                ->label('إعادة الفاشلة')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->visible(fn () => in_array($record->status, ['sending', 'completed'], true)
                    && $record->recipients()->where('status', 'failed')->exists())
                ->action(function () use ($record, $sender) {
                    $n = $sender->retryFailed($record);
                    Notification::make()->title("أُعيدت {$n} رسالة إلى الطابور")->success()->send();
                    $this->redirect(EmailCampaignResource::getUrl('edit', ['record' => $record]));
                }),

            Actions\DeleteAction::make()->visible(fn () => $record->isDraft()),
        ];
    }

    protected function getFormActions(): array
    {
        return $this->getRecord()->isDraft() ? parent::getFormActions() : [];
    }
}
