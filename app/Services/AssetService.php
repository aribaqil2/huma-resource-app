<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inventaris aset perusahaan (Fase 5D).
 *
 * Status aset selalu sinkron dengan peminjaman: assign hanya dari
 * status tersedia dan mengubahnya menjadi dipinjam; pengembalian
 * menutup peminjaman dan menentukan status berikutnya dari kondisi
 * saat kembali (baik -> tersedia, rusak/perbaikan -> perbaikan,
 * hilang -> dihapuskan).
 */
class AssetService
{
    public function __construct(
        private AuditLogger $audit,
        private NotificationService $notifications,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, ?Employee $actor = null): Asset
    {
        $asset = Asset::create($this->onlyAssetFields($data));

        $this->audit->log('created', $asset,
            "Aset {$asset->code} ({$asset->name}) ditambahkan ke inventaris",
            null, $asset->getAttributes(), $actor);

        return $asset;
    }

    /** @param array<string, mixed> $data */
    public function update(Asset $asset, array $data, ?Employee $actor = null): Asset
    {
        $data = $this->onlyAssetFields($data);

        // Aset yang sedang dipinjam tidak boleh diubah statusnya manual;
        // status berubah lewat proses pengembalian.
        if (isset($data['status'])
            && $data['status'] !== $asset->status
            && $asset->activeAssignment()->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Aset sedang dipinjam; status hanya berubah setelah dikembalikan.',
            ]);
        }

        $oldAttributes = $asset->getAttributes();
        $asset->update($data);

        $this->audit->logModelChange('updated', $asset, $oldAttributes,
            "Aset {$asset->code} ({$asset->name}) diperbarui", $actor);

        return $asset;
    }

    /**
     * Pinjamkan aset tersedia ke karyawan.
     *
     * @throws ValidationException bila aset tidak tersedia
     */
    public function assign(
        Asset $asset,
        Employee $employee,
        DateTimeInterface|string|null $dueAt,
        string $conditionOut,
        ?Employee $actor = null,
        ?string $notes = null,
    ): AssetAssignment {
        $assignment = DB::transaction(function () use ($asset, $employee, $dueAt, $conditionOut, $actor, $notes) {
            // Kunci baris aset agar dua peminjaman bersamaan tidak lolos.
            $locked = Asset::query()->lockForUpdate()->findOrFail($asset->id);

            if (! $locked->isAvailable() || $locked->activeAssignment()->exists()) {
                throw ValidationException::withMessages([
                    'asset_id' => "Aset {$locked->code} tidak tersedia (status: {$locked->statusLabel()}).",
                ]);
            }

            $assignment = AssetAssignment::create([
                'asset_id' => $locked->id,
                'employee_id' => $employee->id,
                'assigned_at' => now(),
                'due_at' => $dueAt === null ? null : Carbon::parse($dueAt)->toDateString(),
                'condition_out' => $conditionOut,
                'notes' => $notes,
                'assigned_by' => $actor?->id,
            ]);

            $locked->update([
                'status' => Asset::STATUS_DIPINJAM,
                'condition' => $conditionOut,
            ]);
            $asset->setRawAttributes($locked->getAttributes());

            return $assignment;
        });

        $this->audit->log('created', $assignment,
            "Aset {$asset->code} ({$asset->name}) dipinjamkan ke {$employee->fullname}",
            null, $assignment->getAttributes(), $actor);

        $dueText = $assignment->due_at
            ? ' Tanggal kembali: '.$assignment->due_at->translatedFormat('d F Y').'.'
            : '';
        $this->notifications->notify($employee, 'asset_assigned',
            'Aset dipinjamkan kepada Anda',
            "Anda menerima aset {$asset->code} - {$asset->name} "
                ."(kondisi: {$assignment->conditionOutLabel()}).{$dueText}",
            '/assets/my',
            ['asset_id' => $asset->id, 'asset_assignment_id' => $assignment->id]);

        return $assignment->load(['asset', 'employee']);
    }

    /**
     * Terima pengembalian aset; status aset mengikuti kondisi kembali.
     *
     * @throws ValidationException bila peminjaman sudah ditutup
     */
    public function returnAsset(
        AssetAssignment $assignment,
        string $conditionIn,
        ?Employee $actor = null,
        ?string $notes = null,
    ): AssetAssignment {
        if (! $assignment->isActive()) {
            throw ValidationException::withMessages([
                'returned_at' => 'Peminjaman ini sudah ditutup (aset sudah kembali).',
            ]);
        }

        DB::transaction(function () use ($assignment, $conditionIn, $actor, $notes) {
            $assignment->update([
                'returned_at' => now(),
                'condition_in' => $conditionIn,
                'received_by' => $actor?->id,
                'notes' => $notes ?? $assignment->notes,
            ]);

            $assignment->asset()->update([
                'condition' => $conditionIn,
                'status' => match ($conditionIn) {
                    'baik' => Asset::STATUS_TERSEDIA,
                    'hilang' => Asset::STATUS_DIHAPUSKAN,
                    default => Asset::STATUS_PERBAIKAN, // rusak / perbaikan
                },
            ]);
        });

        $assignment->load(['asset', 'employee']);
        $asset = $assignment->asset;

        $this->audit->log('updated', $assignment,
            "Aset {$asset->code} ({$asset->name}) dikembalikan oleh "
                ."{$assignment->employee?->fullname} (kondisi: {$assignment->conditionInLabel()})",
            null, $assignment->getAttributes(), $actor);

        if ($assignment->employee !== null) {
            $this->notifications->notify($assignment->employee, 'asset_returned',
                'Pengembalian aset tercatat',
                "Aset {$asset->code} - {$asset->name} sudah tercatat kembali "
                    ."dengan kondisi {$assignment->conditionInLabel()}.",
                '/assets/my',
                ['asset_id' => $asset->id, 'asset_assignment_id' => $assignment->id]);
        }

        return $assignment;
    }

    /** Peminjaman aktif yang lewat tanggal kembali. */
    public function overdueAssignments(): Collection
    {
        return AssetAssignment::query()
            ->with(['asset', 'employee'])
            ->whereNull('returned_at')
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<', now()->toDateString())
            ->orderBy('due_at')
            ->get();
    }

    /** Aset yang sedang dipegang karyawan (peminjaman aktif). */
    public function myAssets(Employee|int $employee): Collection
    {
        return AssetAssignment::query()
            ->with('asset')
            ->where('employee_id', $employee instanceof Employee ? $employee->id : $employee)
            ->whereNull('returned_at')
            ->orderBy('due_at')
            ->get();
    }

    /** Riwayat peminjaman karyawan (termasuk yang sudah kembali). */
    public function myHistory(Employee|int $employee): Collection
    {
        return AssetAssignment::query()
            ->with('asset')
            ->where('employee_id', $employee instanceof Employee ? $employee->id : $employee)
            ->orderByDesc('assigned_at')
            ->get();
    }

    /** Riwayat peminjaman satu aset, terbaru dulu. */
    public function history(Asset $asset): Collection
    {
        return $asset->assignments()->with(['employee', 'assigner', 'receiver'])->get();
    }

    /** @param array<string, mixed> $data */
    private function onlyAssetFields(array $data): array
    {
        return array_intersect_key($data, array_flip([
            'code', 'name', 'category', 'brand', 'model', 'serial_number',
            'purchased_at', 'purchase_price', 'condition', 'status',
            'branch', 'notes',
        ]));
    }
}
