<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'event',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    /**
     * ISO 27001 / ISO 9001 Değiştirilemezlik Kalkanı (Immutability Guard):
     * Oluşturulmuş bir AuditLog kaydı hiçbir şekilde güncellenemez veya silinemez.
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('ISO 27001 Güvenlik İhlali: Denetim izi (AuditLog) kayıtları değiştirilemez (Immutable).');
        });

        static::deleting(function () {
            throw new \LogicException('ISO 27001 Güvenlik İhlali: Denetim izi (AuditLog) kayıtları silinemez (Immutable).');
        });
    }

    /**
     * Geriye dönük uyumluluk: Eski DocumentObserver kayıtlarındaki çift JSON-encoded (double-encoded)
     * veya standart JSON verilerini her zaman temiz bir PHP dizisi (?array) olarak döndürür.
     */
    public function getOldValuesAttribute($value): ?array
    {
        return $this->decodeAuditPayload($value);
    }

    public function getNewValuesAttribute($value): ?array
    {
        return $this->decodeAuditPayload($value);
    }

    public function setOldValuesAttribute($value): void
    {
        $this->attributes['old_values'] = $this->encodeAuditPayload($value);
    }

    public function setNewValuesAttribute($value): void
    {
        $this->attributes['new_values'] = $this->encodeAuditPayload($value);
    }

    protected function decodeAuditPayload(mixed $value): ?array
    {
        if (is_null($value) || $value === '') {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_string($decoded)) {
                $secondDecoded = json_decode($decoded, true);
                if (is_array($secondDecoded)) {
                    return $secondDecoded;
                }
            }
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    protected function encodeAuditPayload(mixed $value): ?string
    {
        $normalized = $this->decodeAuditPayload($value);
        if (empty($normalized)) {
            return null;
        }

        return json_encode($normalized, JSON_UNESCAPED_UNICODE);
    }

    // Polymorphic ilişki (Hangi modele ait olduğunu bulur: Document, Folder, vb.)
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    // İşlemi yapan kullanıcı
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
    //logları tersten çekebilmek için şu metot
    // public function auditLogs()
    // {
    //     return $this->morphMany(AuditLog::class, 'auditable');
    // }
    /**
     * SANAL NİTELİK: İşlem tipini (event) Türkçe ve okunaklı hale getirir.
     * Gelecekte eklenen ve haritada olmayan logları otomatik formatlar (Örn: "NEW_ACTION" -> "New Action")
     */
    public function getEventTextAttribute(): string
    {
        $map = [
            'create' => 'Yeni Kayıt Oluşturuldu',
            'update' => 'Kayıt Güncellendi',
            'delete' => 'Kayıt Silindi (Soft Delete)',
            'document_deleted' => 'Belge Silindi (Soft Delete)',
            'restore' => 'Kayıt Geri Getirildi',
            'document_updated' => 'Belge Detayları Güncellendi',
            'document_moved' => 'Belge Başka Klasöre Taşındı',
            'document_moved_and_renumbered' => 'Belge Taşındı ve Yeniden Numaralandırıldı',
            'attachment_version_added' => 'Yeni Ek / Versiyon Eklendi',
            'version_updated' => 'Versiyon Bilgisi / Dosyası Güncellendi',
            'version_deleted' => 'Versiyon Silindi',
            'version_rolled_back' => 'Önceki Sürüme Geri Dönüldü (ISO Rollback)',
            'locked_for_revision' => 'Revizyon İçin Kilitlendi (Check-out)',
            'force_unlocked_by_admin' => 'Kilit Yönetici Tarafından Zorla Açıldı',
            'workflow_started' => 'İş Akışı / Onay Süreci Başlatıldı',
            'workflow_approved' => 'Onay Verildi',
            'document_approved' => 'Onay / Kontrol Tamamlandı',
            'workflow_rejected' => 'Onay Reddedildi',
            'document_rejected' => 'Onay Reddedildi',
            'document_published' => 'Belge Yayınlandı',
            'document_archived' => 'Belge İptal / Arşive Alındı (Obsolete)',
            'status_changed' => 'Durum Değiştirildi',
            'download' => 'Belge İndirildi',
            'downloaded' => 'Belge İndirildi',
            'view' => 'Belge Görüntülendi',
            'viewed' => 'Belge Görüntülendi',
            'guest_external_view' => 'Dış Paydaş Görüntülemesi',
            'guest_external_download' => 'Dış Paydaş Belge İndirmesi',
            'guest_external_attachment_download' => 'Dış Paydaş Ek Dosya İndirmesi',
            'permission_granted' => 'Özel Erişim Yetkisi Verildi (ACL)',
            'permission_updated' => 'Erişim Yetki Matrisi Güncellendi (ACL)',
            'permission_revoked' => 'Özel Erişim Yetkisi Kaldırıldı (ACL)',
            'relation_added' => 'Doküman İlişkisi Eklendi',
            'relation_removed' => 'Doküman İlişkisi Kaldırıldı',
            'document_restored' => 'Belge Çöp Kutusundan Geri Yüklendi',
            'folder_restored' => 'Klasör Çöp Kutusundan Geri Yüklendi',
            'document_force_deleted' => 'Belge Kalıcı Olarak İmha Edildi',
            'folder_force_deleted' => 'Klasör Kalıcı Olarak İmha Edildi',
        ];

        $eventLower = strtolower($this->event);

        // Haritada varsa Türkçesini ver, YOKSA alt çizgileri silip kelimelerin baş harfini büyüt
        return $map[$eventLower] ?? ucwords(str_replace('_', ' ', $eventLower));
    }

    /**
     * SANAL NİTELİK: İşlem tipine göre dinamik renk paleti (UI için)
     */
    public function getEventThemeAttribute(): array
    {
        $eventLower = strtolower($this->event);
        
        return match (true) {
            in_array($eventLower, ['create', 'restore', 'workflow_started', 'workflow_approved']) 
                => ['bg' => '#f0fdf4', 'text' => '#16a34a', 'border' => '#bbf7d0'], // Yeşil
            
            in_array($eventLower, ['update', 'document_updated', 'status_changed']) 
                => ['bg' => '#eff6ff', 'text' => '#2563eb', 'border' => '#bfdbfe'], // Mavi
            
            in_array($eventLower, ['delete', 'workflow_rejected']) 
                => ['bg' => '#fef2f2', 'text' => '#dc2626', 'border' => '#fecaca'], // Kırmızı
            
            in_array($eventLower, ['attachment_version_added']) 
                => ['bg' => '#fdf4ff', 'text' => '#c026d3', 'border' => '#f5d0fe'], // Mor
            
            default 
                => ['bg' => '#eef2ff', 'text' => '#4f46e5', 'border' => '#c7d2fe'], // Varsayılan İndigo
        };
    }
}
