<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

class Iso10013ComplianceService
{
    public function __construct(
        protected FolderService $folderService,
        protected IsoStandardCatalogService $catalogService
    ) {}

    /**
     * Tek bir belgeyi ISO 10013:2021'in 8 temel kriterine göre canlı olarak değerlendirir.
     *
     * @return array{
     *     score: int,
     *     passed_count: int,
     *     total_count: int,
     *     level: string,
     *     level_label: string,
     *     origin: string,
     *     external_source: ?string,
     *     checks: array<int, array{
     *         key: string,
     *         clause: string,
     *         label: string,
     *         status: string,
     *         detail: string
     *     }>
     * }
     */
    public function evaluateDocument(Document $document, bool $checkPhysicalFile = true): array
    {
        $document->loadMissing(['folder', 'documentType', 'relatedDepartment', 'currentVersion.createdBy', 'versions']);

        $meta = is_array($document->metadata) ? $document->metadata : [];
        $origin = ($meta['iso_origin'] ?? 'internal') === 'external' ? 'external' : 'internal';
        $externalSource = !empty($meta['iso_external_source']) ? (string) $meta['iso_external_source'] : null;

        $checks = [];

        // 1. Md. 4.3.2 — Benzersiz Tanımlama (Kod, Başlık, Doküman Tipi)
        $hasIdentity = !empty($document->document_number) && !empty($document->title) && !empty($document->document_type_id);
        $checks[] = [
            'key'    => 'identification',
            'clause' => 'Md. 4.3.2',
            'label'  => 'Benzersiz Kimlik ve Doküman Tipi',
            'status' => $hasIdentity ? 'pass' : 'warn',
            'detail' => $hasIdentity
                ? "Kod ({$document->document_number}), başlık ve doküman tipi eksiksiz."
                : 'Doküman kodu, başlık veya doküman tipi eksik — Düzenle ekranından tamamlayın.',
        ];

        // 2. Md. 4.2 & 4.4.6 — Hiyerarşi ve Kaynak Tanımı (İç / Dış Kaynaklı)
        $hasHierarchy = !empty($document->folder_id);
        $originOk = $origin === 'internal' || !empty($externalSource);
        $checks[] = [
            'key'    => 'hierarchy_origin',
            'clause' => $origin === 'external' ? 'Md. 4.4.6' : 'Md. 4.2',
            'label'  => $origin === 'external' ? 'Dış Kaynaklı Doküman Tanımı' : 'Klasör Hiyerarşisi',
            'status' => ($hasHierarchy && $originOk) ? 'pass' : 'warn',
            'detail' => !$hasHierarchy
                ? 'Doküman bir klasör hiyerarşisine bağlı değil.'
                : ($origin === 'external'
                    ? ($originOk ? "Dış kaynak tanımlı: {$externalSource}" : 'Dış kaynaklı işaretli ancak kaynak kurum/mevzuat bilgisi girilmemiş.')
                    : "Klasör hiyerarşisi tanımlı ({$document->folder?->name})."),
        ];

        // 3. Md. 4.3.4 — Onay ve Yürürlük Durumu
        $isPublished = in_array($document->status, ['published', 'approved'], true);
        $isObsolete = in_array($document->status, ['archived', 'rejected'], true);
        $checks[] = [
            'key'    => 'approval_status',
            'clause' => $isObsolete ? 'Md. 4.4.5' : 'Md. 4.3.4',
            'label'  => 'Yürürlük ve Onay Durumu',
            'status' => $isPublished ? 'pass' : ($isObsolete ? 'info' : 'warn'),
            'detail' => $isPublished
                ? 'Belge onaylı ve yürürlüktedir.'
                : ($isObsolete
                    ? 'Belge yürürlükten kaldırılmış/reddedilmiştir (Geçersiz Kopya koruması aktif).'
                    : 'Belge henüz taslak veya onay aşamasında; yürürlükte değildir.'),
        ];

        // 4. Md. 4.3.4 — Periyodik Gözden Geçirme Tarihi
        $reviewStatus = 'warn';
        $reviewDetail = 'Periyodik gözden geçirme tarihi tanımlanmamış.';
        if ($isObsolete) {
            $reviewStatus = 'pass';
            $reviewDetail = 'Arşivlenmiş/geçersiz belge için periyodik gözden geçirme gerekmez.';
        } elseif (!empty($document->review_at)) {
            $reviewDate = Carbon::parse($document->review_at)->startOfDay();
            if ($reviewDate->isPast()) {
                $reviewStatus = 'fail';
                $reviewDetail = 'Gözden geçirme tarihi geçmiş (' . $reviewDate->format('d.m.Y') . ') — gözden geçirilip revize edilmeli veya tarih güncellenmeli.';
            } else {
                $reviewStatus = 'pass';
                $reviewDetail = 'Planlı gözden geçirme tarihi: ' . $reviewDate->format('d.m.Y') . '.';
            }
        }
        $checks[] = [
            'key'    => 'periodic_review',
            'clause' => 'Md. 4.3.4',
            'label'  => 'Periyodik Gözden Geçirme Planı',
            'status' => $reviewStatus,
            'detail' => $reviewDetail,
        ];

        // 5. Md. 4.4.2 — Erişim ve Gizlilik Sınıflandırması
        $hasAccessMeta = !empty($document->privacy_level);
        $checks[] = [
            'key'    => 'access_privacy',
            'clause' => 'Md. 4.4.2',
            'label'  => 'Gizlilik ve Erişim Sınıflandırması',
            'status' => $hasAccessMeta ? 'pass' : 'fail',
            'detail' => $hasAccessMeta
                ? 'Gizlilik sınıfı aktif: ' . ($document->privacy_level_text ?? $document->privacy_level) . '.'
                : 'Gizlilik seviyesi tanımlı değil.',
        ];

        // 6. Md. 4.4.3 & 4.4.5 — Saklama ve İmha Politikası
        $deptRet = (int) ($document->department_retention_years ?? 0);
        $archRet = (int) ($document->archive_retention_years ?? 0);
        $hasRetention = $deptRet > 0 || $archRet > 0 || !empty($document->expire_at) || !empty($document->validity_description);
        $checks[] = [
            'key'    => 'retention_policy',
            'clause' => 'Md. 4.4.3 / 4.4.5',
            'label'  => 'Saklama ve Geçerlilik Politikası',
            'status' => $hasRetention ? 'pass' : 'warn',
            'detail' => $hasRetention
                ? "Bölüm: {$deptRet} yıl · Arşiv: {$archRet} yıl" . ($document->expire_at ? (' · Bitiş: ' . Carbon::parse($document->expire_at)->format('d.m.Y')) : '')
                : 'Bölüm/arşiv saklama süresi veya geçerlilik bitiş tarihi tanımlanmamış.',
        ];

        // 7. Md. 4.4.4 — Revizyon ve Değişiklik İzlenebilirliği
        $versionCount = $document->versions->count();
        $currentVer = $document->currentVersion;
        $revOk = $currentVer !== null && ($versionCount <= 1 || !empty(trim((string) $currentVer->revision_reason)));
        $checks[] = [
            'key'    => 'change_control',
            'clause' => 'Md. 4.4.4',
            'label'  => 'Revizyon ve Değişiklik Kontrolü',
            'status' => $revOk ? 'pass' : 'warn',
            'detail' => !$currentVer
                ? 'Aktif sürüm kaydı bulunmuyor.'
                : ($versionCount <= 1
                    ? "İlk sürüm (v{$currentVer->version_number}) kayıtlı."
                    : ($revOk
                        ? "Son revizyon (v{$currentVer->version_number}) değişiklik gerekçesiyle kayıtlı."
                        : "v{$currentVer->version_number} sürümünde revizyon gerekçesi boş bırakılmış.")),
        ];

        // 8. Md. 4.3.3 — Dijital Dosya Bütünlüğü
        $secureStorage = app(SecureStorageService::class);
        $fileExists = false;
        if ($currentVer && !empty($currentVer->file_path)) {
            $fileExists = $checkPhysicalFile
                ? $secureStorage->exists($currentVer->file_path)
                : true;
        }
        $checks[] = [
            'key'    => 'file_integrity',
            'clause' => 'Md. 4.3.3',
            'label'  => 'Dijital Dosya Erişilebilirliği',
            'status' => $fileExists ? 'pass' : 'fail',
            'detail' => $fileExists
                ? 'Aktif sürüm dosyası sistem deposunda doğrulandı.'
                : 'Aktif sürümün fiziksel dosyası depoda bulunamadı!',
        ];

        $coreActionMap = [
            'identification'   => ['type' => 'edit', 'target' => 'title',         'label' => 'Başlığı Düzenle'],
            'classification'   => ['type' => 'edit', 'target' => 'folder_id',     'label' => 'Klasör / Tipi Düzenle'],
            'version_control'  => ['type' => 'tab',  'target' => 'tab-versions',  'label' => 'Revizyon Geçmişine Git'],
            'approval_trace'   => ['type' => 'tab',  'target' => 'tab-approvals', 'label' => 'İş Akışı / Onaya Git'],
            'periodic_review'  => ['type' => 'edit', 'target' => 'review_at',     'label' => 'Gözden Geçirme Tarihini Gir'],
            'retention_policy' => ['type' => 'edit', 'target' => 'retention',     'label' => 'Saklama Süresini Düzenle'],
            'origin_control'   => ['type' => 'edit', 'target' => 'iso_origin',    'label' => 'Doküman Kaynağını Düzenle'],
            'file_integrity'   => ['type' => 'tab',  'target' => 'tab-versions',  'label' => 'Sürümlere Git'],
        ];

        $total = count($checks);
        $passed = 0;
        foreach ($checks as &$c) {
            if ($c['status'] === 'pass' || $c['status'] === 'info') {
                $passed++;
            } elseif (isset($coreActionMap[$c['key']])) {
                $c['action'] = $coreActionMap[$c['key']];
            }
        }
        unset($c);
        $score = (int) round(($passed / max(1, $total)) * 100);

        if ($score >= 88) {
            $level = 'high';
            $levelLabel = 'Tam Uyumlu';
        } elseif ($score >= 63) {
            $level = 'medium';
            $levelLabel = 'Kısmi Uyumlu';
        } else {
            $level = 'low';
            $levelLabel = 'Eksik Alanlar Var';
        }

        $applicableStandards = array_map(static fn (array $std): array => [
            'id'            => $std['id'],
            'code'          => $std['code'],
            'name'          => $std['name'],
            'badge_color'   => $std['badge_color'] ?? '#1d4ed8',
            'is_core'       => !empty($std['is_core']),
            'match_reasons' => $std['match_reasons'] ?? [],
        ], $this->catalogService->resolveApplicableStandards($document));

        return [
            'score'                => $score,
            'passed_count'         => $passed,
            'total_count'          => $total,
            'level'                => $level,
            'level_label'          => $levelLabel,
            'origin'               => $origin,
            'external_source'      => $externalSource,
            'checks'               => $checks,
            'applicable_standards' => $applicableStandards,
        ];
    }

