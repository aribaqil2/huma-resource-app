<?php

namespace App\Services;

use App\Mail\PayslipMail;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayslipDelivery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Kirim pemberitahuan slip gaji via email (Laravel Mail) dan WhatsApp
 * (gateway Fonnte, hanya bila FONNTE_TOKEN terisi di .env).
 *
 * Pesan hanya pemberitahuan ringkas + tautan slip yang membutuhkan
 * login; nominal gaji tidak pernah dikirim ke email/gateway pihak
 * ketiga. Setiap percobaan dicatat di payslip_deliveries dengan status
 * sent/failed. Email dikirim langsung (mailer aplikasi; antrean dapat
 * diaktifkan dengan mengganti Mail::to()->send menjadi ->queue bila
 * worker antrean database berjalan).
 */
class PayslipDeliveryService
{
    public function __construct(private AuditLogger $audit) {}

    public function whatsappConfigured(): bool
    {
        return filled(config('payroll.whatsapp.fonnte_token'));
    }

    public function sendEmail(Payroll $payroll, Employee $actor): PayslipDelivery
    {
        $payroll->loadMissing(['employee', 'period']);
        $destination = $payroll->employee?->email;

        try {
            if (! $destination) {
                throw new \RuntimeException('Email karyawan belum diisi.');
            }

            Mail::to($destination)->send(
                new PayslipMail($payroll, CompanySetting::current())
            );

            return $this->record($payroll, $actor, PayslipDelivery::CHANNEL_EMAIL,
                $destination, PayslipDelivery::STATUS_SENT);
        } catch (Throwable $exception) {
            return $this->record($payroll, $actor, PayslipDelivery::CHANNEL_EMAIL,
                $destination, PayslipDelivery::STATUS_FAILED, $exception->getMessage());
        }
    }

    public function sendWhatsapp(Payroll $payroll, Employee $actor): PayslipDelivery
    {
        $payroll->loadMissing(['employee', 'period']);
        $destination = $payroll->employee?->whatsapp_number
            ?: $payroll->employee?->phone_number;

        try {
            if (! $this->whatsappConfigured()) {
                throw new \RuntimeException(
                    'WhatsApp belum dikonfigurasi: isi FONNTE_TOKEN di .env.'
                );
            }

            if (! $destination) {
                throw new \RuntimeException('Nomor WhatsApp karyawan belum diisi.');
            }

            $company = CompanySetting::current();
            $message = "Halo {$payroll->employee_name}, slip gaji periode "
                .$payroll->period?->label()." dari {$company->name} sudah tersedia. "
                .'Lihat slip (perlu login): '.route('payrolls.show', $payroll);

            $response = Http::withHeaders([
                'Authorization' => config('payroll.whatsapp.fonnte_token'),
            ])->post(config('payroll.whatsapp.fonnte_endpoint'), [
                'target' => $destination,
                'message' => $message,
            ]);

            if ($response->failed()) {
                throw new \RuntimeException(
                    'Gateway WhatsApp menolak pengiriman (HTTP '.$response->status().').'
                );
            }

            return $this->record($payroll, $actor, PayslipDelivery::CHANNEL_WHATSAPP,
                $destination, PayslipDelivery::STATUS_SENT);
        } catch (Throwable $exception) {
            return $this->record($payroll, $actor, PayslipDelivery::CHANNEL_WHATSAPP,
                $destination, PayslipDelivery::STATUS_FAILED, $exception->getMessage());
        }
    }

    private function record(
        Payroll $payroll,
        Employee $actor,
        string $channel,
        ?string $destination,
        string $status,
        ?string $error = null,
    ): PayslipDelivery {
        $delivery = PayslipDelivery::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $payroll->employee_id,
            'channel' => $channel,
            'destination' => $destination,
            'status' => $status,
            'error_message' => $error,
            'sent_by' => $actor->id,
            'sent_at' => now(),
        ]);

        $this->audit->log('payslip_delivery', $payroll,
            "Pemberitahuan slip {$payroll->employee_name} via {$channel}: {$status}",
            null, ['channel' => $channel, 'status' => $status], $actor);

        return $delivery;
    }
}
