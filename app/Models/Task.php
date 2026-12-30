<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Task extends Model
{
    protected $fillable = [
        'process_template_id',
        'current_stage_id',
        'creator_id',
        'title',
        'custom_data',
        'status',
        'closure_note',
        'closure_document_path'
    ];

    // KRİTİK: custom_data dinamik form verilerini array olarak işlemek için cast ediyoruz
    protected $casts = [
        'custom_data' => 'array'
    ];

    /**
     * İşin türediği süreç şablonu
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ProcessTemplate::class, 'process_template_id');
    }

    /**
     * İşin Kanban board üzerindeki mevcut konumu / sütunu
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProcessStage::class, 'current_stage_id');
    }

    /**
     * İşi başlatan kurumsal kullanıcı
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * Ad-Hoc Proje Ekibi: Bu işe özel atanmış esnek kullanıcılar ve rolleri
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_user')
            ->withPivot('role') // member veya manager bilgisini pivot üzerinden yönetiyoruz
            ->withTimestamps();
    }

    /**
     * Yardımcı Metot (Scope): Sadece yönetici (kapatma yetkilisi) olan ekip üyelerini getirir
     */
    public function managers()
    {
        return $this->users()->wherePivot('role', 'manager');
    }

    /**
     * Verilen kullanıcı bu görevin yöneticisi mi (Super Admin, doğrudan manager veya aktif vekil)?
     */
    public function isManagedBy(User $user): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        $actorIds = array_values(array_unique(array_merge([$user->id], $user->getActiveDelegatorIds())));

        return $this->managers()->whereIn('user_id', $actorIds)->exists();
    }
    public function logs()
    {
        return $this->hasMany(TaskLog::class);
    }
    // --- GÖREV DURUM YARDIMCILARI (UI İÇİN) ---

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isPendingApproval(): bool
    {
        return $this->status === 'pending_closure_approval';
    }

    public function isLocked(): bool
    {
        return $this->isCompleted() || $this->isPendingApproval();
    }
    /**
     * Local Scope: Gelişmiş Süreç ve JSON Veri Filtreleme Kalkanı
     */
    public function scopeFilter(\Illuminate\Database\Eloquent\Builder $query, array $filters): \Illuminate\Database\Eloquent\Builder
    {
        // 1. Title Veya JSON Sütunlarında Metin Araması (Arama Filtresi)
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    // custom_data sütunundaki JSON text veriler içinde de akıllı arama yapar
                    ->orWhere('custom_data', 'like', "%{$search}%");
            });
        }

        // 2. Başlangıç Tarihi Sınırı
        if (!empty($filters['date_start'])) {
            $query->whereDate('created_at', '>=', $filters['date_start']);
        }

        // 3. Bitiş Tarihi Sınırı
        if (!empty($filters['date_end'])) {
            $query->whereDate('created_at', '<=', $filters['date_end']);
        }

        return $query;
    }
    /**
     * Local Scope: Dinamik BPM Departman İzolasyonu ve ABAC Güvenlik Kalkanı
     * IDE (Intelephense) uyarılarını engellemek için tam tiplendirme yapılmıştır.
     */
    public function scopeVisibleTo(\Illuminate\Database\Eloquent\Builder $query, \App\Models\User $user): \Illuminate\Database\Eloquent\Builder
    {
        $delegatorIds = $user->getActiveDelegatorIds();
        $delegators = !empty($delegatorIds)
            ? User::with('roles', 'permissions')->whereIn('id', $delegatorIds)->get()
            : collect();

        $hasGlobalView = $user->hasRole('Super Admin')
            || $user->can('task.view_all')
            || $delegators->contains(fn (User $d) => $d->hasRole('Super Admin') || $d->can('task.view_all'));

        // Global Kalkanı Bypass: Super Admin veya tüm işleri görme yetkisi olanlar (ve aktif vekilleri) filtresiz görür
        if ($hasGlobalView) {
            return $query;
        }

        $allUserIds = array_values(array_unique(array_merge([$user->id], $delegatorIds)));
        $allDeptIds = array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge([$user->department_id], $delegators->pluck('department_id')->toArray())
        ))));

        // ABAC Koşullu OR Mantığı (Vekalet destekli): Sorguyu güvenli bir alt paranteze alıyoruz
        return $query->where(function (\Illuminate\Database\Eloquent\Builder $q) use ($allUserIds, $allDeptIds) {
            $q->whereIn('creator_id', $allUserIds) // a) Süreci başlatan kişi veya aktif vekili

                // c) Ad-Hoc Proje Ekibinde (users ilişkisinde) kullanıcı veya vekalet vereni varsa görsün
                ->orWhereHas('users', function (\Illuminate\Database\Eloquent\Builder $u) use ($allUserIds) {
                    $u->whereIn('users.id', $allUserIds);
                })

                // d) Şablona atanmış Zorunlu Grupların üyeleri arasında kullanıcı veya vekalet vereni varsa görsün
                ->orWhereHas('template.mandatoryGroup.members', function (\Illuminate\Database\Eloquent\Builder $m) use ($allUserIds) {
                    $m->whereIn('users.id', $allUserIds);
                });

            // b) Task'ın şablon departmanı ile kullanıcının veya vekalet vereninin departmanı aynıysa görsün
            if (!empty($allDeptIds)) {
                $q->orWhereHas('template', function (\Illuminate\Database\Eloquent\Builder $t) use ($allDeptIds) {
                    $t->whereIn('department_id', $allDeptIds);
                });
            }

            // Opsiyonel Ek Kalkan: Eğer Task modeline direkt bağlı bir 'groups' ilişkisi de tanımlandıysa:
            if (method_exists($this, 'groups')) {
                $q->orWhereHas('groups', function (\Illuminate\Database\Eloquent\Builder $g) use ($allUserIds) {
                    $g->whereHas('members', function (\Illuminate\Database\Eloquent\Builder $m) use ($allUserIds) {
                        $m->whereIn('users.id', $allUserIds);
                    });
                });
            }
        });
    }
}
