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
            throw new \LogicException('ISO 27001 Güvenlik İhlali: Denetim izi kayıtları değiştirilemez.');
        });

        static::deleting(function () {
            throw new \LogicException('ISO 27001 Güvenlik İhlali: Denetim izi kayıtları silinemez.');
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
     * İşlem kodu (event) için merkezi Türkçe etiket haritası.
     */
    public static function labelForEvent(string $event): string
    {
        $map = [
            'create' => 'Yeni Kayıt Oluşturuldu',
            'created' => 'Yeni Kayıt Oluşturuldu',
            'update' => 'Kayıt Güncellendi',
            'updated' => 'Kayıt Güncellendi',
            'delete' => 'Kayıt Silindi',
            'deleted' => 'Kayıt Silindi',
            'document_deleted' => 'Belge Silindi (Çöp Kutusuna Taşındı)',
            'restore' => 'Kayıt Geri Yüklendi',
            'restored' => 'Kayıt Geri Yüklendi',
            'document_updated' => 'Belge Detayları Güncellendi',
            'document_moved' => 'Belge Başka Klasöre Taşındı',
            'document_moved_and_renumbered' => 'Belge Taşındı ve Yeniden Numaralandırıldı',
            'attachment_version_added' => 'Yeni Ek / Versiyon Eklendi',
            'version_updated' => 'Versiyon Bilgisi / Dosyası Güncellendi',
            'version_deleted' => 'Versiyon Silindi',
            'version_rolled_back' => 'Önceki Sürüme Geri Dönüldü',
            'locked_for_revision' => 'Revizyon İçin Kilitlendi',
            'force_unlocked_by_admin' => 'Kilit Yönetici Tarafından Zorla Açıldı',
            'workflow_started' => 'İş Akışı / Onay Süreci Başlatıldı',
            'approval_reminder_sent' => 'Onay Hatırlatması Gönderildi',
            'workflow_approved' => 'Onay Verildi',
            'document_approved' => 'Onay / Kontrol Tamamlandı',
            'workflow_rejected' => 'Onay Reddedildi',
            'document_rejected' => 'Onay Reddedildi',
            'document_published' => 'Belge Yayınlandı',
            'document_archived' => 'Belge İptal / Arşive Alındı',
            'status_changed' => 'Durum Değiştirildi',
            'download' => 'Belge İndirildi',
            'downloaded' => 'Belge İndirildi',
            'view' => 'Belge Görüntülendi',
            'viewed' => 'Belge Görüntülendi',
            'guest_external_view' => 'Dış Paydaş Görüntülemesi',
            'guest_external_download' => 'Dış Paydaş Belge İndirmesi',
            'guest_external_attachment_download' => 'Dış Paydaş Ek Dosya İndirmesi',
            'permission_granted' => 'Özel Erişim Yetkisi Verildi',
            'permission_updated' => 'Erişim Yetki Matrisi Güncellendi',
            'permission_revoked' => 'Özel Erişim Yetkisi Kaldırıldı',
            'relation_added' => 'Doküman İlişkisi Eklendi',
            'relation_removed' => 'Doküman İlişkisi Kaldırıldı',
            'document_restored' => 'Belge Çöp Kutusundan Geri Yüklendi',
            'folder_restored' => 'Klasör Çöp Kutusundan Geri Yüklendi',
            'document_force_deleted' => 'Belge Kalıcı Olarak İmha Edildi',
            'folder_force_deleted' => 'Klasör Kalıcı Olarak İmha Edildi',
            'iso_review_confirmed' => 'Periyodik Gözden Geçirme Onaylandı',
            'document_acknowledged' => 'Belge Okundu / Anlaşıldı Onayı',
            'role_created' => 'Yeni Rol Oluşturuldu',
            'role_updated' => 'Rol Bilgisi Güncellendi',
            'role_deleted' => 'Rol Silindi',
            'role_matrix_global_updated' => 'Rol Global Yetkileri Güncellendi',
            'role_matrix_doctype_updated' => 'Rol Belge Türü Matrisi Güncellendi',
            'role_matrix_menu_updated' => 'Rol Menü Erişimleri Güncellendi',
            'role_matrix_folder_updated' => 'Rol Klasör Yetkileri Güncellendi',
            'document_type_created' => 'Yeni Doküman Tipi Oluşturuldu',
            'document_type_updated' => 'Doküman Tipi Güncellendi',
            'document_type_deleted' => 'Doküman Tipi Silindi',
            'privacy_level_created' => 'Yeni Gizlilik Seviyesi Eklendi',
            'privacy_level_deleted' => 'Gizlilik Seviyesi Silindi',
            'iso_standard_created' => 'Yeni ISO Standardı Eklendi',
            'iso_standard_updated' => 'ISO Standardı Güncellendi',
            'iso_standard_deleted' => 'ISO Standardı Silindi',
            'iso_standards_reset_defaults' => 'ISO Standartları Varsayılana Sıfırlandı',
            'approval_template_created' => 'Yeni Onay Akışı Şablonu Oluşturuldu',
            'approval_template_updated' => 'Onay Akışı Şablonu Güncellendi',
            'approval_template_deleted' => 'Onay Akışı Şablonu Silindi',
            'bulk_download' => 'Toplu Belge İndirme',
            'bulk_delete' => 'Toplu Belge Silme',
            'bulk_move' => 'Toplu Belge Taşıma',
            'delegation_created' => 'Yeni Vekalet Tanımlandı',
            'delegation_cancelled' => 'Vekalet İptal Edildi',
            'release_note_created' => 'Yeni Sürüm Duyurusu Oluşturuldu',
            'release_note_updated' => 'Sürüm Duyurusu Güncellendi',
            'release_note_deleted' => 'Sürüm Duyurusu Silindi',
        ];

        $eventLower = strtolower(trim($event));

        return $map[$eventLower] ?? ucwords(str_replace('_', ' ', $eventLower));
    }

    /**
     * SANAL NİTELİK: İşlem tipini (event) Türkçe ve okunaklı hale getirir.
     */
    public function getEventTextAttribute(): string
    {
        return self::labelForEvent((string) $this->event);
    }

    /**
     * SANAL NİTELİK: Logun ilişkili olduğu hedef kaydı (Belge, Klasör, Rol, Ayar, Toplu İşlem) okunaklı döndürür.
     */
    public function getTargetLabelAttribute(): string
    {
        if ($this->auditable) {
            $docNumPrefix = !empty($this->auditable->document_number) ? '[' . $this->auditable->document_number . '] ' : '';
            $resolved = $this->auditable->title
                ?? $this->auditable->report_name
                ?? $this->auditable->name
                ?? ('#' . $this->auditable_id);
            return $docNumPrefix . $resolved;
        }

        $payload = is_array($this->new_values) && !empty($this->new_values)
            ? $this->new_values
            : (is_array($this->old_values) ? $this->old_values : []);

        foreach (['name', 'title', 'code', 'label', 'role', 'key'] as $field) {
            if (!empty($payload[$field]) && is_scalar($payload[$field])) {
                return (string) $payload[$field];
            }
        }

        if ((int) $this->auditable_id === 0) {
            return 'Sistem / Toplu İşlem';
        }

        $base = $this->auditable_type ? class_basename($this->auditable_type) : 'Kayıt';
        return "Silinmiş {$base} (#{$this->auditable_id})";
    }

    /**
     * SANAL NİTELİK: Kayıt için deterministik SHA-256 doğrulama özeti (Kanıt Merkezi için).
     */
    public function getProofHashAttribute(): string
    {
        $material = implode('|', [
            (string) $this->id,
            (string) $this->user_id,
            (string) $this->event,
            (string) $this->auditable_type,
            (string) $this->auditable_id,
            (string) $this->ip_address,
            $this->created_at?->toIso8601String() ?? '',
        ]);

        return strtoupper(substr(hash_hmac('sha256', $material, (string) config('app.key')), 0, 24));
    }

    /**
     * SANAL NİTELİK: İşlem tipine göre dinamik renk paleti (UI için)
     */
    public function getEventThemeAttribute(): array
    {
        $eventLower = strtolower((string) $this->event);

        return match (true) {
            in_array($eventLower, [
                'create', 'created', 'restore', 'restored', 'document_restored', 'folder_restored',
                'workflow_started', 'workflow_approved', 'document_approved', 'document_published',
                'iso_review_confirmed', 'document_acknowledged',
                'role_created', 'document_type_created', 'privacy_level_created', 'iso_standard_created', 'approval_template_created',
                'delegation_created', 'release_note_created',
            ], true)
                => ['bg' => '#f0fdf4', 'text' => '#16a34a', 'border' => '#bbf7d0'],

            in_array($eventLower, [
                'update', 'updated', 'document_updated', 'status_changed', 'version_updated',
                'role_updated', 'role_matrix_global_updated', 'role_matrix_doctype_updated',
                'role_matrix_menu_updated', 'role_matrix_folder_updated',
                'document_type_updated', 'iso_standard_updated', 'approval_template_updated', 'release_note_updated',
            ], true)
                => ['bg' => '#eff6ff', 'text' => '#2563eb', 'border' => '#bfdbfe'],

            in_array($eventLower, [
                'delete', 'deleted', 'document_deleted', 'version_deleted', 'document_force_deleted',
                'folder_force_deleted', 'workflow_rejected', 'document_rejected', 'force_unlocked_by_admin',
                'role_deleted', 'document_type_deleted', 'privacy_level_deleted', 'iso_standard_deleted',
                'approval_template_deleted', 'bulk_delete', 'delegation_cancelled', 'release_note_deleted',
            ], true)
                => ['bg' => '#fef2f2', 'text' => '#dc2626', 'border' => '#fecaca'],

            in_array($eventLower, ['attachment_version_added', 'version_rolled_back', 'document_archived'], true)
                => ['bg' => '#fdf4ff', 'text' => '#9333ea', 'border' => '#e9d5ff'],

            default
                => ['bg' => '#eef2ff', 'text' => '#4f46e5', 'border' => '#c7d2fe'],
        };
    }
}
