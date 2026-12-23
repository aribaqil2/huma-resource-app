<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Services\AssetService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inventaris aset (Fase 5D): HR/pemilik izin assets.manage mengelola
 * aset dan peminjaman; karyawan melihat aset yang sedang dipegangnya
 * (assets.view_self).
 */
class AssetController extends Controller
{
    use CurrentEmployee;

    public function __construct(private AssetService $assetService) {}

    public function index(Request $request)
    {
        $this->assertCanManage();

        $assets = Asset::query()
            ->with('activeAssignment.employee')
            ->when($request->filled('status'),
                fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('category'),
                fn ($query) => $query->where('category', $request->string('category')))
            ->when($request->filled('search'), fn ($query) => $query->where(
                fn ($search) => $search
                    ->where('code', 'like', '%'.$request->string('search').'%')
                    ->orWhere('name', 'like', '%'.$request->string('search').'%')
                    ->orWhere('serial_number', 'like', '%'.$request->string('search').'%')
            ))
            ->orderBy('code')
            ->get();

        return view('assets.index', [
            'assets' => $assets,
            'overdueCount' => $this->assetService->overdueAssignments()->count(),
            'filters' => $request->only(['status', 'category', 'search']),
        ]);
    }

    public function create()
    {
        $this->assertCanManage();

        return view('assets.create', ['asset' => null]);
    }

    public function store(Request $request)
    {
        $this->assertCanManage();
        $validated = $this->validateAsset($request);

        try {
            $asset = $this->assetService->create($validated, $this->currentEmployee());
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->validator->errors());
        }

        return redirect()->route('assets.show', $asset)
            ->with('success', 'Aset ditambahkan ke inventaris.');
    }

    public function show(Asset $asset)
    {
        $actor = $this->currentEmployee();
        $active = $asset->activeAssignment()->with('employee')->first();

        abort_unless(
            $this->hasPermission('assets.manage')
                || ($active !== null && $active->employee_id === $actor?->id),
            403
        );

        return view('assets.show', [
            'asset' => $asset,
            'activeAssignment' => $active,
            'history' => $this->assetService->history($asset),
            'canManage' => $this->hasPermission('assets.manage'),
            'employees' => $this->hasPermission('assets.manage')
                ? Employee::working()->orderBy('fullname')->get()
                : collect(),
        ]);
    }

    public function edit(Asset $asset)
    {
        $this->assertCanManage();

        return view('assets.create', ['asset' => $asset]);
    }

    public function update(Request $request, Asset $asset)
    {
        $this->assertCanManage();
        $validated = $this->validateAsset($request, $asset);

        try {
            $this->assetService->update($asset, $validated, $this->currentEmployee());
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->validator->errors());
        }

        return redirect()->route('assets.show', $asset)
            ->with('success', 'Data aset diperbarui.');
    }

    /** Pinjamkan aset ke karyawan. */
    public function assign(Request $request, Asset $asset)
    {
        $this->assertCanManage();

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'due_at' => 'nullable|date|after_or_equal:today',
            'condition_out' => ['required', Rule::in(array_keys(Asset::CONDITIONS))],
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $this->assetService->assign(
                $asset,
                Employee::findOrFail($validated['employee_id']),
                $validated['due_at'] ?? null,
                $validated['condition_out'],
                $this->currentEmployee(),
                $validated['notes'] ?? null,
            );
        } catch (ValidationException $exception) {
            return back()->withInput()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Aset dipinjamkan dan karyawan diberi notifikasi.');
    }

    /** Terima pengembalian aset dari peminjaman aktif. */
    public function returnAsset(Request $request, AssetAssignment $assignment)
    {
        $this->assertCanManage();

        $validated = $request->validate([
            'condition_in' => ['required', Rule::in(array_keys(Asset::CONDITIONS))],
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $this->assetService->returnAsset(
                $assignment,
                $validated['condition_in'],
                $this->currentEmployee(),
                $validated['notes'] ?? null,
            );
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Pengembalian aset tercatat.');
    }

    /** Aset yang sedang dipegang karyawan login + riwayatnya. */
    public function my()
    {
        abort_unless(
            $this->hasPermission('assets.view_self') || $this->hasPermission('assets.manage'),
            403
        );
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        return view('assets.my', [
            'activeAssignments' => $this->assetService->myAssets($actor),
            'history' => $this->assetService->myHistory($actor),
        ]);
    }

    private function assertCanManage(): void
    {
        abort_unless($this->hasPermission('assets.manage'), 403);
    }

    /** @return array<string, mixed> */
    private function validateAsset(Request $request, ?Asset $asset = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:50',
                Rule::unique('assets', 'code')->ignore($asset?->id)],
            'name' => 'required|string|max:255',
            'category' => ['required', Rule::in(array_keys(Asset::CATEGORIES))],
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:100',
            'purchased_at' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'condition' => ['required', Rule::in(array_keys(Asset::CONDITIONS))],
            'status' => ['required', Rule::in(array_keys(Asset::STATUSES))],
            'branch' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);
    }
}
