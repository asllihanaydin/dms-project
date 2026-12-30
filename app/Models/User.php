<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Traits\HasRoles;
use App\Traits\Auditable;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes, HasRoles, Auditable;

    protected $fillable = [
        'name',
        'email',
        'tc_no',
        'registration_no',
        'password',
        'vault_password',
        'department_id',
        'is_active',
        'last_login_at',
        'can_manage_acl',
        'locale',
    ];

    protected $hidden = [
        'password',
        'vault_password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(DocumentApproval::class);
    }

    /**
     * Bu personele (özlük sahibi olarak) bağlı dokümanlar
     */
    public function subjectDocuments(): HasMany
    {
        return $this->hasMany(Document::class, 'subject_user_id');
    }

    /**
     * Bu personele atanan veya onayladığı Tebliğ / Okudum-Anladım kayıtları
     */
    public function acknowledgments(): HasMany
    {
        return $this->hasMany(DocumentAcknowledgment::class);
    }

    /**
     * İK / Personel seçicileri ve raporları için standart görünen etiket: "Ad Soyad · Sicil: 1042 (Departman)"
     */
    public function getDisplayLabelAttribute(): string
    {
        $label = (string) $this->name;
        if (!empty($this->registration_no)) {
            $label .= ' · Sicil: ' . $this->registration_no;
        }
        if ($this->relationLoaded('department') && $this->department) {
            $label .= ' (' . $this->department->name . ')';
        }
        return $label;
    }
    // Benim başkalarına verdiğim vekaletler
    public function givenDelegations()
    {
        return $this->hasMany(UserDelegation::class, 'delegator_id');
    }

    // Başkalarının bana verdiği vekaletler
    public function receivedDelegations()
    {
        return $this->hasMany(UserDelegation::class, 'proxy_id');
    }

    // ŞU ANDA KİMLERİN YERİNE İMZA ATABİLİRİM?
    public function getActiveDelegatorIds(): array
    {
        return $this->receivedDelegations()
            ->where('is_active', true)
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->whereHas('delegator', function ($query) {
                $query->where('is_active', true)->whereNull('deleted_at');
            })
            ->pluck('delegator_id')
            ->toArray();
    }

    /**
     * Yalnızca "Çok Gizli / Kasa Korumalı" belgeleri de açıkça vekalet kapsamına
     * dahil etmiş aktif vekalet veren kullanıcıların ID'lerini döner.
     *
     * @return int[]
     */
    public function getActiveVaultDelegatorIds(): array
    {
        return $this->receivedDelegations()
            ->where('is_active', true)
            ->where('include_strictly_confidential', true)
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->whereHas('delegator', function ($query) {
                $query->where('is_active', true)->whereNull('deleted_at');
            })
            ->pluck('delegator_id')
            ->map(fn ($id) => (int) $id)
            ->toArray();
    }

    /**
     * Verilen belgenin gizlilik seviyesine göre geçerli aktif vekalet veren ID'lerini döner.
     * Kasa korumalı belgelerde yalnızca include_strictly_confidential=true olan vekaletler geçerlidir.
     *
     * @return int[]
     */
    public function getActiveDelegatorIdsForDocument(\App\Models\Document $document): array
    {
        return $document->requires_vault
            ? $this->getActiveVaultDelegatorIds()
            : $this->getActiveDelegatorIds();
    }
    /**
     * Şifre sıfırlama bildirimini ezer (Override) ve kendi Türkçe şablonumuzu yollar.
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new \App\Notifications\CustomResetPasswordNotification($token));
    }
    //  Kullanıcının özel yetkisi olduğu klasörler
    public function specificFolders()
    {
        return $this->belongsToMany(Folder::class, 'folder_user_permissions')
            ->withPivot('access_level')
            ->withTimestamps();
    }
    public function favorites()
    {
        return $this->belongsToMany(Document::class, 'document_user_favorites')
            ->withPivot('note')
            ->withTimestamps();
    }
    /**
     * Laravel'in varsayılan bildirim modelini kendi Soft Delete özellikli modelimizle eziyoruz.
     */
    public function notifications()
    {
        return $this->morphMany(\App\Models\Notification::class, 'notifiable')->latest();
    }
    /**
     * Kullanıcının yüklediği belge versiyonları (Analitik ve Liderlik Tablosu için)
     */
    public function documentVersions()
    {
        return $this->hasMany(DocumentVersion::class, 'created_by');
    }
    /**
     * Gelişmiş Kullanıcı Filtreleme Motoru (Local Scope)
     * Kullanımı: User::advancedFilter($request->only(...))->get();
     * 
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param array $filters
     */
    public function scopeAdvancedFilter($query, array $filters)
    {
        // 1. Ad veya E-Posta Araması
        $query->when($filters['q'] ?? null, function ($q, $search) {
            $q->where(function ($subQ) use ($search) {
                $subQ->where('name', 'like', "%{$search}%")
                     ->orWhere('email', 'like', "%{$search}%");
            });
        });

        // 2. Departman Filtresi
        $query->when($filters['department_id'] ?? null, function ($q, $departmentId) {
            $q->where('department_id', $departmentId);
        });

        // 3. Rol Filtresi (Spatie HasRoles ilişkisi üzerinden)
        $query->when($filters['role'] ?? null, function ($q, $roleName) {
            $q->whereHas('roles', function ($subQ) use ($roleName) {
                $subQ->where('name', $roleName);
            });
        });

        // 4. Aktif/Pasif Durum Filtresi
        $query->when($filters['status'] ?? null, function ($q, $status) {
            if ($status === 'active') {
                $q->where('is_active', true);
            } elseif ($status === 'passive') {
                $q->where('is_active', false);
            }
        });
    }
}
