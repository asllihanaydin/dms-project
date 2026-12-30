<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Task;
use Illuminate\Auth\Access\HandlesAuthorization;

class TaskPolicy
{
    use HandlesAuthorization;

    /**
     * URL Kaçak Giriş Engelleme / Süreç Detay Görme Yetkisi
     */
    public function view(User $user, Task $task): bool
    {
        $delegatorIds = $user->getActiveDelegatorIds();
        $delegators = !empty($delegatorIds)
            ? User::with('roles', 'permissions')->whereIn('id', $delegatorIds)->get()
            : collect();

        // Global Yetki Kontrolü (kendi yetkisi veya aktif vekalet verenin yetkisi)
        if (
            $user->hasRole('Super Admin')
            || $user->can('task.view_all')
            || $delegators->contains(fn (User $d) => $d->hasRole('Super Admin') || $d->can('task.view_all'))
        ) {
            return true;
        }

        $allUserIds = array_values(array_unique(array_merge([$user->id], $delegatorIds)));
        $allDeptIds = array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge([$user->department_id], $delegators->pluck('department_id')->toArray())
        ))));

        // ABAC Bellek İçi Karar Doğrulama Mekanizması (Vekalet destekli)
        $task->loadMissing(['template.mandatoryGroup', 'users']);

        // a) Süreci başlatan kişi veya aktif vekili mi?
        $isCreator = in_array((int) $task->creator_id, array_map('intval', $allUserIds), true);

        // b) Kullanıcı (veya vekalet vereni) ile sürecin departmanı eşleşiyor mu?
        $isSameDepartment = $task->template
            && $task->template->department_id
            && in_array((int) $task->template->department_id, $allDeptIds, true);

        // c) Ad-Hoc proje ekibinde yer alıyor mu (kendi veya vekalet vereni)?
        $isAdHocMember = $task->users->whereIn('id', $allUserIds)->isNotEmpty();

        // d) Şablonun zorunlu çekirdek ekibinde / grubunda mı?
        $isInMandatoryGroup = false;
        if ($task->template && $task->template->mandatoryGroup) {
            $isInMandatoryGroup = $task->template->mandatoryGroup->members->whereIn('id', $allUserIds)->isNotEmpty();
        }

        // Karar Ağacı Doğrulaması
        return $isCreator || $isSameDepartment || $isAdHocMember || $isInMandatoryGroup;
    }
    /**
     * Yeni Süreç Başlatma Yetkisi
     */
    public function create(User $user): bool
    {
        return $user->can('task.create') || $user->hasAnyRole(['Super Admin', 'Admin']);
    }

    /**
     * Süreci (Görev Formunu) Düzenleme Yetkisi (Vekalet destekli)
     */
    public function update(User $user, Task $task): bool
    {
        // 1. İşin açık (active) olması şarttır!
        if ($task->status !== 'active') {
            return false;
        }

        // 2. Super Admin veya Admin bypass
        if ($user->hasAnyRole(['Super Admin', 'Admin'])) {
            return true;
        }

        $allUserIds = array_values(array_unique(array_merge([$user->id], $user->getActiveDelegatorIds())));

        // 3. İşi başlatan veya aktif vekili düzenleyebilir
        if (in_array((int) $task->creator_id, array_map('intval', $allUserIds), true)) {
            return true;
        }

        // 4. Proje Yöneticisi ('manager' rolüyle atanan ekip üyesi veya aktif vekili) düzenleyebilir
        $isManager = \Illuminate\Support\Facades\DB::table('task_user')
            ->where('task_id', $task->id)
            ->whereIn('user_id', $allUserIds)
            ->where('role', 'manager')
            ->exists();

        return $isManager;
    }

    /**
     * Kanban Tahtasında Kartı Sürükleme (Move) Yetkisi
     */
    public function move(User $user, Task $task): bool
    {
        // Kanban taşıma kuralları genelde Update (Düzenleme) kurallarıyla aynıdır
        return $this->update($user, $task);
    }

    /**
     * Görevi Kapatma / Yönetici Onayına Sunma Yetkisi
     */
    public function requestClosure(User $user, Task $task): bool
    {
        if ($task->status !== 'active') {
            return false;
        }

        return $this->view($user, $task);
    }
}
