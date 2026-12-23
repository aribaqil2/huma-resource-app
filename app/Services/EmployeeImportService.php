<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Impor karyawan dari CSV (HR). Kolom:
 * nama,email,telepon,departemen,role,jabatan,gaji,tanggal_masuk,atasan_email
 * (pemisah koma atau titik koma; header Inggris juga diterima).
 *
 * Setiap baris divalidasi sendiri: baris yang gagal dilaporkan dan
 * tidak menghentikan baris lain. Email yang sudah ada (di database
 * atau baris sebelumnya) tidak digandakan. Departemen/role/atasan
 * harus sudah ada agar salah ketik tidak membuat data baru diam-diam.
 */
class EmployeeImportService
{
    public const TEMPLATE_HEADER = 'nama,email,telepon,departemen,role,jabatan,gaji,tanggal_masuk,atasan_email';

    /** Header alternatif (Inggris) => kolom baku. */
    private const HEADER_ALIASES = [
        'nama' => 'nama', 'fullname' => 'nama', 'full_name' => 'nama', 'name' => 'nama',
        'email' => 'email',
        'telepon' => 'telepon', 'phone' => 'telepon', 'phone_number' => 'telepon',
        'departemen' => 'departemen', 'department' => 'departemen',
        'role' => 'role',
        'jabatan' => 'jabatan', 'position' => 'jabatan',
        'gaji' => 'gaji', 'salary' => 'gaji',
        'tanggal_masuk' => 'tanggal_masuk', 'hire_date' => 'tanggal_masuk',
        'atasan_email' => 'atasan_email', 'supervisor_email' => 'atasan_email',
    ];

    private const REQUIRED_HEADERS = ['nama', 'email', 'departemen', 'role', 'gaji', 'tanggal_masuk'];

    public function __construct(
        private OrganizationService $organization,
        private AuditLogger $audit,
    ) {}

    public function template(): string
    {
        return self::TEMPLATE_HEADER."\n"
            ."Budi Santoso,budi@perusahaan.test,081234567890,IT,Developer,Backend Developer,10000000,2026-01-05,atasan@perusahaan.test\n";
    }

    /**
     * @return array{total: int, created: int, failed: int,
     *               rows: list<array{line: int, name: ?string, email: ?string,
     *                                success: bool, message: string}>}
     */
    public function import(UploadedFile $file, ?Employee $actor = null): array
    {
        $rows = $this->readRows($file);
        $report = ['total' => 0, 'created' => 0, 'failed' => 0, 'rows' => []];
        $seenEmails = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2; // baris 1 adalah header
            $report['total']++;

            try {
                $employee = $this->importRow($row, $seenEmails);
                $seenEmails[strtolower($employee->email)] = true;
                $report['created']++;
                $report['rows'][] = [
                    'line' => $line,
                    'name' => $employee->fullname,
                    'email' => $employee->email,
                    'success' => true,
                    'message' => 'Berhasil diimpor.',
                ];
            } catch (ValidationException $exception) {
                $report['failed']++;
                $report['rows'][] = [
                    'line' => $line,
                    'name' => $row['nama'] ?? null,
                    'email' => $row['email'] ?? null,
                    'success' => false,
                    'message' => collect($exception->errors())->flatten()->implode(' '),
                ];
            }
        }

        $this->audit->log('imported', null,
            "Impor karyawan CSV: {$report['created']} berhasil, {$report['failed']} gagal dari {$report['total']} baris",
            null,
            ['created' => $report['created'], 'failed' => $report['failed'],
                'total' => $report['total']],
            $actor);

