<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailVerificationOtpMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $userName,
        public readonly string $code,
        public readonly string $brandName = 'Mộc Nhiên Spa',
        public readonly int $expiresInMinutes = 10,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[{$this->brandName}] Mã xác nhận tài khoản",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.verification-otp',
            text: 'emails.auth.verification-otp-text',
            with: [
                'userName' => $this->userName,
                'code' => $this->code,
                'brandName' => $this->brandName,
                'expiresInMinutes' => $this->expiresInMinutes,
            ],
        );
    }
}
