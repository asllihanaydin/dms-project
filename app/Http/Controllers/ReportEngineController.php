<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ScheduledReport;
use App\Services\ScheduledReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ReportEngineController extends Controller
{
    public function __construct(protected ScheduledReportService $reportService) {}

    protected function authorizeReportAccess(): void
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (
            $user->id !== 1 &&
            !$user->hasAnyRole(['Super Admin', 'Admin']) &&
            !$user->can('menu.reports') &&
            !$user->can('menu.settings')
        ) {
            abort(403, 'Otomatik rapor motoruna erişim yetkiniz bulunmamaktadır.');
        }
    }

    public function index(): View
    {
        $this->authorizeReportAccess();

        $reports = ScheduledReport::latest()->get();
        $moduleLabels = ScheduledReportService::MODULE_LABELS;
        $frequencyLabels = ScheduledReportService::FREQUENCY_LABELS;
        $dateRangeLabels = ScheduledReportService::DATE_RANGE_LABELS;

        return view('reports.index', compact('reports', 'moduleLabels', 'frequencyLabels', 'dateRangeLabels'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeReportAccess();

        $validated = $request->validate([
            'report_name' => 'required|string|max:255',
            'module'      => 'required|string|in:documents,workflows,users,audit_logs',
            'frequency'   => 'required|string|in:daily,weekly,monthly',
            'date_range'  => 'required|string|in:last_24_hours,last_7_days,last_30_days,all_time',
            'format'      => 'required|string|in:excel,pdf,csv',
            'recipients'  => 'required|string|max:1000',
        ]);

        $validRecipients = $this->reportService->parseRecipients($validated['recipients']);
        if (empty($validRecipients)) {
            return back()->withInput()->with('error', 'Lütfen en az bir geçerli e-posta adresi girin.');
        }

        $validated['recipients'] = implode(', ', $validRecipients);
        $validated['is_active'] = true;

        $report = ScheduledReport::create($validated);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'scheduled_report_created',
            'auditable_type' => ScheduledReport::class,
            'auditable_id'   => $report->id,
            'new_values'     => [
                'report_name' => $report->report_name,
                'module'      => $report->module,
                'frequency'   => $report->frequency,
                'format'      => $report->format,
                'recipients'  => $report->recipients,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "'{$report->report_name}' raporu başarıyla zamanlandı! Belirttiğiniz periyotlarda otomatik gönderilecektir.");
    }

    public function toggle(Request $request, ScheduledReport $report): RedirectResponse
    {
        $this->authorizeReportAccess();

        $report->is_active = !$report->is_active;
        $report->save();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => $report->is_active ? 'scheduled_report_activated' : 'scheduled_report_paused',
            'auditable_type' => ScheduledReport::class,
            'auditable_id'   => $report->id,
            'new_values'     => ['is_active' => $report->is_active],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        $statusText = $report->is_active ? 'aktifleştirildi' : 'duraklatıldı';
        return back()->with('success', "'{$report->report_name}' raporu {$statusText}.");
    }

    public function runNow(Request $request, ScheduledReport $report): RedirectResponse
    {
        $this->authorizeReportAccess();

        try {
            $res = $this->reportService->sendReport($report);

            AuditLog::create([
                'user_id'        => Auth::id(),
                'event'          => 'scheduled_report_sent_manually',
                'auditable_type' => ScheduledReport::class,
                'auditable_id'   => $report->id,
                'new_values'     => [
                    'row_count' => $res['row_count'],
                    'extension' => $res['extension'],
                    'sent_to'   => $res['sent_to'],
                ],
                'ip_address'     => $request->ip(),
                'user_agent'     => $request->userAgent(),
            ]);

            return back()->with(
                'success',
                "'{$report->report_name}' raporu ({$res['row_count']} satır, ." . strtoupper($res['extension']) . ") anında gönderildi: " . implode(', ', $res['sent_to'])
            );
        } catch (\Throwable $e) {
            Log::error('Manuel Rapor Gönderim Hatası: ' . $e->getMessage());
            return back()->with('error', 'Rapor gönderilemedi: ' . $e->getMessage());
        }
    }

    public function download(ScheduledReport $report)
    {
        $this->authorizeReportAccess();

        try {
            $generated = $this->reportService->generateFile($report);
            $safeName = preg_replace('/[\\\\\/:*?"<>|]+/', '_', trim((string) $report->report_name)) ?: 'rapor';
            $downloadName = $safeName . '_' . now()->format('Ymd_His') . '.' . $generated['extension'];

            return response()
                ->download($generated['path'], $downloadName, ['Content-Type' => $generated['mime']])
                ->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            Log::error('Rapor İndirme Hatası: ' . $e->getMessage());
            return back()->with('error', 'Rapor indirilemedi: ' . $e->getMessage());
        }
    }

    public function destroy(Request $request, ScheduledReport $report): RedirectResponse
    {
        $this->authorizeReportAccess();

        $name = (string) $report->report_name;
        $reportId = $report->id;
        $report->delete();

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'scheduled_report_deleted',
            'auditable_type' => ScheduledReport::class,
            'auditable_id'   => $reportId,
            'old_values'     => ['report_name' => $name],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "'{$name}' zamanlanmış raporu silindi.");
    }
}
