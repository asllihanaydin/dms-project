<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentReadLog;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Notifications\DocumentAcknowledgeReminderNotification;
use App\Services\FolderService;
use App\Services\Iso10013ComplianceService;
use App\Services\IsoStandardCatalogService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use ZipArchive;

class Iso10013Controller extends Controller
{
    public function __construct(
        protected Iso10013ComplianceService $complianceService,
        protected FolderService $folderService,
        protected IsoStandardCatalogService $catalogService
    ) {}

    /**
     * ISO 10013:2021 Doküman Ana Listesi (Master Document List)
     */
    public function masterList(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $scope = (string) $request->query('scope', 'active');

        $baseAuthQuery = Document::authorizedForUser($user);

        $summary = (object) [
            'active_count'      => (clone $baseAuthQuery)->whereIn('status', ['published', 'approved'])->count(),
            'obsolete_count'    => (clone $baseAuthQuery)->whereIn('status', ['archived', 'rejected'])->count(),
            'draft_count'       => (clone $baseAuthQuery)->whereIn('status', ['draft', 'pending', 'pending_approval'])->count(),
            'review_overdue'    => (clone $baseAuthQuery)
                ->whereIn('status', ['published', 'approved'])
                ->whereNotNull('review_at')
                ->whereDate('review_at', '<', today())
                ->count(),
            'external_count'    => (clone $baseAuthQuery)
                ->where('metadata->iso_origin', 'external')
                ->count(),
            // Kalite Kokpiti Eksik Özetleri (aktif belgeler üzerinde)
            'missing_review'    => (clone $baseAuthQuery)
                ->whereIn('status', ['published', 'approved'])
                ->whereNull('review_at')
                ->count(),
            'missing_retention' => (clone $baseAuthQuery)
                ->whereIn('status', ['published', 'approved'])
                ->where('department_retention_years', '<=', 0)
                ->where('archive_retention_years', '<=', 0)
                ->count(),
            'expired_active'    => (clone $baseAuthQuery)
                ->whereIn('status', ['published', 'approved'])
                ->whereNotNull('expire_at')
                ->whereDate('expire_at', '<', today())
                ->count(),
        ];

        $documents = $this->complianceService
            ->buildMasterListQuery($request, $user)
            ->paginate(25)
            ->withQueryString();

        // Her satır için hızlı bellek içi ISO 10013 + Çoklu ISO değerlendirmesi (disk I/O olmadan)
        $evaluations = [];
        $pageScoreSum = 0;
        foreach ($documents as $doc) {
            $eval = $this->complianceService->evaluateDocument($doc, false);
            $evaluations[$doc->id] = $eval;
            $pageScoreSum += $eval['score'];
        }
        $summary->avg_score = $documents->count() > 0 ? (int) round($pageScoreSum / $documents->count()) : 100;

        $departments = Department::orderBy('name')->get(['id', 'name']);
        $documentTypes = DocumentType::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $flatFolders = $this->folderService->getFlatFolderList();
        $isoStandards = $this->catalogService->active();
        $selectedIsoStandard = trim((string) $request->query('iso_standard', ''));

        return view('documents.master-list', compact(
            'documents',
            'evaluations',
            'summary',
            'scope',
            'departments',
            'documentTypes',
            'flatFolders',
            'isoStandards',
            'selectedIsoStandard'
        ));
    }

    /**
     * ISO 10013:2021 Doküman Ana Listesi Dışa Aktarımı (PDF Denetim Çıktısı veya Excel/CSV)
     */
    public function exportMasterList(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $format = strtolower((string) $request->query('format', 'csv'));
        $query = $this->complianceService->buildMasterListQuery($request, $user);

        $statusLabels = [
            'draft'            => 'Taslak',
            'pending'          => 'Onay Bekliyor',
            'pending_approval' => 'Onay Bekliyor',
            'approved'         => 'Onaylı',
            'published'        => 'Yürürlükte',
            'rejected'         => 'Reddedildi',
            'archived'         => 'Yürürlükten Kaldırıldı',
        ];

        AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'iso10013_master_list_exported',
            'auditable_type' => Document::class,
            'auditable_id'   => 0,
            'new_values'     => [
                'format' => $format,
                'scope'  => $request->query('scope', 'active'),
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        $isoStdId = trim((string) $request->query('iso_standard', ''));
        $isoStd = $isoStdId !== '' ? $this->catalogService->find($isoStdId) : null;
        $isoStdLabel = $isoStd ? ($isoStd['code'] . ' (' . $isoStd['name'] . ')') : null;

        if ($format === 'pdf') {
            return $this->streamMasterListPdf($query, $statusLabels, (string) $request->query('scope', 'active'), $isoStdLabel);
        }

        $fileName = 'koksan_iso10013_dokuman_ana_listesi_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query, $statusLabels) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Doküman Kodu',
                'Doküman Adı',
                'Doküman Tipi',
                'Kaynak (Md. 4.4.6)',
                'Klasör',
                'Sorumlu Departman',
                'Güncel Revizyon',
                'Yayın Tarihi',
                'Son Revizyon Tarihi',
                'Yürürlük Durumu',
                'Gözden Geçirme Tarihi',
                'Geçerlilik Bitiş',
                'Saklama (Bölüm / Arşiv Yıl)',
                'ISO 10013 Uyum (%)',
            ], ';');