        return $report;
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<string, bool>  $seenEmails
     */
    private function importRow(array $row, array $seenEmails): Employee
    {
        $errors = [];
        $name = trim((string) ($row['nama'] ?? ''));
        $email = strtolower(trim((string) ($row['email'] ?? '')));

        if ($name === '') {
            $errors['nama'] = 'Nama wajib diisi.';
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email tidak valid.';
        } elseif (isset($seenEmails[$email])
            || Employee::withTrashed()->where('email', $email)->exists()) {
            $errors['email'] = 'Email sudah terdaftar, baris dilewati agar tidak ganda.';
        }

        $department = $this->findDepartment(trim((string) ($row['departemen'] ?? '')));
        if ($department === null) {
            $errors['departemen'] = 'Departemen tidak ditemukan: '.($row['departemen'] ?? '-').'.';
        }

        $role = $this->findRole(trim((string) ($row['role'] ?? '')));
        if ($role === null) {
            $errors['role'] = 'Role tidak ditemukan: '.($row['role'] ?? '-').'.';
        }

        $salary = $this->parseSalary((string) ($row['gaji'] ?? ''));
        if ($salary === null) {
            $errors['gaji'] = 'Gaji harus berupa angka >= 0.';
        }

        $hireDate = $this->parseDate((string) ($row['tanggal_masuk'] ?? ''));
        if ($hireDate === null) {
            $errors['tanggal_masuk'] = 'Tanggal masuk tidak valid (pakai YYYY-MM-DD).';
        }

        $supervisor = null;
        $supervisorEmail = strtolower(trim((string) ($row['atasan_email'] ?? '')));
        if ($supervisorEmail !== '') {
            if ($supervisorEmail === $email) {
                $errors['atasan_email'] = 'Atasan tidak boleh diri sendiri.';
            } else {
                $supervisor = Employee::where('email', $supervisorEmail)->first();
                if ($supervisor === null) {
                    $errors['atasan_email'] = 'Atasan dengan email tersebut tidak ditemukan.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Karyawan baru belum punya bawahan, jadi lingkaran hanya mungkin
        // lewat diri sendiri (sudah ditolak di atas); validasi ini menjaga
        // atasan harus masih bekerja.
        $this->organization->assertValidSupervisor(null, $supervisor?->id);

        return Employee::create([
            'fullname' => $name,
            'email' => $email,
            'phone_number' => trim((string) ($row['telepon'] ?? '')) ?: null,
            'address' => null,
            'birth_date' => null,
            'hire_date' => $hireDate,
            'department_id' => $department->id,
            'role_id' => $role->id,
            'position' => trim((string) ($row['jabatan'] ?? '')) ?: null,
            'employment_type' => 'PKWTT',
            'status' => Employee::STATUS_ACTIVE,
            'salary' => $salary,
            'tax_status' => 'TK/0',
            'annual_leave_quota' => 12,
            'supervisor_id' => $supervisor?->id,
        ]);
    }

    /**
     * Baca CSV menjadi baris asosiatif berheader baku.
     *
     * @return list<array<string, string|null>>
     *
     * @throws ValidationException bila header wajib tidak ada
     */
    private function readRows(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            throw ValidationException::withMessages([
                'file' => 'Berkas CSV tidak bisa dibaca.',
            ]);
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                throw ValidationException::withMessages([
                    'file' => 'Berkas CSV kosong.',
                ]);
            }

            // Excel Indonesia sering memakai titik koma sebagai pemisah.
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',')
                ? ';' : ',';
            rewind($handle);

            $header = fgetcsv($handle, null, $delimiter);
            $columns = [];
            foreach ($header ?: [] as $index => $name) {
                $normalized = strtolower(trim(str_replace(
                    [' ', '-'], '_',
                    preg_replace('/^\xEF\xBB\xBF/', '', (string) $name)
                )));
                $columns[$index] = self::HEADER_ALIASES[$normalized] ?? null;
            }

            $missing = array_diff(self::REQUIRED_HEADERS, array_filter($columns));
            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'file' => 'Kolom wajib tidak ditemukan: '.implode(', ', $missing)
                        .'. Unduh template untuk format yang benar.',
                ]);
            }

            $rows = [];
            while (($values = fgetcsv($handle, null, $delimiter)) !== false) {
                if ($values === [null] || collect($values)->every(
                    fn ($value) => trim((string) $value) === '')) {
                    continue;
                }

                $row = [];
                foreach ($columns as $index => $column) {
                    if ($column !== null) {
                        $row[$column] = isset($values[$index])
                            ? trim((string) $values[$index]) : null;
                    }
                }
                $rows[] = $row;
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function findDepartment(string $name): ?Department
    {
        if ($name === '') {
            return null;
        }

        return Department::query()
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->first();
    }

    private function findRole(string $title): ?Role
    {
        if ($title === '') {
            return null;
        }

        return Role::query()
            ->whereRaw('LOWER(title) = ?', [strtolower($title)])
            ->first();
    }

    private function parseSalary(string $value): ?float
    {
        $value = trim(str_ireplace(['rp', ' '], '', $value));

        if ($value === '') {
            return null;
        }

        // Format Indonesia 10.000.000 atau 10.000.000,50.
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $value)) {
            $value = str_replace(',', '.', str_replace('.', '', $value));
        } elseif (preg_match('/^\d+,\d+$/', $value)) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) && (float) $value >= 0 ? (float) $value : null;
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->toDateString();
            } catch (\Throwable) {
                // Coba format berikutnya.
            }
        }

        return null;
    }
}
