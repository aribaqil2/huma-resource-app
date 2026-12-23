<?php

namespace App\Services;

use App\Models\CompanyDocument;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Dokumen perusahaan/SOP (Fase 5) di disk privat. Mengunggah versi
 * baru dengan previous_document_id mengarsipkan versi lama dalam
 * satu transaksi, sehingga hanya versi terbaru yang berstatus aktif.
 */
class CompanyDocumentService
{
    private const DISK = 'private';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Query pencarian dokumen. Tanpa status eksplisit hanya versi
     * aktif yang tampil; pengelola dapat meminta status arsip/semua.
     */
    public function search(
        ?string $keyword = null,
        ?string $category = null,
        ?string $status = CompanyDocument::STATUS_ACTIVE,
    ): Builder {
        return CompanyDocument::query()
            ->with(['uploader', 'previousDocument'])
            ->when(filled($keyword), fn (Builder $query) => $query->where(
                fn (Builder $q) => $q
                    ->where('title', 'like', "%{$keyword}%")
                    ->orWhere('description', 'like', "%{$keyword}%")
                    ->orWhere('file_name', 'like', "%{$keyword}%")
            ))
            ->when(filled($category), fn (Builder $query) => $query
                ->where('category', $category))
            ->when(filled($status), fn (Builder $query) => $query
                ->where('status', $status))
            ->orderBy('category')
            ->orderBy('title')
            ->orderByDesc('created_at');
    }

    /**
     * Unggah dokumen; bila previous_document_id diisi, dokumen lama
     * itu menjadi arsip dan dokumen baru menunjuk ke sana.
     *
     * @param  array{title: string, category?: string, version?: string, description?: string|null, previous_document_id?: int|null}  $data
     *
     * @throws ValidationException
     */
    public function upload(
        array $data,
        Employee $uploader,
        UploadedFile $file,
    ): CompanyDocument {
        $previous = null;
        if (filled($data['previous_document_id'] ?? null)) {
            $previous = CompanyDocument::find($data['previous_document_id']);
            if ($previous === null) {
                throw ValidationException::withMessages([
                    'previous_document_id' => 'Dokumen versi sebelumnya tidak ditemukan.',
                ]);
            }
        }

        $document = DB::transaction(function () use ($data, $uploader, $file, $previous) {
            $document = CompanyDocument::create([
                'title' => $data['title'],
                'category' => $data['category'] ?? 'sop',
                'version' => filled($data['version'] ?? null) ? $data['version'] : '1',
                'description' => $data['description'] ?? null,
                'file_path' => $file->store(
                    'company-documents/'.now()->format('Y/m'),
                    self::DISK
                ),
                'file_name' => $file->getClientOriginalName(),
                'file_size' => $file->getSize(),
                'status' => CompanyDocument::STATUS_ACTIVE,
                'previous_document_id' => $previous?->id,
                'uploaded_by' => $uploader->id,
            ]);

            $previous?->update(['status' => CompanyDocument::STATUS_ARCHIVED]);

            return $document;
        });

        $this->audit->log('company_document_uploaded', $document,
            "Dokumen {$document->categoryLabel()} \"{$document->title}\" "
                ."versi {$document->version} diunggah"
                .($previous ? " menggantikan versi {$previous->version} (diarsipkan)" : ''),
            $previous ? ['previous_document_id' => $previous->id] : null,
            [
                'category' => $document->category,
                'version' => $document->version,
                'file_name' => $document->file_name,
            ],
            $uploader);

        return $document;
    }

    public function archive(CompanyDocument $document, ?Employee $actor = null): CompanyDocument
    {
        $document->update(['status' => CompanyDocument::STATUS_ARCHIVED]);

        $this->audit->log('company_document_archived', $document,
            "Dokumen {$document->categoryLabel()} \"{$document->title}\" "
                ."versi {$document->version} diarsipkan",
            ['status' => CompanyDocument::STATUS_ACTIVE],
            ['status' => CompanyDocument::STATUS_ARCHIVED],
            $actor);

        return $document;
    }

    /**
     * Path absolut berkas di disk privat untuk diunduh controller;
     * null bila berkasnya sudah tidak ada.
     */
    public function downloadPath(CompanyDocument $document): ?string
    {
        $disk = Storage::disk(self::DISK);

        return $disk->exists($document->file_path)
            ? $disk->path($document->file_path)
            : null;
    }
}
