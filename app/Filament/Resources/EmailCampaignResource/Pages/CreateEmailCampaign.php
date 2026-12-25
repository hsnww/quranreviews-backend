<?php

namespace App\Filament\Resources\EmailCampaignResource\Pages;

use App\Filament\Resources\EmailCampaignResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEmailCampaign extends CreateRecord
{
    protected static string $resource = EmailCampaignResource::class;

    protected function getRedirectUrl(): string
    {
        // بعد الحفظ نذهب إلى صفحة الرسالة لإرسال تجربة ثم البدء.
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
