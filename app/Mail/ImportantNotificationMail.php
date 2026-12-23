<?php

namespace App\Mail;

use App\Models\AppNotification;
use App\Models\Employee;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email pendamping notifikasi penting (permintaan persetujuan,
 * pengumuman, kontrak berakhir). Isi ringkas; detail dibuka lewat
 * tautan aplikasi yang membutuhkan login.
 */
class ImportantNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public AppNotification $notification,
        public Employee $employee,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->notification->title);
    }

    public function content(): Content
    {
        $url = $this->notification->url;

        return new Content(
            view: 'emails.notification',
            with: [
                'employeeName' => $this->employee->fullname,
                'title' => $this->notification->title,
                'message' => $this->notification->message,
                // Path relatif dijadikan URL absolut aplikasi.
                'actionUrl' => $url === null ? url('/notifications')
                    : (str_starts_with($url, 'http') ? $url : url($url)),
            ],
        );
    }
}
