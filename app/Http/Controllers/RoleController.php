<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Employee;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Role beserta matriks izinnya (Fase 3). HR mengubah izin per role di
 * form edit; role HR selalu semua izin dan tidak bisa dikurangi.
 */
class RoleController extends Controller
{
    use CurrentEmployee;

    public function __construct(private AuditLogger $audit) {}

    public function index()
    {
        $roles = Role::orderBy('title')->get();

        return view('roles.index', [
            'roles' => $roles,
            'permissionLabels' => config('permissions.all', []),
        ]);
    }

    public function create()
    {
        return view('roles.create', [
            'permissionLabels' => config('permissions.all', []),
            'selectedPermissions' => [],
        ]);
    }

    public function store(Request $request)
    {
        $role = Role::create($this->validatedData($request));

        $this->audit->log('created', $role,
            "Role {$role->title} dibuat",
            null, $role->getAttributes(), $this->currentEmployee());

        return redirect()->route('roles.index')->with('success', 'Role created successfully.');
    }

    public function edit(int $id)
    {
        $role = Role::findOrFail($id);

        return view('roles.edit', [
            'role' => $role,
            'permissionLabels' => config('permissions.all', []),
            'selectedPermissions' => $role->effectivePermissions(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $role = Role::findOrFail($id);
        $oldAttributes = $role->getAttributes();
        $role->update($this->validatedData($request));

        $this->audit->logModelChange('updated', $role, $oldAttributes,
            "Role {$role->title} diubah", $this->currentEmployee());

        return redirect()->route('roles.index')->with('success', 'Role updated successfully.');
    }

    public function destroy(int $id)
    {
        $role = Role::findOrFail($id);

        if (Employee::where('role_id', $role->id)->exists()) {
            return redirect()->route('roles.index')
                ->with('error', 'Role masih dipakai karyawan dan tidak bisa dihapus.');
        }

        $this->audit->log('deleted', $role,
            "Role {$role->title} dihapus",
            $role->getAttributes(), null, $this->currentEmployee());
        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Role deleted successfully.');
    }

    private function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(array_keys(config('permissions.all', [])))],
        ]);

        return [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            // HR selalu semua izin (null = bawaan config); role lain
            // menyimpan pilihan HR persis, termasuk daftar kosong.
            'permissions' => $validated['title'] === 'HR'
                ? null
                : array_values($validated['permissions'] ?? []),
        ];
    }
}
