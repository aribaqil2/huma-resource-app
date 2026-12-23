<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Department;
use App\Models\JobOpening;
use App\Services\RecruitmentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kelola lowongan (Fase 6A): HR mengelola semua; Manager hanya
 * melihat lowongan departemennya (termasuk yang ia kepalai).
 */
class JobOpeningController extends Controller
{
    use CurrentEmployee;

    public function __construct(private RecruitmentService $recruitment) {}

    public function index()
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null
            && ($actor->isHr() || $actor->hasPermission('recruitment.view')), 403);

        $openings = JobOpening::query()
            ->with('department')
            ->withCount('applications')
            ->when(! $actor->isHr(), fn ($query) => $query
                ->where(function ($query) use ($actor) {
                    $query->where('department_id', $actor->department_id)
                        ->orWhereHas('department', fn ($query) => $query
                            ->where('head_employee_id', $actor->id));
                }))
            ->latest('id')
            ->get();

        return view('recruitment.openings.index', [
            'openings' => $openings,
            'isHr' => $actor->isHr(),
        ]);
    }

    public function create()
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        return view('recruitment.openings.create', [
            'departments' => Department::orderBy('name')->get(),
            'opening' => new JobOpening,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        $opening = $this->recruitment->createOpening(
            $this->validatedData($request),
            $this->currentEmployee(),
        );

        return redirect()->route('recruitment.openings.show', $opening)
            ->with('success', 'Lowongan berhasil dibuat.');
    }

    public function show(JobOpening $opening)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null
            && $this->recruitment->isRelatedManager($actor, $opening), 403);

        $opening->load(['department', 'creator']);
        $applications = $opening->applications()->get();

        return view('recruitment.openings.show', [
            'opening' => $opening,
            'applications' => $applications,
            'isHr' => $actor->isHr(),
        ]);
    }

    public function edit(JobOpening $opening)
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        return view('recruitment.openings.edit', [
            'departments' => Department::orderBy('name')->get(),
            'opening' => $opening,
        ]);
    }

    public function update(Request $request, JobOpening $opening)
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        $this->recruitment->updateOpening(
            $opening,
            $this->validatedData($request),
            $this->currentEmployee(),
        );

        return redirect()->route('recruitment.openings.show', $opening)
            ->with('success', 'Lowongan berhasil diubah.');
    }

    public function destroy(JobOpening $opening)
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        $opening->delete();

        return redirect()->route('recruitment.openings.index')
            ->with('success', 'Lowongan berhasil dihapus.');
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'department_id' => ['required', 'exists:departments,id'],
            'location' => ['nullable', 'string', 'max:100'],
            'employment_type' => ['required', Rule::in(array_keys(JobOpening::EMPLOYMENT_TYPES))],
            'description' => ['nullable', 'string', 'max:10000'],
            'qualifications' => ['nullable', 'string', 'max:10000'],
            'salary_min' => ['nullable', 'numeric', 'min:0'],
            'salary_max' => ['nullable', 'numeric', 'min:0'],
            'quota' => ['required', 'integer', 'min:1', 'max:1000'],
            'closing_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(array_keys(JobOpening::STATUSES))],
        ]);

        if (($validated['salary_min'] ?? null) !== null
            && ($validated['salary_max'] ?? null) !== null
            && $validated['salary_max'] < $validated['salary_min']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'salary_max' => 'Gaji maksimum tidak boleh lebih kecil dari gaji minimum.',
            ]);
        }

        $validated['show_salary'] = $request->boolean('show_salary');

        return $validated;
    }
}
