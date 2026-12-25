<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmailCampaignResource\Pages;
use App\Filament\Resources\EmailCampaignResource\RelationManagers;
use App\Mail\CampaignMail;
use App\Models\EmailCampaign;
use App\Services\CampaignSender;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EmailCampaignResource extends Resource
{
    protected static ?string $model = EmailCampaign::class;

    protected static ?string $navigationIcon = 'heroicon-o-envelope';
    protected static ?string $navigationGroup = 'المراسلات';
    protected static ?string $label = 'رسالة تحديث';
    protected static ?string $pluralLabel = 'رسائل التحديثات';

    public static function form(Form $form): Form
    {
        return $form
            ->disabled(fn (?EmailCampaign $record) => $record && ! $record->isDraft())
            ->schema([
                Forms\Components\TextInput::make('subject')
                    ->label('عنوان الرسالة')
                    ->required()
                    ->maxLength(150)
                    ->columnSpanFull(),

                Forms\Components\MarkdownEditor::make('body')
                    ->label('نص الرسالة')
                    ->helperText('تبدأ الرسالة تلقائيًا بـ «السلام عليكم {الاسم}،» وتنتهي برابط إيقاف التحديثات.')
                    ->required()
                    ->disableToolbarButtons(['attachFiles', 'codeBlock', 'table'])
                    ->columnSpanFull(),

                Forms\Components\Select::make('audience')
                    ->label('المستلمون')
                    ->options(EmailCampaign::AUDIENCES)
                    ->default('verified')
                    ->required()
                    ->live()
                    ->helperText(fn (Forms\Get $get) => 'العدد الآن: '
                        . app(CampaignSender::class)->audienceQuery($get('audience') ?? 'verified')->count()
                        . ' عضو (بعد استبعاد العناوين التجريبية ومن أوقف التحديثات).'),

                Forms\Components\Toggle::make('include_verify_button')
                    ->label('إضافة زر «تأكيد البريد» لغير المؤكَّدين')
                    ->helperText('يظهر الزر فقط لمن لم يؤكد بريده، فتصبح الرسالة رسالة تأكيد أيضًا.')
                    ->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('subject')->label('العنوان')->searchable()->wrap(),
                Tables\Columns\TextColumn::make('status')->label('الحالة')->badge()
                    ->formatStateUsing(fn (string $state) => EmailCampaign::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'sending' => 'warning',
                        'completed' => 'success',
                        'paused' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('audience')->label('المستلمون')
                    ->formatStateUsing(fn (string $state) => EmailCampaign::AUDIENCES[$state] ?? $state),
                Tables\Columns\TextColumn::make('progress')->label('التقدّم')
                    ->getStateUsing(fn (EmailCampaign $record) => $record->isDraft()
                        ? '—'
                        : $record->recipients()->where('status', 'sent')->count() . ' / ' . $record->total_recipients),
                Tables\Columns\TextColumn::make('failed')->label('فشلت')
                    ->getStateUsing(fn (EmailCampaign $record) => $record->recipients()->where('status', 'failed')->count()),
                Tables\Columns\TextColumn::make('created_at')->label('أُنشئت')->dateTime('d M Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Tables\Actions\EditAction::make()->label(fn (EmailCampaign $record) => $record->isDraft() ? 'تعديل' : 'عرض'),
            ]);
    }

    /** إرسال نسخة تجريبية إلى المدير (لا تدخل الطابور ولا تُحسب من الحد). */
    public static function sendTestAction(): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('sendTest')
            ->label('إرسال تجربة إلى بريدي')
            ->icon('heroicon-o-beaker')
            ->color('gray')
            ->action(function (EmailCampaign $record) {
                $admin = auth()->user();
                try {
                    // نعرض زر التأكيد في التجربة إن كان مفعّلًا، حتى لو كان بريد المدير مؤكَّدًا.
                    $preview = $admin->replicate()->forceFill(['email_verified_at' => null]);
                    $preview->id = $admin->id;
                    Mail::to($admin->email)->send(new CampaignMail($record, $preview));
                    Notification::make()->title('أُرسلت التجربة إلى ' . $admin->email)->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title('تعذّر الإرسال')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public static function getRelations(): array
    {
        return [RelationManagers\RecipientsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailCampaigns::route('/'),
            'create' => Pages\CreateEmailCampaign::route('/create'),
            'edit' => Pages\EditEmailCampaign::route('/{record}/edit'),
        ];
    }
}
