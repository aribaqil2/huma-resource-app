<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Human Resource App</title>



    <link rel="shortcut icon" href="{{ asset('mazer/dist/assets/compiled/svg/favicon.svg" type="image/x-icon') }}">
    <link rel="shortcut icon"
        href="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACEAAAAiCAYAAADRcLDBAAAEs2lUWHRYTUw6Y29tLmFkb2JlLnhtcAAAAAAAPD94cGFja2V0IGJlZ2luPSLvu78iIGlkPSJXNU0wTXBDZWhpSHpyZVN6TlRjemtjOWQiPz4KPHg6eG1wbWV0YSB4bWxuczp4PSJhZG9iZTpuczptZXRhLyIgeDp4bXB0az0iWE1QIENvcmUgNS41LjAiPgogPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4KICA8cmRmOkRlc2NyaXB0aW9uIHJkZjphYm91dD0iIgogICAgeG1sbnM6ZXhpZj0iaHR0cDovL25zLmFkb2JlLmNvbS9leGlmLzEuMC8iCiAgICB4bWxuczp0aWZmPSJodHRwOi8vbnMuYWRvYmUuY29tL3RpZmYvMS4wLyIKICAgIHhtbG5zOnBob3Rvc2hvcD0iaHR0cDovL25zLmFkb2JlLmNvbS9waG90b3Nob3AvMS4wLyIKICAgIHhtbG5zOnhtcD0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wLyIKICAgIHhtbG5zOnhtcE1NPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvbW0vIgogICAgeG1sbnM6c3RFdnQ9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZUV2ZW50IyIKICAgZXhpZjpQaXhlbFhEaW1lbnNpb249IjMzIgogICBleGlmOlBpeGVsWURpbWVuc2lvbj0iMzQiCiAgIGV4aWY6Q29sb3JTcGFjZT0iMSIKICAgdGlmZjpJbWFnZVdpZHRoPSIzMyIKICAgdGlmZjpJbWFnZUxlbmd0aD0iMzQiCiAgIHRpZmY6UmVzb2x1dGlvblVuaXQ9IjIiCiAgIHRpZmY6WFJlc29sdXRpb249Ijk2LjAiCiAgIHRpZmY6WVJlc29sdXRpb249Ijk2LjAiCiAgIHBob3Rvc2hvcDpDb2xvck1vZGU9IjMiCiAgIHBob3Rvc2hvcDpJQ0NQcm9maWxlPSJzUkdCIElFQzYxOTY2LTIuMSIKICAgeG1wOk1vZGlmeURhdGU9IjIwMjItMDMtMzFUMTA6NTA6MjMrMDI6MDAiCiAgIHhtcDpNZXRhZGF0YURhdGU9IjIwMjItMDMtMzFUMTA6NTA6MjMrMDI6MDAiPgogICA8eG1wTU06SGlzdG9yeT4KICAgIDxyZGY6U2VxPgogICAgIDxyZGY6bGkKICAgICAgc3RFdnQ6YWN0aW9uPSJwcm9kdWNlZCIKICAgICAgc3RFdnQ6c29mdHdhcmVBZ2VudD0iQWZmaW5pdHkgRGVzaWduZXIgMS4xMC4xIgogICAgICBzdEV2dDp3aGVuPSIyMDIyLTAzLTMxVDEwOjUwOjIzKzAyOjAwIi8+CiAgICA8L3JkZjpTZXE+CiAgIDwveG1wTU06SGlzdG9yeT4KICA8L3JkZjpEZXNjcmlwdGlvbj4KIDwvcmRmOlJERj4KPC94OnhtcG1ldGE+Cjw/eHBhY2tldCBlbmQ9InIiPz5V57uAAAABgmlDQ1BzUkdCIElFQzYxOTY2LTIuMQAAKJF1kc8rRFEUxz9maORHo1hYKC9hISNGTWwsRn4VFmOUX5uZZ36oeTOv954kW2WrKLHxa8FfwFZZK0WkZClrYoOe87ypmWTO7dzzud97z+nec8ETzaiaWd4NWtYyIiNhZWZ2TvE946WZSjqoj6mmPjE1HKWkfdxR5sSbgFOr9Ll/rXoxYapQVik8oOqGJTwqPL5i6Q5vCzeo6dii8KlwpyEXFL519LjLLw6nXP5y2IhGBsFTJ6ykijhexGra0ITl5bRqmWU1fx/nJTWJ7PSUxBbxJkwijBBGYYwhBgnRQ7/MIQIE6ZIVJfK7f/MnyUmuKrPOKgZLpEhj0SnqslRPSEyKnpCRYdXp/9++msneoFu9JgwVT7b91ga+LfjetO3PQ9v+PgLvI1xkC/m5A+h7F32zoLXug38dzi4LWnwHzjeg8UGPGbFfySvuSSbh9QRqZ6H+Gqrm3Z7l9zm+h+iafNUV7O5Bu5z3L/wAdthn7QIme0YAAAAJcEhZcwAADsQAAA7EAZUrDhsAAAJTSURBVFiF7Zi9axRBGIefEw2IdxFBRQsLWUTBaywSK4ubdSGVIY1Y6HZql8ZKCGIqwX/AYLmCgVQKfiDn7jZeEQMWfsSAHAiKqPiB5mIgELWYOW5vzc3O7niHhT/YZvY37/swM/vOzJbIqVq9uQ04CYwCI8AhYAlYAB4Dc7HnrOSJWcoJcBS4ARzQ2F4BZ2LPmTeNuykHwEWgkQGAet9QfiMZjUSt3hwD7psGTWgs9pwH1hC1enMYeA7sKwDxBqjGnvNdZzKZjqmCAKh+U1kmEwi3IEBbIsugnY5avTkEtIAtFhBrQCX2nLVehqyRqFoCAAwBh3WGLAhbgCRIYYinwLolwLqKUwwi9pxV4KUlxKKKUwxC6ZElRCPLYAJxGfhSEOCz6m8HEXvOB2CyIMSk6m8HoXQTmMkJcA2YNTHm3congOvATo3tE3A29pxbpnFzQSiQPcB55IFmFNgFfEQeahaAGZMpsIJIAZWAHcDX2HN+2cT6r39GxmvC9aPNwH5gO1BOPFuBVWAZue0vA9+A12EgjPadnhCuH1WAE8ivYAQ4ohKaagV4gvxi5oG7YSA2vApsCOH60WngKrA3R9IsvQUuhIGY00K4flQG7gHH/mLytB4C42EgfrQb0mV7us8AAMeBS8mGNMR4nwHamtBB7B4QRNdaS0M8GxDEog7iyoAguvJ0QYSBuAOcAt71Kfl7wA8DcTvZ2KtOlJEr+ByyQtqqhTyHTIeB+ONeqi3brh+VgIN0fohUgWGggizZFTplu12yW8iy/YLOGWMpDMTPXnl+Az9vj2HERYqPAAAAAElFTkSuQmCC"
        type="image/png">
    <link rel="stylesheet" href="{{ asset('mazer/dist/assets/compiled/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('mazer/dist/assets/compiled/css/app-dark.css') }}">
    <link rel="stylesheet" href="{{ asset('mazer/dist/assets/compiled/css/iconly.css') }}">
    <link rel="stylesheet" href="{{ asset('mazer/dist/assets/extensions/simple-datatables/style.css') }}">
    <link rel="stylesheet" href="{{ asset('mazer/dist/assets/extensions/table-datatables.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

    <-- drip icons -->
        <link rel="stylesheet" href="{{ asset('mazer/dist/assets/extensions/@icon/dripicons/dripicons.css') }}">
        <link rel="stylesheet" href="{{ asset('mazer/dist/assets/compiled/css/ui-icons-dripicons.css') }}">

        <link rel="stylesheet" href="{{ asset('mazer/dist/assets/extensions/dripicons/webfont/dripicons.css') }}">
        <link rel="stylesheet" href="{{ asset('mazer/dist/assets/compiled/css/iconly.css') }}">
