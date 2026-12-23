<?php

namespace App\Services;

use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Models\OnboardingChecklist;
use App\Models\OnboardingChecklistItem;
use App\Models\OnboardingTemplate;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Onboarding & offboarding checklist (Fase 6B).
 *
 * - Template item dikelola HR; item bawaan di-seed idempotent lewat
 *   ensureDefaultTemplates() (dipanggil seeder dan, sebagai jaring
 *   pengaman, saat checklist dibuat bila template tipe itu kosong).
 * - Checklist dibuat sekali per karyawan per tipe: pemicu berulang
 *   (mis. status diubah resign dua kali) mengembalikan yang sudah ada.
 * - Item hanya boleh dicentang penanggung jawabnya atau HR.
 * - Offboarding menonaktifkan akun login karyawan (users.is_active)
 *   dan mencabut sesi aktifnya.
 */
class OnboardingService
{
    /** Item bawaan: [judul, penanggung jawab]. Urutan = urutan tampil. */
    public const DEFAULT_ITEMS = [
        OnboardingTemplate::TYPE_ONBOARDING => [
            ['Lengkapi data pribadi', 'employee'],
            ['Unggah dokumen pribadi', 'employee'],
            ['Buat akun aplikasi', 'it'],
            ['Serah terima aset kerja', 'hr'],
            ['Baca SOP perusahaan', 'employee'],
            ['Perkenalan dengan tim', 'supervisor'],
            ['Tetapkan atasan langsung', 'hr'],
        ],
        OnboardingTemplate::TYPE_OFFBOARDING => [
            ['Serah terima aset perusahaan', 'hr'],
            ['Cabut akses akun dan sistem', 'it'],
            ['Serah terima pekerjaan', 'supervisor'],
            ['Dokumen keluar (paklaring)', 'hr'],
        ],
    ];

    public function __construct(
        private AuditLogger $audit,
        private LeaveService $leave,
        private NotificationService $notifications,
    ) {}

    /** Seed item bawaan; aman dijalankan berulang (unique type+title). */
    public function ensureDefaultTemplates(): void
    {
        foreach (self::DEFAULT_ITEMS as $type => $items) {
            foreach ($items as $index => [$title, $responsible]) {
                OnboardingTemplate::firstOrCreate(
                    ['type' => $type, 'title' => $title],
                    [
                        'responsible_role' => $responsible,
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ],
                );
            }
        }
    }

    /**
     * Buat checklist onboarding karyawan baru (konversi kandidat atau
     * pembuatan manual). Mengembalikan checklist lama bila sudah ada.
     */
    public function startOnboarding(Employee $employee, ?Employee $actor = null): OnboardingChecklist
    {
        return $this->createChecklist($employee, OnboardingTemplate::TYPE_ONBOARDING, $actor);
    }

    /**
     * Mulai offboarding: checklist + nonaktifkan akun login + cabut
     * sesi. Dipanggil saat status karyawan menjadi resigned/terminated.
     */
    public function startOffboarding(Employee $employee, ?Employee $actor = null): OnboardingChecklist
    {
        $checklist = $this->createChecklist($employee, OnboardingTemplate::TYPE_OFFBOARDING, $actor);

        $this->deactivateUser($employee, $actor);

        $this->notifications->notifyHr(
            'offboarding_started',
            'Offboarding dimulai',
            "Karyawan {$employee->fullname} berstatus {$employee->statusLabel()}; "
                .'checklist offboarding dibuat dan akun login dinonaktifkan.',
            route('onboarding.show', $checklist),
            ['employee_id' => $employee->id],
            $actor?->id,
        );

        return $checklist;
    }

    /** Aktifkan kembali akun login (status karyawan kembali bekerja). */
    public function reactivateUser(Employee $employee, ?Employee $actor = null): void
    {
        $user = User::where('employee_id', $employee->id)->first();

        if ($user === null || $user->is_active) {
            return;
        }

        $user->forceFill(['is_active' => true])->save();

        $this->audit->log('updated', $user,
            "Akun login {$employee->fullname} diaktifkan kembali",
            ['is_active' => false], ['is_active' => true], $actor);
    }

    /**
     * Centang / batalkan centang satu item. Hanya penanggung jawab
     * item atau HR; status checklist disinkronkan dengan progres.
     */
    public function setItemCompleted(
        OnboardingChecklistItem $item,
        Employee $actor,
        bool $completed,
        ?string $notes = null,
    ): OnboardingChecklistItem {
        $checklist = $item->checklist()->with('employee')->firstOrFail();

        if (! $this->canCompleteItem($actor, $checklist, $item)) {
            throw ValidationException::withMessages([
                'item' => 'Item ini hanya boleh dicentang oleh penanggung jawabnya atau HR.',
            ]);
        }

        $item->update([
            'completed_at' => $completed ? now() : null,
            'completed_by' => $completed ? $actor->id : null,
            'notes' => $notes ?? $item->notes,
        ]);

        $this->syncChecklistStatus($checklist);

        $this->audit->log('updated', $item,
            "Item {$checklist->typeLabel()} \"{$item->title}\" milik "
                ."{$checklist->employee?->fullname} "
                .($completed ? 'ditandai selesai' : 'dibatalkan selesainya'),
            null,
            ['completed' => $completed, 'progress' => $checklist->fresh()->progressPercent()],
            $actor);

        return $item->fresh();
    }

