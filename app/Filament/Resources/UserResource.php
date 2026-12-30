<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Http\Controllers\Api\EmailController;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationGroup = 'إدارة الطلاب';
    protected static ?int $navigationSort = 0;
    protected static ?string $label = 'مستخدم';
    protected static ?string $pluralLabel = 'المستخدمون';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('الاسم')
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('email')
                    ->label('البريد الإلكتروني')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),

                Forms\Components\TextInput::make('password')
                    ->label('كلمة المرور')
                    ->password()
                    ->revealable()
                    ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                    ->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->helperText('اتركه فارغاً عند التعديل للإبقاء على كلمة المرور الحالية.')
                    ->maxLength(255),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('email')
                    ->label('البريد الإلكتروني')
                    ->searchable()
                    ->copyable(),

                Tables\Columns\IconColumn::make('email_verified_at')
                    ->label('مؤكَّد؟')
                    ->getStateUsing(fn (User $record): bool => $record->email_verified_at !== null)
                    ->boolean()
                    ->tooltip(fn (User $record) => $record->email_verified_at?->timezone('Asia/Riyadh')->format('d M Y - H:i')),

                Tables\Columns\TextColumn::make('mail_status')
                    ->label('التحديثات')
                    ->badge()
                    ->getStateUsing(fn (User $record): string => match (true) {
                        ! $record->hasDeliverableEmail() => 'عنوان غير صالح',
                        $record->updates_unsubscribed_at !== null => 'أوقفها',
                        default => 'تصله',
                    })
                    ->color(fn (string $state) => $state === 'تصله' ? 'success' : 'gray'),

                Tables\Columns\TextColumn::make('app_first_seen_at')
                    ->label('أول استخدام للتطبيق')
                    ->dateTime('d M Y - H:i', 'Asia/Riyadh')
                    ->placeholder('—')
                    ->sortable(),

                Tables\Columns\IconColumn::make('student')
                    ->label('طالب؟')
                    ->getStateUsing(fn (User $record): bool => $record->student()->exists())
                    ->boolean(),

                Tables\Columns\TextColumn::make('quiz_sessions_count')
                    ->counts('quizSessions')
                    ->label('عدد الاختبارات')
                    ->sortable(),

                Tables\Columns\TextColumn::make('recitation_plans_count')
                    ->counts('recitationPlans')
                    ->label('خطط التلاوة')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاريخ التسجيل')
                    ->dateTime('d M Y - H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\Filter::make('is_student')
                    ->label('الطلاب فقط')
                    ->query(fn ($query) => $query->whereHas('student')),

                Tables\Filters\TernaryFilter::make('email_verified_at')
                    ->label('تأكيد البريد')
                    ->nullable()
                    ->trueLabel('المؤكَّدون')
                    ->falseLabel('غير المؤكَّدين'),

                Tables\Filters\TernaryFilter::make('app_first_seen_at')
                    ->label('تطبيق الجوال')
                    ->nullable()
                    ->trueLabel('استخدموا التطبيق')
                    ->falseLabel('لم يُرصد استخدامهم'),

                Tables\Filters\Filter::make('mailable')
                    ->label('تصلهم التحديثات')
                    ->query(fn ($query) => $query->mailable()),

                Tables\Filters\Filter::make('unsubscribed')
                    ->label('أوقفوا التحديثات')
                    ->query(fn ($query) => $query->whereNotNull('updates_unsubscribed_at')),
            ])
            ->actions([
                Tables\Actions\Action::make('sendVerification')
                    ->label('إرسال رابط التأكيد')
                    ->icon('heroicon-o-envelope')
                    ->color('gray')
                    ->visible(fn (User $record) => $record->email_verified_at === null && $record->hasDeliverableEmail())
                    ->requiresConfirmation()
                    ->action(function (User $record) {
                        $ok = EmailController::sendVerification($record);
                        Notification::make()
                            ->title($ok ? 'أُرسل رابط التأكيد إلى ' . $record->email : 'تعذّر الإرسال، راجع السجل')
                            ->{$ok ? 'success' : 'danger'}()
                            ->send();
                    }),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
