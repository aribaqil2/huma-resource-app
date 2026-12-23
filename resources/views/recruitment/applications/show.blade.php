@extends('layouts.dashboard')

@section('content')
    <div class="page-heading">
        <div class="page-title">
            <h3>{{ $application->name }}</h3>
            <p class="text-subtitle text-muted">
                Melamar: {{ $application->opening?->title }}
                ({{ $application->opening?->department?->name }})
                &middot; <span class="badge bg-primary">{{ $application->stageLabel() }}</span>
                @if ($application->rating) &middot; Penilaian {{ $application->rating }}/5 @endif
            </p>
        </div>
        <section class="section">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card mb-3">
                <div class="card-body">
                    <p class="mb-1"><strong>Email:</strong> {{ $application->email }}</p>
                    <p class="mb-1"><strong>Telepon/WA:</strong> {{ $application->phone }}</p>
                    <p class="mb-1"><strong>Lamaran masuk:</strong> {{ $application->created_at->format('d-m-Y H:i') }}</p>
                    @if ($application->portfolio_url)
                        <p class="mb-1"><strong>Portofolio:</strong>
                            <a href="{{ $application->portfolio_url }}" target="_blank" rel="noopener">{{ $application->portfolio_url }}</a>
                        </p>
                    @endif
                    @if ($application->cover_letter)
                        <h6 class="mt-3">Surat Lamaran</h6>
                        <p>{!! nl2br(e($application->cover_letter)) !!}</p>
                    @endif
                    <a href="{{ route('recruitment.applications.cv', $application) }}" class="btn btn-primary">Unduh CV</a>
                    <a href="{{ route('recruitment.applications.index') }}" class="btn btn-secondary">Kembali ke Pipeline</a>
                    @if ($application->isConverted())
                        <p class="mt-3 mb-0">
                            <span class="badge bg-success">Sudah dikonversi menjadi karyawan</span>
                            <a href="{{ route('employees.show', $application->employee_id) }}">
                                {{ $application->employee?->fullname }}
                            </a>
                            pada {{ $application->converted_at?->format('d-m-Y') }}
                            oleh {{ $application->converter?->fullname }}
                        </p>
                    @endif
                </div>
            </div>

            @if ($isHr)
                <div class="row">
                    <div class="col-md-6">
                        <div class="card mb-3">
                            <div class="card-body">
                                <h5>Ubah Tahap &amp; Penilaian</h5>
                                <form method="POST" action="{{ route('recruitment.applications.stage', $application) }}">
                                    @csrf
                                    <div class="mb-3">
                                        <label class="form-label">Tahap</label>
                                        <select name="stage" class="form-select" required>
                                            @foreach (\App\Models\JobApplication::STAGES as $value => $label)
                                                <option value="{{ $value }}" @selected($application->stage === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Penilaian (1-5)</label>
                                        <input type="number" name="rating" class="form-control" min="1" max="5"
                                               value="{{ old('rating', $application->rating) }}">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Catatan perpindahan</label>
                                        <input type="text" name="note" class="form-control" maxlength="2000">
                                    </div>
                                    <button type="submit" class="btn btn-primary">Simpan Tahap</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="card mb-3">
                            <div class="card-body">
                                <h5>Jadwalkan Interview</h5>
                                <form method="POST" action="{{ route('recruitment.applications.interviews', $application) }}">
                                    @csrf
                                    <div class="mb-3">
                                        <label class="form-label">Tanggal &amp; Jam *</label>
                                        <input type="datetime-local" name="scheduled_at" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Pewawancara</label>
                                        <select name="interviewer_id" class="form-select">
                                            <option value="">Pilih pewawancara</option>
                                            @foreach ($interviewers as $interviewer)
                                                <option value="{{ $interviewer->id }}">{{ $interviewer->fullname }} - {{ $interviewer->position }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Lokasi</label>
                                        <input type="text" name="location" class="form-control" maxlength="255">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Tautan Meeting</label>
                                        <input type="url" name="meeting_link" class="form-control" maxlength="255">
                                    </div>
                                    <button type="submit" class="btn btn-primary">Jadwalkan</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                @if ($application->stage === 'hired' && ! $application->isConverted())
                    <div class="card mb-3">
                        <div class="card-body">
                            <h5>Konversi Menjadi Karyawan</h5>
                            <p class="text-muted">
                                Departemen mengikuti lowongan, jabatan = judul lowongan,
                                status awal masa percobaan. Konversi hanya bisa dilakukan sekali
                                dan langsung membuat checklist onboarding.
                            </p>
                            <form method="POST" action="{{ route('recruitment.applications.convert', $application) }}" class="row">
                                @csrf
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Tanggal Masuk *</label>
                                    <input type="date" name="hire_date" class="form-control" required
                                           value="{{ old('hire_date', now()->format('Y-m-d')) }}">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Role *</label>
                                    <select name="role_id" class="form-select" required>
                                        <option value="">Pilih role</option>
                                        @foreach ($roles as $role)
                                            <option value="{{ $role->id }}">{{ $role->title }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Gaji Pokok (Rp)</label>
                                    <input type="number" name="salary" class="form-control" min="0" step="any"
                                           value="{{ old('salary', $application->opening?->salary_min) }}">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Atasan Langsung</label>
                                    <select name="supervisor_id" class="form-select">
                                        <option value="">Belum ditentukan</option>
                                        @foreach ($supervisors as $supervisor)
                                            <option value="{{ $supervisor->id }}">{{ $supervisor->fullname }} - {{ $supervisor->position }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-success"
                                            onclick="return confirm('Konversi kandidat ini menjadi karyawan?')">
                                        Konversi Jadi Karyawan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif
            @endif

            <div class="card mb-3">
                <div class="card-body">
                    <h5>Interview</h5>
                    @forelse ($application->interviews as $interview)
                        <div class="border rounded p-3 mb-2">
                            <p class="mb-1">
                                <strong>{{ $interview->scheduled_at->format('d-m-Y H:i') }}</strong>
                                &middot; {{ $interview->interviewer?->fullname ?: 'Pewawancara belum ditentukan' }}
                                &middot; <span class="badge bg-secondary">{{ $interview->statusLabel() }}</span>
                            </p>
                            @if ($interview->location)<p class="mb-1">Lokasi: {{ $interview->location }}</p>@endif
                            @if ($interview->meeting_link)
                                <p class="mb-1">Tautan: <a href="{{ $interview->meeting_link }}" target="_blank" rel="noopener">{{ $interview->meeting_link }}</a></p>
                            @endif
                            @if ($interview->result)<p class="mb-1"><strong>Hasil:</strong> {{ $interview->result }}</p>@endif
                            @if ($interview->notes)<p class="mb-1 text-muted">{{ $interview->notes }}</p>@endif

                            @if ($isHr)
                                <form method="POST" action="{{ route('recruitment.interviews.update', $interview) }}" class="row mt-2">
                                    @csrf
                                    <input type="hidden" name="scheduled_at" value="{{ $interview->scheduled_at->format('Y-m-d\TH:i') }}">
                                    <input type="hidden" name="interviewer_id" value="{{ $interview->interviewer_id }}">
                                    <input type="hidden" name="location" value="{{ $interview->location }}">
                                    <input type="hidden" name="meeting_link" value="{{ $interview->meeting_link }}">
                                    <div class="col-md-3 mb-2">
                                        <select name="status" class="form-select">
                                            @foreach (\App\Models\Interview::STATUSES as $value => $label)
                                                <option value="{{ $value }}" @selected($interview->status === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <input type="text" name="result" class="form-control"
                                               placeholder="Hasil interview" value="{{ $interview->result }}">
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <button type="submit" class="btn btn-secondary w-100">Simpan Hasil</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-muted mb-0">Belum ada jadwal interview.</p>
                    @endforelse
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="card mb-3">
                        <div class="card-body">
                            <h5>Catatan</h5>
                            @forelse ($application->notes as $note)
                                <div class="border-bottom py-2">
                                    <p class="mb-1">{{ $note->body }}</p>
                                    <small class="text-muted">
                                        {{ $note->author?->fullname }} &middot; {{ $note->created_at->format('d-m-Y H:i') }}
                                    </small>
                                </div>
                            @empty
                                <p class="text-muted">Belum ada catatan.</p>
                            @endforelse
                            <form method="POST" action="{{ route('recruitment.applications.notes', $application) }}" class="mt-3">
                                @csrf
                                <div class="mb-2">
                                    <textarea name="body" class="form-control" rows="3" required maxlength="2000"
                                              placeholder="Tulis catatan penilaian..."></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary">Tambah Catatan</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card mb-3">
                        <div class="card-body">
                            <h5>Riwayat Tahap</h5>
                            @forelse ($application->stageHistories as $history)
                                <div class="border-bottom py-2">
                                    <p class="mb-1">
                                        @if ($history->from_stage)
                                            {{ $history->fromStageLabel() }} &rarr; <strong>{{ $history->toStageLabel() }}</strong>
                                        @else
                                            <strong>{{ $history->toStageLabel() }}</strong>
                                        @endif
                                    </p>
                                    <small class="text-muted">
                                        {{ $history->created_at->format('d-m-Y H:i') }}
                                        @if ($history->changer) &middot; oleh {{ $history->changer->fullname }} @endif
                                        @if ($history->note) &middot; {{ $history->note }} @endif
                                    </small>
                                </div>
                            @empty
                                <p class="text-muted mb-0">Belum ada riwayat.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
