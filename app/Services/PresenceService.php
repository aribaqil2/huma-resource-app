<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\Presence;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Aturan presensi harian.
 *
 * late_minutes adalah menit keterlambatan dari jam mulai kerja perusahaan;
 * status menjadi "late" hanya bila keterlambatan melewati toleransi.
 * Kolom lama check_in/check_out (tipe date, NOT NULL) selalu disinkronkan
 * dengan tanggal checked_in_at/checked_out_at; sebelum check out,
 * check_out diisi tanggal yang sama sebagai penanda belum pulang.
 */
class PresenceService
{
    /**
     * Check in karyawan untuk hari ini. Menolak check in kedua di hari
     * yang sama dengan ValidationException berkunci "check_in".
     */
    public function checkIn(
        Employee $employee,
        ?string $locationType = Presence::LOCATION_OFFICE,
        ?string $notes = null,
        ?Carbon $now = null,
        array $extra = [],
    ): Presence {
        $now = ($now ?? now())->copy();
        $locationType = $this->validateLocationType($locationType);

        $existing = $this->findForDate($employee->id, $now->toDateString());

        if ($existing && ! $existing->trashed()) {
            throw ValidationException::withMessages([
                'check_in' => 'Anda sudah check in hari ini.',
            ]);
        }

        $presence = $existing ?? new Presence(['employee_id' => $employee->id]);

        return $this->fillAndSave($presence, [
            'employee_id' => $employee->id,
            'date' => $now->toDateString(),
            'checked_in_at' => $now,
            'checked_out_at' => null,
            'location_type' => $locationType,
            'notes' => $notes,
            'latitude' => $extra['latitude'] ?? null,
            'longitude' => $extra['longitude'] ?? null,
        ]);
    }

    /**
     * Check out presensi hari ini. Wajib sudah check in dan belum check
     * out; bila tidak, ValidationException berkunci "check_out".
     */
    public function checkOut(Employee $employee, ?Carbon $now = null): Presence
    {
        $now = ($now ?? now())->copy();
        $presence = $this->findForDate($employee->id, $now->toDateString());

        if (! $presence || $presence->trashed() || ! $presence->checked_in_at) {
            throw ValidationException::withMessages([
                'check_out' => 'Anda belum check in hari ini.',
            ]);
        }

        if ($presence->checked_out_at) {
            throw ValidationException::withMessages([
                'check_out' => 'Anda sudah check out hari ini.',
            ]);
        }

        if ($now->lessThanOrEqualTo($presence->checked_in_at)) {
            throw ValidationException::withMessages([
                'check_out' => 'Jam check out harus setelah jam check in.',
            ]);
        }

        return $this->fillAndSave($presence, [
            'employee_id' => $presence->employee_id,
            'date' => $presence->date->toDateString(),
            'checked_in_at' => $presence->checked_in_at,
            'checked_out_at' => $now,
            'location_type' => $presence->location_type,
            'notes' => $presence->notes,
            'latitude' => $presence->latitude,
            'longitude' => $presence->longitude,
            // Status kehadiran ditentukan saat check in; check out tidak
            // mengubah hadir/terlambat.
            'status' => $presence->status,
        ]);
    }

    /**
     * Catat presensi manual oleh HR.
     *
     * Kunci $data: employee_id (atau employee), date, checked_in_at,
     * checked_out_at, status (opsional; bila kosong dihitung dari jam
     * masuk, atau "absent" bila tidak ada jam masuk), location_type,
     * notes, latitude, longitude.
     */
    public function manualRecord(array $data): Presence
    {
        $employeeId = $this->resolveEmployeeId($data);
        $date = $this->resolveDate($data);
        $existing = $this->findForDate($employeeId, $date);

        if ($existing && ! $existing->trashed()) {
            throw ValidationException::withMessages([
                'date' => 'Karyawan tersebut sudah memiliki presensi pada tanggal ini.',
            ]);
        }

        $presence = $existing ?? new Presence(['employee_id' => $employeeId]);

        return $this->fillAndSave($presence, array_merge($data, [
            'employee_id' => $employeeId,
            'date' => $date,
        ]));
    }

