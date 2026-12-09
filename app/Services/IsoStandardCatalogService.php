<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentReadLog;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * %100 Dinamik, Veritabanı Tabanlı Çoklu ISO Standart Kataloğu ve Atomik Kural Motoru.
 *
 * - Hiçbir departman/klasör adı çalışma zamanında (runtime) hardcode edilmez.
 * - Tüm standartlar, kapsam bağlamaları (global, departman ID, klasör ID, belge türü ID,
 *   gizlilik seviyesi) ve parametreli kontrol kuralları `system_settings` tablosunda
 *   `iso_standards_catalog` anahtarı altında tutulur.
 * - İlk çalıştırmada mevcut departmanlara akıllı varsayılan öneri (ID bazlı) bir kez tohumlanır;
 *   ardından Admin Panelden istenildiği gibi eklenir, değiştirilir, kapatılır veya silinir.
 */
class IsoStandardCatalogService
{
    public const SETTING_KEY = 'iso_standards_catalog';

    /** @var array<int, array<string, mixed>>|null */
    protected static ?array $cachedCatalog = null;

    public function __construct(
        protected FolderService $folderService
    ) {}

    /**
     * Kural Motorunda (Admin UI + Evaluator) kullanılabilecek tüm atomik, parametreli kural tipleri.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getRuleDefinitions(): array
    {
        return [
            'approval_completed' => [
                'label'       => 'Onay Zinciri ve Yürürlük Kontrolü',
                'description' => 'Belgenin onay akışından geçip geçmediğini ve isteğe bağlı olarak hazırlayan≠onaylayan (görev ayrılığı) kuralını denetler.',
                'params'      => [
                    'require_segregation' => ['type' => 'boolean', 'label' => 'Hazırlayan ile onaylayan farklı kişi olmalı', 'default' => false],
                ],
            ],
            'review_period_max_months' => [
                'label'       => 'Periyodik Gözden Geçirme Süresi (Max Ay)',
                'description' => 'Belgede gözden geçirme tarihi (review_at) tanımlı olmasını, tarihinin geçmemiş olmasını ve belirtilen ay sınırını aşmamasını denetler.',
                'params'      => [
                    'max_months' => ['type' => 'number', 'label' => 'Maksimum gözden geçirme periyodu (Ay)', 'default' => 12, 'min' => 1, 'max' => 120],
                ],
            ],
            'expiry_date_required' => [
                'label'       => 'Geçerlilik Bitiş Tarihi (Süre Kontrolü)',
                'description' => 'Belgede geçerlilik bitiş tarihi (expire_at) tanımlı olmasını ve süresinin dolmamış olmasını denetler (kalibrasyon, çevre izni, risk analizi vb.).',
                'params'      => [],
            ],
            'retention_min_years' => [
                'label'       => 'Minimum Saklama Süresi (Yıl)',
                'description' => 'Bölüm + arşiv toplam saklama süresinin belirtilen yıl değerinden az olmamasını denetler.',
                'params'      => [
                    'min_years' => ['type' => 'number', 'label' => 'Minimum toplam saklama süresi (Yıl)', 'default' => 5, 'min' => 1, 'max' => 100],
                ],
            ],
            'privacy_min_level' => [
                'label'       => 'Gizlilik Sınıflandırması Koruması',
                'description' => 'Belgenin herkese açık (public) bırakılmamasını ve izin verilen güvenli gizlilik sınıflarından birine atanmış olmasını denetler.',
                'params'      => [
                    'allowed_levels' => ['type' => 'text', 'label' => 'Kabul edilen gizlilik kodları (virgülle)', 'default' => 'confidential,strictly_confidential'],
                ],
            ],
            'external_share_protected' => [
                'label'       => 'Dış Paylaşım Güvenliği (PIN & Bitiş Tarihi)',
                'description' => 'Belge dış taraflarla paylaşıldıysa aktif paylaşımlarda PIN ve son kullanma tarihinin tanımlı olmasını denetler.',
                'params'      => [],
            ],
            'related_document_required' => [
                'label'       => 'İlişkili Doküman / Kayıt Bağı',
                'description' => 'Belgenin en az bir üst/alt prosedür, talimat, form veya risk belgesiyle ilişkilendirilmiş olmasını denetler.',
                'params'      => [
                    'min_count' => ['type' => 'number', 'label' => 'En az ilişkili doküman sayısı', 'default' => 1, 'min' => 1, 'max' => 20],
                ],
            ],
            'change_notes_required' => [
                'label'       => 'Revizyon / Değişiklik Gerekçesi',
                'description' => 'Aktif sürümde değişiklik notunun (change_notes) açıkça yazılmış olmasını denetler.',
                'params'      => [],
            ],
            'notification_sent' => [
                'label'       => 'İlgili Personele Bilgilendirme / Okundu İzleme',
                'description' => 'Belgenin ilgili personele bilgilendirme kaydı veya okundu onayı (DocumentReadLog) içerip içermediğini denetler.',
                'params'      => [],
            ],
            'external_source_required' => [
                'label'       => 'Dış Kaynak / Standart Referansı',
                'description' => 'Belge dış kaynaklı işaretlendiyse kaynak kurum/standart adının (ASTM, TSE, mevzuat vb.) girilmiş olmasını denetler.',
                'params'      => [
                    'must_be_external' => ['type' => 'boolean', 'label' => 'Belge mutlaka dış kaynaklı/referanslı olmalı', 'default' => false],
                ],
            ],
            'allowed_formats' => [
                'label'       => 'Uygun Dosya Formatı Kontrolü',
                'description' => 'Yüklenen dosyanın bu standart için kabul edilen dosya uzantılarından biri olmasını denetler.',
                'params'      => [
                    'extensions' => ['type' => 'text', 'label' => 'İzin verilen uzantılar (virgülle)', 'default' => 'pdf,docx,xlsx,dxf,dwg,step,stp'],
                ],
            ],
            'content_keywords' => [
                'label'       => 'İçerik / Metin Denetim Terimleri Kontrolü',
                'description' => 'Belge başlığı, açıklaması veya dosya metninde belirtilen anahtar terimlerden en az belirtilen kadarının geçip geçmediğini denetler.',
                'params'      => [
                    'keywords'    => ['type' => 'text', 'label' => 'Aranacak terimler (virgülle)', 'default' => 'risk,kontrol,sorumlu,tarih'],
                    'min_matches' => ['type' => 'number', 'label' => 'En az eşleşme sayısı', 'default' => 1, 'min' => 1, 'max' => 10],
                ],
            ],
        ];
    }

    /**
     * Katalogdaki tüm standartları döndürür. Henüz oluşturulmadıysa ilk kurulum önerilerini DB'ye yazar.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        if (self::$cachedCatalog !== null) {
            return self::$cachedCatalog;
        }

        $setting = SystemSetting::where('key', self::SETTING_KEY)->first();

        if (!$setting || !is_array($setting->value) || empty($setting->value)) {
            $catalog = $this->buildInitialCatalog();
            SystemSetting::updateOrCreate(
                ['key' => self::SETTING_KEY],
                [
                    'value'       => $catalog,
                    'description' => 'Dinamik Çoklu ISO Standart Kataloğu ve Kapsam/Kural Eşleştirmeleri',
                ]
            );
            self::$cachedCatalog = $catalog;
            return $catalog;
        }

        self::$cachedCatalog = array_values($setting->value);
        return self::$cachedCatalog;
    }

    /**
     * Yalnızca aktif standartları döndürür.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active(): array
    {
        return array_values(array_filter($this->all(), static fn (array $s) => !empty($s['is_active'])));
    }

    /**
     * ID ile tek bir standart döndürür.
     */
    public function find(string $id): ?array
    {
        foreach ($this->all() as $standard) {
            if (($standard['id'] ?? '') === $id) {
                return $standard;
            }
        }
        return null;
    }

