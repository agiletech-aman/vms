<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * One e-mail layout for every alert type: a heading, an intro line and a table of rows.
 */
class AlertMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<int, array<string, string>> $rows each row is column => value
     */
    public function __construct(
        public string $subjectLine,
        public string $heading,
        public string $intro,
        public array $rows,
        public string $color = '#c0392b',
        public ?string $attachmentData = null,
        public string $attachmentName = 'alerts.xlsx',
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.alert');
    }

    public function attachments(): array
    {
        if ($this->attachmentData === null) {
            return [];
        }

        $data = $this->attachmentData;
        return [
            Attachment::fromData(fn () => $data, $this->attachmentName)
                ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }
}