    /**
     * "ISO Uyumluluğunu Kontrol Et" butonu için kapsamlı, %100 yerel derin denetim:
     * Hem 8 sistem/metadata kriterini hem de yüklenen fiziksel dosyanın format, antet,
     * okunabilirlik/aranabilirlik ve doküman kodu tutarlılığını analiz eder.
     *
     * @return array<string, mixed>
     */
    public function runDeepAudit(Document $document): array
    {
        $base = $this->evaluateDocument($document, true);
        $currentVer = $document->currentVersion;

        $fileChecks = [];
        $fileSummary = [
            'file_name'    => $currentVer?->original_file_name ?: ($currentVer ? basename((string) $currentVer->file_path) : '-'),
            'extension'    => '-',
            'size_human'   => '-',
            'page_count'   => null,
            'stamp_state'  => null,
            'char_count'   => 0,
            'file_exists'  => false,
        ];

        $secureStorage = app(SecureStorageService::class);
        $hasFile = $currentVer && !empty($currentVer->file_path) && $secureStorage->exists($currentVer->file_path);
        $ext = '';
        $extractedText = '';

        if ($hasFile) {
            $fileSummary['file_exists'] = true;
            $ext = strtolower(pathinfo((string) $currentVer->file_path, PATHINFO_EXTENSION));
            if ($ext === '' && !empty($currentVer?->original_file_name)) {
                $ext = strtolower(pathinfo((string) $currentVer->original_file_name, PATHINFO_EXTENSION));
            }
            $fileSummary['extension'] = strtoupper($ext ?: 'BİLİNMİYOR');
            $bytes = $secureStorage->plainSize((string) $currentVer->file_path) ?: (int) ($currentVer->file_size ?? 0);
            $fileSummary['size_human'] = $this->formatBytes($bytes);

            // 1. Md. 4.3.3 — Dosya Formatı & Dağıtım Uygunluğu
            $isPdf = $ext === 'pdf';
            $isEditableOffice = in_array($ext, ['doc', 'docx', 'xls', 'xlsx'], true);
            $isUdf = $ext === 'udf';
            if ($isPdf) {
                $fileChecks[] = [
                    'key'    => 'file_format',
                    'clause' => 'Md. 4.3.3',
                    'label'  => 'Arşiv & Dağıtım Formatı (PDF)',
                    'status' => 'pass',
                    'detail' => 'PDF formatı ISO 10013 arşivleme/dağıtım standartlarına tam uygundur; otomatik ISO anteti ve "Kontrolsüz Kopya" altbilgisi desteklenir.',
                ];
            } elseif ($isUdf) {
                $fileChecks[] = [
                    'key'    => 'file_format',
                    'clause' => 'Md. 4.3.3',
                    'label'  => 'Resmi Format Uygunluğu (UYAP .UDF)',
                    'status' => 'pass',
                    'detail' => 'UYAP (.udf) resmi belge formatı doğrulandı; sistem içerik metnini ayrıştırıp PDF çıktısı üretebilir.',
                ];
            } elseif ($isEditableOffice) {
                $fileChecks[] = [
                    'key'    => 'file_format',
                    'clause' => 'Md. 4.3.3',
                    'label'  => 'Dağıtım Formatı Kontrolü',
                    'status' => 'warn',
                    'detail' => "Dosya düzenlenebilir ofis formatında (.{$ext}) yüklü. Yürürlükteki dağıtım için yetkisiz değişikliği önlemek ve otomatik ISO antetinden yararlanmak amacıyla PDF olarak yayınlanması önerilir.",
                ];
            } else {
                $fileChecks[] = [
                    'key'    => 'file_format',
                    'clause' => 'Md. 4.3.3',
                    'label'  => 'Dosya Formatı Kontrolü',
                    'status' => 'info',
                    'detail' => "Dosya .{$ext} formatında saklanıyor.",
                ];
            }

            // Metin ve PDF sayfa/antet analizi (yerel — şifreli dosyada RAM-disk geçici kopya üzerinden)
            $analysis = $secureStorage->withDecryptedTempFile(
                (string) $currentVer->file_path,
                function (string $filePath) use ($isPdf, $ext, $bytes, $document): array {
                    $localText = '';
                    $localStampState = null;
                    $localPageCount = null;

                    if ($isPdf) {
                        $stamper = app(DocumentStamperService::class);
                        $localStampState = $stamper->detectStampState($filePath);

                        try {
                            if ($bytes <= 20 * 1024 * 1024 && class_exists(PdfParser::class)) {
                                $parser = new PdfParser();
                                $parsedPdf = $parser->parseFile($filePath);
                                $pages = $parsedPdf->getPages();
                                $localPageCount = count($pages);
                                $localText = trim((string) $parsedPdf->getText());
                            }
                        } catch (\Throwable) {
                            $localText = trim((string) ($document->ocr_text ?? ''));
                        }
                    } elseif ($ext === 'docx') {
                        $localText = $this->quickExtractDocxText($filePath);
                    } elseif ($ext === 'udf') {
                        $parsedUdf = app(UdfParserService::class)->parse($filePath);
                        $localText = trim((string) ($parsedUdf['text'] ?? ''));
                    } elseif ($ext === 'xlsx') {
                        $localText = $this->quickExtractXlsxText($filePath);
                    } elseif (in_array($ext, ['txt', 'csv', 'html', 'htm', 'md'], true)) {
                        $localText = trim(strip_tags((string) @file_get_contents($filePath)));
                    }

                    return [
                        'text' => $localText,
                        'stamp_state' => $localStampState,
                        'page_count' => $localPageCount,
                    ];
                },
                $ext
            );

            $extractedText = (string) ($analysis['text'] ?? '');
            $stampState = $analysis['stamp_state'];
            $fileSummary['stamp_state'] = $stampState;
            if ($analysis['page_count'] !== null) {
                $fileSummary['page_count'] = $analysis['page_count'];
            }

            if ($extractedText === '' && !empty($document->ocr_text)) {
                $extractedText = trim((string) $document->ocr_text);
            }

            $charCount = mb_strlen($extractedText, 'UTF-8');
            $fileSummary['char_count'] = $charCount;

            // 2. Md. 4.3.2 — ISO Antet / Kontrollü Çıktı Durumu
            if ($isPdf) {
                $stampDetail = match ($stampState) {
                    'external_header' => 'PDF içinde yerleşik kurumsal ISO antet tablosu (Doküman No / Yayın Tarihi / Revizyon / Sayfa No) tespit edildi.',
                    'dms_stamped'     => 'KÖKSAN DMS ISO 10013 anteti ve altbilgi damgası aktif.',
                    default           => 'Ham PDF doğrulandı — önizleme ve indirme sırasında KÖKSAN DMS otomatik ISO 10013 anteti (Belge No, Yayın Tarihi, Rev. No/Tarihi, Sayfa No + Kontrolsüz Kopya altbilgisi) basar.',
                };
                $fileChecks[] = [
                    'key'    => 'iso_header_stamp',
                    'clause' => 'Md. 4.3.2',
                    'label'  => 'ISO 10013 Antet & Kontrolsüz Kopya Koruması',
                    'status' => 'pass',
                    'detail' => $stampDetail,
                ];
            } else {
                $lowerText = mb_strtolower($extractedText, 'UTF-8');
                $hasHeaderKeywords = str_contains($lowerText, 'doküman no')
                    || str_contains($lowerText, 'belge no')
                    || str_contains($lowerText, 'revizyon')
                    || str_contains($lowerText, 'yayın tarihi');
                $fileChecks[] = [
                    'key'    => 'iso_header_stamp',
                    'clause' => 'Md. 4.3.2',
                    'label'  => 'Belge İçi Antet / Kimlik Bilgisi',
                    'status' => $hasHeaderKeywords ? 'pass' : 'warn',
                    'detail' => $hasHeaderKeywords
                        ? 'Dosya metninde antet / kimlik ifadeleri (Doküman No / Revizyon / Yayın Tarihi) tespit edildi.'
                        : 'PDF dışı bu dosyada metin içinde standart antet alanları tespit edilmedi. Yayın öncesi antet eklemeniz veya PDF formatına çevirmeniz önerilir.',
                ];
            }

            // 3. Md. 4.3.3 / 4.4.2 — Okunabilirlik ve Tam Metin Aranabilirlik
            $isImageOnly = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp'], true);
            if ($charCount >= 20) {
                $fileChecks[] = [
                    'key'    => 'text_searchability',
                    'clause' => 'Md. 4.3.3 / 4.4.2',
                    'label'  => 'Metin Okunabilirliği ve Aranabilirlik',
                    'status' => 'pass',
                    'detail' => 'Belge metin katmanı okunabilir ve sistem içi tam metin aramasına / sürüm kıyaslamasına uygundur (' . number_format($charCount, 0, ',', '.') . ' karakter).',
                ];
            } else {
                $fileChecks[] = [
                    'key'    => 'text_searchability',
                    'clause' => 'Md. 4.3.3 / 4.4.2',
                    'label'  => 'Metin Okunabilirliği ve Aranabilirlik',
                    'status' => 'warn',
                    'detail' => $isImageOnly
                        ? 'Görsel tabanlı dosyada seçilebilir metin katmanı bulunmuyor. Denetimlerde hızlı erişim için üst verileri ve etiketleri eksiksiz doldurun.'
                        : 'Dosyada seçilebilir metin katmanı bulunamadı (tarayıcıdan resim olarak taranmış PDF olabilir). Sürüm kıyaslama ve arama için aranabilir (OCR\'lı) PDF önerilir.',
                ];
            }

            // 4. Md. 4.3.2 / 4.4.4 — İçerik Kod & Tarih Tutarlılığı
            $docNo = trim((string) $document->document_number);
            $containsDocNo = $docNo !== '' && stripos($extractedText, $docNo) !== false;
            $containsDate = (bool) preg_match('/\b\d{2}[.\/-]\d{2}[.\/-]\d{4}\b|\b\d{4}-\d{2}-\d{2}\b/', $extractedText);

            if ($isPdf) {
                $msg = $containsDocNo
                    ? "Dosya metninde sistem doküman kodu ({$docNo}) mevcut ve otomatik ISO antetiyle birebir uyumludur."
                    : "PDF çıktısında sistem doküman kodu ({$docNo}) ve yayın tarihi (" . ($document->created_at?->format('d.m.Y') ?? '-') . ') otomatik ISO antetine işlenir.';
                $fileChecks[] = [
                    'key'    => 'content_consistency',
                    'clause' => 'Md. 4.3.2',
                    'label'  => 'Belge Kodu ve Tarih Tutarlılığı',
                    'status' => 'pass',
                    'detail' => $msg,
                ];
            } else {
                $consistent = $containsDocNo || $containsDate;
                $fileChecks[] = [
                    'key'    => 'content_consistency',
                    'clause' => 'Md. 4.3.2',
                    'label'  => 'Belge Kodu ve Tarih Tutarlılığı',
                    'status' => $consistent ? 'pass' : 'warn',
                    'detail' => $containsDocNo
                        ? "Belge içeriğinde sistem kodu ({$docNo}) doğrulandı."
                        : ($containsDate
                            ? "Belge içinde tarih bilgisi mevcut ancak sistem kodu ({$docNo}) metinde geçmiyor."
                            : "Belge metninde sistem kodu ({$docNo}) veya tarih bilgisi bulunamadı; başlık/üstbilgi alanına eklemeniz önerilir."),
                ];
            }
        } else {
            $fileChecks[] = [
                'key'    => 'file_missing',
                'clause' => 'Md. 4.3.3',
                'label'  => 'Fiziksel Dosya Doğrulaması',
                'status' => 'fail',
                'detail' => 'Belgeye bağlı fiziksel dosya sunucu deposunda bulunamadı; denetim öncesi dosyanın yeniden yüklenmesi gerekir.',
            ];
        }

        $fileActionMap = [
            'file_format'         => ['type' => 'tab', 'target' => 'tab-versions', 'label' => 'PDF Revizyon Yükle'],
            'iso_header_stamp'    => ['type' => 'tab', 'target' => 'tab-versions', 'label' => 'Revizyon / Sürüme Git'],
            'text_searchability'  => ['type' => 'tab', 'target' => 'tab-versions', 'label' => 'Aranabilir Sürüm Yükle'],
            'content_consistency' => ['type' => 'tab', 'target' => 'tab-versions', 'label' => 'Revizyon / Sürüme Git'],
            'file_missing'        => ['type' => 'tab', 'target' => 'tab-versions', 'label' => 'Dosyayı Yeniden Yükle'],
        ];
        foreach ($fileChecks as &$fc) {
            if (in_array($fc['status'], ['warn', 'fail'], true) && isset($fileActionMap[$fc['key']])) {
                $fc['action'] = $fileActionMap[$fc['key']];
            }
        }
        unset($fc);

        $coreChecks = array_merge($base['checks'], $fileChecks);
        $corePassed = 0;
        $passed = 0;
        $warnings = 0;
        $failed = 0;
        $recommendations = [];
        $recommendationItems = [];

        foreach ($coreChecks as $chk) {
            if ($chk['status'] === 'pass' || $chk['status'] === 'info') {
                $corePassed++;
                $passed++;
            } elseif ($chk['status'] === 'warn') {
                $warnings++;
                $text = "[ISO 10013 · {$chk['clause']}] {$chk['label']}: {$chk['detail']}";
                $recommendations[] = $text;
                $recommendationItems[] = ['text' => $text, 'label' => $chk['label'], 'status' => 'warn', 'action' => $chk['action'] ?? null];
            } else {
                $failed++;
                $text = "[ISO 10013 · {$chk['clause']} - KRİTİK] {$chk['label']}: {$chk['detail']}";
                $recommendations[] = $text;
                $recommendationItems[] = ['text' => $text, 'label' => $chk['label'], 'status' => 'fail', 'action' => $chk['action'] ?? null];
            }
        }
        $coreScore = (int) round(($corePassed / max(1, count($coreChecks))) * 100);

        // Dinamik Çoklu ISO Standartları (Departman, Klasör, Belge Türü, Gizlilik ve Manuel Seçimlere Göre)
        $applicableStandards = $this->catalogService->resolveApplicableStandards($document);
        $extraStandards = [];
        $sharedContext = [
            'extension'      => $ext,
            'extracted_text' => $extractedText,
        ];

        $totalChecksCount = count($coreChecks);

        foreach ($applicableStandards as $std) {
            if (!empty($std['is_core'])) {
                continue;
            }
            $evaluated = $this->catalogService->evaluateStandard($std, $document, $sharedContext);
            $extraStandards[] = $evaluated;

            $passed += $evaluated['passed_count'];
            $warnings += $evaluated['warning_count'];
            $failed += $evaluated['failed_count'];
            $totalChecksCount += $evaluated['total_count'];

            foreach ($evaluated['checks'] as $chk) {
                if ($chk['status'] === 'warn') {
                    $text = "[{$evaluated['code']} · {$chk['clause']}] {$chk['label']}: {$chk['detail']}";
                    $recommendations[] = $text;
                    $recommendationItems[] = ['text' => $text, 'label' => $chk['label'], 'status' => 'warn', 'action' => $chk['action'] ?? null];
                } elseif ($chk['status'] === 'fail') {
                    $text = "[{$evaluated['code']} · {$chk['clause']} - KRİTİK] {$chk['label']}: {$chk['detail']}";
                    $recommendations[] = $text;
                    $recommendationItems[] = ['text' => $text, 'label' => $chk['label'], 'status' => 'fail', 'action' => $chk['action'] ?? null];
                }
            }
        }

        $total = $totalChecksCount;
        $overallScore = (int) round(($passed / max(1, $total)) * 100);

        $applicableSummary = array_map(static fn (array $std): array => [
            'id'            => $std['id'],
            'code'          => $std['code'],
            'name'          => $std['name'],
            'badge_color'   => $std['badge_color'] ?? '#1d4ed8',
            'is_core'       => !empty($std['is_core']),
            'match_reasons' => $std['match_reasons'] ?? [],
        ], $applicableStandards);

        if ($failed === 0 && $overallScore >= 85) {
            $readiness = 'ready';
            $readinessLabel = count($applicableSummary) > 1
                ? 'Denetime Hazır (Çoklu ISO Uyumlu)'
                : 'Denetime Hazır (ISO 10013 Uyumlu)';
        } elseif ($failed === 0 && $overallScore >= 65) {
            $readiness = 'attention';
            $readinessLabel = 'İyileştirme Önerilir';
        } else {
            $readiness = 'not_ready';
            $readinessLabel = 'Denetim Öncesi Eksikler Var';
        }

        return [
            'document' => [
                'id'              => $document->id,
                'document_number' => $document->document_number,
                'title'           => $document->title,
                'version'         => 'v' . ($currentVer?->version_number ?? '1.0'),
                'status_text'     => $document->status_text,
                'published_at'    => $document->created_at?->format('d.m.Y') ?? '-',
                'revised_at'      => $currentVer?->created_at?->format('d.m.Y H:i') ?? '-',
                'uploader'        => $currentVer?->createdBy?->name ?? 'Sistem',
                'department'      => $document->relatedDepartment?->name ?? '-',
                'folder'          => $document->folder?->name ?? '-',
                'document_type'   => $document->documentType?->name ?? '-',
                'review_at'       => $document->review_at ? Carbon::parse($document->review_at)->format('d.m.Y') : 'Belirlenmemiş',
                'expire_at'       => $document->expire_at ? Carbon::parse($document->expire_at)->format('d.m.Y') : 'Süresiz',
                'origin'          => $base['origin'],
                'external_source' => $base['external_source'],
            ],
            'overall_score'        => $overallScore,
            'core_score'           => $coreScore,
            'passed_count'         => $passed,
            'warning_count'        => $warnings,
            'failed_count'         => $failed,
            'total_count'          => $total,
            'readiness'            => $readiness,
            'readiness_label'      => $readinessLabel,
            'checked_at'           => now()->format('d.m.Y H:i:s'),
            'file_summary'         => $fileSummary,
            'applicable_standards' => $applicableSummary,
            'metadata_checks'      => $base['checks'],
            'file_checks'          => $fileChecks,
            'extra_standards'      => $extraStandards,
            'recommendations'      => $recommendations,
            'recommendation_items' => $recommendationItems,
        ];
    }

