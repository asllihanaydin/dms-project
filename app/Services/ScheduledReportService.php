<?php

namespace App\Services;

use App\Mail\ScheduledReportMail;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\ScheduledReport;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Mail;

class ScheduledReportService
{
    public const MODULE_LABELS = [
        'documents'  => 'Belgeler ve Revizyonlar',
        'workflows'  => 'Görevler ve İş Akışları',
        'users'      => 'Kullanıcılar',
        'audit_logs' => 'Denetim İzi (Audit Log)',
    ];

    public const FREQUENCY_LABELS = [
        'daily'   => 'Günlük',
        'weekly'  => 'Haftalık',
        'monthly' => 'Aylık',
    ];

    public const DATE_RANGE_LABELS = [
        'last_24_hours' => 'Son 24 Saat',
        'last_7_days'   => 'Son 7 Gün',
        'last_30_days'  => 'Son 30 Gün',
        'all_time'      => 'Tüm Zamanlar',
    ];

    public function wasAlreadySentInCurrentPeriod(ScheduledReport $report): bool
    {
        $lastRunRaw = $report->last_sent_at ?? $report->last_run_at;
        if (empty($lastRunRaw)) {
            return false;
        }

        $lastRun = Carbon::parse($lastRunRaw);

        return match ($report->frequency) {
            'daily'   => $lastRun->isToday(),
            'weekly'  => $lastRun->isSameWeek(now()),
            'monthly' => $lastRun->isSameMonth(now()),
            default   => false,
        };
    }

