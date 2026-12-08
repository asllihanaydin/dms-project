<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $reportName,
        public string $filePath,
        public string $extension = 'csv',
        public string $mimeType = 'text/csv'
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '📊 Otomatik Sistem Raporu: ' . $this->reportName,
        );
    }

    public function content(): Content
    {
        $safeTitle = e($this->reportName);

        return new Content(
            htmlString: "<h3>KÖKSAN DMS Otomatik Raporlama Sistemi</h3><p>Talep etmiş olduğunuz <strong>{$safeTitle}</strong> başlıklı rapor ektedir.</p><p>İyi çalışmalar.</p>"
        );
    }

    public function attachments(): array
    {
        $safeFileName = preg_replace('/[\\\\\/:*?"<>|]+/', '_', trim($this->reportName)) ?: 'rapor';
        $ext = ltrim(strtolower($this->extension), '.') ?: 'csv';

        return [
            Attachment::fromPath($this->filePath)
                ->as($safeFileName . '.' . $ext)
                ->withMime($this->mimeType ?: 'text/csv'),
        ];
    }
}