</head>

<body>
    <script src="{{ asset('mazer/dist/assets/static/js/initTheme.js') }}"></script>
    <div id="app">
        <div id="sidebar">
            <div class="sidebar-wrapper active">
                <div class="sidebar-header position-relative">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="logo">
                            <a href="{{ url('/dashboard') }}" class="d-flex align-items-center text-decoration-none">
                                <span class="dripicons-avatar me-2" style="font-size: 1.5rem; line-height: 1;">
                                    <i class="bi bi-person-circle"></i> </span>

                                <span class="font-bold fs-5 text-primary">
                                    @php
                                        $fullName = session('name') ?? (auth()->user()->name ?? 'Guest');
                                    @endphp
                                    {{ \Illuminate\Support\Str::words($fullName, 1, '') }}
                                </span>
                            </a>
                        </div>
                        <div class="theme-toggle d-flex gap-2  align-items-center mt-2">
                            <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                                aria-hidden="true" role="img" class="iconify iconify--system-uicons" width="20"
                                height="20" preserveAspectRatio="xMidYMid meet" viewBox="0 0 21 21">
                                <g fill="none" fill-rule="evenodd" stroke="currentColor" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <path
                                        d="M10.5 14.5c2.219 0 4-1.763 4-3.982a4.003 4.003 0 0 0-4-4.018c-2.219 0-4 1.781-4 4c0 2.219 1.781 4 4 4zM4.136 4.136L5.55 5.55m9.9 9.9l1.414 1.414M1.5 10.5h2m14 0h2M4.135 16.863L5.55 15.45m9.899-9.9l1.414-1.415M10.5 19.5v-2m0-14v-2"
                                        opacity=".3"></path>
                                    <g transform="translate(-210 -1)">
                                        <path d="M220.5 2.5v2m6.5.5l-1.5 1.5"></path>
                                        <circle cx="220.5" cy="11.5" r="4"></circle>
                                        <path d="m214 5l1.5 1.5m5 14v-2m6.5-.5l-1.5-1.5M214 18l1.5-1.5m-4-5h2m14 0h2">
                                        </path>
                                    </g>
                                </g>
                            </svg>
                            <div class="form-check form-switch fs-6">
                                <input class="form-check-input  me-0" type="checkbox" id="toggle-dark"
                                    style="cursor: pointer">
                                <label class="form-check-label"></label>
                            </div>
                            <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
                                aria-hidden="true" role="img" class="iconify iconify--mdi" width="20"
                                height="20" preserveAspectRatio="xMidYMid meet" viewBox="0 0 24 24">
                                <path fill="currentColor"
                                    d="m17.75 4.09l-2.53 1.94l.91 3.06l-2.63-1.81l-2.63 1.81l.91-3.06l-2.53-1.94L12.44 4l1.06-3l1.06 3l3.19.09m3.5 6.91l-1.64 1.25l.59 1.98l-1.7-1.17l-1.7 1.17l.59-1.98L15.75 11l2.06-.05L18.5 9l.69 1.95l2.06.05m-2.28 4.95c.83-.08 1.72 1.1 1.19 1.85c-.32.45-.66.87-1.08 1.27C15.17 23 8.84 23 4.94 19.07c-3.91-3.9-3.91-10.24 0-14.14c.4-.4.82-.76 1.27-1.08c.75-.53 1.93.36 1.85 1.19c-.27 2.86.69 5.83 2.89 8.02a9.96 9.96 0 0 0 8.02 2.89m-1.64 2.02a12.08 12.08 0 0 1-7.8-3.47c-2.17-2.19-3.33-5-3.49-7.82c-2.81 3.14-2.7 7.96.31 10.98c3.02 3.01 7.84 3.12 10.98.31Z">
                                </path>
                            </svg>
                        </div>
                        <div class="sidebar-toggler  x">
                            <a href="#" class="sidebar-hide d-xl-none d-block"><i
                                    class="bi bi-x bi-middle"></i></a>
                        </div>
                    </div>
                </div>
                <div class="sidebar-menu">
                    <ul class="menu">
                        <li class="sidebar-title">Menu</li>

                        @if (session('role') === 'HR')
                            <li class="sidebar-item {{ request()->is('dashboard') ? 'active' : '' }}">
                                <a href="{{ url('/dashboard') }}" class='sidebar-link'>
                                    <i class="bi bi-grid-fill"></i>
                                    <span>Dashboard</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('tasks') ? 'active' : '' }}">
                                <a href="{{ url('/tasks') }}" class='sidebar-link'>
                                    <i class="bi bi-check-circle-fill"></i>
                                    <span>Tasks</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('employees') ? 'active' : '' }}">
                                <a href="{{ url('/employees') }}" class='sidebar-link'>
                                    <i class="bi bi-people-fill"></i>
                                    <span>Employes</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('departments') ? 'active' : '' }}">
                                <a href="{{ url('/departments') }}" class='sidebar-link'>
                                    <i class="bi bi-briefcase-fill"></i>
                                    <span>Departments</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('roles') ? 'active' : '' }}">
                                <a href="{{ url('/roles') }}" class='sidebar-link'>
                                    <i class="bi bi-tag"></i>
                                    <span>Roles</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('presences') ? 'active' : '' }}">
                                <a href="{{ url('/presences') }}" class='sidebar-link'>
                                    <i class="bi bi-table"></i>
                                    <span>Presence</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('holidays*') ? 'active' : '' }}">
                                <a href="{{ url('/holidays') }}" class='sidebar-link'>
                                    <i class="bi bi-calendar-x"></i>
                                    <span>Hari Libur</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('payrolls') ? 'active' : '' }}">
                                <a href="{{ url('/payrolls') }}" class='sidebar-link'>
                                    <i class="bi bi-currency-dollar"></i>
                                    <span>Payrolls</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('payroll-periods*') ? 'active' : '' }}">
                                <a href="{{ url('/payroll-periods') }}" class='sidebar-link'>
                                    <i class="bi bi-calendar-check"></i>
                                    <span>Payroll Periods</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('company-settings') ? 'active' : '' }}">
                                <a href="{{ url('/company-settings') }}" class='sidebar-link'>
                                    <i class="bi bi-building"></i>
                                    <span>Company Profile</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('leave-requests*') ? 'active' : '' }}">
                                <a href="{{ url('/leave-requests') }}" class='sidebar-link'>
                                    <i class="bi bi-shift-fill"></i>
                                    <span>Cuti</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('overtime*') ? 'active' : '' }}">
                                <a href="{{ url('/overtime') }}" class='sidebar-link'>
                                    <i class="bi bi-clock-history"></i>
                                    <span>Lembur</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('organization*') ? 'active' : '' }}">
                                <a href="{{ url('/organization') }}" class='sidebar-link'>
                                    <i class="bi bi-diagram-3"></i>
                                    <span>Struktur Organisasi</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('approvals*') ? 'active' : '' }}">
                                <a href="{{ url('/approvals') }}" class='sidebar-link'>
                                    <i class="bi bi-check2-square"></i>
                                    <span>Persetujuan</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('thr-payments*') ? 'active' : '' }}">
                                <a href="{{ url('/thr-payments') }}" class='sidebar-link'>
                                    <i class="bi bi-gift"></i>
                                    <span>THR</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('bonuses*') ? 'active' : '' }}">
                                <a href="{{ url('/bonuses') }}" class='sidebar-link'>
                                    <i class="bi bi-award"></i>
                                    <span>Bonus</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('loans*') ? 'active' : '' }}">
                                <a href="{{ url('/loans') }}" class='sidebar-link'>
                                    <i class="bi bi-cash-coin"></i>
                                    <span>Kasbon</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('payroll-reports*') ? 'active' : '' }}">
                                <a href="{{ url('/payroll-reports') }}" class='sidebar-link'>
                                    <i class="bi bi-file-earmark-bar-graph"></i>
                                    <span>Laporan Payroll</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('tax-certificates*') ? 'active' : '' }}">
                                <a href="{{ url('/tax-certificates') }}" class='sidebar-link'>
                                    <i class="bi bi-receipt"></i>
                                    <span>Bukti Potong</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('audit-logs*') ? 'active' : '' }}">
                                <a href="{{ url('/audit-logs') }}" class='sidebar-link'>
                                    <i class="bi bi-journal-text"></i>
                                    <span>Audit Log</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('performance*') ? 'active' : '' }}">
                                <a href="{{ url('/performance') }}" class='sidebar-link'>
                                    <i class="bi bi-graph-up-arrow"></i>
                                    <span>Penilaian Kinerja</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('announcements*') ? 'active' : '' }}">
                                <a href="{{ url('/announcements') }}" class='sidebar-link'>
                                    <i class="bi bi-megaphone-fill"></i>
                                    <span>Pengumuman</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('company-documents*') ? 'active' : '' }}">
                                <a href="{{ url('/company-documents') }}" class='sidebar-link'>
                                    <i class="bi bi-file-earmark-text-fill"></i>
                                    <span>Dokumen SOP</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('assets*') ? 'active' : '' }}">
                                <a href="{{ url('/assets') }}" class='sidebar-link'>
                                    <i class="bi bi-box-seam-fill"></i>
                                    <span>Aset</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('reimbursements*') ? 'active' : '' }}">
                                <a href="{{ url('/reimbursements') }}" class='sidebar-link'>
                                    <i class="bi bi-wallet2"></i>
                                    <span>Reimbursement</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('notifications*') ? 'active' : '' }}">
                                <a href="{{ url('/notifications') }}" class='sidebar-link'>
                                    <i class="bi bi-bell-fill"></i>
                                    <span>Notifikasi</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('recruitment*') ? 'active' : '' }}">
                                <a href="{{ url('/recruitment/openings') }}" class='sidebar-link'>
                                    <i class="bi bi-person-plus-fill"></i>
                                    <span>Rekrutmen</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('onboarding*') ? 'active' : '' }}">
                                <a href="{{ url('/onboarding') }}" class='sidebar-link'>
                                    <i class="bi bi-list-check"></i>
                                    <span>Onboarding</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('backups*') ? 'active' : '' }}">
                                <a href="{{ route('backups.index') }}" class='sidebar-link'>
                                    <i class="bi bi-database-down"></i>
                                    <span>Backup Database</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('system-status*') ? 'active' : '' }}">
                                <a href="{{ route('system-status.index') }}" class='sidebar-link'>
                                    <i class="bi bi-heart-pulse-fill"></i>
                                    <span>Status Sistem</span>
                                </a>
                            </li>
                        @endif

                        @if (in_array(session('role'), ['Manager', 'Data Entry', 'Developer']))
                            <li class="sidebar-item {{ request()->is('dashboard') ? 'active' : '' }}">
                                <a href="{{ url('/dashboard') }}" class='sidebar-link'>
                                    <i class="bi bi-grid-fill"></i>
                                    <span>Dashboard</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('employees*') ? 'active' : '' }}">
                                <a href="{{ url('/employees') }}" class='sidebar-link'>
                                    <i class="bi bi-people-fill"></i>
                                    <span>{{ session('role') === 'Manager' ? 'Tim Saya' : 'Data Saya' }}</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('organization*') ? 'active' : '' }}">
                                <a href="{{ url('/organization') }}" class='sidebar-link'>
                                    <i class="bi bi-diagram-3"></i>
                                    <span>Struktur Organisasi</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('approvals*') ? 'active' : '' }}">
                                <a href="{{ url('/approvals') }}" class='sidebar-link'>
                                    <i class="bi bi-check2-square"></i>
                                    <span>Persetujuan</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('tasks') ? 'active' : '' }}">
                                <a href="{{ url('/tasks') }}" class='sidebar-link'>
                                    <i class="bi bi-check-circle-fill"></i>
                                    <span>Tasks</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('presences') ? 'active' : '' }}">
                                <a href="{{ url('/presences') }}" class='sidebar-link'>
                                    <i class="bi bi-table"></i>
                                    <span>Presence</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('payrolls') ? 'active' : '' }}">
                                <a href="{{ url('/payrolls') }}" class='sidebar-link'>
                                    <i class="bi bi-currency-dollar"></i>
                                    <span>Payrolls</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('leave-requests*') ? 'active' : '' }}">
                                <a href="{{ url('/leave-requests') }}" class='sidebar-link'>
                                    <i class="bi bi-shift-fill"></i>
                                    <span>Cuti</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('overtime*') ? 'active' : '' }}">
                                <a href="{{ url('/overtime') }}" class='sidebar-link'>
                                    <i class="bi bi-clock-history"></i>
                                    <span>Lembur</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('bonuses*') ? 'active' : '' }}">
                                <a href="{{ url('/bonuses') }}" class='sidebar-link'>
                                    <i class="bi bi-award"></i>
                                    <span>Bonus Saya</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('loans*') ? 'active' : '' }}">
                                <a href="{{ url('/loans') }}" class='sidebar-link'>
                                    <i class="bi bi-cash-coin"></i>
                                    <span>Kasbon Saya</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('tax-certificates*') ? 'active' : '' }}">
                                <a href="{{ url('/tax-certificates') }}" class='sidebar-link'>
                                    <i class="bi bi-receipt"></i>
                                    <span>Bukti Potong Saya</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('performance*') ? 'active' : '' }}">
                                <a href="{{ url('/performance') }}" class='sidebar-link'>
                                    <i class="bi bi-graph-up-arrow"></i>
                                    <span>Penilaian Kinerja</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('announcements*') ? 'active' : '' }}">
                                <a href="{{ url('/announcements') }}" class='sidebar-link'>
                                    <i class="bi bi-megaphone-fill"></i>
                                    <span>Pengumuman</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('company-documents*') ? 'active' : '' }}">
                                <a href="{{ url('/company-documents') }}" class='sidebar-link'>
                                    <i class="bi bi-file-earmark-text-fill"></i>
                                    <span>Dokumen SOP</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('assets*') ? 'active' : '' }}">
                                <a href="{{ url('/assets/my') }}" class='sidebar-link'>
                                    <i class="bi bi-box-seam-fill"></i>
                                    <span>Aset Saya</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('reimbursements*') ? 'active' : '' }}">
                                <a href="{{ url('/reimbursements') }}" class='sidebar-link'>
                                    <i class="bi bi-wallet2"></i>
                                    <span>Reimbursement</span>
                                </a>
                            </li>
                            <li class="sidebar-item {{ request()->is('notifications*') ? 'active' : '' }}">
                                <a href="{{ url('/notifications') }}" class='sidebar-link'>
                                    <i class="bi bi-bell-fill"></i>
                                    <span>Notifikasi</span>
                                </a>
                            </li>
                            @if (in_array('recruitment.view', session('permissions', []), true))
                                <li class="sidebar-item {{ request()->is('recruitment*') ? 'active' : '' }}">
                                    <a href="{{ url('/recruitment/openings') }}" class='sidebar-link'>
                                        <i class="bi bi-person-plus-fill"></i>
                                        <span>Rekrutmen</span>
                                    </a>
                                </li>
                            @endif
                            <li class="sidebar-item {{ request()->is('onboarding*') ? 'active' : '' }}">
                                <a href="{{ url('/onboarding') }}" class='sidebar-link'>
                                    <i class="bi bi-list-check"></i>
                                    <span>Onboarding</span>
                                </a>
                            </li>
                        @endif

                        <li class="sidebar-item {{ request()->is('security*') ? 'active' : '' }}">
                            <a href="{{ route('security.index') }}" class='sidebar-link'>
                                <i class="bi bi-shield-lock-fill"></i>
                                <span>Keamanan</span>
                            </a>
                        </li>
                        <li class="sidebar-item">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="sidebar-link border-0 bg-transparent w-100 text-start">
                                    <i class="bi bi-box-arrow-right"></i>
                                    <span>Logout</span>
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        <div id="main">
            @auth
                @php
                    $bellEmployee = auth()->user()->employee ?? null;
                    $unreadNotifications = $bellEmployee
                        ? app(\App\Services\NotificationService::class)->unreadCount($bellEmployee)
                        : 0;
                @endphp
                <div class="d-flex justify-content-end px-3 pt-3">
                    <a href="{{ route('notifications.index') }}" class="btn btn-light position-relative"
                        title="Notifikasi">
                        <i class="bi bi-bell-fill"></i>
                        @if ($unreadNotifications > 0)
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                {{ $unreadNotifications }}
                            </span>
                        @endif
                    </a>
                </div>
            @endauth
            @auth
                @php
                    $recentFailedLogins = \App\Models\LoginHistory::recentFailedCount(auth()->user()->email);
                @endphp
                @if ($recentFailedLogins >= 5 && ! request()->is('security*'))
                    <div class="alert alert-danger mx-3 mt-3">
                        <strong>Peringatan keamanan:</strong> ada {{ $recentFailedLogins }}
                        percobaan login gagal untuk akun Anda dalam 1 jam terakhir.
                        Periksa <a href="{{ route('security.index') }}">halaman Keamanan</a>.
                    </div>
                @endif
            @endauth
            @yield('content')

            <footer>
                <div class="footer clearfix mb-0 text-muted">
                    <div class="float-start">
                        <p>{{ date('Y') }} &copy; <a href="{{ url('/dashboard') }}"
                                class="font-bold text-decoration-none">Cereaktive</a>. v1.0.0</p>
                    </div>
                    {{-- <div class="float-end">
                        <p>Made with passion <span class="text-danger"><i
                                    class="bi bi-heart-fill icon-mid"></i></span></p>
                    </div> --}}
                </div>
            </footer>
        </div>
    </div>
    <script src="{{ asset('mazer/dist/assets/static/js/components/dark.js') }}"></script>
    <script src="{{ asset('mazer/dist/assets/extensions/perfect-scrollbar/perfect-scrollbar.min.js') }}"></script>


    <script src="{{ asset('mazer/dist/assets/compiled/js/app.js') }}"></script>



    <!-- Need: Apexcharts -->
    <script src="{{ asset('mazer/dist/assets/extensions/apexcharts/apexcharts.min.js') }}"></script>
    <script src="{{ asset('mazer/dist/assets/static/js/pages/dashboard.js') }}"></script>

    <!-- Need: ChartJS -->
    <script src="{{ asset('mazer/dist/assets/extensions/chart.js/Chart.umd.js') }}"></script>


    {{-- dibuthkan untuk handle datatable --}}
    <script src="{{ asset('mazer/dist/assets/extensions/simple-datatables/umd/simple-datatables.js') }}"></script>
    <script src="{{ asset('mazer/dist/assets/static/js/pages/simple-datatables.js') }}"></script>

    {{-- dibutuhkan untuk date --}}
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    <script>
        // Inisialisasi Flatpickr untuk input dengan id "due_date"
        let date = flatpickr(".date", {
            dateFormat: "Y-m-d",
        });

        let datetime = flatpickr(".datetime", {
            dateFormat: "Y-m-d H:i:s",
        });

        var ctxBar = document.getElementById("presence").getContext("2d");
        var myBar = new Chart(ctxBar, {
            type: "bar",
            data: {
                labels: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
                datasets: [{
                    label: 'Total',
                    data: [],
                    backgroundColor: 'rgba(63, 82, 227, 1)',
                    borderColor: '#57CAEB'
                }]
            },
            options: {
                responsive: true,
                title: {
                    display: true,
                    text: 'Latest Presence'
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }

        });

        function updateData() {
            fetch('/dashboard/presence')
                .then(response => response.json())
                .then((output) => {
                    myBar.data.datasets = [{
                        label: 'Total',
                        data: output,
                        backgroundColor: 'rgba(63, 82, 227, 1)',
                        borderColor: '#57CAEB'
                    }];
                    myBar.update();
                });
        }

        updateData();
    </script>

</body>

</html>
