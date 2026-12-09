<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentType;
use App\Services\FolderService;
use App\Services\Iso10013ComplianceService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class Iso10013Controller extends Controller
{
    public function __construct(
        protected Iso10013ComplianceService $complianceService,
        protected FolderService $folderService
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
            'active_count'   => (clone $baseAuthQuery)->whereIn('status', ['published', 'approved'])->count(),
            'obsolete_count' => (clone $baseAuthQuery)->whereIn('status', ['archived', 'rejected'])->count(),
            'draft_count'    => (clone $baseAuthQuery)->whereIn('status', ['draft', 'pending', 'pending_approval'])->count(),
            'review_overdue' => (clone $baseAuthQuery)
                ->whereIn('status', ['published', 'approved'])
                ->whereNotNull('review_at')
                ->whereDate('review_at', '<', today())
                ->count(),
            'external_count' => (clone $baseAuthQuery)
                ->where('metadata->iso_origin', 'external')
                ->count(),
        ];

        $documents = $this->complianceService
            ->buildMasterListQuery($request, $user)
            ->paginate(25)
            ->withQueryString();

        // Her satır için hızlı bellek içi ISO 10013 uyum değerlendirmesi (disk I/O olmadan)
        $evaluations = [];
        foreach ($documents as $doc) {
            $evaluations[$doc->id] = $this->complianceService->evaluateDocument($doc, false);
        }

        $departments = Department::orderBy('name')->get(['id', 'name']);
        $documentTypes = DocumentType::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $flatFolders = $this->folderService->getFlatFolderList();

        return view('documents.master-list', compact(
            'documents',
            'evaluations',
            'summary',
            'scope',
            'departments',
            'documentTypes',
            'flatFolders'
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

        if ($format === 'pdf') {
            return $this->streamMasterListPdf($query, $statusLabels, (string) $request->query('scope', 'active'));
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

    private function streamMasterListPdf($query, array $statusLabels, string $scope)
    {
        $maxRows = 1000;
        $docs = $query->limit($maxRows + 1)->get();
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

        $rowsHtml = '';
        foreach ($docs as $idx => $doc) {
            $eval = $this->complianceService->evaluateDocument($doc, false);
            $originText = $eval['origin'] === 'external' ? 'Dış' : 'İç';
            $revNo = $doc->currentVersion ? ('v' . $doc->currentVersion->version_number) : '-';
            $revDate = $doc->currentVersion?->created_at?->format('d.m.Y') ?? '-';
            $reviewDate = $doc->review_at ? Carbon::parse($doc->review_at)->format('d.m.Y') : '-';
            $statusText = $statusLabels[$doc->status] ?? strtoupper((string) $doc->status);
            $retention = (int) ($doc->department_retention_years ?? 0) . '/' . (int) ($doc->archive_retention_years ?? 0) . ' yıl';

            $rowsHtml .= '<tr>'
                . '<td style="text-align:center;">' . ($idx + 1) . '</td>'
                . '<td><strong>' . e((string) $doc->document_number) . '</strong></td>'
                . '<td>' . e((string) $doc->title) . '</td>'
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
    .ftr { margin-top: 12px; font-size: 7.5px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 6px; display: flex; justify-content: space-between; }
</style>
</head>
<body>
    <div class="hdr">
        <h1>KÖKSAN DMS — ISO 10013:2021 DOKÜMAN ANA LİSTESİ (MASTER LIST)</h1>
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
                <th>Doküman Adı</th>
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

        $fileName = 'koksan_iso10013_dokuman_ana_listesi_' . now()->format('Ymd_His') . '.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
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
