<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Dokumen pribadi karyawan (KTP/KK/ijazah/kontrak) di disk privat.
 * Upload/unduh/hapus hanya HR atau pemilik dokumen; nomor identitas
 * tidak pernah disimpan sebagai kolom.
 */
class EmployeeDocumentController extends Controller
{
    use CurrentEmployee;

    private const DISK = 'private';

    public function __construct(private AuditLogger $audit) {}

    public function store(Request $request, Employee $employee)
    {
        $this->authorizeOwnerOrHr($employee->id);

        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(EmployeeDocument::TYPES))],
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ], [
            'file.max' => 'Dokumen maksimal 5 MB.',
            'file.mimes' => 'Dokumen harus berupa PDF, JPG, JPEG, atau PNG.',
        ]);

        $file = $request->file('file');
        $document = $employee->documents()->create([
            'type' => $validated['type'],
            'title' => $validated['title'],
            'file_path' => $file->store("employee-documents/{$employee->id}", self::DISK),
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            'uploaded_by' => $this->employeeId(),
        ]);

        $this->audit->log('created', $document,
            "Dokumen {$document->typeLabel()} \"{$document->title}\" diunggah untuk {$employee->fullname}",
            null,
            ['type' => $document->type, 'title' => $document->title],
            $this->currentEmployee());

        return redirect()->route('employees.show', $employee)
            ->with('success', 'Dokumen berhasil diunggah.');
    }

    public function download(EmployeeDocument $document)
    {
        $this->authorizeOwnerOrHr($document->employee_id);

        abort_unless(
            Storage::disk(self::DISK)->exists($document->file_path),
            404
        );

        $this->audit->log('downloaded', $document,
            "Dokumen {$document->typeLabel()} \"{$document->title}\" milik "
                ."{$document->employee?->fullname} diunduh",
            null, null, $this->currentEmployee());

        return Storage::disk(self::DISK)->download(
            $document->file_path,
            $document->original_filename ?: basename($document->file_path)
        );
    }

    public function destroy(EmployeeDocument $document)
    {
        $this->authorizeOwnerOrHr($document->employee_id);

        $employeeId = $document->employee_id;
        $description = "Dokumen {$document->typeLabel()} \"{$document->title}\" dihapus";
        Storage::disk(self::DISK)->delete($document->file_path);
        $this->audit->log('deleted', $document, $description,
            ['type' => $document->type, 'title' => $document->title],
            null, $this->currentEmployee());
        $document->delete();

        return redirect()->route('employees.show', $employeeId)
            ->with('success', 'Dokumen berhasil dihapus.');
    }

    private function authorizeOwnerOrHr(int $employeeId): void
    {
        abort_unless(
            $this->isHr() || $this->employeeId() === $employeeId,
            403
        );
    }
}
