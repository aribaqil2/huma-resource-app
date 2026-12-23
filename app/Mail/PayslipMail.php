<?php

namespace App\Mail;

use App\Models\CompanySetting;
use App\Models\Payroll;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Pemberitahuan slip gaji tersedia.
 *
 * Isi email sengaja ringkas dan TIDAK memuat nominal gaji: karyawan
 * membuka tautan slip yang membutuhkan login, sehingga data gaji tidak
 * tersebar ke kotak surat/gateway pihak ketiga.
 */
class PayslipMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Payroll $payroll,
        public CompanySetting $company,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Slip Gaji '.$this->payroll->period?->label()
                .' - '.$this->company->name,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.payslip',
            with: [
                'employeeName' => $this->payroll->employee_name
                    ?? $this->payroll->employee?->fullname,
                'periodLabel' => $this->payroll->period?->label(),
                'companyName' => $this->company->name,
                'payslipUrl' => route('payrolls.show', $this->payroll),
            ],
        );
    }
}