            $query->chunk(300, function ($docs) use ($out, $statusLabels) {
                foreach ($docs as $doc) {
                    $eval = $this->complianceService->evaluateDocument($doc, false);
                    $originLabel = $eval['origin'] === 'external'
                        ? ('Dış Kaynaklı' . ($eval['external_source'] ? " ({$eval['external_source']})" : ''))
                        : 'İç Kaynaklı';

                    fputcsv($out, [
                        $doc->document_number,
                        $doc->title,
                        $doc->documentType?->name ?? '-',
                        $originLabel,
                        $doc->folder?->name ?? '-',
                        $doc->relatedDepartment?->name ?? '-',
                        $doc->currentVersion ? ('v' . $doc->currentVersion->version_number) : '-',
                        $doc->created_at?->format('d.m.Y') ?? '-',
                        $doc->currentVersion?->created_at?->format('d.m.Y') ?? '-',
                        $statusLabels[$doc->status] ?? strtoupper((string) $doc->status),
                        $doc->review_at ? Carbon::parse($doc->review_at)->format('d.m.Y') : '-',
                        $doc->expire_at ? Carbon::parse($doc->expire_at)->format('d.m.Y') : '-',
                        (int) ($doc->department_retention_years ?? 0) . ' / ' . (int) ($doc->archive_retention_years ?? 0),
                        '%' . $eval['score'],
                    ], ';');
                }
            });

