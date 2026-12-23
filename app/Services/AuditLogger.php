<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Pencatat audit log eksplisit di titik-titik penting (CRUD karyawan,
 * payroll, persetujuan, login/logout, dst.).
 *
 * Nilai sensitif tidak pernah disimpan apa adanya: password/token/
 * secret dibuang, nomor rekening dan BPJS disamarkan (****1234).
 */
class AuditLogger
{
    /** Kunci yang nilainya dibuang dari log. */
    private const DROPPED_KEYS = [
        'password', 'password_confirmation', 'remember_token',
        'token', 'api_key', 'secret', 'current_password',
        'two_factor_secret', 'two_factor_recovery_codes', 'recovery_code',
    ];

    /** Kunci yang nilainya disamarkan, hanya 4 karakter terakhir tampil. */
    private const MASKED_KEYS = [
        'bank_account_number', 'bpjs_health_number',
        'bpjs_employment_number', 'tax_id', 'whatsapp_number',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(
        string $action,
        ?Model $auditable,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Employee $actor = null,
        ?User $user = null,
    ): AuditLog {
        $user ??= Auth::user();
        $actor ??= $user?->employee;
        $request = request();

        return AuditLog::create([
            'user_id' => $user?->id,
            'employee_id' => $actor?->id,
            'action' => $action,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'description' => $description,
            'old_values' => $this->sanitize($oldValues),
            'new_values' => $this->sanitize($newValues),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }

    /**
     * Catat perubahan model: hanya kolom yang benar-benar berubah
     * (di luar timestamp) yang masuk old/new values.
     *
     * @param  array<string, mixed>  $oldAttributes  atribut sebelum update
     */
    public function logModelChange(
        string $action,
        Model $model,
        array $oldAttributes,
        string $description,
        ?Employee $actor = null,
    ): AuditLog {
        $newAttributes = $model->getAttributes();
        $old = [];
        $new = [];

        foreach ($newAttributes as $key => $value) {
            if (in_array($key, ['created_at', 'updated_at', 'deleted_at'], true)) {
                continue;
            }

            $oldValue = $oldAttributes[$key] ?? null;
            if ((string) ($oldValue ?? '') !== (string) ($value ?? '')) {
                $old[$key] = $oldValue;
                $new[$key] = $value;
            }
        }

        return $this->log($action, $model, $description, $old ?: null, $new ?: null, $actor);
    }

    /** @param array<string, mixed>|null $values */
    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $sanitized = [];

        foreach ($values as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (in_array($normalizedKey, self::DROPPED_KEYS, true)
                || str_contains($normalizedKey, 'password')
                || str_contains($normalizedKey, 'token')
                || str_contains($normalizedKey, 'secret')) {
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitize($value);

                continue;
            }

            if ($value instanceof DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            } elseif ($value instanceof Model) {
                $value = $value->getKey();
            } elseif (is_bool($value) || is_numeric($value) || $value === null) {
                // Biarkan apa adanya.
            } else {
                $value = (string) $value;
            }

            if (in_array($normalizedKey, self::MASKED_KEYS, true)
                && $value !== null && (string) $value !== '') {
                $value = '****'.substr((string) $value, -4);
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }
}