    private function quickExtractDocxText(string $filePath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return '';
        }
        try {
            $xml = $zip->getFromName('word/document.xml');
            $headerXml = $zip->getFromName('word/header1.xml') ?: '';
            if ($xml === false) {
                return '';
            }
            return trim(preg_replace('/\s+/u', ' ', strip_tags($headerXml . ' ' . $xml)) ?? '');
        } finally {
            $zip->close();
        }
    }

    private function quickExtractXlsxText(string $filePath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return '';
        }
        try {
            $ss = $zip->getFromName('xl/sharedStrings.xml') ?: '';
            $s1 = $zip->getFromName('xl/worksheets/sheet1.xml') ?: '';
            return trim(preg_replace('/\s+/u', ' ', strip_tags($ss . ' ' . $s1)) ?? '');
        } finally {
            $zip->close();
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '-';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $power = (int) min(floor(log($bytes, 1024)), count($units) - 1);
        return round($bytes / (1024 ** $power), 1) . ' ' . $units[$power];
    }

    /**
     * ISO 10013 Doküman Ana Listesi (Master Document List) için ortak yetkili sorgu.
     */
    public function buildMasterListQuery(Request $request, User $user): Builder
    {
        $scope = (string) $request->query('scope', 'active'); // active | obsolete | draft | all
        $q = trim((string) $request->query('q', ''));
        $departmentId = $request->query('department_id');
        $documentTypeId = $request->query('document_type_id');
        $folderId = $request->query('folder_id');
        $origin = (string) $request->query('origin', '');
        $reviewState = (string) $request->query('review_state', '');
        $isoStandardId = trim((string) $request->query('iso_standard', ''));
        $missingFilter = trim((string) $request->query('missing_filter', ''));

        $query = Document::with([
            'folder.parent',
            'documentType',
            'relatedDepartment',
            'currentVersion.createdBy',
            'versions',
            'approvals',
        ])
            ->authorizedForUser($user)
            ->when($scope === 'active', fn(Builder $b) => $b->whereIn('status', ['published', 'approved']))
            ->when($scope === 'obsolete', fn(Builder $b) => $b->whereIn('status', ['archived', 'rejected']))
            ->when($scope === 'draft', fn(Builder $b) => $b->whereIn('status', ['draft', 'pending', 'pending_approval']))
            ->when($q !== '', fn(Builder $b) => $b->advancedSearch($q))
            ->when($departmentId, fn(Builder $b) => $b->where('related_department_id', (int) $departmentId))
            ->when($documentTypeId, fn(Builder $b) => $b->where('document_type_id', (int) $documentTypeId))
            ->when($folderId, function (Builder $b) use ($folderId) {
                $ids = $this->folderService->getDescendantFolderIds((int) $folderId);
                $b->whereIn('folder_id', $ids);
            })
            ->when($origin === 'external', fn(Builder $b) => $b->where('metadata->iso_origin', 'external'))
            ->when($origin === 'internal', function (Builder $b) {
                $b->where(function (Builder $sub) {
                    $sub->whereNull('metadata->iso_origin')
                        ->orWhere('metadata->iso_origin', '!=', 'external');
                });
            })
            ->when($reviewState === 'overdue', fn(Builder $b) => $b->whereNotNull('review_at')->whereDate('review_at', '<', today()))
            ->when($reviewState === 'upcoming', fn(Builder $b) => $b->whereNotNull('review_at')->whereDate('review_at', '>=', today())->whereDate('review_at', '<=', today()->addDays(30)))
            ->when($reviewState === 'missing', fn(Builder $b) => $b->whereNull('review_at'))
            ->when($missingFilter === 'no_review', fn(Builder $b) => $b->whereNull('review_at'))
            ->when($missingFilter === 'no_retention', fn(Builder $b) => $b->where('department_retention_years', '<=', 0)->where('archive_retention_years', '<=', 0))
            ->when($missingFilter === 'overdue_review', fn(Builder $b) => $b->whereNotNull('review_at')->whereDate('review_at', '<', today()))
            ->when($missingFilter === 'expired', fn(Builder $b) => $b->whereNotNull('expire_at')->whereDate('expire_at', '<', today()));

        // Dinamik Çoklu ISO Standardı Filtresi (ID/Kapsam bazlı SQL eşleştirmesi)
        if ($isoStandardId !== '') {
            $std = $this->catalogService->find($isoStandardId);
            if ($std && empty($std['applies_globally']) && empty($std['is_core'])) {
                $deptIds = array_map('intval', (array) ($std['department_ids'] ?? []));
                $typeIds = array_map('intval', (array) ($std['document_type_ids'] ?? []));
                $privs = array_map('strval', (array) ($std['privacy_levels'] ?? []));
                $allFolderIds = [];
                foreach ((array) ($std['folder_ids'] ?? []) as $fId) {
                    $allFolderIds = array_merge($allFolderIds, $this->folderService->getDescendantFolderIds((int) $fId));
                }
                $allFolderIds = array_values(array_unique($allFolderIds));

                $query->where(function (Builder $sub) use ($deptIds, $typeIds, $privs, $allFolderIds, $isoStandardId) {
                    $sub->whereJsonContains('metadata->iso_standards', $isoStandardId);
                    if (!empty($deptIds)) {
                        $sub->orWhereIn('related_department_id', $deptIds);
                    }
                    if (!empty($allFolderIds)) {
                        $sub->orWhereIn('folder_id', $allFolderIds);
                    }
                    if (!empty($typeIds)) {
                        $sub->orWhereIn('document_type_id', $typeIds);
                    }
                    if (!empty($privs)) {
                        $sub->orWhereIn('privacy_level', $privs);
                    }
                });
            }
        }

        return $query->orderBy('document_number', 'asc');
    }
}
