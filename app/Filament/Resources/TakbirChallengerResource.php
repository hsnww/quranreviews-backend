<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TakbirChallengerResource\Pages;
use App\Models\User;
use App\Services\TakbirStreakService;
use Carbon\CarbonImmutable;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** متحدّو «براءتان»: كل من سجّل صلاة واحدة على الأقل، ومسار كل منهم. للعرض فقط. */
class TakbirChallengerResource extends Resource
{
    public const PRAYER_NAMES = [
        'fajr' => 'الفجر',
        'dhuhr' => 'الظهر',
        'asr' => 'العصر',
        'maghrib' => 'المغرب',
        'isha' => 'العشاء',
    ];

    /** أقصى عدد أيام في السجل اليومي. */
    private const MAX_DAYS = 400;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'takbir-challengers';

    protected static ?string $navigationIcon = 'heroicon-o-trophy';
    protected static ?string $navigationGroup = 'تطبيق الجوال';
    protected static ?int $navigationSort = 0;
    protected static ?string $label = 'متحدٍّ';
    protected static ?string $pluralLabel = 'متحدّو براءتان';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('prayerLogs')
            ->withMin('prayerLogs', 'date')
            ->withMax('prayerLogs', 'date')
            ->withCount(['prayerLogs as caught_count' => fn (Builder $query) => $query->where('status', 'caught')]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * ملخص المتحدّي بتاريخ الرياض، محسوبًا مرة واحدة لكل سجل.
     *
     * @return array<string, mixed>
     */
    public static function summary(User $user): array
    {
        static $cache = null;
        $cache ??= new \WeakMap();

        return $cache[$user] ??= (function () use ($user): array {
            $today = CarbonImmutable::parse(now('Asia/Riyadh')->toDateString());
            $first = CarbonImmutable::parse($user->prayerLogs()->min('date') ?? $today)->startOfDay();
            $days = (int) $first->diffInDays($today, false) + 1;

            return app(TakbirStreakService::class)
                ->summary($user->id, $today->toDateString(), max(1, min($days, self::MAX_DAYS)));
        })();
    }

    /** @param  array{date:string,prayer:string}|null  $slot */
    public static function slotLabel(?array $slot): string
    {
        return $slot === null ? '—' : self::PRAYER_NAMES[$slot['prayer']] . ' ' . $slot['date'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('الاسم')
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),

                Tables\Columns\TextColumn::make('streak')
                    ->label('السلسلة الحالية')
                    ->badge()
                    ->getStateUsing(fn (User $record): int => self::summary($record)['current']['streak'])
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray'),

                Tables\Columns\TextColumn::make('progress')
                    ->label('التقدم نحو البراءة')
                    ->getStateUsing(function (User $record): string {
                        $summary = self::summary($record);

                        return $summary['current']['round_progress'] . ' من ' . $summary['target'];
                    }),

                Tables\Columns\TextColumn::make('best_streak')
                    ->label('أطول سلسلة')
                    ->getStateUsing(fn (User $record): int => self::summary($record)['best_streak']),

                Tables\Columns\TextColumn::make('completed_baraat')
                    ->label('مرات إتمام الـ200')
                    ->getStateUsing(fn (User $record): int => self::summary($record)['completed_baraat']),

                Tables\Columns\TextColumn::make('caught_count')
                    ->label('مجموع ما أدرك')
                    ->sortable(),

                Tables\Columns\TextColumn::make('prayer_logs_min_date')
                    ->label('أول صلاة مسجّلة')
                    ->date('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('prayer_logs_max_date')
                    ->label('آخر صلاة مسجّلة')
                    ->date('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('app_first_seen_at')
                    ->label('أول استخدام للتطبيق')
                    ->dateTime('d M Y', 'Asia/Riyadh')
                    ->placeholder('—')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('تاريخ التسجيل')
                    ->dateTime('d M Y', 'Asia/Riyadh')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('prayer_logs_max_date', 'desc')
            ->filters([
                Tables\Filters\TernaryFilter::make('app_first_seen_at')
                    ->label('تطبيق الجوال')
                    ->nullable()
                    ->trueLabel('استخدموا التطبيق')
                    ->falseLabel('لم يُرصد استخدامهم'),

                Tables\Filters\Filter::make('active')
                    ->label('سجّلوا خلال آخر 7 أيام')
                    ->query(fn (Builder $query) => $query->whereHas(
                        'prayerLogs',
                        fn (Builder $logs) => $logs->whereDate('date', '>', now('Asia/Riyadh')->subDays(7)->toDateString()),
                    )),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('المسار'),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        $entry = fn (string $name, string $label, \Closure $value): TextEntry => TextEntry::make($name)
            ->label($label)
            ->getStateUsing(fn (User $record) => $value(self::summary($record)));

        return $infolist->schema([
            Section::make('الملخص')->columns(['default' => 2, 'lg' => 4])->schema([
                $entry('streak', 'السلسلة الحالية', fn (array $s) => $s['current']['streak']),
                $entry('progress', 'التقدم نحو البراءة', fn (array $s) => $s['current']['round_progress'] . ' من ' . $s['target']),
                $entry('best_streak', 'أطول سلسلة', fn (array $s) => $s['best_streak']),
                $entry('completed_baraat', 'مرات إتمام الـ200', fn (array $s) => $s['completed_baraat']),
                $entry('started_at', 'بداية السلسلة الحالية', fn (array $s) => self::slotLabel($s['current']['started_at'])),
                $entry('rate', 'نسبة الإدراك (30 يومًا)', fn (array $s) => $s['stats_30d']['rate'] === null ? '—' : $s['stats_30d']['rate'] . '%'),
                $entry('most_missed', 'أكثر صلاة فاتته (30 يومًا)', function (array $s): string {
                    $misses = $s['stats_30d']['misses_by_prayer'];
                    $max = max($misses);

                    return $max === 0 ? '—' : self::PRAYER_NAMES[array_search($max, $misses, true)] . " ({$max})";
                }),
                $entry('pending', 'صلوات تنتظر التسجيل', fn (array $s) => count($s['pending'])),
                TextEntry::make('email')->label('البريد الإلكتروني')->copyable(),
                TextEntry::make('created_at')->label('تاريخ التسجيل')->dateTime('d M Y - H:i', 'Asia/Riyadh'),
                TextEntry::make('app_first_seen_at')->label('أول استخدام للتطبيق')
                    ->dateTime('d M Y - H:i', 'Asia/Riyadh')->placeholder('—'),
            ]),

            Section::make('المحاولات')->description('الأحدث أولًا')->schema([
                RepeatableEntry::make('attempts')
                    ->hiddenLabel()
                    ->getStateUsing(fn (User $record): array => array_map(fn (array $attempt): array => [
                        'prayers' => $attempt['prayers'],
                        'from' => self::slotLabel($attempt['started_at']),
                        'to' => self::slotLabel($attempt['ended_at']),
                        'result' => match ($attempt['broken_reason']) {
                            null => 'مستمرة',
                            'missed' => 'انقطعت: فاتته ' . self::slotLabel($attempt['broken_at']),
                            default => 'انقطعت: لم يسجّل ' . self::slotLabel($attempt['broken_at']),
                        },
                    ], self::summary($record)['attempts']))
                    ->placeholder('لم تبدأ له سلسلة بعد.')
                    ->columns(['default' => 2, 'lg' => 4])
                    ->schema([
                        TextEntry::make('prayers')->label('عدد الصلوات'),
                        TextEntry::make('from')->label('من'),
                        TextEntry::make('to')->label('إلى'),
                        TextEntry::make('result')->label('النتيجة')->badge()
                            ->color(fn (string $state): string => $state === 'مستمرة' ? 'success' : 'gray'),
                    ]),
            ]),

            Section::make('السجل اليومي')
                ->description('من اليوم رجوعًا إلى أول صلاة مسجّلة، بحد أقصى ' . self::MAX_DAYS . ' يوم')
                ->schema([
                    ViewEntry::make('logs')
                        ->hiddenLabel()
                        ->view('filament.takbir-log')
                        ->getStateUsing(fn (User $record): array => self::summary($record)['logs']),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTakbirChallengers::route('/'),
            'view' => Pages\ViewTakbirChallenger::route('/{record}'),
        ];
    }
}
