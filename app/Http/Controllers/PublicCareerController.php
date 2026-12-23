<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\JobOpening;
use App\Services\RecruitmentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Halaman karier publik tanpa login (Fase 6A).
 *
 * Hanya lowongan published yang belum lewat tanggal tutup yang
 * tampil; data internal (kuota terisi, kandidat, gaji tanpa flag
 * tampil) tidak pernah dikirim ke view publik.
 */
class PublicCareerController extends Controller
{
    public function __construct(private RecruitmentService $recruitment) {}

    public function index()
    {
        $openings = JobOpening::query()
            ->publiclyVisible()
            ->with('department')
            ->orderByDesc('created_at')
            ->get();

        return view('careers.index', [
            'company' => CompanySetting::current(),
            'openings' => $openings,
        ]);
    }

    public function show(JobOpening $opening)
    {
        abort_unless($opening->isPubliclyVisible(), 404);

        $opening->load('department');

        return view('careers.show', [
            'company' => CompanySetting::current(),
            'opening' => $opening,
        ]);
    }

    public function storeApplication(Request $request, JobOpening $opening)
    {
        abort_unless($opening->isPubliclyVisible(), 404);

        // Honeypot: field tersembunyi yang hanya diisi bot. Diam-diam
        // arahkan ke halaman terima kasih tanpa menyimpan lamaran.
        if ($request->filled('website')) {
            return redirect()->route('careers.thanks');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('job_applications', 'email')
                    ->where('job_opening_id', $opening->id),
            ],
            'phone' => ['required', 'string', 'max:30'],
            'cv' => ['required', 'file', 'mimes:pdf', 'max:5120'],
            'cover_letter' => ['nullable', 'string', 'max:5000'],
            'portfolio_url' => ['nullable', 'url', 'max:255'],
            'privacy_consent' => ['accepted'],
        ], [
            'email.unique' => 'Email ini sudah pernah melamar lowongan ini.',
            'cv.mimes' => 'CV harus berupa file PDF.',
            'cv.max' => 'CV maksimal 5 MB.',
            'privacy_consent.accepted' => 'Persetujuan privasi wajib dicentang.',
        ]);

        $this->recruitment->apply($opening, $validated, $request->file('cv'));

        return redirect()->route('careers.thanks');
    }

    public function thanks()
    {
        return view('careers.thanks', [
            'company' => CompanySetting::current(),
        ]);
    }
}