            fclose($out);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function streamMasterListPdf($query, array $statusLabels, string $scope, ?string $isoStandardLabel = null)
    {
        $pdfBinary = $this->buildMasterListPdfBinary($query, $statusLabels, $scope, $isoStandardLabel);
        $fileName = 'koksan_iso_dokuman_ana_listesi_' . now()->format('Ymd_His') . '.pdf';

        return response($pdfBinary, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    private function buildMasterListPdfBinary($query, array $statusLabels, string $scope, ?string $isoStandardLabel = null): string
    {
        $maxRows = 1000;
        $docs = (clone $query)->limit($maxRows + 1)->get();
        $truncated = $docs->count() > $maxRows;
        if ($truncated) {
            $docs = $docs->take($maxRows);
        }

        $scopeLabel = match ($scope) {
            'obsolete' => 'Yürürlükten Kaldırılanlar (Arşiv / Geçersiz)',
            'draft'    => 'Taslak ve Onay Bekleyenler',
            'all'      => 'Tüm Dokümanlar',
            default    => 'Yürürlükteki (Aktif) Dokümanlar',
        };
        if ($isoStandardLabel) {
            $scopeLabel .= ' · Standart: ' . $isoStandardLabel;
        }

        $rowsHtml = '';
        foreach ($docs as $idx => $doc) {
            $eval = $this->complianceService->evaluateDocument($doc, false);
            $originText = $eval['origin'] === 'external' ? 'Dış' : 'İç';
            $revNo = $doc->currentVersion ? ('v' . $doc->currentVersion->version_number) : '-';
            $revDate = $doc->currentVersion?->created_at?->format('d.m.Y') ?? '-';
            $reviewDate = $doc->review_at ? Carbon::parse($doc->review_at)->format('d.m.Y') : '-';
            $statusText = $statusLabels[$doc->status] ?? strtoupper((string) $doc->status);
            $retention = (int) ($doc->department_retention_years ?? 0) . '/' . (int) ($doc->archive_retention_years ?? 0) . ' yıl';
            $isoCodes = implode(', ', array_map(static fn ($s) => $s['code'], (array) ($eval['applicable_standards'] ?? []))) ?: 'ISO 10013';

            $rowsHtml .= '<tr>'
                . '<td style="text-align:center;">' . ($idx + 1) . '</td>'
                . '<td><strong>' . e((string) $doc->document_number) . '</strong></td>'
                . '<td>' . e((string) $doc->title) . '<div style="font-size:7px; color:#1d4ed8;">' . e($isoCodes) . '</div></td>'
                . '<td>' . e((string) ($doc->documentType?->name ?? '-')) . '</td>'
                . '<td style="text-align:center;">' . $originText . '</td>'
                . '<td>' . e((string) ($doc->relatedDepartment?->name ?? $doc->folder?->name ?? '-')) . '</td>'
                . '<td style="text-align:center;">' . e($revNo) . '</td>'
                . '<td style="text-align:center;">' . e($revDate) . '</td>'
                . '<td style="text-align:center;">' . e($reviewDate) . '</td>'
                . '<td style="text-align:center;">' . e($retention) . '</td>'
                . '<td style="text-align:center;">' . e($statusText) . '</td>'
                . '<td style="text-align:center; font-weight:bold;">%' . $eval['score'] . '</td>'
                . '</tr>';
        }

        if ($rowsHtml === '') {
            $rowsHtml = '<tr><td colspan="12" style="text-align:center; padding:18px; color:#64748b;">Seçilen kriterlere uyan doküman bulunamadı.</td></tr>';
        }

        $truncNote = $truncated
            ? '<p style="font-size:8.5px; color:#b45309; margin-top:8px;">Not: PDF çıktısında ilk ' . $maxRows . ' doküman gösterilmiştir. Tam liste için Excel/CSV aktarımını kullanabilirsiniz.</p>'
            : '';

        $html = '<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5px; color: #1e293b; margin: 14px; }
    .hdr { border-bottom: 2px solid #1e3a8a; padding-bottom: 8px; margin-bottom: 12px; }
    .hdr h1 { margin: 0 0 4px 0; font-size: 14px; color: #1e3a8a; }
    .meta { font-size: 8.5px; color: #475569; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #1e3a8a; color: #fff; padding: 6px 4px; border: 1px solid #1e3a8a; font-size: 8px; text-align: left; }
    td { padding: 5px 4px; border: 1px solid #cbd5e1; vertical-align: top; }
    tr:nth-child(even) td { background: #f8fafc; }
    .ftr { margin-top: 12px; font-size: 7.5px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 6px; }
</style>
</head>
<body>
    <div class="hdr">
        <h1>KÖKSAN DMS — ISO DOKÜMAN ANA LİSTESİ</h1>
        <div class="meta">
            Kapsam: <strong>' . e($scopeLabel) . '</strong> |
            Toplam Doküman: <strong>' . $docs->count() . '</strong> |
            Çıktı Tarihi: <strong>' . now()->format('d.m.Y H:i') . '</strong> |
            Hazırlayan: <strong>' . e((string) (Auth::user()?->name ?? 'Sistem')) . '</strong>
        </div>
    </div>
    <table>
        <thead>
            <tr>
                <th style="width:24px; text-align:center;">#</th>
                <th style="width:95px;">Doküman Kodu</th>
                <th>Doküman Adı & ISO Kapsamı</th>
                <th style="width:75px;">Tip</th>
                <th style="width:32px; text-align:center;">Kaynak</th>
                <th style="width:90px;">Departman / Klasör</th>
                <th style="width:42px; text-align:center;">Rev.</th>
                <th style="width:58px; text-align:center;">Rev. Tarihi</th>
                <th style="width:58px; text-align:center;">Gözden Geç.</th>
                <th style="width:54px; text-align:center;">Saklama</th>
                <th style="width:72px; text-align:center;">Durum</th>
                <th style="width:40px; text-align:center;">Uyum</th>
            </tr>
        </thead>
        <tbody>' . $rowsHtml . '</tbody>
    </table>
    ' . $truncNote . '
    <div class="ftr">ISO 10013:2021 — Elektronik ortamda kontrollü listedir. Basılı kopyalar KONTROLSÜZ KOPYADIR (' . now()->format('d.m.Y H:i') . ').</div>
</body>
</html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Seçili Master Liste filtresi (ör. sadece ISO 27001) için tek tıkla Denetim Kanıt Paketi (ZIP) üretir:
     * 01_Dokuman_Ana_Listesi.pdf + 02_Dokuman_Ana_Listesi.csv + 03_Denetime_Hazirlik_ve_Eksikler_Raporu.pdf
     */
    public function downloadAuditPack(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();
        $scope = (string) $request->query('scope', 'active');
        $isoStdId = trim((string) $request->query('iso_standard', ''));
        $isoStd = $isoStdId !== '' ? $this->catalogService->find($isoStdId) : null;
        $isoStdLabel = $isoStd ? ($isoStd['code'] . ' (' . $isoStd['name'] . ')') : null;

        $query = $this->complianceService->buildMasterListQuery($request, $user);

        $statusLabels = [
            'draft'            => 'Taslak',
            'pending'          => 'Onay Bekliyor',
            'pending_approval' => 'Onay Bekliyor',
            'approved'         => 'Onaylı',
            'published'        => 'Yürürlükte',
            'rejected'         => 'Reddedildi',
            'archived'         => 'Yürürlükten Kaldırıldı',
        ];

        $docs = (clone $query)->limit(1000)->get();

        // 1) Master List PDF
        $masterPdf = $this->buildMasterListPdfBinary($query, $statusLabels, $scope, $isoStdLabel);

        // 2) Master List CSV (bellekte)
        $csvStream = fopen('php://temp', 'w+');
        fwrite($csvStream, "\xEF\xBB\xBF");
        fputcsv($csvStream, [
            'Doküman Kodu', 'Doküman Adı', 'Uygulanan ISO Standartları', 'Doküman Tipi',
            'Kaynak', 'Departman', 'Revizyon', 'Yayın Tarihi', 'Gözden Geçirme',
            'Geçerlilik Bitiş', 'Saklama (Bölüm/Arşiv)', 'Durum', 'ISO 10013 Uyum (%)',
        ], ';');

        $scoreSum = 0;
        $readyCount = 0;
        $gapRowsHtml = '';

        foreach ($docs as $doc) {
            $eval = $this->complianceService->evaluateDocument($doc, false);
            $isoCodes = implode(', ', array_map(static fn ($s) => $s['code'], (array) ($eval['applicable_standards'] ?? []))) ?: 'ISO 10013:2021';
            $scoreSum += $eval['score'];
            if ($eval['score'] >= 88) {
                $readyCount++;
            } else {
                $missingLabels = [];
                foreach ($eval['checks'] as $chk) {
                    if (in_array($chk['status'], ['warn', 'fail'], true)) {
                        $missingLabels[] = '[' . $chk['clause'] . '] ' . $chk['label'];
                    }
                }
                $gapRowsHtml .= '<tr>'
                    . '<td><strong>' . e((string) $doc->document_number) . '</strong></td>'
                    . '<td>' . e((string) $doc->title) . '</td>'
                    . '<td>' . e((string) ($doc->relatedDepartment?->name ?? '-')) . '</td>'
                    . '<td style="text-align:center; font-weight:bold; color:' . ($eval['score'] < 63 ? '#991b1b' : '#92400e') . ';">%' . $eval['score'] . '</td>'
                    . '<td>' . e(implode(' · ', $missingLabels)) . '</td>'
                    . '</tr>';
            }

            fputcsv($csvStream, [
                $doc->document_number,
                $doc->title,
                $isoCodes,
                $doc->documentType?->name ?? '-',
                $eval['origin'] === 'external' ? 'Dış Kaynaklı' : 'İç Kaynaklı',
                $doc->relatedDepartment?->name ?? '-',
                $doc->currentVersion ? ('v' . $doc->currentVersion->version_number) : '-',
                $doc->created_at?->format('d.m.Y') ?? '-',
                $doc->review_at ? Carbon::parse($doc->review_at)->format('d.m.Y') : '-',
                $doc->expire_at ? Carbon::parse($doc->expire_at)->format('d.m.Y') : '-',
                (int) ($doc->department_retention_years ?? 0) . ' / ' . (int) ($doc->archive_retention_years ?? 0),
                $statusLabels[$doc->status] ?? strtoupper((string) $doc->status),
                '%' . $eval['score'],
            ], ';');
        }
        rewind($csvStream);
        $csvContent = (string) stream_get_contents($csvStream);
        fclose($csvStream);

        // 3) Denetime Hazırlık & Eksikler Özeti PDF
        $docCount = $docs->count();
        $avgScore = $docCount > 0 ? (int) round($scoreSum / $docCount) : 100;
        if ($gapRowsHtml === '') {
            $gapRowsHtml = '<tr><td colspan="5" style="text-align:center; padding:16px; color:#166534; font-weight:bold;">Tebrikler! Seçili kapsamdaki tüm belgeler yüksek ISO uyumluluk seviyesindedir.</td></tr>';
        }

        $gapHtml = '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><style>
            body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #1e293b; margin: 16px; }
            .hdr { border-bottom: 2px solid #1e3a8a; padding-bottom: 8px; margin-bottom: 12px; }
            .hdr h1 { margin: 0 0 4px 0; font-size: 14px; color: #1e3a8a; }
            .kpi { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 14px; margin-bottom: 14px; }
            table { width: 100%; border-collapse: collapse; }
            th { background: #1e3a8a; color: #fff; padding: 6px 5px; border: 1px solid #1e3a8a; font-size: 8.5px; text-align: left; }
            td { padding: 5px; border: 1px solid #cbd5e1; vertical-align: top; }
        </style></head><body>
            <div class="hdr">
                <h1>KÖKSAN DMS — DENETİME HAZIRLIK VE EKSİKLER ÖZET RAPORU</h1>
                <div style="font-size:8.5px; color:#475569;">
                    Standart Kapsamı: <strong>' . e($isoStdLabel ?: 'Tüm Aktif ISO Standartları') . '</strong> |
                    Tarih: <strong>' . now()->format('d.m.Y H:i') . '</strong> |
                    Hazırlayan: <strong>' . e($user->name) . '</strong>
                </div>
            </div>
            <div class="kpi">
                Toplam Doküman: <strong>' . $docCount . '</strong> &nbsp;|&nbsp;
                Ortalama ISO 10013 Uyum Skoru: <strong>%' . $avgScore . '</strong> &nbsp;|&nbsp;
                Denetime Hazır (≥%88): <strong style="color:#166534;">' . $readyCount . '</strong> &nbsp;|&nbsp;
                İyileştirme Gereken: <strong style="color:#b45309;">' . max(0, $docCount - $readyCount) . '</strong>
            </div>
            <table>
                <thead><tr>
                    <th style="width:95px;">Doküman Kodu</th>
                    <th style="width:170px;">Doküman Adı</th>
                    <th style="width:110px;">Departman</th>
                    <th style="width:45px; text-align:center;">Skor</th>
                    <th>Tespit Edilen Eksikler</th>
                </tr></thead>
                <tbody>' . $gapRowsHtml . '</tbody>
            </table>
        </body></html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($gapHtml, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $gapPdf = (string) $dompdf->output();

        $tmpZip = tempnam(sys_get_temp_dir(), 'koksan_iso_pack_') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Denetim paketi (ZIP) oluşturulamadı.');
        }

        $zip->addFromString('01_Dokuman_Ana_Listesi.pdf', $masterPdf);
        $zip->addFromString('02_Dokuman_Ana_Listesi.csv', $csvContent);
        $zip->addFromString('03_Denetime_Hazirlik_ve_Eksikler_Raporu.pdf', $gapPdf);
        $zip->close();

        AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'iso_audit_pack_exported',
            'auditable_type' => Document::class,
            'auditable_id'   => 0,
            'new_values'     => [
                'scope'        => $scope,
                'iso_standard' => $isoStd ? $isoStd['code'] : 'all',
                'doc_count'    => $docCount,
                'avg_score'    => $avgScore,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        $slugPart = $isoStd ? preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $isoStd['id']) : 'tum_standartlar';
        $zipName = "KOKSAN_ISO_Denetim_Paketi_{$slugPart}_" . now()->format('Ymd_His') . '.zip';

        return response()->download($tmpZip, $zipName, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    /**
     * ISO 10013 Md. 4.3.4 — "Gözden Geçirildi — Değişiklik Yok (Onayla)" aksiyonu.
     * Belgeye yeni revizyon yüklemeden denetim kanıtı oluşturur ve review_at tarihini ileri alır.
     */
    public function confirmReviewedNoChange(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('update', $document);

        if ($document->status === 'archived') {
            return back()->with('error', 'Yürürlükten kaldırılmış (arşivlenmiş) belgeler için gözden geçirme onayı verilemez.');
        }

        $validated = $request->validate([
            'next_review_months' => 'nullable|integer|min:1|max:60',
            'review_note'        => 'nullable|string|max:500',
        ]);

        $months = (int) ($validated['next_review_months'] ?? ($document->review_period_months ?: 12));
        $previousReviewAt = $document->review_at ? Carbon::parse($document->review_at)->format('d.m.Y') : null;
        $nextReviewDate = Carbon::today()->addMonths($months);

        $meta = is_array($document->metadata) ? $document->metadata : [];
        $meta['last_reviewed_at'] = now()->format('d.m.Y H:i');
        $meta['last_reviewed_by'] = Auth::user()?->name ?? 'Sistem';
        if (!empty($validated['review_note'])) {
            $meta['last_review_note'] = trim((string) $validated['review_note']);
        }

        $document->update([
            'review_at'            => $nextReviewDate->toDateString(),
            'review_period_months' => $months,
            'metadata'             => $meta,
        ]);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'document_reviewed_no_change',
            'auditable_type' => Document::class,
            'auditable_id'   => $document->id,
            'old_values'     => ['review_at' => $previousReviewAt],
            'new_values'     => [
                'review_at'          => $nextReviewDate->format('d.m.Y'),
                'next_review_months' => $months,
                'version'            => 'v' . ($document->currentVersion?->version_number ?? '1.0'),
                'review_note'        => trim((string) ($validated['review_note'] ?? 'Değişiklik gerekmedi, güncelliği doğrulandı.')),
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('documents.show', $document->id)
            ->with('success', 'ISO gözden geçirme onayı kaydedildi. Bir sonraki gözden geçirme tarihi ' . $nextReviewDate->format('d.m.Y') . ' olarak güncellendi.');
    }

    /**
     * Antetli PDF çıktısındaki QR Kod doğrulama sayfası (Kamu erişimli, HMAC imzalı, dosya içeriğini ifşa etmez).
     */
    public function verifyCopy(Request $request, Document $document, DocumentVersion $version, string $sig): View
    {
        $expectedSig = self::generateCopySignature($document->id, $version->id);
        if (!hash_equals($expectedSig, $sig) || (int) $version->document_id !== (int) $document->id) {
            abort(403, 'Geçersiz veya tahrif edilmiş QR doğrulama kodu.');
        }

        $document->loadMissing(['currentVersion', 'relatedDepartment', 'documentType']);
        $currentVer = $document->currentVersion;
        $isLatestVersion = $currentVer && (int) $currentVer->id === (int) $version->id;
        $status = (string) ($document->status ?? 'published');

        if ($status === 'archived') {
            $verdict = 'archived';
            $verdictTitle = 'YÜRÜRLÜKTEN KALDIRILMIŞ DOKÜMAN (GEÇERSİZ)';
            $verdictMessage = 'Bu doküman sistemden yürürlükten kaldırılmıştır. Saha/operasyonel süreçlerde KULLANILMAMALIDIR.';
        } elseif ($status === 'rejected') {
            $verdict = 'rejected';
            $verdictTitle = 'REDDEDİLMİŞ DOKÜMAN (GEÇERSİZ)';
            $verdictMessage = 'Bu doküman onay sürecinde reddedilmiştir ve geçerli değildir.';
        } elseif (!in_array($status, ['published', 'approved'], true)) {
            $verdict = 'draft';
            $verdictTitle = 'ONAYLANMAMIŞ TASLAK / ONAY BEKLEYEN SÜRÜM';
            $verdictMessage = 'Bu doküman henüz yürürlüğe alınmamıştır. Resmi operasyonlarda kullanılamaz.';
        } elseif (!$isLatestVersion) {
            $verdict = 'obsolete_version';
            $verdictTitle = 'ESKİ REVİZYON — GEÇERSİZ KOPYA!';
            $verdictMessage = 'Okuttuğunuz kopya v' . $version->version_number . ' sürümüne aittir. Sistemdeki güncel yürürlükteki sürüm v' . ($currentVer?->version_number ?? '?') . '\'dir. Lütfen güncel sürümü kullanın!';
        } else {
            $verdict = 'valid';
            $verdictTitle = 'GÜNCEL YÜRÜRLÜKTEKİ SÜRÜM';
            $verdictMessage = 'Okuttuğunuz kopya sistemdeki en güncel ve yürürlükteki sürümdür.';
        }

        $hideSensitiveTitle = ($document->privacy_level === 'strictly_confidential');

        return view('documents.verify-copy', compact(
            'document',
            'version',
            'currentVer',
            'verdict',
            'verdictTitle',
            'verdictMessage',
            'hideSensitiveTitle'
        ));
    }

    public static function generateCopySignature(int $documentId, int $versionId): string
    {
        return substr(hash_hmac('sha256', "{$documentId}:{$versionId}", (string) config('app.key')), 0, 16);
    }

    /**
     * ISO / İK Dağıtım ve Tebliğ Onayı — "Okudum, Anladım ve Kabul Ediyorum" kaydı.
     */
    public function acknowledgeDocument(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('view', $document);

        $validated = $request->validate([
            'acknowledgment_note' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = Auth::user();
        $currentVer = $document->currentVersion;
        if (!$currentVer) {
            return back()->with('error', 'Bu belge için aktif bir sürüm bulunamadı.');
        }

        app(\App\Services\DocumentAcknowledgmentService::class)->acknowledge(
            $document,
            $user,
            $validated['acknowledgment_note'] ?? null,
            (string) $request->ip(),
            $request->userAgent()
        );

        return redirect()->route('documents.show', $document->id)
            ->with('success', "v{$currentVer->version_number} sürümü için \"Okudum, Anladım\" onayınız denetim kaydına işlendi.");
    }

    /**
     * Belge için çoklu hedef kitleli Tebliğ / Okudum-Anladım kampanyası tanımlar veya günceller.
     */
    public function saveAcknowledgmentCampaign(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('view', $document);

        /** @var User $sender */
        $sender = Auth::user();
        $isAllowed = $sender->hasAnyRole(['Super Admin', 'Admin', 'Direktör', 'Müdür'])
            || $sender->can('update', $document)
            || ($document->currentVersion && (int) $document->currentVersion->created_by === (int) $sender->id);

        if (!$isAllowed) {
            abort(403, 'Tebliğ / Okudum-Anladım hedef kitlesi tanımlama yetkiniz bulunmuyor.');
        }

        if (!in_array($document->status, ['published', 'approved'], true)) {
            return back()->with('error', 'Tebliğ ve Okudum/Anladım dağıtımı yalnızca onaylanmış veya yayındaki belgelerde başlatılabilir.');
        }

        $validated = $request->validate([
            'title'               => ['nullable', 'string', 'max:255'],
            'all_company'         => ['nullable', 'boolean'],
            'department_ids'      => ['nullable', 'array'],
            'department_ids.*'    => ['integer', 'exists:departments,id'],
            'group_ids'           => ['nullable', 'array'],
            'group_ids.*'         => ['integer', 'exists:user_groups,id'],
            'user_ids'            => ['nullable', 'array'],
            'user_ids.*'          => ['integer', 'exists:users,id'],
            'due_date'            => ['nullable', 'date'],
            'auto_remind_days'    => ['nullable', 'integer', 'min:0', 'max:60'],
            'escalate_to_manager' => ['nullable', 'boolean'],
            'note'                => ['nullable', 'string', 'max:1500'],
            'send_notification'   => ['nullable', 'boolean'],
        ]);

        try {
            $result = app(\App\Services\DocumentAcknowledgmentService::class)->saveCampaign(
                $document,
                [
                    'title'               => $validated['title'] ?? null,
                    'all_company'         => $request->boolean('all_company'),
                    'department_ids'      => $validated['department_ids'] ?? [],
                    'group_ids'           => $validated['group_ids'] ?? [],
                    'user_ids'            => $validated['user_ids'] ?? [],
                    'due_date'            => $validated['due_date'] ?? null,
                    'auto_remind_days'    => $validated['auto_remind_days'] ?? null,
                    'escalate_to_manager' => $request->boolean('escalate_to_manager'),
                    'note'                => $validated['note'] ?? null,
                    'send_notification'   => $request->boolean('send_notification', true),
                ],
                $sender,
                (string) $request->ip(),
                $request->userAgent()
            );

            $msg = "Tebliğ / Okudum-Anladım hedef kitlesi kaydedildi ({$result['total_targets']} personel).";
            if ($result['notified_count'] > 0) {
                $msg .= " {$result['notified_count']} personele anında bildirim gönderildi.";
            }

            return redirect()->route('documents.show', $document->id)->with('success', $msg);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Güncel sürümü henüz onaylamayan hedef personele toplu hatırlatma bildirimi gönderir.
     */
    public function remindUnacknowledged(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('view', $document);

        /** @var User $sender */
        $sender = Auth::user();
        $isAllowed = $sender->hasAnyRole(['Super Admin', 'Admin', 'Direktör', 'Müdür'])
            || $sender->can('update', $document)
            || ($document->currentVersion && (int) $document->currentVersion->created_by === (int) $sender->id);

        if (!$isAllowed) {
            abort(403, 'Hatırlatma gönderme yetkiniz bulunmuyor.');
        }

        $sentCount = app(\App\Services\DocumentAcknowledgmentService::class)->remindPending(
            $document,
            $sender,
            (string) $request->ip(),
            $request->userAgent()
        );

        if ($sentCount === 0) {
            return back()->with('success', 'Hedef kitledeki tüm aktif personel güncel sürümü zaten onaylamış.');
        }

        $verNo = (string) ($document->currentVersion?->version_number ?? '1.0');
        return redirect()->route('documents.show', $document->id)
            ->with('success', "Güncel v{$verNo} sürümünü henüz onaylamayan {$sentCount} personele hatırlatma bildirimi gönderildi.");
    }

    /**
     * Resmi Tebliğ–Tebellüğ / Okudum-Anladım Kanıt Raporu (PDF veya Excel/CSV).
     */
    public function exportAcknowledgmentReport(Request $request, Document $document)
    {
        Gate::authorize('view', $document);

        /** @var User $user */
        $user = Auth::user();
        $format = strtolower((string) $request->query('format', 'pdf'));
        $ackService = app(\App\Services\DocumentAcknowledgmentService::class);
        $safeCode = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $document->document_number) ?: ('doc_' . $document->id);

        AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'acknowledgment_report_exported',
            'auditable_type' => Document::class,
            'auditable_id'   => $document->id,
            'new_values'     => ['format' => $format],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        if ($format === 'csv') {
            $summary = $ackService->buildSummary($document, $user);
            $fileName = "Teblig_Kanit_{$safeCode}_" . now()->format('Ymd_His') . '.csv';

            return response()->streamDownload(function () use ($document, $summary) {
                $out = fopen('php://output', 'w');
                if ($out === false) {
                    return;
                }
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, [
                    'Doküman Kodu',
                    'Doküman Başlığı',
                    'Sürüm',
                    'Durum',
                    'Personel Ad Soyad',
                    'Sicil No',
                    'Departman',
                    'Onay / Atama Tarihi',
                    'IP Adresi',
                    'Hatırlatma Sayısı',
                    'Not / Beyan',
                ], ';');

                foreach ($summary['acknowledged_entries'] as $entry) {
                    $u = $entry->user;
                    fputcsv($out, [
                        $document->document_number,
                        $document->title,
                        'v' . $summary['version_number'],
                        'ONAYLANDI',
                        $u?->name ?? ('Kullanıcı #' . $entry->user_id),
                        $u?->registration_no ?? '-',
                        $u?->department?->name ?? '-',
                        $entry->created_at?->format('d.m.Y H:i:s') ?? '-',
                        $entry->ip_address ?? '-',
                        0,
                        $entry->note ?: 'Okudum, anladım ve kabul ediyorum.',
                    ], ';');
                }

                foreach ($summary['unacknowledged_users'] as $pu) {
                    fputcsv($out, [
                        $document->document_number,
                        $document->title,
                        'v' . $summary['version_number'],
                        !empty($pu->is_overdue) ? 'GECİKTİ' : 'BEKLİYOR',
                        $pu->name,
                        $pu->registration_no ?? '-',
                        $pu->department_name ?? '-',
                        $pu->assigned_at ? Carbon::parse($pu->assigned_at)->format('d.m.Y H:i') : '-',
                        '-',
                        (int) ($pu->reminder_count ?? 0),
                        '-',
                    ], ';');
                }

                fclose($out);
            }, $fileName, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $pdfBinary = $ackService->buildProofPdfBinary($document, $user);
        $fileName = "Teblig_Kanit_Raporu_{$safeCode}_" . now()->format('Ymd_His') . '.pdf';

        return response($pdfBinary, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    /**
     * Geriye dönük uyumluluk sarmalayıcısı: DocumentAcknowledgmentService::buildSummary'ye devreder.
     *
     * @return array<string, mixed>
     */
    public static function buildAcknowledgmentSummary(Document $document, User $currentUser): array
    {
        return app(\App\Services\DocumentAcknowledgmentService::class)->buildSummary($document, $currentUser);
    }

    /**
     * Belge detay ekranındaki "ISO Uyumluluğunu Kontrol Et" butonu (AJAX JSON).
     */
    public function checkDocument(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        $audit = $this->complianceService->runDeepAudit($document);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'iso10013_audited',
            'auditable_type' => Document::class,
            'auditable_id'   => $document->id,
            'new_values'     => [
                'score'           => $audit['overall_score'],
                'core_score'      => $audit['core_score'] ?? $audit['overall_score'],
                'readiness'       => $audit['readiness'],
                'passed_count'    => $audit['passed_count'],
                'warning_count'   => $audit['warning_count'],
                'failed_count'    => $audit['failed_count'],
                'standards'       => array_values(array_map(static fn ($s) => $s['code'], (array) ($audit['applicable_standards'] ?? []))),
                'version'         => $audit['document']['version'],
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'audit'   => $audit,
        ]);
    }

    /**
     * Tek bir belge için resmi ISO 10013:2021 Uygunluk Denetim Raporunu PDF olarak indirir.
     */
    public function downloadDocumentReport(Request $request, Document $document)
    {
        Gate::authorize('view', $document);

        $audit = $this->complianceService->runDeepAudit($document);
        $d = $audit['document'];
        $fs = $audit['file_summary'];

        $scoreColor = $audit['readiness'] === 'ready' ? '#166534' : ($audit['readiness'] === 'attention' ? '#92400e' : '#991b1b');
        $scoreBg = $audit['readiness'] === 'ready' ? '#dcfce7' : ($audit['readiness'] === 'attention' ? '#fef3c7' : '#fee2e2');

        $renderRows = static function (array $checks): string {
            $out = '';
            foreach ($checks as $chk) {
                $stLabel = match ($chk['status']) {
                    'pass' => 'UYGUN',
                    'info' => 'BİLGİ',
                    'warn' => 'ÖNERİ',
                    default => 'EKSİK',
                };
                $stClr = match ($chk['status']) {
                    'pass' => '#166534',
                    'info' => '#1e40af',
                    'warn' => '#92400e',
                    default => '#991b1b',
                };
                $out .= '<tr>'
                    . '<td style="width:74px; font-weight:bold; color:#1e40af;">' . e($chk['clause']) . '</td>'
                    . '<td style="width:165px; font-weight:bold;">' . e($chk['label']) . '</td>'
                    . '<td style="width:55px; text-align:center; font-weight:bold; color:' . $stClr . ';">' . $stLabel . '</td>'
                    . '<td>' . e($chk['detail']) . '</td>'
                    . '</tr>';
            }
            return $out;
        };

        $applicableList = (array) ($audit['applicable_standards'] ?? []);
        $applicableCodesStr = implode(' + ', array_map(static fn ($s) => (string) ($s['code'] ?? ''), $applicableList)) ?: 'ISO 10013:2021';

        $extraSectionsHtml = '';
        $sectionIdx = 0;
        foreach ((array) ($audit['extra_standards'] ?? []) as $extStd) {
            $sectionLetter = chr(ord('C') + $sectionIdx++);
            $reasonsText = !empty($extStd['match_reasons'])
                ? ' <span style="font-weight:normal; font-size:8px; color:#475569;">(' . e(implode(' · ', $extStd['match_reasons'])) . ')</span>'
                : '';
            $stdScore = (int) ($extStd['score'] ?? 100);
            $extraSectionsHtml .= '<div class="section-title">'
                . e($sectionLetter) . ') ' . e($extStd['code']) . ' — ' . e($extStd['name'])
                . ' <span style="float:right; color:#1e3a8a;">Skor: %' . $stdScore . '</span>'
                . $reasonsText
                . '</div>';

            if (!empty($extStd['checks'])) {
                $extraSectionsHtml .= '<table><thead><tr><th>Madde</th><th>Kontrol Kriteri</th><th style="text-align:center;">Sonuç</th><th>Değerlendirme</th></tr></thead><tbody>'
                    . $renderRows($extStd['checks'])
                    . '</tbody></table>';
            } else {
                $extraSectionsHtml .= '<p style="font-size:8.5px; color:#64748b; margin:4px 0 8px 0;">Bu standart için özel kontrol kuralı tanımlanmamış.</p>';
            }
        }

        $recHtml = '';
        if (!empty($audit['recommendations'])) {
            $recItems = '';
            foreach ($audit['recommendations'] as $rec) {
                $recItems .= '<li style="margin-bottom:4px;">' . e($rec) . '</li>';
            }
            $recHtml = '<div class="section-title">Denetim Öncesi İyileştirme Önerileri</div><ul style="margin:6px 0 0 18px; padding:0; font-size:9px; color:#7c2d12;">' . $recItems . '</ul>';
        }

        $reportMainTitle = count($applicableList) > 1
            ? 'KÖKSAN DMS — ÇOKLU ISO BELGE UYGUNLUK DENETİM RAPORU'
            : 'KÖKSAN DMS — ISO 10013:2021 BELGE UYGUNLUK DENETİM RAPORU';

        $html = '<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #1e293b; margin: 18px; }
    .hdr { border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 14px; }
    .hdr h1 { margin: 0 0 4px 0; font-size: 14px; color: #1e3a8a; }
    .score-box { background: ' . $scoreBg . '; border: 1px solid ' . $scoreColor . '; border-radius: 6px; padding: 10px 14px; margin-bottom: 14px; }
    .section-title { font-size: 10.5px; font-weight: bold; color: #1e3a8a; margin: 14px 0 6px 0; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    th { background: #1e3a8a; color: #fff; text-align: left; padding: 6px 5px; font-size: 8.5px; border: 1px solid #1e3a8a; }
    td { padding: 5px; border: 1px solid #cbd5e1; vertical-align: top; }
    .meta-table td { background: #f8fafc; font-size: 8.5px; }
    .meta-label { font-weight: bold; color: #475569; width: 110px; }
    .ftr { margin-top: 16px; border-top: 1px solid #cbd5e1; padding-top: 6px; font-size: 8px; color: #64748b; text-align: center; }
</style>
</head>
<body>
    <div class="hdr">
        <h1>' . e($reportMainTitle) . '</h1>
        <div style="font-size:8.5px; color:#475569;">
            Denetim Kapsamı: <strong>' . e($applicableCodesStr) . '</strong> |
            Denetim Tarihi: <strong>' . e($audit['checked_at']) . '</strong> |
            Kontrol Eden: <strong>' . e((string) (Auth::user()?->name ?? 'Sistem')) . '</strong>
        </div>
    </div>

    <div class="score-box">
        <div style="font-size:12px; font-weight:bold; color:' . $scoreColor . ';">
            Genel Uyumluluk Skoru: %' . $audit['overall_score'] . ' — ' . e($audit['readiness_label']) . '
        </div>
        <div style="font-size:8.5px; color:#334155; margin-top:3px;">
            Uygun: <strong>' . $audit['passed_count'] . '</strong> |
            Öneri / İyileştirme: <strong>' . $audit['warning_count'] . '</strong> |
            Kritik Eksik: <strong>' . $audit['failed_count'] . '</strong> |
            Toplam Kontrol: <strong>' . $audit['total_count'] . '</strong> |
            Standart Sayısı: <strong>' . max(1, count($applicableList)) . '</strong>
        </div>
    </div>

    <div class="section-title">Doküman Kimlik ve Dosya Bilgileri (ISO 10013 Md. 4.3.2)</div>
    <table class="meta-table">
        <tr>
            <td class="meta-label">Doküman Kodu</td><td><strong>' . e($d['document_number']) . '</strong></td>
            <td class="meta-label">Aktif Revizyon</td><td><strong>' . e($d['version']) . '</strong> (' . e($d['revised_at']) . ')</td>
        </tr>
        <tr>
            <td class="meta-label">Doküman Adı</td><td colspan="3"><strong>' . e($d['title']) . '</strong></td>
        </tr>
        <tr>
            <td class="meta-label">Uygulanan ISO\'lar</td><td colspan="3"><strong>' . e($applicableCodesStr) . '</strong></td>
        </tr>
        <tr>
            <td class="meta-label">Yayın Tarihi</td><td>' . e($d['published_at']) . '</td>
            <td class="meta-label">Yürürlük Durumu</td><td>' . e($d['status_text']) . '</td>
        </tr>
        <tr>
            <td class="meta-label">Doküman Tipi</td><td>' . e($d['document_type']) . '</td>
            <td class="meta-label">Kaynak (Md. 4.4.6)</td><td>' . ($d['origin'] === 'external' ? 'Dış Kaynaklı' . ($d['external_source'] ? ' (' . e($d['external_source']) . ')' : '') : 'İç Kaynaklı') . '</td>
        </tr>
        <tr>
            <td class="meta-label">Klasör / Departman</td><td>' . e($d['folder']) . ' / ' . e($d['department']) . '</td>
            <td class="meta-label">Hazırlayan</td><td>' . e($d['uploader']) . '</td>
        </tr>
        <tr>
            <td class="meta-label">Gözden Geçirme</td><td>' . e($d['review_at']) . '</td>
            <td class="meta-label">Geçerlilik Bitiş</td><td>' . e($d['expire_at']) . '</td>
        </tr>
        <tr>
            <td class="meta-label">Dosya / Format</td><td>' . e($fs['file_name']) . ' (' . e($fs['extension']) . ', ' . e($fs['size_human']) . ')</td>
            <td class="meta-label">Sayfa / Metin</td><td>' . ($fs['page_count'] !== null ? ($fs['page_count'] . ' sayfa · ') : '') . number_format((int) $fs['char_count'], 0, ',', '.') . ' karakter</td>
        </tr>
    </table>

    <div class="section-title">A) ISO 10013:2021 — Sistem ve Üst Veri Kontrolleri (Md. 4.2 – 4.4.6)</div>
    <table>
        <thead><tr><th>Madde</th><th>Kontrol Kriteri</th><th style="text-align:center;">Sonuç</th><th>Değerlendirme</th></tr></thead>
        <tbody>' . $renderRows($audit['metadata_checks']) . '</tbody>
    </table>

    <div class="section-title">B) ISO 10013:2021 — Fiziksel Dosya ve İçerik Denetimi (Md. 4.3.2 – 4.3.3)</div>
    <table>
        <thead><tr><th>Madde</th><th>Kontrol Kriteri</th><th style="text-align:center;">Sonuç</th><th>Değerlendirme</th></tr></thead>
        <tbody>' . $renderRows($audit['file_checks']) . '</tbody>
    </table>

    ' . $extraSectionsHtml . '

    ' . $recHtml . '

    <div class="ftr">KÖKSAN DMS — Çoklu ISO Otomatik Uygunluk Denetim Çıktısı (' . e($audit['checked_at']) . ')</div>
</body>
</html>';

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $safeCode = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $document->document_number) ?: ('doc_' . $document->id);
        $fileName = "ISO10013_Denetim_{$safeCode}_" . now()->format('Ymd_His') . '.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }
}
