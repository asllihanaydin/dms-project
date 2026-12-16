<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Exception;

class UserSyncService
{
    public const DEFAULT_ROLE_NAME = 'Standart Kullanıcı';

    protected MysApiService $mysApi;

    /**
     * Son senkronizasyon özet metrikleri.
     *
     * @var array{synced: int, skipped_customers: int, deactivated_customers: int, has_customer_field: bool}
     */
    protected array $lastSyncStats = [
        'synced' => 0,
        'skipped_customers' => 0,
        'deactivated_customers' => 0,
        'has_customer_field' => false,
    ];

    public function __construct(MysApiService $mysApi)
    {
        $this->mysApi = $mysApi;
    }

    /**
     * Son senkronizasyon istatistiklerini döndürür.
     *
     * @return array{synced: int, skipped_customers: int, deactivated_customers: int, has_customer_field: bool}
     */
    public function getLastSyncStats(): array
    {
        return $this->lastSyncStats;
    }

    /**
     * MYS'den gelen kullanıcı kaydının müşteri (is_customer) olup olmadığını güvenli biçimde belirler.
     */
    public function isCentralCustomer(array $centralUser): bool
    {
        if (!array_key_exists('is_customer', $centralUser)) {
            return false;
        }

        return filter_var($centralUser['is_customer'], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Kullanıcıları MYS üzerinden senkronize eder.
     * Merkezden gelen yeni kullanıcılar ve henüz DMS rolü bulunmayan kullanıcılar
     * varsayılan olarak "Standart Kullanıcı" rolü ile atanır.
     * Mevcut DMS rolleri (Admin, Müdür, Direktör vb.) kesinlikle ezilmez ve
     * diğer uygulamalardaki roller DMS'e kopyalanmaz.
     */
    public function sync(): int
    {
        set_time_limit(300);

        $centralUsers = $this->mysApi->getAllUsers();
        $syncedCount = 0;
        $skippedCustomers = 0;
        $deactivatedCustomers = 0;
        $hasCustomerField = false;

        foreach ($centralUsers as $cu) {
            if (is_array($cu) && array_key_exists('is_customer', $cu)) {
                $hasCustomerField = true;
                break;
            }
        }

        if (!empty($centralUsers) && !$hasCustomerField) {
            \Illuminate\Support\Facades\Log::warning('MYS /api/internal/users-all yanıtında is_customer alanı bulunamadı. Müşteri filtrelemesinin eksiksiz çalışması için MYS API yanıtına is_customer kolonu eklenmelidir.');
        }

        $dummyPassword = Hash::make(Str::random(16));

        $defaultRole = Role::firstOrCreate(
            ['name' => self::DEFAULT_ROLE_NAME, 'guard_name' => 'web'],
            ['hierarchy_level' => 10]
        );

        /** @var \Illuminate\Database\Eloquent\Collection|User[] $localUsers */
        $localUsers = User::withTrashed()->with('roles')->get();
        $usersByEmail = $localUsers->keyBy('email');
        $usersByTc = $localUsers->keyBy('tc_no')->filter(fn($u, $k) => !empty($k));
        $allDepartments = Department::orderBy('id', 'asc')->get(['id', 'name', 'unit']);
        $validDepartmentIds = $allDepartments->pluck('id')->flip();
        $dedupService = app(DepartmentDeduplicationService::class);
        $deptIdByNormName = [];
        foreach ($allDepartments as $d) {
            $norm = $dedupService->normalizeName($d->name);
            if ($norm !== '' && !isset($deptIdByNormName[$norm])) {
                $deptIdByNormName[$norm] = (int) $d->id;
            }
        }

        DB::transaction(function () use ($centralUsers, &$syncedCount, &$skippedCustomers, &$deactivatedCustomers, $usersByEmail, $usersByTc, $dummyPassword, $defaultRole, $validDepartmentIds, $deptIdByNormName, $dedupService) {
            foreach ($centralUsers as $centralUser) {
                if (empty($centralUser['email'])) continue;

                $incomingTc = $centralUser['tc_no'] ?? null;
                if (empty($incomingTc) && preg_match('/^[0-9]{10,11}@/', $centralUser['email'])) {
                    $incomingTc = explode('@', $centralUser['email'])[0];
                }
                $incomingRegNo = $centralUser['registration_no'] ?? null;

                // --- WORKFLOW EŞLEŞTİRME MANTIĞI ---
                /** @var User|null $user */
                $user = $usersByEmail->get($centralUser['email']) ??
                        (!empty($incomingTc) ? $usersByTc->get($incomingTc) : null);

                // --- MÜŞTERİ FİLTRESİ (is_customer = true) ---
                // Merkezi sistemdeki müşteriler iç doküman yönetim sistemine (DMS) asla dahil edilmez.
                if ($this->isCentralCustomer($centralUser)) {
                    $skippedCustomers++;

                    // Daha önceki senkronizasyonlarda içeri alınmış bir müşteri hesabı varsa
                    // (Admin/Super Admin koruması altında) pasife çek ve soft-delete et.
                    if ($user && !$user->trashed() && (int) $user->id !== 1 && !$user->hasAnyRole(['Super Admin', 'Admin'])) {
                        $user->update(['is_active' => false]);
                        $user->delete();
                        $deactivatedCustomers++;
                    }
                    continue;
                }

                // --- DMS ÇAKIŞMA ÇÖZÜCÜ (UNIQUE KALKANI) ---
                // Eğer TC veya E-posta başka bir hayalet hesapta kalmışsa, hata vermemesi için onu null yap.
                $targetId = $user ? $user->id : 0;

                if (!empty($incomingTc)) {
                    $conflictTc = User::withTrashed()->where('tc_no', $incomingTc)->where('id', '!=', $targetId)->first();
                    if ($conflictTc) $conflictTc->update(['tc_no' => null]);
                }

                if (!empty($incomingRegNo)) {
                    $conflictReg = User::withTrashed()->where('registration_no', $incomingRegNo)->where('id', '!=', $targetId)->first();
                    if ($conflictReg) $conflictReg->update(['registration_no' => null]);
                }

                $newEmail = $centralUser['email'];
                if ($user) {
                    if (preg_match('/^[0-9]{10,11}@/', $newEmail) && !preg_match('/^[0-9]{10,11}@/', $user->email ?? '')) {
                        $newEmail = $user->email; 
                    }
                }

                if (!empty($newEmail)) {
                    $conflictEmail = User::withTrashed()->where('email', $newEmail)->where('id', '!=', $targetId)->first();
                    if ($conflictEmail) $conflictEmail->update(['email' => 'conflict_' . time() . '_' . $conflictEmail->email]);
                }
                // ------------------------------------------

                $rawDeptId = $centralUser['department']['id'] ?? null;
                $rawDeptName = $centralUser['department']['name'] ?? null;
                $incomingDeptId = null;

                if ($rawDeptId !== null && $validDepartmentIds->has((int) $rawDeptId)) {
                    $incomingDeptId = (int) $rawDeptId;
                } elseif (!empty($rawDeptName)) {
                    // Mükerrer MYS departmanı kanonik kayda birleştirildiyse isim üzerinden kanonik ID'yi çöz
                    $normName = $dedupService->normalizeName((string) $rawDeptName);
                    $incomingDeptId = $deptIdByNormName[$normName] ?? null;
                }

                if ($user) {
                    // 1. MEVCUT KULLANICIYI GÜNCELLE
                    if ($user->trashed()) {
                        $user->restore();
                    }

                    $user->update([
                        'tc_no'           => $incomingTc ?? $user->tc_no,
                        'registration_no' => $incomingRegNo ?? $user->registration_no,
                        'name'            => $centralUser['name'],
                        'email'           => $newEmail,
                        'is_active'       => $centralUser['is_active'] ?? true,
                        'department_id'   => $incomingDeptId ?? $user->department_id,
                    ]);

                    // Mevcut DMS rolünü ASLA ezme; yalnızca hiç rolü atanmamışsa varsayılan rolü ver
                    if ($user->roles->isEmpty()) {
                        $user->assignRole($defaultRole);
                        $user->setRelation('roles', collect([$defaultRole]));
                    }

                    $syncedCount++;
                } else {
                    // 2. YENİ KULLANICI EKLE (Varsayılan DMS rolü: Standart Kullanıcı)
                    $newUser = User::create([
                        'name'            => $centralUser['name'],
                        'email'           => $newEmail,
                        'password'        => $dummyPassword,
                        'tc_no'           => $incomingTc,
                        'registration_no' => $incomingRegNo,
                        'is_active'       => $centralUser['is_active'] ?? true,
                        'department_id'   => $incomingDeptId,
                    ]);

                    $newUser->assignRole($defaultRole);
                    $newUser->setRelation('roles', collect([$defaultRole]));

                    $usersByEmail->put($newEmail, $newUser);
                    if (!empty($incomingTc)) {
                        $usersByTc->put($incomingTc, $newUser);
                    }

                    $syncedCount++;
                }
            }
        });

        $this->lastSyncStats = [
            'synced' => $syncedCount,
            'skipped_customers' => $skippedCustomers,
            'deactivated_customers' => $deactivatedCustomers,
            'has_customer_field' => $hasCustomerField,
        ];

        return $syncedCount;
    }
}