    /**
     * Katalog önbelleğini temizler.
     */
    public function clearCache(): void
    {
        self::$cachedCatalog = null;
    }

    /**
     * Katalog listesini veritabanına kaydeder.
     *
     * @param array<int, array<string, mixed>> $catalog
     */
    protected function persist(array $catalog): void
    {
        $normalized = array_values($catalog);
        SystemSetting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'value'       => $normalized,
                'description' => 'Dinamik Çoklu ISO Standart Kataloğu ve Kapsam/Kural Eşleştirmeleri',
            ]
        );
        self::$cachedCatalog = $normalized;
    }

    /**
     * Yeni standart oluşturur veya mevcut standardı günceller.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveStandard(array $payload, ?string $existingId = null): array
    {
        $catalog = $this->all();
        $id = $existingId ?: Str::slug((string) ($payload['code'] ?? $payload['name'] ?? 'iso-standard'), '_');
        if ($id === '') {
            $id = 'iso_' . uniqid();
        }

        // Yeni kayıt eklenirken ID çakışmasını önle
        if ($existingId === null) {
            $baseId = $id;
            $suffix = 2;
            while ($this->find($id) !== null) {
                $id = $baseId . '_' . $suffix++;
            }
        }

        $existing = $existingId ? $this->find($existingId) : null;
        $isCore = (bool) ($existing['is_core'] ?? false);

        $rules = [];
        foreach ((array) ($payload['rules'] ?? []) as $rule) {
            $type = (string) ($rule['type'] ?? '');
            if (!isset(self::getRuleDefinitions()[$type])) {
                continue;
            }
            $rules[] = [
                'id'       => (string) ($rule['id'] ?? ('rule_' . Str::random(6))),
                'clause'   => trim((string) ($rule['clause'] ?? 'Genel')),
                'label'    => trim((string) ($rule['label'] ?? self::getRuleDefinitions()[$type]['label'])),
                'type'     => $type,
                'severity' => in_array(($rule['severity'] ?? 'warn'), ['fail', 'warn'], true) ? $rule['severity'] : 'warn',
                'params'   => is_array($rule['params'] ?? null) ? $rule['params'] : [],
            ];
        }

        $record = [
            'id'                => $id,
            'code'              => trim((string) ($payload['code'] ?? 'ISO')),
            'name'              => trim((string) ($payload['name'] ?? 'Özel Standart')),
            'description'       => trim((string) ($payload['description'] ?? '')),
            'badge_color'       => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($payload['badge_color'] ?? ''))
                ? (string) $payload['badge_color']
                : '#1d4ed8',
            'is_core'           => $isCore,
            'is_active'         => $isCore ? true : !empty($payload['is_active']),
            'applies_globally'  => $isCore ? true : !empty($payload['applies_globally']),
            'department_ids'    => array_values(array_unique(array_map('intval', array_filter((array) ($payload['department_ids'] ?? []), 'is_numeric')))),
            'folder_ids'        => array_values(array_unique(array_map('intval', array_filter((array) ($payload['folder_ids'] ?? []), 'is_numeric')))),
            'document_type_ids' => array_values(array_unique(array_map('intval', array_filter((array) ($payload['document_type_ids'] ?? []), 'is_numeric')))),
            'privacy_levels'    => array_values(array_unique(array_filter(array_map('strval', (array) ($payload['privacy_levels'] ?? []))))),
            'rules'             => $rules,
        ];

        $replaced = false;
        foreach ($catalog as $idx => $item) {
            if (($item['id'] ?? '') === $id) {
                $catalog[$idx] = $record;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $catalog[] = $record;
        }

        $this->persist($catalog);
        return $record;
    }

    /**
     * Çekirdek olmayan bir standardı aktif/pasif yapar.
     */
    public function toggleStandard(string $id): ?array
    {
        $catalog = $this->all();
        foreach ($catalog as $idx => $item) {
            if (($item['id'] ?? '') === $id) {
                if (!empty($item['is_core'])) {
                    return $item;
                }
                $catalog[$idx]['is_active'] = empty($item['is_active']);
                $this->persist($catalog);
                return $catalog[$idx];
            }
        }
        return null;
    }

    /**
     * Çekirdek olmayan bir standardı siler.
     */
    public function deleteStandard(string $id): bool
    {
        $catalog = $this->all();
        $found = false;
        $filtered = [];
        foreach ($catalog as $item) {
            if (($item['id'] ?? '') === $id) {
                if (!empty($item['is_core'])) {
                    return false;
                }
                $found = true;
                continue;
            }
            $filtered[] = $item;
        }
        if ($found) {
            $this->persist($filtered);
        }
        return $found;
    }

    /**
     * Varsayılan kurulum önerilerini mevcut departman ID'leriyle yeniden oluşturur.
     */
    public function resetToDefaults(): array
    {
        $catalog = $this->buildInitialCatalog();
        $this->persist($catalog);
        return $catalog;
    }

    /**
     * Bir belgeye hangi aktif ISO standartlarının uygulanacağını %100 dinamik olarak çözer.
     *
     * Eşleşme kaynakları (tamamen ID/kod bazlı — departman adı hardcode YOK):
     * 1. applies_globally = true
     * 2. department_ids içinde document.related_department_id
     * 3. folder_ids (alt klasörler dahil miras!) içinde document.folder_id
     * 4. document_type_ids içinde document.document_type_id
     * 5. privacy_levels içinde document.privacy_level
     * 6. Belgeye manuel eklenenler: document.metadata.iso_standards
     * (Belgeden manuel hariç tutulan non-core standartlar: document.metadata.iso_standards_excluded)
     *
     * @return array<int, array<string, mixed>>
     */
    public function resolveApplicableStandards(Document $document): array
    {
        $document->loadMissing(['relatedDepartment', 'folder', 'documentType']);

        $meta = is_array($document->metadata) ? $document->metadata : [];
        $manualAdded = array_values(array_filter(array_map('strval', (array) ($meta['iso_standards'] ?? []))));
        $manualExcluded = array_values(array_filter(array_map('strval', (array) ($meta['iso_standards_excluded'] ?? []))));

        $docDeptId = $document->related_department_id ? (int) $document->related_department_id : null;
        $docFolderId = $document->folder_id ? (int) $document->folder_id : null;
        $docTypeId = $document->document_type_id ? (int) $document->document_type_id : null;
        $docPrivacy = (string) ($document->privacy_level ?? '');

        // Klasör miras kontrolü için belgenin klasör zincirini (kendisi + üst klasörleri) çıkar
        $ancestorFolderIds = [];
        if ($docFolderId !== null) {
            $ancestorFolderIds[] = $docFolderId;
            $cursor = $document->folder;
            $guard = 0;
            while ($cursor && $cursor->parent_id && $guard < 25) {
                $parentId = (int) $cursor->parent_id;
                $ancestorFolderIds[] = $parentId;
                $cursor = $cursor->parent;
                $guard++;
            }
        }

        $matched = [];

        foreach ($this->active() as $standard) {
            $stdId = (string) ($standard['id'] ?? '');
            $isCore = !empty($standard['is_core']);

            if (!$isCore && in_array($stdId, $manualExcluded, true)) {
                continue;
            }

            $reasons = [];

            if (!empty($standard['applies_globally']) || $isCore) {
                $reasons[] = $isCore ? 'Çekirdek Doküman Yönetimi (Tüm Belgeler)' : 'Global Kapsam (Tüm Belgeler)';
            }

            $deptIds = array_map('intval', (array) ($standard['department_ids'] ?? []));
            if ($docDeptId !== null && in_array($docDeptId, $deptIds, true)) {
                $reasons[] = 'Departman: ' . ($document->relatedDepartment?->name ?? ('#' . $docDeptId));
            }

            $folderIds = array_map('intval', (array) ($standard['folder_ids'] ?? []));
            if (!empty($folderIds) && !empty(array_intersect($ancestorFolderIds, $folderIds))) {
                $reasons[] = 'Klasör Kapsamı: ' . ($document->folder?->name ?? ('#' . $docFolderId));
            }

            $typeIds = array_map('intval', (array) ($standard['document_type_ids'] ?? []));
            if ($docTypeId !== null && in_array($docTypeId, $typeIds, true)) {
                $reasons[] = 'Belge Türü: ' . ($document->documentType?->name ?? ('#' . $docTypeId));
            }

            $privacyLevels = array_map('strval', (array) ($standard['privacy_levels'] ?? []));
            if ($docPrivacy !== '' && in_array($docPrivacy, $privacyLevels, true)) {
                $reasons[] = 'Gizlilik Sınıfı: ' . $document->privacy_level_text;
            }

            if (in_array($stdId, $manualAdded, true)) {
                $reasons[] = 'Belgeye Özel Manuel Eklendi';
            }

            if (!empty($reasons)) {
                $standard['match_reasons'] = $reasons;
                $matched[] = $standard;
            }
        }

        return $matched;
    }

    /**
     * Bir ek ISO standardının tüm atomik kurallarını değerlendirir.
     *
     * @param array<string, mixed> $standard
     * @param array<string, mixed> $context  Paylaşılan dosya/metin/ilişki önbelleği
     * @return array<string, mixed>
     */
    public function evaluateStandard(array $standard, Document $document, array $context = []): array
    {
        $checks = [];
        $passed = 0;
        $warnings = 0;
        $failed = 0;

        foreach ((array) ($standard['rules'] ?? []) as $rule) {
            $result = $this->evaluateRule($rule, $document, $context);
            $checks[] = $result;

            if ($result['status'] === 'pass' || $result['status'] === 'info') {
                $passed++;
            } elseif ($result['status'] === 'warn') {
                $warnings++;
            } else {
                $failed++;
            }
        }

        $total = count($checks);
        $score = $total > 0 ? (int) round(($passed / $total) * 100) : 100;

        return [
            'id'            => (string) ($standard['id'] ?? ''),
            'code'          => (string) ($standard['code'] ?? ''),
            'name'          => (string) ($standard['name'] ?? ''),
            'description'   => (string) ($standard['description'] ?? ''),
            'badge_color'   => (string) ($standard['badge_color'] ?? '#1d4ed8'),
            'is_core'       => !empty($standard['is_core']),
            'match_reasons' => (array) ($standard['match_reasons'] ?? []),
            'score'         => $score,
            'passed_count'  => $passed,
            'warning_count' => $warnings,
            'failed_count'  => $failed,
            'total_count'   => $total,
            'checks'        => $checks,
        ];
    }

    /**
     * Tek bir atomik parametreli kuralı değerlendirir.
     *
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $context
     * @return array{key:string, clause:string, label:string, status:string, detail:string}
     */
    public function evaluateRule(array $rule, Document $document, array $context = []): array
    {
        $type = (string) ($rule['type'] ?? '');
        $clause = (string) ($rule['clause'] ?? 'Genel');
        $label = (string) ($rule['label'] ?? $type);
        $severity = ($rule['severity'] ?? 'warn') === 'fail' ? 'fail' : 'warn';
        $params = is_array($rule['params'] ?? null) ? $rule['params'] : [];

        $actionMap = [
            'approval_completed'       => ['type' => 'tab',   'target' => 'tab-approvals',       'label' => 'İş Akışı / Onaya Git'],
            'review_period_max_months' => ['type' => 'edit',  'target' => 'review_at',           'label' => 'Gözden Geçirme Tarihini Gir'],
            'expiry_date_required'     => ['type' => 'edit',  'target' => 'expire_at',           'label' => 'Geçerlilik Tarihini Gir'],
            'retention_min_years'      => ['type' => 'edit',  'target' => 'retention',           'label' => 'Saklama Süresini Düzenle'],
            'privacy_min_level'        => ['type' => 'edit',  'target' => 'privacy_level',       'label' => 'Gizlilik Sınıfını Düzenle'],
            'external_share_protected' => ['type' => 'tab',   'target' => 'tab-external-shares', 'label' => 'Dış Paylaşımları Kontrol Et'],
            'related_document_required'=> ['type' => 'tab',   'target' => 'tab-relations',       'label' => 'İlişkili Doküman Ekle'],
            'change_notes_required'    => ['type' => 'tab',   'target' => 'tab-versions',        'label' => 'Revizyon Notunu Güncelle'],
            'notification_sent'        => ['type' => 'modal', 'target' => 'shareExternalModal',  'label' => 'Bilgilendirme Gönder'],
            'external_source_required' => ['type' => 'edit',  'target' => 'iso_origin',          'label' => 'Doküman Kaynağını Düzenle'],
            'allowed_formats'          => ['type' => 'tab',   'target' => 'tab-versions',        'label' => 'Yeni Sürüm Yükle'],
            'content_keywords'         => ['type' => 'tab',   'target' => 'tab-versions',        'label' => 'Revizyon / İçeriğe Git'],
        ];

        $make = static function (string $status, string $detail) use ($rule, $type, $clause, $label, $actionMap): array {
            $item = [
                'key'    => (string) ($rule['id'] ?? $type),
                'clause' => $clause,
                'label'  => $label,
                'status' => $status,
                'detail' => $detail,
            ];
            if (in_array($status, ['warn', 'fail'], true) && isset($actionMap[$type])) {
                $item['action'] = $actionMap[$type];
            }
            return $item;
        };

        $currentVer = $document->currentVersion;
        $meta = is_array($document->metadata) ? $document->metadata : [];

        switch ($type) {
            case 'approval_completed':
                $requireSegregation = !empty($params['require_segregation']);
                $approvedRecords = $document->approvals->where('status', 'approved');
                $isApproved = $approvedRecords->isNotEmpty() || in_array($document->status, ['approved', 'published'], true);

                if (!$isApproved) {
                    return $make($severity, 'Belgenin onay akışı henüz tamamlanmamış (mevcut durum: ' . $document->status_text . ').');
                }

                if ($requireSegregation && $currentVer && $currentVer->created_by) {
                    $creatorId = (int) $currentVer->created_by;
                    $hasIndependentApprover = $approvedRecords->contains(fn ($a) => (int) $a->user_id !== $creatorId);
                    if ($approvedRecords->isEmpty()) {
                        return $make($severity, 'Belge yürürlükte görünse de bağımsız bir onaylayıcı kaydı (iş akışı onayı) bulunamadı.');
                    }
                    if (!$hasIndependentApprover) {
                        return $make($severity, 'Hazırlayan ile onaylayan aynı kişi görünüyor; bağımsız ikinci göz onayı (görev ayrılığı) önerilir.');
                    }
                    return $make('pass', 'Bağımsız onaylayıcı tarafından doğrulanmış onay zinciri mevcut.');
                }

                return $make('pass', 'Onay ve yürürlük statüsü doğrulanmıştır (' . $document->status_text . ').');

            case 'review_period_max_months':
                $maxMonths = max(1, (int) ($params['max_months'] ?? 12));
                if (!$document->review_at) {
                    return $make($severity, "Gözden geçirme tarihi (review_at) tanımlanmamış; en fazla {$maxMonths} aylık periyot belirlenmelidir.");
                }
                $reviewDate = Carbon::parse($document->review_at)->startOfDay();
                if ($reviewDate->isPast() && in_array($document->status, ['published', 'approved'], true)) {
                    return $make('fail', 'Gözden geçirme tarihi (' . $reviewDate->format('d.m.Y') . ') geçmiş! Belge ivedilikle gözden geçirilmelidir.');
                }
                $baseDate = ($currentVer?->created_at ?? $document->created_at ?? now())->copy()->startOfDay();
                $diffMonths = $baseDate->diffInMonths($reviewDate, false);
                if ($diffMonths > $maxMonths + 1) {
                    return $make($severity, 'Gözden geçirme tarihi (' . $reviewDate->format('d.m.Y') . ") önerilen {$maxMonths} aylık üst sınırı aşıyor.");
                }
                return $make('pass', 'Gözden geçirme tarihi (' . $reviewDate->format('d.m.Y') . ") {$maxMonths} aylık standart sınırına uygundur.");

            case 'expiry_date_required':
                if (!$document->expire_at) {
                    return $make($severity, 'Geçerlilik bitiş tarihi (expire_at) belirtilmemiş; süreli belgelerde zorunludur.');
                }
                $exp = Carbon::parse($document->expire_at)->startOfDay();
                if ($exp->isPast()) {
                    return $make('fail', 'Belgenin geçerlilik süresi ' . $exp->format('d.m.Y') . ' tarihinde dolmuştur!');
                }
                return $make('pass', 'Geçerlilik bitiş tarihi aktif ve günceldir (' . $exp->format('d.m.Y') . ').');

            case 'retention_min_years':
                $minYears = max(1, (int) ($params['min_years'] ?? 5));
                $deptY = (int) ($document->department_retention_years ?? 0);
                $archY = (int) ($document->archive_retention_years ?? 0);
                $totalY = $deptY + $archY;
                if ($totalY < $minYears) {
                    return $make($severity, "Toplam saklama süresi ({$totalY} yıl) bu standardın gerektirdiği minimum {$minYears} yıl sınırının altındadır.");
                }
                return $make('pass', "Saklama süresi ({$deptY} yıl bölüm + {$archY} yıl arşiv = {$totalY} yıl) minimum {$minYears} yıl şartını karşılıyor.");

            case 'privacy_min_level':
                $allowedRaw = (string) ($params['allowed_levels'] ?? 'confidential,strictly_confidential');
                $allowed = array_values(array_filter(array_map('trim', explode(',', $allowedRaw))));
                $currentPrivacy = (string) ($document->privacy_level ?? 'public');
                if (in_array($currentPrivacy, $allowed, true)) {
                    return $make('pass', 'Gizlilik sınıfı (' . $document->privacy_level_text . ') bu standardın erişim koruma politikasına uygundur.');
                }
                return $make($severity, 'Belge "' . $document->privacy_level_text . '" seviyesinde; bu standart için daha kısıtlı gizlilik sınıfı (' . implode(', ', $allowed) . ') önerilir.');

            case 'external_share_protected':
                $shares = $context['external_shares'] ?? $document->externalShares()
                    ->whereNull('revoked_at')
                    ->get()
                    ->filter(static fn ($s) => method_exists($s, 'isActive') ? $s->isActive() : true);
                if ($shares->isEmpty()) {
                    return $make('pass', 'Belgeye ait açık dış paylaşım bağlantısı bulunmuyor (bilgi sızıntısı riski düşük).');
                }
                $unprotected = $shares->filter(static fn ($s) => empty($s->access_pin) || empty($s->expires_at));
                if ($unprotected->isNotEmpty()) {
                    return $make($severity, $unprotected->count() . ' adet aktif dış paylaşım bağlantısında PIN veya son kullanma tarihi eksik.');
                }
                return $make('pass', 'Tüm aktif dış paylaşım bağlantıları (' . $shares->count() . ' adet) PIN ve son kullanma tarihi ile korunmaktadır.');

            case 'related_document_required':
                $minCount = max(1, (int) ($params['min_count'] ?? 1));
                $relCount = (int) ($context['relations_count'] ?? ($document->outgoingRelations()->count() + $document->incomingRelations()->count()));
                if ($relCount >= $minCount) {
                    return $make('pass', "{$relCount} adet ilişkili doküman/kayıt bağı kurularak süreç izlenebilirliği sağlanmış.");
                }
                return $make($severity, "İlişkili doküman bağı bulunamadı (en az {$minCount} üst/alt prosedür, form, talimat veya risk belgesi bağlanması önerilir).");

            case 'change_notes_required':
                $notes = trim((string) ($currentVer?->change_notes ?? ''));
                if (mb_strlen($notes) >= 5) {
                    return $make('pass', 'Aktif sürümde revizyon/değişiklik gerekçesi kayıt altına alınmıştır.');
                }
                return $make($severity, 'Aktif sürümün değişiklik notu (change_notes) boş veya yetersiz; denetim izi için değişiklik gerekçesi eklenmelidir.');

            case 'notification_sent':
                $readCount = (int) ($context['read_logs_count'] ?? DocumentReadLog::where('document_id', $document->id)->count());
                $notifiedCount = (int) ($context['notification_logs_count'] ?? AuditLog::where('auditable_type', Document::class)
                    ->where('auditable_id', $document->id)
                    ->whereIn('event', ['notified', 'document_notified', 'manual_notification'])
                    ->count());
                if ($readCount > 0 || $notifiedCount > 0) {
                    return $make('pass', "İlgili personele bilgilendirme/okundu izleme kaydı mevcut ({$readCount} okundu / {$notifiedCount} duyuru).");
                }
                return $make($severity, 'Belge için henüz bilgilendirme duyurusu veya okundu onayı kaydı görünmüyor; ilgili personele bildirilmesi önerilir.');

            case 'external_source_required':
                $origin = (string) ($meta['iso_origin'] ?? 'internal');
                $extSource = trim((string) ($meta['iso_external_source'] ?? ''));
                $mustBeExternal = !empty($params['must_be_external']);
                if ($origin === 'external') {
                    if ($extSource !== '') {
                        return $make('pass', "Dış kaynaklı standart/mevzuat referansı kayıtlıdır: {$extSource}");
                    }
                    return $make($severity, 'Belge dış kaynaklı işaretli ancak kaynak kurum/standart adı belirtilmemiş.');
                }
                if ($mustBeExternal) {
                    return $make($severity, 'Bu standart kapsamında dış kaynak/mevzuat referansı girilmesi beklenmektedir.');
                }
                return $make('info', 'İç kaynaklı doküman olarak tanımlı (dış standart referansı gerekirse düzenlemeden eklenebilir).');

            case 'allowed_formats':
                $ext = strtolower((string) ($context['extension'] ?? pathinfo((string) ($currentVer?->file_path ?? ''), PATHINFO_EXTENSION)));
                $allowedExts = array_values(array_filter(array_map(
                    static fn ($e) => ltrim(strtolower(trim($e)), '.'),
                    explode(',', (string) ($params['extensions'] ?? 'pdf,docx,xlsx'))
                )));
                if ($ext !== '' && in_array($ext, $allowedExts, true)) {
                    return $make('pass', 'Dosya formatı (' . strtoupper($ext) . ') bu standart için onaylı format listesindedir.');
                }
                return $make($severity, 'Dosya formatı (' . strtoupper($ext ?: 'BİLİNMİYOR') . ') beklenen listede değil (' . strtoupper(implode(', ', $allowedExts)) . ').');

            case 'content_keywords':
                $keywords = array_values(array_filter(array_map('trim', explode(',', (string) ($params['keywords'] ?? '')))));
                $minMatches = max(1, (int) ($params['min_matches'] ?? 1));
                if (empty($keywords)) {
                    return $make('info', 'Anahtar kelime listesi tanımlanmamış.');
                }
                $haystack = mb_strtolower(
                    ($document->title ?? '') . ' '
                    . ($document->validity_description ?? '') . ' '
                    . ($currentVer?->change_notes ?? '') . ' '
                    . (string) ($context['extracted_text'] ?? '')
                );
                $matchedWords = [];
                foreach ($keywords as $kw) {
                    if ($kw !== '' && mb_strpos($haystack, mb_strtolower($kw)) !== false) {
                        $matchedWords[] = $kw;
                    }
                }
                if (count($matchedWords) >= $minMatches) {
                    return $make('pass', 'İçerikte beklenen denetim terimleri doğrulandı: ' . implode(', ', array_slice($matchedWords, 0, 5)) . '.');
                }
                return $make($severity, 'Belge metninde bu standarda ait beklenen terimler (' . implode(', ', array_slice($keywords, 0, 6)) . ') yeterince bulunamadı.');

            default:
                return $make('info', 'Tanımsız kural tipi: ' . $type);
        }
    }

    /**
     * İlk kurulumda mevcut veritabanındaki departman ID'lerini dinamik olarak bulup
     * önerilen başlangıç ISO kataloğunu oluşturur. (Runtime'da ASLA çağrılmaz.)
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildInitialCatalog(): array
    {
        $departments = Department::all(['id', 'name']);

        $findDeptIds = static function (array $needles) use ($departments): array {
            $ids = [];
            foreach ($departments as $dept) {
                $upper = mb_strtoupper((string) $dept->name, 'UTF-8');
                foreach ($needles as $needle) {
                    if (mb_strpos($upper, mb_strtoupper($needle, 'UTF-8')) !== false) {
                        $ids[] = (int) $dept->id;
                        break;
                    }
                }
            }
            return array_values(array_unique($ids));
        };

        return [
            [
                'id'                => 'iso_10013',
                'code'              => 'ISO 10013:2021',
                'name'              => 'Kalite Yönetim Sistemi — Dokümante Edilmiş Bilgi',
                'description'       => 'Tüm ISO yönetim sistemlerinin ortak doküman yönetimi (Md. 7.5) çekirdek standardıdır. Sistemdeki tüm belgelerde zorunlu olarak çalışır.',
                'badge_color'       => '#1d4ed8',
                'is_core'           => true,
                'is_active'         => true,
                'applies_globally'  => true,
                'department_ids'    => [],
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => [],
                'rules'             => [], // Çekirdek 8 üst-veri + 4 dosya kontrolü Iso10013ComplianceService tarafından çalıştırılır
            ],
            [
                'id'                => 'iso_9001',
                'code'              => 'ISO 9001:2015',
                'name'              => 'Kalite Yönetim Sistemi (KYS)',
                'description'       => 'Kalite, OPEX, planlama ve satın alma süreçlerindeki dokümanların onay, izlenebilirlik ve revizyon kontrolü.',
                'badge_color'       => '#0f766e',
                'is_core'           => false,
                'is_active'         => true,
                'applies_globally'  => false,
                'department_ids'    => $findDeptIds(['KALİTE', 'OPEX', 'PLANLAMA', 'SATIN ALMA']),
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => [],
                'rules'             => [
                    [
                        'id'       => 'qms_approval',
                        'clause'   => 'Md. 7.5.2',
                        'label'    => 'Bağımsız Onay ve Yürürlük Kontrolü',
                        'type'     => 'approval_completed',
                        'severity' => 'fail',
                        'params'   => ['require_segregation' => true],
                    ],
                    [
                        'id'       => 'qms_review',
                        'clause'   => 'Md. 7.5.2',
                        'label'    => 'Yıllık Kalite Gözden Geçirme',
                        'type'     => 'review_period_max_months',
                        'severity' => 'warn',
                        'params'   => ['max_months' => 12],
                    ],
                    [
                        'id'       => 'qms_relations',
                        'clause'   => 'Md. 4.4 / 7.5',
                        'label'    => 'Süreç / Üst-Alt Doküman İlişkisi',
                        'type'     => 'related_document_required',
                        'severity' => 'warn',
                        'params'   => ['min_count' => 1],
                    ],
                    [
                        'id'       => 'qms_change_notes',
                        'clause'   => 'Md. 7.5.3.2',
                        'label'    => 'Revizyon Değişiklik Gerekçesi',
                        'type'     => 'change_notes_required',
                        'severity' => 'warn',
                        'params'   => [],
                    ],
                ],
            ],
            [
                'id'                => 'iso_27001',
                'code'              => 'ISO/IEC 27001:2022',
                'name'              => 'Bilgi Güvenliği Yönetim Sistemi (BGYS)',
                'description'       => 'Bilgi sistemleri, dijital dönüşüm, hukuk, İK, finans ve tüm gizli/çok gizli belgelerde erişim, paylaşım ve saklama güvenliği kontrolü.',
                'badge_color'       => '#7c3aed',
                'is_core'           => false,
                'is_active'         => true,
                'applies_globally'  => false,
                'department_ids'    => $findDeptIds(['BİLGİ SİSTEMLERİ', 'DİJİTAL DÖNÜŞÜM', 'HUKUK', 'İNSAN KAYNAKLARI', 'FİNANS', 'İÇ DENETİM']),
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => ['confidential', 'strictly_confidential'],
                'rules'             => [
                    [
                        'id'       => 'isms_privacy',
                        'clause'   => 'Ek-A 5.12',
                        'label'    => 'Bilgi Gizlilik Sınıflandırması',
                        'type'     => 'privacy_min_level',
                        'severity' => 'fail',
                        'params'   => ['allowed_levels' => 'confidential,strictly_confidential'],
                    ],
                    [
                        'id'       => 'isms_ext_share',
                        'clause'   => 'Ek-A 5.14',
                        'label'    => 'Dış Paylaşım PIN ve Süre Koruması',
                        'type'     => 'external_share_protected',
                        'severity' => 'fail',
                        'params'   => [],
                    ],
                    [
                        'id'       => 'isms_retention',
                        'clause'   => 'Ek-A 5.33',
                        'label'    => 'Kayıt Koruma ve Saklama Süresi (≥ 3 Yıl)',
                        'type'     => 'retention_min_years',
                        'severity' => 'warn',
                        'params'   => ['min_years' => 3],
                    ],
                    [
                        'id'       => 'isms_review',
                        'clause'   => 'Md. 7.5 / 9.1',
                        'label'    => 'Yıllık Bilgi Güvenliği Gözden Geçirmesi',
                        'type'     => 'review_period_max_months',
                        'severity' => 'warn',
                        'params'   => ['max_months' => 12],
                    ],
                ],
            ],
            [
                'id'                => 'iso_12100_design',
                'code'              => 'ISO 12100 / ISO 7200',
                'name'              => 'Makine Güvenliği, Kalıp ve Teknik Tasarım (Md. 8.3)',
                'description'       => 'Kalıp, makine bakım, mekanik/elektrik/otomasyon ve proje tasarımlarında bağımsız doğrulama, revizyon takibi ve teknik içerik kontrolü.',
                'badge_color'       => '#b45309',
                'is_core'           => false,
                'is_active'         => true,
                'applies_globally'  => false,
                'department_ids'    => $findDeptIds(['KALIP', 'MAKİNE', 'MEKANİK', 'ELEKTRİK BAKIM', 'OTOMASYON', 'PROJE VE İŞ GELİŞTİRME']),
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => [],
                'rules'             => [
                    [
                        'id'       => 'eng_segregation',
                        'clause'   => 'ISO 9001 Md. 8.3.4',
                        'label'    => 'Tasarım Doğrulama ve Bağımsız Onay',
                        'type'     => 'approval_completed',
                        'severity' => 'fail',
                        'params'   => ['require_segregation' => true],
                    ],
                    [
                        'id'       => 'eng_change_notes',
                        'clause'   => 'ISO 9001 Md. 8.3.6',
                        'label'    => 'Tasarım / Revizyon Değişiklik Kaydı',
                        'type'     => 'change_notes_required',
                        'severity' => 'fail',
                        'params'   => [],
                    ],
                    [
                        'id'       => 'eng_format',
                        'clause'   => 'ISO 7200 / 11442',
                        'label'    => 'Teknik Doküman / Çizim Formatı',
                        'type'     => 'allowed_formats',
                        'severity' => 'warn',
                        'params'   => ['extensions' => 'pdf,dxf,dwg,step,stp,igs,docx,xlsx'],
                    ],
                    [
                        'id'       => 'eng_keywords',
                        'clause'   => 'ISO 12100 / 7200',
                        'label'    => 'Teknik Antet / Güvenlik Terimleri',
                        'type'     => 'content_keywords',
                        'severity' => 'warn',
                        'params'   => ['keywords' => 'ölçek,malzeme,tolerans,revizyon,risk,güvenlik,bakım,kalıp,makine', 'min_matches' => 1],
                    ],
                ],
            ],
            [
                'id'                => 'iso_45001',
                'code'              => 'ISO 45001:2018',
                'name'              => 'İş Sağlığı ve Güvenliği Yönetim Sistemi (İSG)',
                'description'       => 'İSG, yangın güvenliği, risk analizleri, acil durum planları ve MSDS/GBF dokümanlarının geçerlilik ve saha bilgilendirme kontrolü.',
                'badge_color'       => '#dc2626',
                'is_core'           => false,
                'is_active'         => true,
                'applies_globally'  => false,
                'department_ids'    => $findDeptIds(['İŞ VE YANGIN GÜVENLİĞİ']),
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => [],
                'rules'             => [
                    [
                        'id'       => 'ohs_expiry',
                        'clause'   => 'Md. 6.1.3',
                        'label'    => 'Yasal Geçerlilik / Bitiş Tarihi',
                        'type'     => 'expiry_date_required',
                        'severity' => 'fail',
                        'params'   => [],
                    ],
                    [
                        'id'       => 'ohs_review',
                        'clause'   => 'Md. 7.5.2',
                        'label'    => 'Yıllık İSG Gözden Geçirme',
                        'type'     => 'review_period_max_months',
                        'severity' => 'fail',
                        'params'   => ['max_months' => 12],
                    ],
                    [
                        'id'       => 'ohs_notify',
                        'clause'   => 'Md. 7.4',
                        'label'    => 'Çalışan Bilgilendirme ve Okundu İzleme',
                        'type'     => 'notification_sent',
                        'severity' => 'warn',
                        'params'   => [],
                    ],
                    [
                        'id'       => 'ohs_retention',
                        'clause'   => 'Md. 7.5.3',
                        'label'    => 'İSG Kayıt Saklama Süresi (≥ 5 Yıl)',
                        'type'     => 'retention_min_years',
                        'severity' => 'warn',
                        'params'   => ['min_years' => 5],
                    ],
                ],
            ],
            [
                'id'                => 'iso_14001',
                'code'              => 'ISO 14001:2015',
                'name'              => 'Çevre ve Sürdürülebilirlik Yönetim Sistemi',
                'description'       => 'Çevre izinleri, atık/geri kazanım süreçleri ve sürdürülebilirlik dokümanlarının mevzuat ve saklama kontrolü.',
                'badge_color'       => '#15803d',
                'is_core'           => false,
                'is_active'         => true,
                'applies_globally'  => false,
                'department_ids'    => $findDeptIds(['SÜRDÜRÜLEBİLİRLİK', 'GERİ KAZANIM', 'RESİN İŞLETME']),
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => [],
                'rules'             => [
                    [
                        'id'       => 'ems_expiry',
                        'clause'   => 'Md. 6.1.3',
                        'label'    => 'Çevre İzin / Belge Geçerlilik Süresi',
                        'type'     => 'expiry_date_required',
                        'severity' => 'warn',
                        'params'   => [],
                    ],
                    [
                        'id'       => 'ems_review',
                        'clause'   => 'Md. 7.5.2',
                        'label'    => 'Periyodik Çevre Gözden Geçirme (≤ 12 Ay)',
                        'type'     => 'review_period_max_months',
                        'severity' => 'warn',
                        'params'   => ['max_months' => 12],
                    ],
                    [
                        'id'       => 'ems_retention',
                        'clause'   => 'Md. 7.5.3',
                        'label'    => 'Çevre Kaydı Saklama Süresi (≥ 5 Yıl)',
                        'type'     => 'retention_min_years',
                        'severity' => 'warn',
                        'params'   => ['min_years' => 5],
                    ],
                ],
            ],
            [
                'id'                => 'iso_22000',
                'code'              => 'ISO 22000 / FSSC 22000',
                'name'              => 'Gıda Temaslı Ambalaj Güvenliği',
                'description'       => 'Preform, kapak, levha, paketleme ve yemekhane süreçlerinde gıda güvenliği, hijyen ve izlenebilirlik doküman kontrolü.',
                'badge_color'       => '#0369a1',
                'is_core'           => false,
                'is_active'         => true,
                'applies_globally'  => false,
                'department_ids'    => $findDeptIds(['PREFORM', 'KAPAK', 'LEVHA', 'CİPS PAKETLEME', 'KOPET', 'YEMEKHANE', 'MALZEME KABUL']),
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => [],
                'rules'             => [
                    [
                        'id'       => 'fsms_approval',
                        'clause'   => 'Md. 7.5.2',
                        'label'    => 'Gıda Güvenliği Onay ve Yürürlük Kontrolü',
                        'type'     => 'approval_completed',
                        'severity' => 'fail',
                        'params'   => ['require_segregation' => false],
                    ],
                    [
                        'id'       => 'fsms_review',
                        'clause'   => 'Md. 8.5 / 7.5',
                        'label'    => 'Yıllık HACCP / Hijyen Gözden Geçirmesi',
                        'type'     => 'review_period_max_months',
                        'severity' => 'fail',
                        'params'   => ['max_months' => 12],
                    ],
                    [
                        'id'       => 'fsms_ext_source',
                        'clause'   => 'Md. 7.5.3.2',
                        'label'    => 'Dış Analiz / Migrasyon Referans Takibi',
                        'type'     => 'external_source_required',
                        'severity' => 'warn',
                        'params'   => ['must_be_external' => false],
                    ],
                ],
            ],
            [
                'id'                => 'iso_17025',
                'code'              => 'ISO/IEC 17025',
                'name'              => 'Deney ve Kalibrasyon Laboratuvarı Yeterliliği',
                'description'       => 'Laboratuvar test metotları ve kalibrasyon sertifikalarında geçerlilik tarihi, standart referansı ve bağımsız onay kontrolü.',
                'badge_color'       => '#4338ca',
                'is_core'           => false,
                'is_active'         => true,
                'applies_globally'  => false,
                'department_ids'    => $findDeptIds(['LABORATUVAR']),
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => [],
                'rules'             => [
                    [
                        'id'       => 'lab_expiry',
                        'clause'   => 'Md. 6.4 / 7.8',
                        'label'    => 'Kalibrasyon / Sertifika Geçerlilik Bitiş Tarihi',
                        'type'     => 'expiry_date_required',
                        'severity' => 'fail',
                        'params'   => [],
                    ],
                    [
                        'id'       => 'lab_approval',
                        'clause'   => 'Md. 8.3',
                        'label'    => 'Laboratuvar Yetkilisi Bağımsız Onayı',
                        'type'     => 'approval_completed',
                        'severity' => 'fail',
                        'params'   => ['require_segregation' => true],
                    ],
                    [
                        'id'       => 'lab_retention',
                        'clause'   => 'Md. 8.4',
                        'label'    => 'Teknik Kayıt Saklama Süresi (≥ 5 Yıl)',
                        'type'     => 'retention_min_years',
                        'severity' => 'warn',
                        'params'   => ['min_years' => 5],
                    ],
                ],
            ],
            [
                'id'                => 'iso_50001',
                'code'              => 'ISO 50001:2018',
                'name'              => 'Enerji Yönetim Sistemi (EnYS)',
                'description'       => 'Enerji ve yardımcı işletmeler süreçlerindeki enerji performans, izleme ve tüketim dokümanlarının kontrolü.',
                'badge_color'       => '#ca8a04',
                'is_core'           => false,
                'is_active'         => true,
                'applies_globally'  => false,
                'department_ids'    => $findDeptIds(['ENERJİ', 'YARDIMCI İŞLETMELER']),
                'folder_ids'        => [],
                'document_type_ids' => [],
                'privacy_levels'    => [],
                'rules'             => [
                    [
                        'id'       => 'enms_review',
                        'clause'   => 'Md. 6.3 / 7.5',
                        'label'    => 'Yıllık Enerji Gözden Geçirmesi',
                        'type'     => 'review_period_max_months',
                        'severity' => 'warn',
                        'params'   => ['max_months' => 12],
                    ],
                    [
                        'id'       => 'enms_relations',
                        'clause'   => 'Md. 9.1',
                        'label'    => 'İlgili Ölçüm / Kalibrasyon Belgesi Bağı',
                        'type'     => 'related_document_required',
                        'severity' => 'warn',
                        'params'   => ['min_count' => 1],
                    ],
                ],
            ],
        ];
    }
}
