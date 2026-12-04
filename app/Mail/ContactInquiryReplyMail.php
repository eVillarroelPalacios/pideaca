<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactInquiryReplyMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $name;
    public int $caseId;
    public string $category;
    public string $replyBody;

    public function __construct(string $name, int $caseId, string $category, string $replyBody)
    {
        $this->name = $name;
        $this->caseId = $caseId;
        $this->category = $category;
        $this->replyBody = $replyBody;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Respuesta a tu consulta - PideAca',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.contact-inquiry-reply', text: 'emails.contact-inquiry-reply-text');
    }
}
