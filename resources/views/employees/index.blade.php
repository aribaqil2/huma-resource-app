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
                    <h3>Employees</h3>
                    <p class="text-subtitle text-muted">Manage employee information</p>
                </div>
                <div class="col-12 col-md-6 order-md-2 order-first">
                    <nav aria-label="breadcrumb" class="breadcrumb-header float-start float-lg-end">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="/">Dashboard</a></li>
                            <li class="breadcrumb-item " aria-current="page">Employee</li>
                            <li class="breadcrumb-item active" aria-current="page">Index</li>
                        </ol>
                    </nav>
                </div>
            </div>
        </div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">
                        Data
                    </h5>
                </div>
                <div class="card-body">
                    @if ($isHr)
                        <div class="d-flex gap-2">
                            <a href="{{ route('exports.employees') }}" class="btn btn-outline-secondary mb-3 ms-auto">Ekspor CSV</a>
                            <a href="{{ route('employees.import') }}" class="btn btn-secondary mb-3">Impor CSV</a>
                            <a href="{{ Route('employees.create') }}" class="btn btn-primary mb-3">New Employee</a>
                        </div>
                    @endif
                    @if (session('success'))
                        <div class="alert alert-success">
                            {{ session('success') }}
                        </div>
                    @endif
                    <table class="table table-striped" id="table1">
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                @if ($isHr)
                                    <th>Email</th>
                                @endif
                                <th>Department</th>
                                <th>Position</th>
                                <th>Atasan</th>
                                <th>Cabang</th>
                                <th>Role</th>
                                <th>Status</th>
                                @if ($isHr)
                                    <th>Salary</th>
                                @endif
                                <th>Option</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($employees as $employee)
                                <tr>
                                    <td>{{ $employee->fullname }}</td>
                                    @if ($isHr)
                                        <td>{{ $employee->email }}</td>
                                    @endif
                                    <td>{{ $employee->department?->name ?? '-' }}</td>
                                    <td>{{ $employee->position ?? '-' }}</td>
                                    <td>{{ $employee->supervisor?->fullname ?? '-' }}</td>
                                    <td>{{ $employee->branch ?? '-' }}</td>
                                    <td>{{ $employee->role?->title ?? '-' }}</td>
                                    <td>{{ $employee->statusLabel() }}</td>
                                    @if ($isHr)
                                        <td>{{ number_format($employee->salary) }}</td>
                                    @endif
                                    <td>
                                        <a href="{{ route('employees.show', $employee->id) }}" class="btn btn-sm btn-info">View</a>
                                        @if ($isHr)
                                            <a href="{{ route('employees.edit', $employee->id) }}" class="btn btn-sm btn-warning">Edit</a>
                                            <form action="{{ route('employees.destroy', $employee->id) }}" method="POST" style="display: inline-block;" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-danger"
                                                    onclick="return confirm('Are you sure you want to delete this employee?')">Delete</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

        </section>
    </div>
@endsection
