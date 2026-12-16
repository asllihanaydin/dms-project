<?php

namespace App\Services;

use App\Models\Document;

/**
 * Google Tarzı İçerik Arama Önizleme ve Vurgulama Servisi (XSS Güvenli & Türkçe Uyumlu).
 *
 * Kullanıcının aradığı kelime(leri) belgenin başlığı, kodu, OCR/metin içeriği,
 * özel form alanları (metadata) ve etiketlerinde bularak güvenli HTML (<mark>) özetleri üretir.
 */
class SearchSnippetService
{
    /**
     * Arama sorgusunu anlamlı terimlere ayırır (en uzun terim önce gelir).
     *
     * @return array<int, string>
     */
    public function extractTerms(?string $query): array
    {
        $raw = trim((string) $query);
        if ($raw === '') {
            return [];
        }

        $terms = [];
        // Tam ifade 2+ karakterse öncelikli terim olarak ekle
        if (mb_strlen($raw, 'UTF-8') >= 2) {
            $terms[] = $raw;
        }

        $parts = preg_split('/\s+/u', $raw) ?: [];
        foreach ($parts as $p) {
            $p = trim($p, "\"'.,;:!?()[]{}");
            if (mb_strlen($p, 'UTF-8') >= 2) {
                $terms[] = $p;
            }
        }

        // Aynı terimleri Türkçe küçük harf bazında tekilleştir, uzun olanı önce sırala
        $unique = [];
        $seen = [];
        foreach ($terms as $t) {
            $key = $this->turkishLower($t);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $t;
            }
        }

