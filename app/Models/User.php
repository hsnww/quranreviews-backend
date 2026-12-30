<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;

class User extends Authenticatable implements FilamentUser
{

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'app_first_seen_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'updates_unsubscribed_at' => 'datetime',
            'app_first_seen_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function student()
    {
        return $this->hasOne(Student::class);
    }

    public function quizSessions()
    {
        return $this->hasMany(QuizSession::class);
    }

    public function recitationPlans()
    {
        return $this->hasMany(RecitationPlan::class);
    }

    public function recitationSessions()
    {
        return $this->hasMany(RecitationSession::class);
    }

    public function recitationHistory()
    {
        return $this->hasMany(RecitationHistory::class);
    }

    public function prayerLogs()
    {
        return $this->hasMany(PrayerLog::class);
    }

    public function recitationBookmarks()
    {
        return $this->hasMany(RecitationBookmark::class);
    }

    /** دومينات الحسابات التجريبية التي لا يُرسل إليها شيء. */
    public const UNDELIVERABLE_DOMAINS = ['example.com', 'example.org', 'example.net', 'test.com'];

    /** مدة صلاحية رابط تأكيد البريد (طويلة لأن رسائل التحديثات تُرسل على أيام). */
    public const VERIFY_LINK_DAYS = 30;

    /** من يمكن أن تصله رسائل التحديثات: بريد بصيغة صالحة، ليس تجريبيًا، ولم يُلغِ اشتراكه. */
    public function scopeMailable(Builder $query): Builder
    {
        $query->whereNull('updates_unsubscribed_at')->where('email', 'like', '%_@_%._%');
        foreach (self::UNDELIVERABLE_DOMAINS as $domain) {
            $query->where('email', 'not like', '%@' . $domain);
        }

        return $query;
    }

    public function hasDeliverableEmail(): bool
    {
        if (! filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $domain = strtolower(substr(strrchr($this->email, '@'), 1));

        return str_contains($domain, '.') && ! in_array($domain, self::UNDELIVERABLE_DOMAINS, true);
    }

    public function emailVerificationUrl(): string
    {
        return URL::temporarySignedRoute('email.verify', now()->addDays(self::VERIFY_LINK_DAYS), [
            'id' => $this->id,
            'hash' => sha1($this->email),
        ]);
    }

    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('email.unsubscribe', ['id' => $this->id]);
    }

    /**
     * Check if user can access Filament admin panel
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin();
    }

    public function isAdmin(): bool
    {
        return $this->email === 'hsnwww@gmail.com';
    }

}
