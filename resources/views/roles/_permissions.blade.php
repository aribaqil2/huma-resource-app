{{-- Matriks izin per role. Role HR selalu semua izin. --}}
<hr>
<h6 class="mb-3">Izin Role</h6>
@if (isset($role) && $role->title === 'HR')
    <p class="text-muted">Role HR selalu memiliki semua izin dan tidak bisa dikurangi.</p>
@endif
<div class="row">
    @foreach ($permissionLabels as $permission => $label)
        <div class="col-md-6 mb-2">
            <div class="form-check">
                <input type="checkbox" class="form-check-input" name="permissions[]"
                    value="{{ $permission }}" id="permission-{{ str_replace('.', '-', $permission) }}"
                    {{ in_array($permission, old('permissions', $selectedPermissions), true) || in_array('*', $selectedPermissions, true) ? 'checked' : '' }}
                    {{ isset($role) && $role->title === 'HR' ? 'disabled' : '' }}>
                <label class="form-check-label" for="permission-{{ str_replace('.', '-', $permission) }}">
                    {{ $label }} <span class="text-muted small">({{ $permission }})</span>
                </label>
            </div>
        </div>
    @endforeach
</div>
