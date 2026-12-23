<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Catatan pengiriman pemberitahuan slip gaji (email/WhatsApp). */
class PayslipDelivery extends Model
{
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'payroll_id', 'employee_id', 'channel', 'destination',
        'status', 'error_message', 'sent_by', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function payroll()
    {
        return $this->belongsTo(Payroll::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function sender()
    {
        return $this->belongsTo(Employee::class, 'sent_by');
    }

    /** Tujuan tersamar untuk tampilan, mis. ****1234 / a***@x.com. */
    public function maskedDestination(): ?string
    {
        if (! $this->destination) {
            return null;
        }

        if (str_contains($this->destination, '@')) {
            [$name, $domain] = explode('@', $this->destination, 2);

            return substr($name, 0, 1).'***@'.$domain;
        }

        return '****'.substr($this->destination, -4);
    }
}
