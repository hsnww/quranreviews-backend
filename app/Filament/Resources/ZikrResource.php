<?php

namespace App\Filament\Resources;

use App\Enums\AzkarCategory;
use App\Filament\Resources\ZikrResource\Pages;
use App\Models\Zikr;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ZikrResource extends Resource
{
    protected static ?string $model = Zikr::class;

    protected static ?string $slug = 'azkar';
    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $navigationGroup = 'تطبيق الجوال';
    protected static ?string $modelLabel = 'ذكر';
    protected static ?string $pluralModelLabel = 'الأذكار';

    private const PRAYERS = [
        'fajr' => 'الفجر',
        'dhuhr' => 'الظهر',
        'asr' => 'العصر',
        'maghrib' => 'المغرب',
        'isha' => 'العشاء',
    ];

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\Textarea::make('text')
                ->label('نص الذكر')
                ->required()
                ->rows(6)
                ->extraInputAttributes(['style' => 'font-size: 1.25rem; line-height: 2.2'])
                ->columnSpanFull(),
            Forms\Components\Select::make('category')
                ->label('الباب')
                ->options(AzkarCategory::class)
                ->required()
                ->native(false)
                ->live(),
            Forms\Components\TextInput::make('count')
                ->label('عدد التكرار')
                ->integer()
                ->minValue(1)
                ->maxValue(1000)
                ->default(1)
                ->required(),
            Forms\Components\CheckboxList::make('prayers')
                ->label('بعد أي صلاة؟')
                ->helperText('اتركها فارغة ليظهر بعد كل الصلوات.')
                ->options(self::PRAYERS)
                ->columns(5)
                ->visible(fn (Forms\Get $get): bool => self::isPrayer($get('category')))
                ->columnSpanFull(),
            Forms\Components\Textarea::make('note')
                ->label('توجيه')
                ->helperText('كيفية الذكر أو وقته، ويظهر فوق النص.')
                ->rows(2)
                ->columnSpanFull(),
            Forms\Components\Textarea::make('virtue')
                ->label('الفضل')
                ->rows(2)
                ->columnSpanFull(),
            Forms\Components\Textarea::make('source')
                ->label('المصدر والتخريج')
                ->rows(2)
                ->columnSpanFull(),
            Forms\Components\Toggle::make('is_active')
                ->label('مفعّل')
                ->helperText('الذكر المعطّل لا يظهر في التطبيق ويبقى هنا.')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('text')
                    ->label('نص الذكر')
                    ->description(fn (Zikr $record): ?string => $record->note)
                    ->limit(140)
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('count')
                    ->label('التكرار')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('prayers')
                    ->label('الصلوات')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::PRAYERS[$state] ?? $state)
                    ->placeholder('كلها')
                    ->visible(fn ($livewire): bool => self::isPrayer($livewire->activeTab)),
                Tables\Columns\ToggleColumn::make('is_active')->label('مفعّل'),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('آخر تعديل')
                    ->since()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label('مفعّل'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('activate')
                    ->label('تفعيل')
                    ->icon('heroicon-o-eye')
                    ->action(fn (Collection $records) => $records->each->update(['is_active' => true]))
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkAction::make('deactivate')
                    ->label('تعطيل')
                    ->icon('heroicon-o-eye-slash')
                    ->action(fn (Collection $records) => $records->each->update(['is_active' => false]))
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    /** الحالة قد تكون قيمة نصية أو enum بحسب مصدرها. */
    private static function isPrayer(AzkarCategory|string|null $category): bool
    {
        return $category === AzkarCategory::Prayer || $category === AzkarCategory::Prayer->value;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAzkar::route('/'),
        ];
    }
}
