<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailCampaign extends Model
{
    public const AUDIENCES = [
        'verified' => 'الأعضاء المؤكَّدة بريدهم فقط',
        'all' => 'كل الأعضاء (مع غير المؤكَّدين)',
    ];

    public const STATUSES = [
        'draft' => 'مسودة',
        'sending' => 'قيد الإرسال',
        'paused' => 'موقوفة',
        'completed' => 'اكتملت',
    ];

    protected $attributes = [
        'status' => 'draft',
        'audience' => 'verified',
        'include_verify_button' => false,
        'total_recipients' => 0,
    ];

    protected $fillable = [
        'subject', 'body', 'include_verify_button', 'audience', 'status',
        'total_recipients', 'queued_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'include_verify_button' => 'boolean',
            'queued_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(EmailCampaignRecipient::class);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
