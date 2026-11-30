<?php

namespace App\Http\Controllers;

use App\Models\ScheduledReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReportEngineController extends Controller
{
    public function index()
    {
        $reports = ScheduledReport::latest()->get();
        return view('reports.index', compact('reports'));
    }

    public function store(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (
            $user->id !== 1 &&
            !$user->hasAnyRole(['Super Admin', 'Admin']) &&
            !$user->can('menu.reports') &&
            !$user->can('menu.settings')
        ) {
            abort(403, 'Zamanlanmış rapor oluşturma yetkiniz bulunmamaktadır.');
        }

        $validated = $request->validate([
            'report_name' => 'required|string|max:255',
            'module' => 'required|string|in:documents,workflows,users,audit_logs',
            'frequency' => 'required|string|in:daily,weekly,monthly',
            'date_range' => 'required|string|in:last_24_hours,last_7_days,last_30_days,all_time',
            'format' => 'required|string|in:excel,pdf,csv',
            'recipients' => 'required|string|max:1000',
        ]);

        $validated['is_active'] = true;

        ScheduledReport::create($validated);

        return back()->with('success', 'Rapor görevi başarıyla zamanlandı! Belirttiğiniz periyotlarda otomatik gönderilecektir.');
    }
}
