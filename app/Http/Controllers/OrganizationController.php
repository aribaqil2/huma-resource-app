<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Services\OrganizationService;

/**
 * Struktur organisasi: pohon siapa melapor ke siapa.
 * Terlihat semua karyawan login, hanya nama/jabatan/departemen/cabang
 * (tanpa gaji, kontak, atau data sensitif lain).
 */
class OrganizationController extends Controller
{
    use CurrentEmployee;

    public function index(OrganizationService $organization)
    {
        abort_unless($this->hasPermission('organization.view'), 403);

        return view('organization.index', [
            'tree' => $organization->tree(),
        ]);
    }
}
