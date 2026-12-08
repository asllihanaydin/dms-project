<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Document;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class ArchiveExpiredDocuments extends Command
{
    protected $signature = 'dms:archive-expired';

    protected $description = 'Geçerlilik süresi (expire_at) veya bölüm saklama süresi (department_retention_years) dolan aktif belgeleri salt-okunur arşive kaldırır.';

    public function handle(): int
    {
        $this->info('Sonsuz Arşiv Motoru (Kütüphaneci) çalışıyor...');

        $today = Carbon::today();
        $archivedCount = 0;

        Document::whereIn('status', ['published', 'approved'])
            ->where(function ($q) use ($today) {
                $q->where('department_retention_years', '>', 0)
                    ->orWhere(function ($sub) use ($today) {
                        $sub->whereNotNull('expire_at')
                            ->whereDate('expire_at', '<', $today);
                    });
            })
            ->chunkById(100, function ($documents) use ($today, &$archivedCount) {
                /** @var Document $doc */
                foreach ($documents as $doc) {
                    $retentionYears = (int) ($doc->department_retention_years ?? 0);
                    $isExpiredByDate = $doc->expire_at !== null && Carbon::parse($doc->expire_at)->startOfDay()->lt($today);
                    $isExpiredByRetention = $retentionYears > 0
                        && $doc->created_at !== null
                        && $doc->created_at->copy()->addYears($retentionYears)->isPast();

                    if (!$isExpiredByDate && !$isExpiredByRetention) {
                        continue;
                    }

                    $previousStatus = $doc->status;
                    $reason = $isExpiredByDate ? 'expire_at_passed' : 'department_retention_expired';

                    // SİLME YOK! Sadece statüyü arşivlendi yap ve kilidi varsa aç
                    $doc->update([
                        'status'    => 'archived',
                        'is_locked' => false,
                        'locked_by' => null,
                        'locked_at' => null,
                    ]);

                    AuditLog::create([
                        'user_id'        => null, // Sistem (Cron)
                        'auditable_type' => Document::class,
                        'auditable_id'   => $doc->id,
                        'event'          => 'archived',
                        'old_values'     => ['status' => $previousStatus],
                        'new_values'     => ['status' => 'archived', 'reason' => $reason],
                        'ip_address'     => '127.0.0.1',
                    ]);

                    Log::info("SİSTEM ARŞİVİ: Belge [{$doc->document_number}] ({$reason}) nedeniyle Salt Okunur arşive kaldırıldı.");
                    $archivedCount++;
                }
            });

        $this->info("İşlem tamamlandı. Toplam {$archivedCount} belge arşive kaldırıldı.");
        return self::SUCCESS;
    }
}
