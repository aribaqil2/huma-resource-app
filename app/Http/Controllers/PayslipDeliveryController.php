<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Services\PayslipDeliveryService;

/**
 * Tombol kirim pemberitahuan slip gaji (HR): per karyawan atau satu
 * periode, via email/WhatsApp. Status terkirim/gagal tercatat.
 */
class PayslipDeliveryController extends Controller
{
    use CurrentEmployee;

    public function __construct(private PayslipDeliveryService $delivery) {}

    public function sendEmail(Payroll $payroll)
    {
        $result = $this->delivery->sendEmail($payroll, $this->currentEmployee());

        return back()->with(
            $result->status === 'sent' ? 'success' : 'error',
            $result->status === 'sent'
                ? "Pemberitahuan slip terkirim ke email {$payroll->employee_name}."
                : 'Gagal mengirim email: '.$result->error_message
        );
    }

    public function sendWhatsapp(Payroll $payroll)
    {
        $result = $this->delivery->sendWhatsapp($payroll, $this->currentEmployee());

        return back()->with(
            $result->status === 'sent' ? 'success' : 'error',
            $result->status === 'sent'
                ? "Pemberitahuan slip terkirim ke WhatsApp {$payroll->employee_name}."
                : 'Gagal mengirim WhatsApp: '.$result->error_message
        );
    }

    public function sendPeriodEmail(PayrollPeriod $payrollPeriod)
    {
        return $this->sendPeriod($payrollPeriod, 'email');
    }

    public function sendPeriodWhatsapp(PayrollPeriod $payrollPeriod)
    {
        return $this->sendPeriod($payrollPeriod, 'whatsapp');
    }

    private function sendPeriod(PayrollPeriod $period, string $channel)
    {
        $actor = $this->currentEmployee();
        $sent = 0;
        $failed = 0;

        foreach ($period->payrolls as $payroll) {
            $result = $channel === 'email'
                ? $this->delivery->sendEmail($payroll, $actor)
                : $this->delivery->sendWhatsapp($payroll, $actor);

            $result->status === 'sent' ? $sent++ : $failed++;
        }

        return back()->with($failed === 0 ? 'success' : 'error',
            "Pemberitahuan slip via {$channel}: {$sent} terkirim, {$failed} gagal. "
            .'Detail status tercatat per karyawan.');
    }
}
