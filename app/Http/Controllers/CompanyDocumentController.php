<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\CompanyDocument;
use App\Services\CompanyDocumentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Dokumen perusahaan/SOP (Fase 5) di disk privat. Semua karyawan
 * berizin documents.company.view melihat versi aktif; versi arsip
 * dan unggah/arsip hanya pengelola (HR/documents.company.manage).
 */
class CompanyDocumentController extends Controller
{
    use CurrentEmployee;

    public function __construct(private CompanyDocumentService $documents) {}

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $canManage = $this->canManage();
        // Karyawan biasa selalu hanya melihat versi aktif.
        $status = $canManage
            ? $request->input('status', CompanyDocument::STATUS_ACTIVE)
            : CompanyDocument::STATUS_ACTIVE;
        if ($status === 'semua') {
            $status = null;
        }

        $documents = $this->documents->search(
            $request->input('q'),
            $request->input('category'),
            $status
        )->paginate(20)->withQueryString();

        return view('company-documents.index', [
            'documents' => $documents,
            'categories' => CompanyDocument::CATEGORIES,
            'statuses' => CompanyDocument::STATUSES,
            'canManage' => $canManage,
            'keyword' => $request->input('q'),
            'category' => $request->input('category'),
            'status' => $request->input('status', CompanyDocument::STATUS_ACTIVE),
        ]);
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);

        return view('company-documents.create', [
            'categories' => CompanyDocument::CATEGORIES,
            'activeDocuments' => CompanyDocument::active()
                ->orderBy('category')->orderBy('title')->get(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(CompanyDocument::CATEGORIES))],
            'version' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:5000'],
            'previous_document_id' => ['nullable', 'exists:company_documents,id'],
            'file' => ['required', 'file', 'max:10240',
                'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,ppt,pptx'],
        ], [
            'file.max' => 'Dokumen maksimal 10 MB.',
            'file.mimes' => 'Dokumen harus berupa PDF, gambar, Word, Excel, atau PowerPoint.',
        ]);

        $document = $this->documents->upload(
            $validated,
            $this->currentEmployee(),
            $request->file('file')
        );

        return redirect()->route('company-documents.index')
            ->with('success', "Dokumen \"{$document->title}\" versi {$document->version} berhasil diunggah.");
    }

    public function download(CompanyDocument $document)
    {
        abort_unless($this->canView(), 403);
        // Versi arsip hanya untuk pengelola.
        abort_unless($document->isActive() || $this->canManage(), 403);

        $path = $this->documents->downloadPath($document);
        abort_unless($path !== null, 404);

        return response()->download($path, $document->file_name);
    }

    public function archive(CompanyDocument $document)
    {
        abort_unless($this->canManage(), 403);

        $this->documents->archive($document, $this->currentEmployee());

        return redirect()->route('company-documents.index')
            ->with('success', "Dokumen \"{$document->title}\" versi {$document->version} diarsipkan.");
    }

    private function canView(): bool
    {
        $employee = $this->currentEmployee();

        return $employee !== null && (
            $employee->isHr()
            || $employee->hasPermission('documents.company.view')
            || $employee->hasPermission('documents.company.manage')
        );
    }

    private function canManage(): bool
    {
        $employee = $this->currentEmployee();

        return $employee !== null && (
            $employee->isHr() || $employee->hasPermission('documents.company.manage')
        );
    }
}
