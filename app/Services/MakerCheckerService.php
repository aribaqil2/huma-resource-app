<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Employee;

/**
 * Maker-checker: pembuat/peng-generate tidak boleh menyetujui atau
 * menandai dibayar pekerjaannya sendiri.
 *
 * Jalan keluar perusahaan satu HR bersifat eksplisit: pengaturan
 * perusahaan "izinkan maker-checker dilewati bila satu HR" (default
 * mati, perubahan tercatat audit). Bypass hanya berlaku bila benar-
 * benar hanya ada satu karyawan HR yang masih bekerja, dan pemakaiannya
 * dicatat audit log oleh pemanggil.
 */
class MakerCheckerService
{
    /**
     * Bolehkah $actor memeriksa pekerjaan para $makerIds?
     *
     * @param  list<int|null>  $makerIds  pembuat/peng-generate (null diabaikan)
     * @return array{allowed: bool, bypassed: bool, reason: ?string}
     */
    public function check(Employee $actor, array $makerIds): array
    {
        $makerIds = array_values(array_filter(
            array_map(fn ($id) => $id !== null ? (int) $id : null, $makerIds)
        ));

        if (! in_array($actor->id, $makerIds, true)) {
            return ['allowed' => true, 'bypassed' => false, 'reason' => null];
        }

        if ($this->singleHrBypassActive()) {
            return ['allowed' => true, 'bypassed' => true, 'reason' => null];
        }

        return [
            'allowed' => false,
            'bypassed' => false,
            'reason' => 'Maker-checker: pembuat/peng-generate tidak boleh menyetujui '
                .'pekerjaannya sendiri. Minta HR lain, atau aktifkan pengaturan '
                .'"izinkan maker-checker dilewati bila satu HR" di profil perusahaan '
                .'bila perusahaan hanya memiliki satu HR.',
        ];
    }

    public function singleHrBypassActive(): bool
    {
        return (bool) CompanySetting::current()->allow_single_hr_maker_checker_bypass
            && $this->workingHrCount() <= 1;
    }

    public function workingHrCount(): int
    {
        return Employee::query()
            ->working()
            ->whereHas('role', fn ($query) => $query->where('title', 'HR'))
            ->count();
    }
}
