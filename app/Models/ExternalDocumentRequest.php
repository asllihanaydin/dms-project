<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class ExternalDocumentRequest extends Model
{
    public const DEFAULT_KVKK_TEXT = "6698 SAYILI KİŞİSEL VERİLERİN KORUNMASI KANUNU (KVKK) AYDINLATMA METNİ\n\nKÖKSAN tarafından yürütülen işe alım, özlük dosyası oluşturma, iş sağlığı ve güvenliği, sözleşme ve yasal yükümlülüklerin yerine getirilmesi süreçleri kapsamında; bu portal üzerinden paylaşacağınız kimlik, iletişim, eğitim, mesleki deneyim ve varsa özel nitelikli kişisel verileriniz (sağlık raporu, adli sicil kaydı vb.) 6698 sayılı KVKK'nın 5. ve 6. maddelerinde belirtilen hukuki sebeplerle sınırlı ve ölçülü olarak işlenecek, yalnızca yetkili birimlerin erişimine açık güvenli dijital arşivde yasal saklama süreleri boyunca muhafaza edilecektir.\n\nKVKK'nın 11. maddesi kapsamındaki haklarınıza ilişkin taleplerinizi KÖKSAN İnsan Kaynakları / KVKK İrtibat Birimine iletebilirsiniz.";

    protected $fillable = [
        'token',
        'title',
        'folder_id',
        'document_type_id',
        'related_department_id',
        'subject_user_id',
        'privacy_level',
        'recipient_name',
        'recipient_email',
        'note',
        'require_kvkk_consent',
        'kvkk_consent_text',
        'requested_items',
        'access_pin',
        'access_pin_encrypted',
        'max_files',
        'uploaded_count',
        'expires_at',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
        'last_accessed_at',
        'last_accessed_ip',
        'created_by',
    ];

    protected $hidden = [
        'access_pin',
        'access_pin_encrypted',
    ];

    protected $casts = [
        'requested_items' => 'array',
        'require_kvkk_consent' => 'boolean',
        'max_files' => 'integer',
        'uploaded_count' => 'integer',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_accessed_at' => 'datetime',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function relatedDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'related_department_id');
    }

    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function getEffectiveKvkkTextAttribute(): string
    {
        $custom = trim((string) ($this->kvkk_consent_text ?? ''));
        return $custom !== '' ? $custom : self::DEFAULT_KVKK_TEXT;
    }

    public function getKvkkConsentVersionHashAttribute(): string
    {
        return 'KVKK-' . strtoupper(substr(hash('sha256', $this->effective_kvkk_text), 0, 12));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ExternalDocumentRequestSubmission::class, 'request_id')->latest();
    }

    public function getPortalUrlAttribute(): string
    {
        return route('external-upload.show', $this->token);
    }

    public function isRevoked(): bool
    {
        return !is_null($this->revoked_at);
    }

    public function isExpired(): bool
    {
        return !is_null($this->expires_at) && $this->expires_at->isPast();
    }

    public function isFileLimitReached(): bool
    {
        return $this->max_files > 0 && $this->uploaded_count >= $this->max_files;
    }

    public function remainingSlots(): int
    {
        return max(0, (int) $this->max_files - (int) $this->uploaded_count);
    }

    public function isActive(): bool
    {
        return !$this->isRevoked() && !$this->isExpired() && !$this->isFileLimitReached();
    }

    public function hasPin(): bool
    {
        return !empty($this->access_pin);
    }

    public function canRevealPin(): bool
    {
        return !empty($this->access_pin_encrypted);
    }

    public function getDecryptedPin(): ?string
    {
        if (empty($this->access_pin_encrypted)) {
            return null;
        }
        try {
            return Crypt::decryptString($this->access_pin_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    public function verifyPin(string $pin): bool
    {
        if (!$this->hasPin()) {
            return true;
        }
        return Hash::check(trim($pin), $this->access_pin);
    }

    public function getStatusKeyAttribute(): string
    {
        if ($this->isRevoked()) {
            return 'revoked';
        }
        if ($this->isExpired()) {
            return 'expired';
        }
        if ($this->isFileLimitReached()) {
            return 'completed';
        }
        return 'active';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status_key) {
            'revoked' => 'İptal Edildi',
            'expired' => 'Süresi Doldu',
            'completed' => 'Limit Doldu / Tamamlandı',
            default => 'Aktif',
        };
    }
}
