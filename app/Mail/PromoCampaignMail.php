<?php

namespace App\Mail;

use App\Models\PromoCampaign;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class PromoCampaignMail extends Mailable
{
    use Queueable, SerializesModels;

    public readonly string $unsubscribeUrl;

    public function __construct(
        public readonly PromoCampaign $campaign,
        public readonly User $user,
    ) {
        $this->unsubscribeUrl = URL::signedRoute('newsletter.unsubscribe.show', [
            'user' => $this->user->id,
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->campaign->subject,
        );
    }

    public function headers(): Headers
    {
        return new Headers(
            text: [
                'List-Unsubscribe' => "<{$this->unsubscribeUrl}>",
            ],
        );
    }

    public function content(): Content
    {
        $brandName = $this->campaign->business?->name ?: 'Mộc Nhiên Spa';
        $voucher = $this->campaign->voucher;
        $nowUtc = CarbonImmutable::now('UTC');
        $activeVoucher = $voucher
            && $voucher->is_active
            && ($voucher->starts_at_utc === null || $voucher->starts_at_utc->lessThanOrEqualTo($nowUtc))
            && ($voucher->expires_at_utc === null || $voucher->expires_at_utc->greaterThanOrEqualTo($nowUtc))
            ? $voucher
            : null;

        $bodyLines = preg_split('/\r\n|\r|\n/', (string) $this->campaign->body) ?: [];

        return new Content(
            view: 'emails.promo-campaign',
            text: 'emails.promo-campaign-text',
            with: [
                'brandName' => $brandName,
                'campaign' => $this->campaign,
                'bodyLines' => $bodyLines,
                'voucher' => $activeVoucher,
                'bookingUrl' => url('/'),
                'unsubscribeUrl' => $this->unsubscribeUrl,
            ],
        );
    }
}