        usort($unique, static fn (string $a, string $b) => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));

        return array_slice($unique, 0, 8);
    }

    /**
     * Verilen düz metni önce HTML-escape eder, ardından aranan terimleri <mark> ile vurgular (%100 XSS güvenli).
     */
    public function highlightText(string $text, ?string $query): string
    {
        $escaped = e($text);
        $terms = $this->extractTerms($query);
        if (empty($terms) || $escaped === '') {
            return $escaped;
        }

        $pattern = $this->buildTurkishRegex($terms);
        if ($pattern === null) {
            return $escaped;
        }

        $highlighted = preg_replace($pattern, '<mark class="dms-search-hl">$0</mark>', $escaped);
        return $highlighted !== null ? $highlighted : $escaped;
    }

    /**
     * Belge için en anlamlı Google tarzı içerik önizleme kutusunu üretir.
     *
     * @return array{source_label: string, source_type: string, html: string, plain: string, match_count: int}|null
     */
    public function buildDocumentSnippet(Document $document, ?string $query): ?array
    {
        $terms = $this->extractTerms($query);
        if (empty($terms)) {
            return null;
        }

        // 1. Öncelik: Belge içi metin (ocr_text)
        $ocrText = trim((string) preg_replace('/\s+/u', ' ', (string) ($document->ocr_text ?? '')));
        if ($ocrText !== '') {
            $excerpt = $this->extractBestWindow($ocrText, $terms, 72, 118);
            if ($excerpt !== null) {
                return [
                    'source_label' => 'Belge İçeriği',
                    'source_type'  => 'content',
                    'html'         => $this->highlightText($excerpt['snippet'], $query),
                    'plain'        => $excerpt['snippet'],
                    'match_count'  => $excerpt['match_count'],
                ];
            }
        }

        // 2. Öncelik: Özel form alanları (metadata)
        if (is_array($document->metadata) && !empty($document->metadata)) {
            foreach ($document->mapped_metadata as $metaRow) {
                $val = trim((string) ($metaRow['value'] ?? ''));
                if ($val === '' || $val === '-') {
                    continue;
                }
                $excerpt = $this->extractBestWindow($val, $terms, 55, 95);
                if ($excerpt !== null) {
                    $label = (string) ($metaRow['label'] ?? 'Özel Alan');
                    return [
                        'source_label' => 'Özel Alan · ' . $label,
                        'source_type'  => 'metadata',
                        'html'         => $this->highlightText($excerpt['snippet'], $query),
                        'plain'        => $excerpt['snippet'],
                        'match_count'  => $excerpt['match_count'],
                    ];
                }
            }
        }

        // 3. Öncelik: Geçerlilik açıklaması
        $valDesc = trim((string) ($document->validity_description ?? ''));
        if ($valDesc !== '') {
            $excerpt = $this->extractBestWindow($valDesc, $terms, 55, 95);
            if ($excerpt !== null) {
                return [
                    'source_label' => 'Açıklama',
                    'source_type'  => 'description',
                    'html'         => $this->highlightText($excerpt['snippet'], $query),
                    'plain'        => $excerpt['snippet'],
                    'match_count'  => $excerpt['match_count'],
                ];
            }
        }

        // 4. Öncelik: Etiketler (tags)
        if ($document->relationLoaded('tags') && $document->tags->isNotEmpty()) {
            $tagNames = $document->tags->pluck('name')->implode(', ');
            $excerpt = $this->extractBestWindow($tagNames, $terms, 40, 80);
            if ($excerpt !== null) {
                return [
                    'source_label' => 'Etiket',
                    'source_type'  => 'tag',
                    'html'         => $this->highlightText($excerpt['snippet'], $query),
                    'plain'        => $excerpt['snippet'],
                    'match_count'  => $excerpt['match_count'],
                ];
            }
        }

        return null;
    }

    /**
     * Metin içinden terimlerin geçtiği en uygun kelime-sınırlı cümle penceresini keser.
     *
     * @param array<int, string> $terms
     * @return array{snippet: string, match_count: int}|null
     */
    protected function extractBestWindow(string $text, array $terms, int $beforeChars, int $afterChars): ?array
    {
        $pattern = $this->buildTurkishRegex($terms, false);
        if ($pattern === null) {
            return null;
        }

        if (!preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $matchCount = count($matches[0]);
        if ($matchCount === 0) {
            return null;
        }

        // İlk eşleşmenin UTF-8 karakter konumunu bul
        $firstByteOffset = (int) $matches[0][0][1];
        $charPos = mb_strlen(substr($text, 0, $firstByteOffset), 'UTF-8');
        $totalLen = mb_strlen($text, 'UTF-8');

        $start = max(0, $charPos - $beforeChars);
        $end = min($totalLen, $charPos + mb_strlen((string) $matches[0][0][0], 'UTF-8') + $afterChars);

        // Sol kenarı temiz kelime sınırına hizala
        if ($start > 0) {
            $sliceLeft = mb_substr($text, $start, 24, 'UTF-8');
            $spacePos = mb_strpos($sliceLeft, ' ', 0, 'UTF-8');
            if ($spacePos !== false && $spacePos < 20) {
                $start += $spacePos + 1;
            }
        }

        // Sağ kenarı temiz kelime sınırına hizala
        if ($end < $totalLen) {
            $sliceRight = mb_substr($text, max(0, $end - 24), 24, 'UTF-8');
            $lastSpace = mb_strrpos($sliceRight, ' ', 0, 'UTF-8');
            if ($lastSpace !== false && $lastSpace > 4) {
                $end = max(0, $end - 24) + $lastSpace;
            }
        }

        $snippet = trim(mb_substr($text, $start, max(1, $end - $start), 'UTF-8'));
        if ($start > 0) {
            $snippet = '… ' . $snippet;
        }
        if ($end < $totalLen) {
            $snippet .= ' …';
        }

        return [
            'snippet'     => $snippet,
            'match_count' => $matchCount,
        ];
    }

    /**
     * Türkçe i/İ ve ı/I duyarlı UTF-8 regex oluşturur.
     *
     * @param array<int, string> $terms
     */
    protected function buildTurkishRegex(array $terms, bool $forEscapedHtml = true): ?string
    {
        $escapedTerms = [];
        foreach ($terms as $term) {
            $source = $forEscapedHtml ? e($term) : $term;
            $escaped = preg_quote($source, '/');
            // Türkçe İ/i ve I/ı eşleşmesi (strtr: tek geçişli, iç içe bozulma yapmaz)
            $escaped = strtr($escaped, [
                'İ' => '[İiIı]',
                'i' => '[İiIı]',
                'I' => '[Iıİi]',
                'ı' => '[Iıİi]',
            ]);
            if ($escaped !== '') {
                $escapedTerms[] = $escaped;
            }
        }

        if (empty($escapedTerms)) {
            return null;
        }

        return '/(' . implode('|', $escapedTerms) . ')/iu';
    }

    protected function turkishLower(string $str): string
    {
        return mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $str), 'UTF-8');
    }
}
