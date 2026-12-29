<?php

namespace App\Filament\Resources\ZikrResource\Pages;

use App\Enums\AzkarCategory;
use App\Filament\Resources\ZikrResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageAzkar extends ManageRecords
{
    protected static string $resource = ZikrResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->fillForm(fn (): array => [
                    'category' => $this->activeTab,
                    'count' => 1,
                    'is_active' => true,
                ]),
        ];
    }

    /** باب في كل تبويب، فيكون السحب للترتيب داخل الباب الواحد. */
    public function getTabs(): array
    {
        return collect(AzkarCategory::cases())
            ->mapWithKeys(fn (AzkarCategory $category) => [
                $category->value => Tab::make($category->getLabel())
                    ->modifyQueryUsing(fn (Builder $query) => $query->where('category', $category)),
            ])
            ->all();
    }
}
