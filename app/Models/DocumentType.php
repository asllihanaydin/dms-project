<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

class DocumentType extends Model
{
    protected $fillable = [
        'department_id',
        'name',
        'slug',
        'description',
        'is_active',
        'custom_fields',
        'requires_expiration_date',
        'is_form_based',
        'skip_iso_stamp',
        'expiry_notify_group_id',
    ];
    protected $casts = [
        'custom_fields' => 'array', // Veritabanından çıkarken diziye çevirir
        'requires_expiration_date' => 'boolean',
        'is_active' => 'boolean',
        'is_form_based' => 'boolean',
        'skip_iso_stamp' => 'boolean',
    ];

    // İsim girildiğinde slug otomatik dolsun
    protected static function boot()
    {
        parent::boot();

        // 1. Kaydedilmeden Önce: Slug (URL dostu isim) oluştur
        static::saving(function ($model) {
            if (empty($model->slug)) {
                $model->slug = Str::slug($model->name);
            }
        });

        // 2. YENİ: Kaydedildikten Sonra (Observer): Spatie Yetkilerini Otomatik Üret!
        static::created(function ($documentType) {
            $actions = ['view', 'create', 'edit', 'delete'];
            foreach ($actions as $action) {
                Permission::firstOrCreate([
                    'name' => $documentType->slug . '.' . $action
                ]);
            }
        });

        // 3. YENİ: Silindiğinde (Observer): Çöpleri (Yetkileri) Temizle!
        static::deleted(function ($documentType) {
            $actions = ['view', 'create', 'edit', 'delete'];
            foreach ($actions as $action) {
                /** @var Permission|null $permission */
                $permission = Permission::where('name', $documentType->slug . '.' . $action)->first();
                if ($permission) {
                    $permission->delete();
                }
            }
        });
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }
    // 2. Department İlişkisi
    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    // 2.5 Süre Sonu Ek Bildirim Grubu İlişkisi
    public function expiryNotifyGroup()
    {
        return $this->belongsTo(UserGroup::class, 'expiry_notify_group_id');
    }

    // 3. Dinamik Yetki Kalkanı (Local Scope)
    /**
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param \App\Models\User $user
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeVisibleToUser($query, $user)
    {
        if ($user && ($user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']))) {
            return $query;
        }

        // Global şablonlar (Null) VEYA kullanıcının (ve aktif vekillerinin) departmanına atanmış şablonlar
        $deptIds = [];
        if ($user) {
            if ($user->department_id) {
                $deptIds[] = $user->department_id;
            }
            if (method_exists($user, 'getActiveDelegatorIds')) {
                $delegatorIds = $user->getActiveDelegatorIds();
                if (!empty($delegatorIds)) {
                    $delegators = User::with('roles')->whereIn('id', $delegatorIds)->get();

                    // Admin / Super Admin vekaleti alan kullanıcı, yükleme yapabileceği tüm klasörlerin şablonlarını görebilmeli
                    if ($delegators->contains(fn (User $d) => $d->id === 1 || $d->hasAnyRole(['Super Admin', 'Admin']))) {
                        return $query;
                    }

                    $delegatorDeptIds = $delegators
                        ->pluck('department_id')
                        ->filter()
                        ->values()
                        ->toArray();
                    $deptIds = array_values(array_unique(array_merge($deptIds, $delegatorDeptIds)));
                }
            }
        }

        return $query->where(function ($q) use ($deptIds) {
            $q->whereNull('department_id');

            if (!empty($deptIds)) {
                $q->orWhereIn('department_id', $deptIds);
            }
        });
    }
}
