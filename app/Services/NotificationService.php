<?php

namespace App\Services;

use App\Mail\ImportantNotificationMail;
use App\Models\AppNotification;
use App\Models\Employee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifikasi dalam aplikasi (Fase 5F).
 *
 * Semua notifikasi tersimpan di app_notifications. Email hanya untuk
 * tipe penting (config operations.notifications.email_types) dan hanya
 * bila mailer benar-benar terkonfigurasi (bukan log/array) serta
 * karyawan punya email; kegagalan kirim email tidak menggagalkan
 * proses bisnis yang memicu notifikasi.
 */
class NotificationService
{
    /**
     * Buat satu notifikasi untuk karyawan.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function notify(
        Employee|int $employee,
        string $type,
        string $title,
        string $message,
        ?string $url = null,
        ?array $data = null,
    ): AppNotification {
        $employeeId = $employee instanceof Employee ? $employee->id : $employee;

        $notification = AppNotification::create([
            'employee_id' => $employeeId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'url' => $url,
            'data' => $data,
        ]);

        $this->maybeSendEmail($notification,
            $employee instanceof Employee ? $employee : Employee::find($employeeId));

        return $notification;
    }

    /**
     * Notifikasi yang sama ke banyak karyawan (duplikat id dibuang).
     *
     * @param  iterable<Employee|int>  $employees
     * @param  array<string, mixed>|null  $data
     * @return Collection<int, AppNotification>
     */
    public function notifyMany(
        iterable $employees,
        string $type,
        string $title,
        string $message,
        ?string $url = null,
        ?array $data = null,
    ): Collection {
        $seen = [];
        $created = collect();

        foreach ($employees as $employee) {
            $id = $employee instanceof Employee ? $employee->id : (int) $employee;
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $created->push($this->notify($employee, $type, $title, $message, $url, $data));
        }

        return $created;
    }

    /** Karyawan HR yang masih bekerja (penerima notifikasi HR). */
    public function hrEmployees(): Collection
    {
        return Employee::query()
            ->working()
            ->whereHas('role', fn ($query) => $query->where('title', 'HR'))
            ->orderBy('fullname')
            ->get();
    }

    /** @param array<string, mixed>|null $data */
    public function notifyHr(
        string $type,
        string $title,
        string $message,
        ?string $url = null,
        ?array $data = null,
        ?int $exceptEmployeeId = null,
    ): Collection {
        $recipients = $this->hrEmployees()
            ->reject(fn (Employee $hr) => $hr->id === $exceptEmployeeId);

        return $this->notifyMany($recipients, $type, $title, $message, $url, $data);
    }

    /**
     * Seperti notify(), tetapi dilewati bila notifikasi dengan
     * dedupe_key yang sama sudah pernah dibuat untuk karyawan ini.
     * Dipakai pengingat harian: kunci memuat tanggal sehingga jalan
     * dua kali pada hari yang sama tidak menggandakan, tetapi besok
     * pengingat yang sama boleh terkirim lagi.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function notifyOnce(
        Employee|int $employee,
        string $dedupeKey,
        string $type,
        string $title,
        string $message,
        ?string $url = null,
        ?array $data = null,
    ): ?AppNotification {
        $employeeId = $employee instanceof Employee ? $employee->id : $employee;

        $exists = AppNotification::query()
            ->where('employee_id', $employeeId)
            ->where('data->dedupe_key', $dedupeKey)
            ->exists();

        if ($exists) {
            return null;
        }

        return $this->notify($employee, $type, $title, $message, $url,
            array_merge($data ?? [], ['dedupe_key' => $dedupeKey]));
    }

    public function unreadCount(Employee|int $employee): int
    {
        return AppNotification::query()
            ->where('employee_id', $employee instanceof Employee ? $employee->id : $employee)
            ->whereNull('read_at')
            ->count();
    }

    /** @return Collection<int, AppNotification> terbaru dulu */
    public function listFor(Employee|int $employee, int $limit = 100, bool $onlyUnread = false): Collection
    {
        return AppNotification::query()
            ->where('employee_id', $employee instanceof Employee ? $employee->id : $employee)
            ->when($onlyUnread, fn ($query) => $query->whereNull('read_at'))
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /** Tandai satu notifikasi milik karyawan sebagai dibaca. */
    public function markRead(Employee|int $employee, int $notificationId): ?AppNotification
    {
        $notification = AppNotification::query()
            ->where('employee_id', $employee instanceof Employee ? $employee->id : $employee)
            ->find($notificationId);

        if ($notification !== null && $notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return $notification;
    }

    /** Tandai semua notifikasi karyawan dibaca; mengembalikan jumlahnya. */
    public function markAllRead(Employee|int $employee): int
    {
        return AppNotification::query()
            ->where('employee_id', $employee instanceof Employee ? $employee->id : $employee)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    private function maybeSendEmail(AppNotification $notification, ?Employee $employee): void
    {
        $emailTypes = config('operations.notifications.email_types',
            ['approval_request', 'announcement', 'contract_expiry']);

        if (! in_array($notification->type, $emailTypes, true)
            || $employee === null
            || empty($employee->email)
            || in_array(config('mail.default'), ['log', 'array', null], true)) {
            return;
        }

        try {
            Mail::to($employee->email)
                ->send(new ImportantNotificationMail($notification, $employee));
        } catch (Throwable $exception) {
            Log::warning('Gagal mengirim email notifikasi penting', [
                'notification_id' => $notification->id,
                'employee_id' => $employee->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
