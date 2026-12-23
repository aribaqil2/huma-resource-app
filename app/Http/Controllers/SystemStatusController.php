<?php

namespace App\Http\Controllers;

use App\Services\SystemStatusService;

/** Halaman Status Sistem untuk HR (Fase 6D); hanya dibaca. */
class SystemStatusController extends Controller
{
    public function __construct(private SystemStatusService $status) {}

    public function index()
    {
        return view('system-status.index', [
            'status' => $this->status->summary(),
        ]);
    }
}