    /**
     * Perbarui presensi (HR/owner) dan hitung ulang late/work/status.
     * Status hanya dipaksa bila kunci "status" terisi; bila kosong status
     * dihitung ulang dari jam masuk.
     */
    public function updateRecord(Presence $presence, array $data): Presence
    {
        $employeeId = $this->resolveEmployeeId($data, $presence->employee_id);
        $date = $this->resolveDate($data, $presence->date?->toDateString());

        $duplicate = Presence::withTrashed()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $date)
            ->whereKeyNot($presence->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'date' => 'Karyawan tersebut sudah memiliki presensi pada tanggal ini.',
            ]);
        }

        return $this->fillAndSave($presence, array_merge([
            'checked_in_at' => $presence->checked_in_at,
            'checked_out_at' => $presence->checked_out_at,
            'location_type' => $presence->location_type,
            'notes' => $presence->notes,
            'latitude' => $presence->latitude,
            'longitude' => $presence->longitude,
        ], $data, [
            'employee_id' => $employeeId,
            'date' => $date,
        ]));
    }

    private function fillAndSave(Presence $presence, array $data): Presence
    {
        $company = CompanySetting::current();
        $checkedInAt = $this->parseDateTime($data['checked_in_at'] ?? null);
        $checkedOutAt = $this->parseDateTime($data['checked_out_at'] ?? null);
        $date = $data['date'];

        if ($checkedInAt && $checkedOutAt && $checkedOutAt->lessThanOrEqualTo($checkedInAt)) {
            throw ValidationException::withMessages([
                'checked_out_at' => 'Jam pulang harus setelah jam masuk.',
            ]);
        }

        $lateMinutes = $checkedInAt ? $this->lateMinutes($checkedInAt, $company) : 0;
        $workMinutes = ($checkedInAt && $checkedOutAt)
            ? (int) $checkedInAt->diffInMinutes($checkedOutAt)
            : 0;

        $status = $data['status'] ?? null;
        if (! $status) {
            $status = $checkedInAt
                ? ($lateMinutes > (int) $company->late_tolerance_minutes
                    ? Presence::STATUS_LATE
                    : Presence::STATUS_PRESENT)
                : Presence::STATUS_ABSENT;
        }

        // Baris soft-deleted hari yang sama dipulihkan (unique employee+date
        // juga berlaku untuk baris terhapus), bukan dibuat baris baru.
        $presence->deleted_at = null;
        $presence->fill([
            'employee_id' => $data['employee_id'],
            'date' => $date,
            'checked_in_at' => $checkedInAt,
            'checked_out_at' => $checkedOutAt,
            'late_minutes' => $lateMinutes,
            'work_minutes' => $workMinutes,
            'status' => $status,
            'location_type' => $this->validateLocationType($data['location_type'] ?? null),
            'notes' => $data['notes'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            // Sinkron kolom lama (date, NOT NULL).
            'check_in' => $checkedInAt?->toDateString() ?? $date,
            'check_out' => $checkedOutAt?->toDateString() ?? $date,
        ]);
        $presence->save();

        return $presence->fresh();
    }

    private function lateMinutes(Carbon $checkedInAt, CompanySetting $company): int
    {
        $scheduled = $checkedInAt->copy()
            ->setTimeFromTimeString($company->workStartTime().':00');

        return max(0, (int) $scheduled->diffInMinutes($checkedInAt, false));
    }

    private function findForDate(int $employeeId, string $date): ?Presence
    {
        return Presence::withTrashed()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $date)
            ->first();
    }

    private function validateLocationType(?string $locationType): string
    {
        $locationType = $locationType ?: Presence::LOCATION_OFFICE;

        if (! array_key_exists($locationType, Presence::LOCATIONS)) {
            throw ValidationException::withMessages([
                'location_type' => 'Lokasi kerja harus kantor atau WFH.',
            ]);
        }

        return $locationType;
    }

    private function resolveEmployeeId(array $data, ?int $fallback = null): int
    {
        $employeeId = $data['employee_id']
            ?? (($data['employee'] ?? null) instanceof Employee ? $data['employee']->id : null)
            ?? $fallback;

        if (! $employeeId) {
            throw ValidationException::withMessages([
                'employee_id' => 'Karyawan wajib dipilih.',
            ]);
        }

        return (int) $employeeId;
    }

    private function resolveDate(array $data, ?string $fallback = null): string
    {
        if (! empty($data['date'])) {
            return Carbon::parse($data['date'])->toDateString();
        }

        $checkedInAt = $this->parseDateTime($data['checked_in_at'] ?? null);

        return $checkedInAt?->toDateString() ?? $fallback ?? now()->toDateString();
    }

    private function parseDateTime(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof Carbon ? $value->copy() : Carbon::parse($value);
    }
}