    /**
     * @return array<int, string>
     */
    public function parseRecipients(string $raw): array
    {
        $items = array_map('trim', preg_split('/[,;\s]+/', $raw) ?: []);
        return array_values(array_unique(array_filter(
            $items,
            static fn($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        )));
    }

    /**
     * Rapor için geçici CSV veya PDF dosyasını üretir.
     *
     * @return array{path: string, extension: string, mime: string, row_count: int}
     */
    public function generateFile(ScheduledReport $report): array
    {
        $reportsDir = storage_path('app/reports');
        if (!is_dir($reportsDir)) {
            mkdir($reportsDir, 0755, true);
        }

        $isPdf = strtolower((string) $report->format) === 'pdf';
        $extension = $isPdf ? 'pdf' : 'csv';
        $mime = $isPdf ? 'application/pdf' : 'text/csv';
        $filePath = $reportsDir . DIRECTORY_SEPARATOR . 'report_' . $report->id . '_' . now()->format('Ymd_His') . '_' . uniqid() . '.' . $extension;

        if ($isPdf) {
            $rowCount = $this->writeModulePdf($report, $filePath);
        } else {
            $rowCount = $this->writeModuleCsv((string) $report->module, (string) $report->date_range, $filePath);
        }

        return [
            'path'      => $filePath,
            'extension' => $extension,
            'mime'      => $mime,
            'row_count' => $rowCount,
        ];
    }

    /**
     * Raporu üretir, alıcılarına e-posta ile gönderir, zaman damgasını günceller ve geçici dosyayı siler.
     *
     * @return array{sent_to: array<int, string>, row_count: int, extension: string}
     */
    public function sendReport(ScheduledReport $report): array
    {
        $recipients = $this->parseRecipients((string) $report->recipients);
        if (empty($recipients)) {
            throw new \RuntimeException('Geçerli alıcı e-posta adresi bulunamadı.');
        }

        $generated = $this->generateFile($report);

        try {
            Mail::to($recipients)->send(new ScheduledReportMail(
                (string) $report->report_name,
                $generated['path'],
                $generated['extension'],
                $generated['mime']
            ));

            $now = now();
            $report->update([
                'last_sent_at' => $now,
                'last_run_at'  => $now,
            ]);

            return [
                'sent_to'   => $recipients,
                'row_count' => $generated['row_count'],
                'extension' => $generated['extension'],
            ];
        } finally {
            if (file_exists($generated['path'])) {
                @unlink($generated['path']);
            }
        }
    }

    private function resolveStartDate(string $dateRange): ?Carbon
    {
        return match ($dateRange) {
            'last_24_hours' => now()->subDay(),
            'last_7_days'   => now()->subDays(7),
            'last_30_days'  => now()->subDays(30),
            default         => null,
        };
    }

    /**
     * Modül başlıklarını ve satırlarını bir callback'e akar (hem CSV hem PDF için tek kaynak).
     *
     * @param callable(array<int, string>): void $onRow
     * @return array{headers: array<int, string>, count: int, truncated: bool}
     */
    private function streamModuleData(string $module, string $dateRange, callable $onRow, ?int $maxRows = null): array
    {
        $startDate = $this->resolveStartDate($dateRange);
        $count = 0;
        $truncated = false;

        $emit = static function (array $row) use ($onRow, &$count, $maxRows, &$truncated): bool {
            if ($maxRows !== null && $count >= $maxRows) {
                $truncated = true;
                return false;
            }
            $onRow($row);
            $count++;
            return true;
        };

        switch ($module) {
            case 'documents':
                $headers = [
                    'ID',
                    'Doküman Kodu',
                    'Başlık',
                    'Doküman Tipi',
                    'Klasör',
                    'Departman',
                    'Statü',
                    'Gizlilik',
                    'Yüklenme Tarihi',
                    'Geçerlilik Bitiş',
                    'Gözden Geçirme',
                ];

                Document::with(['documentType', 'folder', 'relatedDepartment'])
                    ->when($startDate, fn($q) => $q->where('created_at', '>=', $startDate))
                    ->orderBy('id')
                    ->chunkById(200, function ($docs) use ($emit) {
                        foreach ($docs as $doc) {
                            $keepGoing = $emit([
                                (string) $doc->id,
                                (string) $doc->document_number,
                                (string) $doc->title,
                                (string) ($doc->documentType?->name ?? '-'),
                                (string) ($doc->folder?->name ?? '-'),
                                (string) ($doc->relatedDepartment?->name ?? '-'),
                                strtoupper((string) $doc->status),
                                strtoupper((string) $doc->privacy_level),
                                $doc->created_at?->format('d.m.Y H:i') ?? '-',
                                $doc->expire_at ? Carbon::parse($doc->expire_at)->format('d.m.Y') : '-',
                                $doc->review_at ? Carbon::parse($doc->review_at)->format('d.m.Y') : '-',
                            ]);
                            if (!$keepGoing) {
                                return false;
                            }
                        }
                        return true;
                    });

                return ['headers' => $headers, 'count' => $count, 'truncated' => $truncated];

            case 'workflows':
                $headers = [
                    'ID',
                    'Görev / Süreç Başlığı',
                    'Süreç Şablonu',
                    'Mevcut Aşama',
                    'Başlatan',
                    'Durum',
                    'Oluşturma Tarihi',
                    'Son Güncelleme',
                ];

                Task::with(['template', 'stage', 'creator'])
                    ->when($startDate, fn($q) => $q->where('created_at', '>=', $startDate))
                    ->orderBy('id')
                    ->chunkById(200, function ($tasks) use ($emit) {
                        foreach ($tasks as $task) {
                            $keepGoing = $emit([
                                (string) $task->id,
                                (string) $task->title,
                                (string) ($task->template?->name ?? '-'),
                                (string) ($task->stage?->name ?? '-'),
                                (string) ($task->creator?->name ?? '-'),
                                strtoupper((string) $task->status),
                                $task->created_at?->format('d.m.Y H:i') ?? '-',
                                $task->updated_at?->format('d.m.Y H:i') ?? '-',
                            ]);
                            if (!$keepGoing) {
                                return false;
                            }
                        }
                        return true;
                    });

                return ['headers' => $headers, 'count' => $count, 'truncated' => $truncated];

            case 'users':
                $headers = [
                    'ID',
                    'Ad Soyad',
                    'E-Posta',
                    'Departman',
                    'Roller',
                    'Durum',
                    'Son Giriş',
                    'Kayıt Tarihi',
                ];

                User::with(['department', 'roles'])
                    ->when($startDate, fn($q) => $q->where('created_at', '>=', $startDate))
                    ->orderBy('id')
                    ->chunkById(200, function ($users) use ($emit) {
                        foreach ($users as $user) {
                            $keepGoing = $emit([
                                (string) $user->id,
                                (string) $user->name,
                                (string) $user->email,
                                (string) ($user->department?->name ?? '-'),
                                $user->roles->pluck('name')->implode(', ') ?: 'Rol Atanmamış',
                                $user->is_active ? 'Aktif' : 'Pasif',
                                $user->last_login_at?->format('d.m.Y H:i') ?? '-',
                                $user->created_at?->format('d.m.Y H:i') ?? '-',
                            ]);
                            if (!$keepGoing) {
                                return false;
                            }
                        }
                        return true;
                    });

                return ['headers' => $headers, 'count' => $count, 'truncated' => $truncated];

            case 'audit_logs':
                $headers = [
                    'ID',
                    'Tarih',
                    'Kullanıcı',
                    'İşlem',
                    'Kayıt Türü',
                    'Kayıt ID',
                    'IP Adresi',
                ];

                AuditLog::with('user')
                    ->when($startDate, fn($q) => $q->where('created_at', '>=', $startDate))
                    ->orderBy('id')
                    ->chunkById(500, function ($logs) use ($emit) {
                        foreach ($logs as $log) {
                            $keepGoing = $emit([
                                (string) $log->id,
                                $log->created_at?->format('d.m.Y H:i:s') ?? '-',
                                (string) ($log->user?->name ?? 'Sistem'),
                                (string) $log->event,
                                class_basename((string) $log->auditable_type),
                                (string) $log->auditable_id,
                                (string) ($log->ip_address ?? '-'),
                            ]);
                            if (!$keepGoing) {
                                return false;
                            }
                        }
                        return true;
                    });

                return ['headers' => $headers, 'count' => $count, 'truncated' => $truncated];

            default:
                $emit(["Desteklenmeyen rapor modülü: {$module}"]);
                return ['headers' => ['Bilgi'], 'count' => 1, 'truncated' => false];
        }
    }

    private function writeModuleCsv(string $module, string $dateRange, string $filePath): int
    {
        $handle = fopen($filePath, 'w');
        if ($handle === false) {
            throw new \RuntimeException("Geçici rapor dosyası oluşturulamadı: {$filePath}");
        }

        try {
            // UTF-8 BOM: Türkçe Excel uyumluluğu
            fwrite($handle, "\xEF\xBB\xBF");

            $headerWritten = false;
            $headers = $this->getModuleHeaders($module);
            fputcsv($handle, $headers, ';');
            $headerWritten = true;

            $meta = $this->streamModuleData($module, $dateRange, static function (array $row) use ($handle) {
                fputcsv($handle, $row, ';');
            });

            return $headerWritten ? $meta['count'] : 0;
        } finally {
            fclose($handle);
        }
    }

    private function writeModulePdf(ScheduledReport $report, string $filePath): int
    {
        $rows = [];
        $maxPdfRows = 1000;

        $meta = $this->streamModuleData(
            (string) $report->module,
            (string) $report->date_range,
            static function (array $row) use (&$rows) {
                $rows[] = $row;
            },
            $maxPdfRows
        );

        $headers = $meta['headers'];
        $moduleLabel = self::MODULE_LABELS[$report->module] ?? $report->module;
        $rangeLabel = self::DATE_RANGE_LABELS[$report->date_range] ?? $report->date_range;

        $thHtml = '';
        foreach ($headers as $h) {
            $thHtml .= '<th>' . e($h) . '</th>';
        }

        $tbodyHtml = '';
        if (empty($rows)) {
            $colspan = max(1, count($headers));
            $tbodyHtml = '<tr><td colspan="' . $colspan . '" style="text-align:center; padding:16px; color:#64748b;">Seçilen tarih aralığında kayıt bulunamadı.</td></tr>';
        } else {
            foreach ($rows as $row) {
                $tbodyHtml .= '<tr>';
                foreach ($row as $cell) {
                    $tbodyHtml .= '<td>' . e($cell) . '</td>';
                }
                $tbodyHtml .= '</tr>';
            }
        }

        $truncationNotice = $meta['truncated']
            ? '<p style="margin-top:10px; font-size:9px; color:#b45309;">Not: PDF okunabilirliği için ilk ' . $maxPdfRows . ' kayıt listelenmiştir. Tüm satırlar için Excel/CSV formatını kullanabilirsiniz.</p>'
            : '';

        $html = '<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #1e293b; margin: 16px; }
    .header { border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 14px; }
    .header h1 { margin: 0 0 4px 0; font-size: 15px; color: #1e3a8a; }
    .meta { font-size: 9px; color: #475569; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th { background: #1e3a8a; color: #ffffff; text-align: left; padding: 6px 5px; font-size: 8.5px; border: 1px solid #1e3a8a; }
    td { padding: 5px; border: 1px solid #cbd5e1; vertical-align: top; word-wrap: break-word; }
    tr:nth-child(even) td { background: #f8fafc; }
    .footer { margin-top: 14px; font-size: 8px; color: #64748b; text-align: right; }
</style>
</head>
<body>
    <div class="header">
        <h1>KÖKSAN DMS — ' . e((string) $report->report_name) . '</h1>
        <div class="meta">
            Modül: <strong>' . e($moduleLabel) . '</strong> |
            Veri Aralığı: <strong>' . e($rangeLabel) . '</strong> |
            Toplam Kayıt: <strong>' . $meta['count'] . '</strong> |
            Oluşturma: <strong>' . now()->format('d.m.Y H:i') . '</strong>
        </div>
    </div>
    <table>
        <thead><tr>' . $thHtml . '</tr></thead>
        <tbody>' . $tbodyHtml . '</tbody>
    </table>
    ' . $truncationNotice . '
    <div class="footer">KÖKSAN Kurumsal Doküman Yönetim Sistemi Otomatik Rapor Çıktısı</div>
</body>
</html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        file_put_contents($filePath, $dompdf->output());

        return $meta['count'];
    }

    /**
     * @return array<int, string>
     */
    private function getModuleHeaders(string $module): array
    {
        return match ($module) {
            'documents' => [
                'ID', 'Doküman Kodu', 'Başlık', 'Doküman Tipi', 'Klasör',
                'Departman', 'Statü', 'Gizlilik', 'Yüklenme Tarihi',
                'Geçerlilik Bitiş', 'Gözden Geçirme',
            ],
            'workflows' => [
                'ID', 'Görev / Süreç Başlığı', 'Süreç Şablonu', 'Mevcut Aşama',
                'Başlatan', 'Durum', 'Oluşturma Tarihi', 'Son Güncelleme',
            ],
            'users' => [
                'ID', 'Ad Soyad', 'E-Posta', 'Departman', 'Roller',
                'Durum', 'Son Giriş', 'Kayıt Tarihi',
            ],
            'audit_logs' => [
                'ID', 'Tarih', 'Kullanıcı', 'İşlem', 'Kayıt Türü',
                'Kayıt ID', 'IP Adresi',
            ],
            default => ['Bilgi'],
        };
    }
}
