<?php

namespace App\Mail;

use App\Models\EmailCampaign;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

class CampaignMail extends Mailable
{
    public function __construct(public EmailCampaign $campaign, public User $user)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->campaign->subject);
    }

    /** زر إلغاء الاشتراك بضغطة واحدة في Gmail وغيره (RFC 8058). */
    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<' . $this->user->unsubscribeUrl() . '>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        $showVerify = $this->campaign->include_verify_button && $this->user->email_verified_at === null;

        return new Content(
            view: 'emails.campaign',
            with: [
                'subject' => $this->campaign->subject,
                'name' => $this->user->name,
                'bodyHtml' => Str::markdown($this->campaign->body, [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]),
                'verifyUrl' => $showVerify ? $this->user->emailVerificationUrl() : null,
                'unsubscribeUrl' => $this->user->unsubscribeUrl(),
            ],
        );
    }
}
