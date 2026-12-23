<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu peminjaman aset ke karyawan, dari serah terima sampai kembali. */
class AssetAssignment extends Model
{
    protected $fillable = [
        'asset_id', 'employee_id', 'assigned_at', 'due_at', 'returned_at',
        'condition_out', 'condition_in', 'notes', 'assigned_by', 'received_by',
    ];

    protected $attributes = [
        'condition_out' => 'baik',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'due_at' => 'date',
            'returned_at' => 'datetime',
        ];
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function assigner()
    {
        return $this->belongsTo(Employee::class, 'assigned_by');
    }

    public function receiver()
    {
        return $this->belongsTo(Employee::class, 'received_by');
    }

    public function isActive(): bool
    {
        return $this->returned_at === null;
    }

    public function isOverdue(): bool
    {
        return $this->isActive()
            && $this->due_at !== null
            && $this->due_at->lt(now()->startOfDay());
    }

    public function conditionOutLabel(): string
    {
        return Asset::CONDITIONS[$this->condition_out]
            ?? ucfirst((string) $this->condition_out);
    }

    public function conditionInLabel(): ?string
    {
        return $this->condition_in === null
            ? null
            : (Asset::CONDITIONS[$this->condition_in] ?? ucfirst($this->condition_in));
    }
}
