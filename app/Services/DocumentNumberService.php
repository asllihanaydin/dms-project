<?php

namespace App\Services;

use App\Models\Folder;
use App\Models\Document;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Seçilen klasörün (veya üst klasörlerinin) önekine göre sıradaki doküman numarasını üretir.
     * Race-condition koruması: DB::transaction + lockForUpdate() ile eşzamanlı yüklemelerde
     * aynı doküman numarasının üretilmesini engeller (dışarıda açık transaction varsa savepoint ile uyumlu çalışır).
     */
    public function generateNextNumber(int $folderId): string
    {
        return DB::transaction(function () use ($folderId) {
            // 1. Klasör satırını kilitle (klasörde henüz hiç belge yokken bile eşzamanlı 001 çakışmasını önler)
            $folder = Folder::where('id', $folderId)->lockForUpdate()->firstOrFail();

            // 2. Klasör ağacındaki gerçek öneki bul
            $prefix = $this->resolvePrefix($folder);

            // 3. Bu öneke sahip en son eklenen belgeyi (silinmişler dahil) satır kilidiyle bul
            $latestDocument = Document::withTrashed()
                ->where('document_number', 'like', $prefix . '-%')
                ->lockForUpdate()
                ->orderByRaw("CAST(SUBSTRING_INDEX(document_number, '-', -1) AS UNSIGNED) DESC")
                ->first();

            // 4. Eğer hiç belge yoksa 001'den başla
            if (!$latestDocument) {
                return $prefix . '-001';
            }

            // 5. TL-IG-068 formatından sondaki sayıyı kopar ve 1 artır
            $parts = explode('-', $latestDocument->document_number);
            $lastNumber = (int) end($parts);
            $nextNumber = str_pad((string) ($lastNumber + 1), 3, '0', STR_PAD_LEFT);

            return $prefix . '-' . $nextNumber;
        });
    }

    /**
     * ÖZEL FONKSİYON: Ağaçtaki tüm önekleri (Ana Klasör > Alt Klasör) birleştirir (Örn: IK-TL)
     */
    private function resolvePrefix(Folder $folder): string
    {
        $prefixes = [];
        $current = $folder;
        $visited = [];

        // Klasörden en tepeye (Root) kadar döngü korumalı tırman
        while ($current && !isset($visited[$current->id])) {
            $visited[$current->id] = true;
            if (!empty($current->prefix)) {
                array_unshift($prefixes, trim($current->prefix));
            }
            $current = $current->parent;
        }

        // Eğer ağaçta hiçbir önek yoksa GENEL döndür, varsa birleştir (Örn: IK-TL)
        return empty($prefixes) ? 'GENEL' : implode('-', $prefixes);
    }
}
