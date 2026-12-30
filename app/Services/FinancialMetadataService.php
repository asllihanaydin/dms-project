<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Dinamik doküman metadata (custom_fields) filtreleme, döviz bazlı finansal toplam
 * hesaplama ve Excel/CSV sütun çözümleme servisi.
 */
class FinancialMetadataService
{
    public const VIEW_PERMISSION = 'document.view_financial_summary';

    protected static bool $permissionEnsured = false;

    private const INTERNAL_META_KEYS = [
        'iso_origin',
        'iso_external_source',
        'iso_standards',
        'iso_standards_excluded',
    ];

    /**
     * `document.view_financial_summary` yetkisinin veritabanında mevcut olmasını garanti eder (0 Migration).
     * İlk oluşturulduğunda yalnızca Admin rolüne varsayılan atanır; Roller ve Yetkiler ekranından yönetilir.
     */
    public static function ensurePermissionExists(): void
    {
        if (self::$permissionEnsured) {
            return;
        }

        $existing = Permission::where('name', self::VIEW_PERMISSION)
            ->where('guard_name', 'web')
            ->first();

        if (!$existing) {
            $perm = Permission::create([
                'name'       => self::VIEW_PERMISSION,
                'guard_name' => 'web',
            ]);

            $adminRole = Role::where('name', 'Admin')->first();
            if ($adminRole) {
                $adminRole->givePermissionTo($perm);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        self::$permissionEnsured = true;
    }

    /**
     * Kullanıcının (veya aktif vekillerinin) döviz bazlı Finansal Özet kartını görme yetkisi var mı?
     */
    public static function userCanViewFinancialSummary(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        self::ensurePermissionExists();

        if ($user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin'])) {
            return true;
        }

        try {
            if ($user->hasPermissionTo(self::VIEW_PERMISSION)) {
                return true;
            }
        } catch (\Throwable) {
        }

        if (method_exists($user, 'getActiveDelegatorIds')) {
            $delegatorIds = $user->getActiveDelegatorIds();
            if (!empty($delegatorIds)) {
                $delegators = User::with('roles')->whereIn('id', $delegatorIds)->get();
                foreach ($delegators as $d) {
                    if ($d->id === 1 || $d->hasAnyRole(['Super Admin', 'Admin'])) {
                        return true;
                    }
                    try {
                        if ($d->hasPermissionTo(self::VIEW_PERMISSION)) {
                            return true;
                        }
                    } catch (\Throwable) {
                    }
                }
            }
        }

        return false;
    }

    /**
     * İstek içindeki meta[...], meta_min[...], meta_max[...] filtrelerini sorguya güvenle uygular.
     * MariaDB 10.4+ ve MySQL 5.7/8.0 ile %100 uyumludur.
     */
    public function applyMetadataFilters(Builder $query, Request $request): void
    {
        $metaFilters = $request->query('meta', []);
        if (is_array($metaFilters)) {
            $exactFieldKeys = [];
            if ($request->filled('document_type_id')) {
                $dt = DocumentType::find((int) $request->query('document_type_id'));
                if ($dt && is_array($dt->custom_fields)) {
                    foreach ($dt->custom_fields as $f) {
                        $fType = strtolower((string) ($f['type'] ?? 'text'));
                        if (in_array($fType, ['user', 'select'], true) && !empty($f['name'])) {
                            $exactFieldKeys[(string) $f['name']] = $fType;
                        }
                    }
                }
            }

            foreach ($metaFilters as $rawKey => $rawValue) {
                $key = $this->sanitizeKey((string) $rawKey);
                $val = trim((string) $rawValue);
                if ($key === null || $val === '') {
                    continue;
                }

                $jsonPath = '$."' . $key . '"';
                if (isset($exactFieldKeys[$key])) {
                    $query->whereRaw(
                        'JSON_VALID(metadata) AND LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?)))) = ?',
                        [$jsonPath, mb_strtolower($val, 'UTF-8')]
                    );
                } else {
                    $likeVal = '%' . mb_strtolower($val, 'UTF-8') . '%';
                    $query->whereRaw(
                        'JSON_VALID(metadata) AND LOWER(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?))) LIKE ?',
                        [$jsonPath, $likeVal]
                    );
                }
            }
        }

        $metaMin = $request->query('meta_min', []);
        if (is_array($metaMin)) {
            foreach ($metaMin as $rawKey => $rawValue) {
                $key = $this->sanitizeKey((string) $rawKey);
                $num = $this->parseNumericAmount($rawValue);
                if ($key === null || $num === null) {
                    continue;
                }

                $jsonPath = '$."' . $key . '"';
                [$clauseSql, $bindings] = $this->buildSafeSqlNumericClause($jsonPath, '>=', $num);
                $query->whereRaw($clauseSql, $bindings);
            }
        }

        $metaMax = $request->query('meta_max', []);
        if (is_array($metaMax)) {
            foreach ($metaMax as $rawKey => $rawValue) {
                $key = $this->sanitizeKey((string) $rawKey);
                $num = $this->parseNumericAmount($rawValue);
                if ($key === null || $num === null) {
                    continue;
                }

                $jsonPath = '$."' . $key . '"';
                [$clauseSql, $bindings] = $this->buildSafeSqlNumericClause($jsonPath, '<=', $num);
                $query->whereRaw($clauseSql, $bindings);
            }
        }
    }

    /**
     * Aktif filtrelere uyan belgelerdeki tutar ve döviz alanlarını analiz ederek
     * döviz bazlı toplam özet kartı verisi üretir.
     *
     * @return array<string, mixed>
     */
    public function computeFinancialSummary(Builder $filteredQuery): array
    {
        $rows = (clone $filteredQuery)
            ->reorder()
            ->with(['documentType:id,name,custom_fields'])
            ->select(['id', 'document_type_id', 'contract_amount', 'metadata'])
            ->limit(5000)
            ->get();

        $totalsByCurrency = [];
        $docsWithAmount = 0;
        $detectedLabel = null;

        foreach ($rows as $doc) {
            $extracted = $this->extractAmountAndCurrency($doc);
            if ($extracted === null) {
                continue;
            }

            $docsWithAmount++;
            $currency = $extracted['currency'];
            if ($detectedLabel === null && !empty($extracted['label'])) {
                $detectedLabel = $extracted['label'];
            }

            if (!isset($totalsByCurrency[$currency])) {
                $totalsByCurrency[$currency] = [
                    'currency' => $currency,
                    'amount' => 0.0,
                    'count' => 0,
                ];
            }

            $totalsByCurrency[$currency]['amount'] += $extracted['amount'];
            $totalsByCurrency[$currency]['count']++;
        }

        // Dövizleri finansal önceliğe göre sırala (EUR, USD, TRY, GBP, diğerleri)
        $priority = ['EUR' => 1, 'USD' => 2, 'TRY' => 3, 'GBP' => 4, 'CHF' => 5];
        uksort($totalsByCurrency, static function (string $a, string $b) use ($priority): int {
            $pa = $priority[$a] ?? 99;
            $pb = $priority[$b] ?? 99;
            return $pa !== $pb ? ($pa <=> $pb) : strcmp($a, $b);
        });

        return [
            'total_matched_docs' => $rows->count(),
            'docs_with_amount' => $docsWithAmount,
            'totals_by_currency' => array_values($totalsByCurrency),
            'amount_label' => $detectedLabel ?: 'Toplam Tutar',
            'truncated' => $rows->count() >= 5000,
        ];
    }

    /**
     * CSV dışa aktarım için dinamik özel alan (metadata) sütun haritasını döndürür:
     * ['alan_anahtari' => 'Görünen Türkçe Etiket']
     *
     * @return array<string, string>
     */
    public function collectExportMetadataColumns(Builder $filteredQuery, ?int $documentTypeId = null): array
    {
        $columns = [];

        if ($documentTypeId) {
            $docType = DocumentType::find($documentTypeId);
            if ($docType && is_array($docType->custom_fields)) {
                foreach ($docType->custom_fields as $field) {
                    $key = $this->sanitizeKey((string) ($field['name'] ?? ''));
                    if ($key !== null) {
                        $columns[$key] = trim((string) ($field['label'] ?? $key));
                    }
                }
            }
            return $columns;
        }

        // Tüm belge tipleri aktarılıyorsa eşleşen belgelerin özel alanlarının birleşimini çıkar (maks. 30 sütun)
        $labelLookup = [];
        $types = DocumentType::whereNotNull('custom_fields')->get(['id', 'custom_fields']);
        foreach ($types as $t) {
            if (!is_array($t->custom_fields)) {
                continue;
            }
            foreach ($t->custom_fields as $f) {
                $k = $this->sanitizeKey((string) ($f['name'] ?? ''));
                if ($k !== null && !isset($labelLookup[$k])) {
                    $labelLookup[$k] = trim((string) ($f['label'] ?? $k));
                }
            }
        }

        $sampleDocs = (clone $filteredQuery)
            ->reorder()
            ->whereNotNull('metadata')
            ->select(['id', 'metadata'])
            ->limit(2000)
            ->get();

        foreach ($sampleDocs as $doc) {
            if (!is_array($doc->metadata)) {
                continue;
            }
            foreach ($doc->metadata as $rawKey => $val) {
                $key = $this->sanitizeKey((string) $rawKey);
                if ($key === null || in_array($key, self::INTERNAL_META_KEYS, true)) {
                    continue;
                }
                if ($val === null || $val === '' || (is_array($val) && empty($val))) {
                    continue;
                }
                if (!isset($columns[$key])) {
                    $columns[$key] = $labelLookup[$key] ?? ucfirst(str_replace('_', ' ', $key));
                    if (count($columns) >= 30) {
                        break 2;
                    }
                }
            }
        }

        return $columns;
    }

    /**
     * Bir belgenin metadata veya contract_amount alanından tutar ve döviz bilgisini çıkarır.
     *
     * @return array{amount: float, currency: string, label: string}|null
     */
    public function extractAmountAndCurrency(Document $doc): ?array
    {
        $metadata = is_array($doc->metadata) ? $doc->metadata : [];
        $customFields = is_array($doc->documentType?->custom_fields) ? $doc->documentType->custom_fields : [];

        $labelMap = [];
        $typeMap = [];
        foreach ($customFields as $f) {
            $k = (string) ($f['name'] ?? '');
            if ($k !== '') {
                $labelMap[$k] = (string) ($f['label'] ?? $k);
                $typeMap[$k] = strtolower((string) ($f['type'] ?? 'text'));
            }
        }

        // 1. Önce döviz / para birimi alanını tespit et
        $detectedCurrency = null;
        foreach ($metadata as $k => $v) {
            if (is_array($v) || trim((string) $v) === '') {
                continue;
            }
            $haystack = $this->normalizeAsciiLower((string) $k . ' ' . ($labelMap[$k] ?? ''));
            if (preg_match('/(doviz|para_birimi|para birimi|currency|kur_cinsi|kur cinsi)/', $haystack)) {
                $detectedCurrency = $this->normalizeCurrency((string) $v);
                if ($detectedCurrency !== null) {
                    break;
                }
            }
        }

        // 2. Tutar / bedel / limit alanını bul
        $amountVal = null;
        $amountRawStr = '';
        $amountLabel = null;

        foreach ($metadata as $k => $v) {
            if (is_array($v) || trim((string) $v) === '') {
                continue;
            }
            if (in_array((string) $k, self::INTERNAL_META_KEYS, true)) {
                continue;
            }

            $haystack = $this->normalizeAsciiLower((string) $k . ' ' . ($labelMap[$k] ?? ''));
            if (preg_match('/(oran|faiz|yuzde|vade|gun|yil|sure|adet|numara|\bno\b|tarih|date|komisyon_orani)/', $haystack)) {
                continue;
            }

            $isAmountKey = (bool) preg_match('/(tutar|amount|bedel|limit|meblag|fiyat|toplam|bakiye|anapara|kredi_tutari|teminat_tutari)/', $haystack);
            if ($isAmountKey) {
                $parsed = $this->parseNumericAmount($v);
                if ($parsed !== null) {
                    $amountVal = $parsed;
                    $amountRawStr = (string) $v;
                    $amountLabel = $labelMap[$k] ?? ucfirst(str_replace('_', ' ', (string) $k));
                    break;
                }
            }
        }

        // 3. Metadata'da bulunamazsa contract_amount kolonuna bak
        if ($amountVal === null && $doc->contract_amount !== null && $doc->contract_amount !== '') {
            $parsed = $this->parseNumericAmount($doc->contract_amount);
            if ($parsed !== null) {
                $amountVal = $parsed;
                $amountRawStr = (string) $doc->contract_amount;
                $amountLabel = 'Sözleşme Tutarı';
            }
        }

        if ($amountVal === null) {
            return null;
        }

        // Döviz alanı ayrı girilmemişse tutar metninin içinden (€, $, TL vb.) yakalamayı dene
        if ($detectedCurrency === null && $amountRawStr !== '') {
            $detectedCurrency = $this->detectCurrencyFromText($amountRawStr);
        }

        return [
            'amount' => $amountVal,
            'currency' => $detectedCurrency ?: 'TRY',
            'label' => $amountLabel ?: 'Tutar',
        ];
    }

    /**
     * Hem Türkçe (1.250.000,50) hem uluslararası/HTML (1250000.50) sayı formatlarını güvenle float'a çevirir.
     */
    public function parseNumericAmount(mixed $raw): ?float
    {
        if ($raw === null || is_array($raw) || is_bool($raw)) {
            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }

        $str = trim((string) $raw);
        if ($str === '') {
            return null;
        }

        // Para birimi sembolleri ve harfleri temizle (sayı, nokta, virgül, eksi kalsın)
        $clean = preg_replace('/[^\d.,\-]/u', '', $str);
        if ($clean === null || $clean === '' || !preg_match('/\d/', $clean)) {
            return null;
        }

        $hasDot = str_contains($clean, '.');
        $hasComma = str_contains($clean, ',');

        if ($hasDot && $hasComma) {
            // Hangisi en sağdaysa ondalık ayırıcı odur
            if (strrpos($clean, ',') > strrpos($clean, '.')) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasComma) {
            // Tek virgül ve arkasında 1-2 hane varsa ondalık, 3 hane varsa binlik ayırıcı
            $parts = explode(',', $clean);
            if (count($parts) === 2 && strlen($parts[1]) <= 2) {
                $clean = $parts[0] . '.' . $parts[1];
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasDot) {
            // Birden fazla nokta varsa kesinlikle binlik ayırıcıdır (örn: 1.250.000)
            $parts = explode('.', $clean);
            if (count($parts) > 2) {
                $clean = str_replace('.', '', $clean);
            }
        }

        return is_numeric($clean) ? (float) $clean : null;
    }

    public function normalizeCurrency(string $raw): ?string
    {
        $val = mb_strtoupper(trim($raw), 'UTF-8');
        if ($val === '') {
            return null;
        }

        return match (true) {
            in_array($val, ['TRY', 'TL', '₺', 'TÜRK LİRASI', 'TURK LIRASI', 'YTL'], true) => 'TRY',
            in_array($val, ['EUR', 'EURO', '€', 'AVRO'], true) => 'EUR',
            in_array($val, ['USD', 'DOLAR', 'ABD DOLARI', '$', 'US$'], true) => 'USD',
            in_array($val, ['GBP', 'STERLİN', 'STERLIN', '£'], true) => 'GBP',
            in_array($val, ['CHF', 'İSVİÇRE FRANGI', 'FRANG'], true) => 'CHF',
            (bool) preg_match('/^[A-Z]{3}$/', $val) => $val,
            default => $this->detectCurrencyFromText($val),
        };
    }

    private function detectCurrencyFromText(string $text): ?string
    {
        $upper = mb_strtoupper($text, 'UTF-8');
        if (str_contains($upper, 'EUR') || str_contains($upper, '€') || str_contains($upper, 'EURO')) {
            return 'EUR';
        }
        if (str_contains($upper, 'USD') || str_contains($upper, '$') || str_contains($upper, 'DOLAR')) {
            return 'USD';
        }
        if (str_contains($upper, 'GBP') || str_contains($upper, '£') || str_contains($upper, 'STERL')) {
            return 'GBP';
        }
        if (str_contains($upper, 'CHF')) {
            return 'CHF';
        }
        if (str_contains($upper, 'TRY') || str_contains($upper, '₺') || preg_match('/\bTL\b/u', $upper)) {
            return 'TRY';
        }
        return null;
    }

    private function sanitizeKey(string $key): ?string
    {
        $trimmed = trim($key);
        return preg_match('/^[a-zA-Z0-9_]{1,64}$/', $trimmed) ? $trimmed : null;
    }

    private function normalizeAsciiLower(string $text): string
    {
        $map = [
            'Ç' => 'c', 'ç' => 'c',
            'Ğ' => 'g', 'ğ' => 'g',
            'İ' => 'i', 'I' => 'i', 'ı' => 'i',
            'Ö' => 'o', 'ö' => 'o',
            'Ş' => 's', 'ş' => 's',
            'Ü' => 'u', 'ü' => 'u',
        ];
        return strtolower(strtr($text, $map));
    }

    /**
     * Hem 250000.50 hem 250.000,50 formatlı JSON değerlerini MariaDB/MySQL'de DECIMAL'a dönüştüren
     * SQL koşulunu ve tam eşleşen parametre dizisini döndürür.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function buildSafeSqlNumericClause(string $jsonPath, string $operator, float $num): array
    {
        $numericSql = "CAST(CASE "
            . "WHEN LOCATE(',', JSON_UNQUOTE(JSON_EXTRACT(metadata, ?))) > 0 "
            . "THEN REPLACE(REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?)), '.', ''), ',', '.'), ' ', '') "
            . "WHEN (LENGTH(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?))) - LENGTH(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?)), '.', ''))) > 1 "
            . "THEN REPLACE(REPLACE(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?)), '.', ''), ' ', '') "
            . "ELSE REPLACE(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?)), ' ', '') "
            . "END AS DECIMAL(18,2))";

        $sql = "JSON_VALID(metadata) AND JSON_EXTRACT(metadata, ?) IS NOT NULL AND TRIM(JSON_UNQUOTE(JSON_EXTRACT(metadata, ?))) <> '' AND {$numericSql} {$operator} ?";
        // Toplam 8 adet jsonPath (?) + 1 adet sayısal değer (?)
        $bindings = array_merge(array_fill(0, 8, $jsonPath), [$num]);

        return [$sql, $bindings];
    }
}
