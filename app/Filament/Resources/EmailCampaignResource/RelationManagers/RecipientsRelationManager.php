<?php

namespace App\Filament\Resources\EmailCampaignResource\RelationManagers;

use App\Models\EmailCampaignRecipient;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/** طابور الرسالة: كل مستلم وحالته. */
class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'recipients';
    protected static ?string $title = 'طابور الإرسال';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->columns([
                Tables\Columns\TextColumn::make('email')->label('البريد')->searchable()->copyable(),
                Tables\Columns\TextColumn::make('user.name')->label('الاسم'),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->formatStateUsing(fn (string $state) => EmailCampaignRecipient::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        'skipped' => 'gray',
                        default => 'warning',
                    }),
                Tables\Columns\TextColumn::make('sent_at')->label('وقت الإرسال')->dateTime('d M Y - H:i')->timezone('Asia/Riyadh'),
                Tables\Columns\TextColumn::make('error')->label('السبب')->limit(60)->tooltip(fn ($state) => $state),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('الحالة')->options(EmailCampaignRecipient::STATUSES),
            ])
            ->defaultSort('id');
    }
}
