<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\OnboardingChecklist;
use App\Models\OnboardingChecklistItem;
use App\Services\OnboardingService;
use Illuminate\Http\Request;

/**
 * Checklist onboarding/offboarding (Fase 6B): HR melihat semua,
 * atasan melihat bawahannya, karyawan melihat miliknya. Item
 * dicentang penanggung jawabnya atau HR (diperiksa service).
 */
class OnboardingController extends Controller
{
    use CurrentEmployee;

    public function __construct(private OnboardingService $onboarding) {}

    public function index(Request $request)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $type = $request->query('type');

        $checklists = OnboardingChecklist::query()
            ->with(['employee.department', 'employee.supervisor', 'items'])
            ->when(! $actor->isHr(), fn ($query) => $query
                ->whereIn('employee_id', [$actor->id, ...$actor->teamMemberIds()]))
            ->when($type, fn ($query) => $query->where('type', $type))
            ->latest('id')
            ->get();

        return view('onboarding.index', [
            'checklists' => $checklists,
            'filters' => ['type' => $type],
            'isHr' => $actor->isHr(),
            'currentEmployeeId' => $actor->id,
        ]);
    }

    public function show(OnboardingChecklist $checklist)
    {
        $actor = $this->currentEmployee();
        $checklist->load(['employee.department', 'employee.supervisor', 'items.completer', 'creator']);

        abort_unless($actor !== null
            && $this->onboarding->canViewChecklist($actor, $checklist), 403);

        $employee = $checklist->employee;

        return view('onboarding.show', [
            'checklist' => $checklist,
            'isHr' => $actor->isHr(),
            'canComplete' => fn (OnboardingChecklistItem $item) => $this->onboarding
                ->canCompleteItem($actor, $checklist, $item),
            // Peringatan aset + catatan hak akhir hanya di offboarding,
            // dan hanya untuk HR/pemilik (bukan atasan).
            'unreturnedAssets' => $checklist->isOffboarding()
                ? $this->onboarding->unreturnedAssets($employee)
                : collect(),
            'finalEntitlements' => $checklist->isOffboarding()
                && ($actor->isHr() || $actor->id === $employee->id)
                ? $this->onboarding->finalEntitlements($employee)
                : null,
        ]);
    }

    /** Centang/batalkan item (POST, bukan toggle GET). */
    public function toggleItem(Request $request, OnboardingChecklistItem $item)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $validated = $request->validate([
            'completed' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->onboarding->setItemCompleted(
            $item,
            $actor,
            (bool) $validated['completed'],
            $validated['notes'] ?? null,
        );

        return redirect()->route('onboarding.show', $item->onboarding_checklist_id)
            ->with('success', 'Item checklist berhasil diperbarui.');
    }
}
