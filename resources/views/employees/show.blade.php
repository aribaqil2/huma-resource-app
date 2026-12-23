@extends('layouts.dashboard')

@section('content')
    <header class="mb-3">
        <a href="#" class="burger-btn d-block d-xl-none">
            <i class="bi bi-justify fs-3"></i>
        </a>
    </header>

    <div class="page-heading">
        <div class="page-title">
            <div class="row">
                <div class="col-12 col-md-6 order-md-1 order-last">
                    <h3>Employee</h3>
                    <p class="text-subtitle text-muted">Handle employee data & profile</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="/">Dashboard</a></li>
                            <li class="breadcrumb-item " aria-current="page">Tasks</li>
                            <li class="breadcrumb-item active" aria-current="page">Detail</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        Detail
                    </h5>
                </div>
                <div class="card-body">

                    <div class="mb-3">
                        <label for=""><b>Full Name</b></label>
                        <p>{{ $employee->fullname }}</p>
                    </div>

                    @if ($canManageDocuments)
                        <div class="mb-3">
                            <label for=""><b>Email</b></label>
                            <p>{{ $employee->email }}</p>
                        </div>
                    @endif

                    <div class="mb-3">
                        <label for=""><b>Department</b></label>
                        <p>{{ $employee->department?->name ?? '-' }}</p>
                    </div>

                    <div class="mb-3">
                        <label for=""><b>Position</b></label>
                        <p>{{ $employee->position ?? '-' }}</p>
                    </div>

                    <div class="mb-3">
                        <label for=""><b>Atasan Langsung</b></label>
                        <p>{{ $employee->supervisor?->fullname ?? '-' }}</p>
                    </div>

                    <div class="mb-3">
                        <label for=""><b>Cabang</b></label>
                        <p>{{ $employee->branch ?? '-' }}</p>
                    </div>

                    <div class="mb-3">
                        <label for=""><b>Role</b></label>
                        <p>{{ $employee->role?->title ?? '-' }}</p>
                    </div>

                    @if ($canManageDocuments)
                        <div class="mb-3">
                            <label for=""><b>Birth Date</b></label>
                            <p>{{ $employee->birth_date?->format('d-m-Y') ?? '-' }}</p>
                        </div>
                    @endif

                    <div class="mb-3">
                        <label for=""><b>Hire Date</b></label>
                        <p>{{ $employee->hire_date?->format('d-m-Y') ?? '-' }}</p>
                    </div>

                    @if ($canManageDocuments)
                        <div class="mb-3">
                            <label for=""><b>Akhir Kontrak</b></label>
                            <p>{{ $employee->contract_end_date?->format('d-m-Y') ?? '-' }}</p>
                        </div>
                        <div class="mb-3">
                            <label for=""><b>Akhir Masa Percobaan</b></label>
                            <p>{{ $employee->probation_end_date?->format('d-m-Y') ?? '-' }}</p>
                        </div>
                        <div class="mb-3">
                            <label for=""><b>Tanggal Resign</b></label>
                            <p>{{ $employee->resign_date?->format('d-m-Y') ?? '-' }}</p>
                        </div>
                    @endif

                    <div class="mb-3">
                        <label for=""><b>Status</b></label>
                        <p>{{ $employee->statusLabel() }}</p>
                    </div>

                    @if ($isHr)
                        <div class="mb-3">
                            <label for=""><b>Salary</b></label>
                            <p>{{ number_format($employee->salary) }}</p>
                        </div>
                    @endif

                    @if ($isHr && ($employeeUser ?? null))
                        <div class="mb-3">
                            <label><b>Keamanan Akun (2FA)</b></label>
                            <p>
                                @if ($employeeUser->hasTwoFactorEnabled())
                                    <span class="badge bg-success">2FA aktif</span>
                                @else
                                    <span class="badge bg-secondary">2FA belum aktif</span>
                                @endif
                            </p>
                            @if ($employeeUser->two_factor_secret)
                                <form action="{{ route('employees.reset-two-factor', $employee) }}"
                                    method="POST"
                                    onsubmit="return confirm('Reset 2FA karyawan ini? Karyawan harus mengaktifkannya kembali.')">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        Reset 2FA Karyawan
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif

                    <a href="{{ route('employees.index') }}" class="btn btn-secondary">Back To List</a>
                    @if ($isHr)
                        <a href="{{ route('employees.edit', $employee->id) }}" class="btn btn-warning">Edit</a>
                    @endif

                    @if ($canManageDocuments)
                        <hr>
                        <h5>Riwayat Perubahan</h5>
                        <div class="table-responsive mb-4">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Tanggal Berlaku</th>
                                        <th>Perubahan</th>
                                        <th>Sebelum</th>
                                        <th>Sesudah</th>
                                        <th>Diubah Oleh</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($histories as $history)
                                        <tr>
                                            <td>{{ $history->effective_date->format('d-m-Y') }}</td>
                                            <td>{{ $history->fieldLabel() }}</td>
                                            <td>{{ $history->old_value ?? '-' }}</td>
                                            <td>{{ $history->new_value ?? '-' }}</td>
                                            <td>{{ $history->changer?->fullname ?? '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center">Belum ada riwayat perubahan.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <h5>Dokumen Pribadi</h5>
                        @if (session('success'))
                            <div class="alert alert-success">{{ session('success') }}</div>
                        @endif
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                            </div>
                        @endif
                        <div class="table-responsive mb-3">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Jenis</th>
                                        <th>Judul</th>
                                        <th>Diunggah Oleh</th>
                                        <th>Tanggal</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($documents as $document)
                                        <tr>
                                            <td>{{ $document->typeLabel() }}</td>
                                            <td>{{ $document->title }}</td>
                                            <td>{{ $document->uploader?->fullname ?? '-' }}</td>
                                            <td>{{ $document->created_at->format('d-m-Y') }}</td>
                                            <td>
                                                <a href="{{ route('employee-documents.download', $document) }}"
                                                    class="btn btn-sm btn-info">Unduh</a>
                                                <form action="{{ route('employee-documents.destroy', $document) }}"
                                                    method="POST" style="display: inline"
                                                    onsubmit="return confirm('Hapus dokumen ini?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center">Belum ada dokumen.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <form action="{{ route('employees.documents.store', $employee) }}"
                            method="POST" enctype="multipart/form-data" class="row align-items-end">
                            @csrf
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Jenis Dokumen</label>
                                <select name="type" class="form-select" required>
                                    @foreach (\App\Models\EmployeeDocument::TYPES as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Judul</label>
                                <input type="text" name="title" class="form-control" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Berkas (PDF/JPG/PNG, maks. 5 MB)</label>
                                <input type="file" name="file" class="form-control"
                                    accept=".pdf,.jpg,.jpeg,.png" required>
                            </div>
                            <div class="col-md-2 mb-3">
                                <button type="submit" class="btn btn-primary w-100">Unggah Dokumen</button>
                            </div>
                        </form>
                    @endif

                </div>
            </div>

        </section>
    </div>
@endsection
