<?php

namespace App\Filament\Resources\TakbirChallengerResource\Pages;

use App\Filament\Resources\TakbirChallengerResource;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewTakbirChallenger extends ViewRecord
{
    protected static string $resource = TakbirChallengerResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'مسار ' . $this->getRecord()->name;
    }
}