    /** HR selalu boleh; selain itu sesuai penanggung jawab item. */
    public function canCompleteItem(
        Employee $actor,
        OnboardingChecklist $checklist,
        OnboardingChecklistItem $item,
    ): bool {
        if ($actor->isHr()) {
            return true;
        }

        $employee = $checklist->employee;

        return match ($item->responsible_role) {
            'employee' => $employee !== null && $actor->id === $employee->id,
            'supervisor' => $employee !== null && $actor->id === $employee->supervisor_id,
            // Belum ada role IT khusus; role berjudul IT bila dibuat HR.
            'it' => $actor->role?->title === 'IT',
            default => false,
        };
    }

    /** Boleh melihat checklist: HR, pemilik, atau atasan pemilik. */
    public function canViewChecklist(Employee $actor, OnboardingChecklist $checklist): bool
    {
        return $actor->isHr()
            || $actor->id === $checklist->employee_id
            || $actor->id === $checklist->employee?->supervisor_id;
    }

    /** Aset pinjaman karyawan yang belum kembali (peringatan offboarding). */
    public function unreturnedAssets(Employee $employee): Collection
    {
        return AssetAssignment::query()
            ->with('asset')
            ->where('employee_id', $employee->id)
            ->whereNull('returned_at')
            ->orderBy('assigned_at')
            ->get();
    }

    /**
     * Catatan hak akhir untuk tampilan offboarding (tidak mengubah
     * payroll): gaji bersih payroll paid terakhir dan sisa cuti tahun ini.
     *
     * @return array{last_payroll: ?Payroll, leave_balance: array{quota: int, used: int, remaining: int}}
     */
    public function finalEntitlements(Employee $employee): array
    {
        $lastPayroll = Payroll::query()
            ->with('period')
            ->where('payrolls.employee_id', $employee->id)
            ->whereHas('period', fn ($query) => $query
                ->where('status', PayrollPeriod::STATUS_PAID))
            ->orderByDesc('pay_date')
            ->orderByDesc('payrolls.id')
            ->first();

        return [
            'last_payroll' => $lastPayroll,
            'leave_balance' => $this->leave->balance($employee),
        ];
    }

    private function createChecklist(
        Employee $employee,
        string $type,
        ?Employee $actor,
    ): OnboardingChecklist {
        $existing = OnboardingChecklist::query()
            ->where('employee_id', $employee->id)
            ->where('type', $type)
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        // Jaring pengaman bila seeder belum dijalankan di instalasi lama.
        if (! OnboardingTemplate::where('type', $type)->exists()) {
            $this->ensureDefaultTemplates();
        }

        $templates = OnboardingTemplate::query()
            ->where('type', $type)
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        $checklist = DB::transaction(function () use ($employee, $type, $actor, $templates) {
            $checklist = OnboardingChecklist::create([
                'employee_id' => $employee->id,
                'type' => $type,
                'status' => OnboardingChecklist::STATUS_IN_PROGRESS,
                'started_at' => now()->toDateString(),
                'created_by' => $actor?->id,
            ]);

            foreach ($templates as $template) {
                $checklist->items()->create([
                    'onboarding_template_id' => $template->id,
                    'title' => $template->title,
                    'description' => $template->description,
                    'responsible_role' => $template->responsible_role,
                    'sort_order' => $template->sort_order,
                ]);
            }

            return $checklist;
        });

        $this->audit->log('created', $checklist,
            "Checklist {$checklist->typeLabel()} dibuat untuk {$employee->fullname} "
                ."({$templates->count()} item)",
            null,
            ['employee_id' => $employee->id, 'type' => $type],
            $actor);

        return $checklist;
    }

    private function syncChecklistStatus(OnboardingChecklist $checklist): void
    {
        $total = $checklist->items()->count();
        $done = $checklist->items()->whereNotNull('completed_at')->count();
        $completed = $total > 0 && $done === $total;

        $checklist->update([
            'status' => $completed
                ? OnboardingChecklist::STATUS_COMPLETED
                : OnboardingChecklist::STATUS_IN_PROGRESS,
            'completed_at' => $completed ? ($checklist->completed_at ?? now()) : null,
        ]);
    }

    /** Nonaktifkan akun login karyawan dan cabut sesi aktifnya. */
    private function deactivateUser(Employee $employee, ?Employee $actor): void
    {
        $user = User::where('employee_id', $employee->id)->first();

        if ($user === null) {
            return;
        }

        if ($user->is_active) {
            // remember_token diganti agar cookie "remember me" lama mati.
            $user->forceFill([
                'is_active' => false,
                'remember_token' => Str::random(60),
            ])->save();

            $this->audit->log('updated', $user,
                "Akun login {$employee->fullname} dinonaktifkan (offboarding)",
                ['is_active' => true], ['is_active' => false], $actor);
        }

        // Cabut sesi yang sedang berjalan (driver database). Di driver
        // lain baris ini tidak ada; login berikutnya tetap ditolak
        // oleh cek is_active di AuthenticatedSessionController.
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
