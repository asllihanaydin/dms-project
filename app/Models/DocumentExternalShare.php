<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class DocumentExternalShare extends Model
{
    protected $fillable = [
        'document_id',
        'folder_id',
        'include_subfolders',
        'email',
        'token',
        'personal_note',
        'access_pin',
        'access_pin_encrypted',
        'max_views',
        'view_count',
        'download_count',
        'last_accessed_at',
        'last_accessed_ip',
        'expires_at',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
        'created_by',
    ];

    protected $hidden = [
        'access_pin',
        'access_pin_encrypted',
    ];

    protected $casts = [
        'include_subfolders' => 'boolean',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_accessed_at' => 'datetime',
        'max_views' => 'integer',
        'view_count' => 'integer',
        'download_count' => 'integer',
    ];

    /**
     * Paylaşılan ana doküman ilişkisi
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * Paylaşılan klasör ilişkisi (Klasör paylaşımı ise)
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function isFolderShare(): bool
    {
        return !is_null($this->folder_id) && is_null($this->document_id);
    }

    public function getShareUrlAttribute(): string
    {
        return $this->isFolderShare()
            ? route('shared.folder.show', $this->token)
            : route('shared.document.show', $this->token);
    }

    public function getTargetTitleAttribute(): string
    {
        if ($this->isFolderShare()) {
            return $this->folder?->name ?? 'Silinmiş Klasör';
        }
        return $this->document?->title ?? 'Silinmiş Belge';
    }

    /**
     * Paylaşımı oluşturan iç kullanıcı ilişkisi
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Paylaşımı iptal eden kullanıcı ilişkisi
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function isExpired(): bool
    {
        if (is_null($this->expires_at)) {
            return false;
        }
        return $this->expires_at->isPast();
    }

    public function isRevoked(): bool
    {
        return !is_null($this->revoked_at);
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

    public function isViewLimitReached(): bool
    {
        if (is_null($this->max_views) || $this->max_views <= 0) {
            return false;
        }
        return (int) $this->view_count >= (int) $this->max_views;
    }

    public function isActive(): bool
    {
        return !$this->isRevoked() && !$this->isExpired() && !$this->isViewLimitReached();
    }

    public function getStatusKeyAttribute(): string
    {
        if ($this->isRevoked()) {
            return 'revoked';
        }
        if ($this->isExpired()) {
            return 'expired';
        }
        if ($this->isViewLimitReached()) {
            return 'limit_reached';
        }
        return 'active';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status_key) {
            'revoked' => 'İptal Edildi',
            'expired' => 'Süresi Doldu',
            'limit_reached' => 'Limit Doldu',
            default => 'Aktif',
        };
    }
}
