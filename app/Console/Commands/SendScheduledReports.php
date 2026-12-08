<?php

namespace App\Console\Commands;

use App\Models\ScheduledReport;
use App\Services\ScheduledReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SendScheduledReports extends Command
{
    protected $signature = 'reports:send {frequency=daily : daily, weekly, monthly veya all} {--force : Daha önce gönderilmiş olsa bile tekrar çalıştır}';
    protected $description = 'Zamanlanmış raporları (CSV veya PDF) üretir, e-posta ile gönderir ve geçici dosyayı temizler.';

    public function handle(ScheduledReportService $reportService): int
    {
        $frequency = strtolower((string) $this->argument('frequency'));
        $force = (bool) $this->option('force');

        $query = ScheduledReport::where('is_active', true);
        if ($frequency !== 'all') {
            $query->where('frequency', $frequency);
        }

        $reports = $query->get();

        if ($reports->isEmpty()) {
            $this->info("'{$frequency}' periyodu için aktif zamanlanmış rapor bulunamadı.");
            return self::SUCCESS;
        }

        $sentCount = 0;
        $skippedCount = 0;

        foreach ($reports as $report) {
            /** @var ScheduledReport $report */
            if (!$force && $reportService->wasAlreadySentInCurrentPeriod($report)) {
                $skippedCount++;
                $this->line("Atlandı (bu periyotta zaten gönderilmiş): {$report->report_name}");
                continue;
            }

            $this->info("Rapor hazırlanıyor: {$report->report_name} [{$report->module} / {$report->format}]");

            try {
                $res = $reportService->sendReport($report);
                $sentCount++;
                $this->info("Gönderildi ({$res['row_count']} satır, .{$res['extension']}) → " . implode(', ', $res['sent_to']));
            } catch (\Throwable $e) {
                Log::error('Zamanlanmış Rapor Gönderim Hatası', [
                    'report_id'   => $report->id,
                    'report_name' => $report->report_name,
                    'module'      => $report->module,
                    'format'      => $report->format,
                    'error'       => $e->getMessage(),
                ]);
                $this->error("Gönderim hatası (ID: {$report->id}): " . $e->getMessage());
            }
        }

        $this->info("Tamamlandı. Gönderilen: {$sentCount}, Atlanan: {$skippedCount}");
        return self::SUCCESS;
    }
}
