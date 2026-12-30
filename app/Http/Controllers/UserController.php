<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Department;
use Spatie\Permission\Models\Role;
use App\Http\Requests\UpdateUserRequest;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Exception;

class UserController extends Controller
{
    /**
     * Bağımlılık Enjeksiyonu
     */
    public function __construct(protected UserService $userService) {}

    public function index(Request $request): View
    {
        // Gelen filtre parametrelerini dizi olarak al
        $filters = $request->only(['q', 'department_id', 'role', 'status']);

        $users = User::with(['department', 'roles'])
            ->advancedFilter($filters) // Yeni yazdığımız scope'u çağırdık
            ->orderBy('name', 'asc')
            ->paginate(50)
            ->withQueryString(); // Sayfalama butonlarının filtreleri unutmaması için kritik

        // Dropdown menüleri doldurmak için gerekli veriler
        $departments = Department::orderBy('name')->get();
        $roles = Role::orderBy('name')->get();

        return view('users.index', compact('users', 'departments', 'roles'));
    }

    public function show(User $user): RedirectResponse
    {
        return redirect()->route('profile.show', $user->id);
    }

    public function create(): View
    {
        $rolesQuery = Role::withCount('permissions')
            ->orderBy('hierarchy_level', 'desc')
            ->orderBy('name');

        $roles = Auth::user()->hasRole('Super Admin')
            ? $rolesQuery->get()
            : $rolesQuery->where('name', '!=', 'Super Admin')->get();

        $departments = Department::orderBy('unit')->orderBy('name')->get()->groupBy('unit');

        return view('users.create', compact('roles', 'departments'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'tc_no' => 'nullable|string|max:11|unique:users,tc_no',
            'registration_no' => 'nullable|string|max:50|unique:users,registration_no',
            'password' => 'required|min:6',
            'department_id' => 'nullable|exists:departments,id',
            'roles' => 'required|array',
            'roles.*' => 'exists:roles,name'
        ]);

        if (in_array('Super Admin', $validated['roles']) && !Auth::user()->hasRole('Super Admin')) {
            abort(403, 'Bu rolü atama yetkiniz yok.');
        }

        $this->userService->createUser($validated, $validated['roles']);

        return redirect()->route('users.index')->with('success', 'Kullanıcı başarıyla oluşturuldu.');
    }

    public function edit(User $user): View
    {
        $departments = Department::orderBy('unit')->orderBy('name')->get()->groupBy('unit');

        $rolesQuery = Role::withCount('permissions')
            ->orderBy('hierarchy_level', 'desc')
            ->orderBy('name');

        $roles = Auth::user()->hasRole('Super Admin')
            ? $rolesQuery->get()
            : $rolesQuery->where('name', '!=', 'Super Admin')->get();

        $userRoles = $user->roles->pluck('name')->toArray();

        return view('users.edit', compact('user', 'departments', 'roles', 'userRoles'));
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        try {
            $data = $request->validated();
            $data['is_active'] = $request->has('is_active');
            $data['can_manage_acl'] = $request->has('can_manage_acl');

            $hasAclPermission = Auth::user()->hasAnyRole(['Super Admin', 'Admin']);

            $this->userService->updateUser($user, $data, $request->input('roles', []), $hasAclPermission);

            return redirect()->route('users.index')->with('success', 'Kullanıcı başarıyla güncellendi.');
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Kullanıcı güncellenemedi: ' . $e->getMessage());
        }
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Kendi hesabınızı silemezsiniz.');
        }

        try {
            $user->delete(); // Soft delete uygulanır
            return back()->with('success', 'Kullanıcı sistemden başarıyla silindi.');
        } catch (Exception $e) {
            return back()->with('error', 'Kullanıcı silinemedi: ' . $e->getMessage());
        }
    }

    /**
     * ONAY BEKLEYENLER SAYFASI
     */
    public function onayBekleyenler(): View
    {
        $bekleyenler = User::with('department')->where('is_active', false)->latest()->get();
        $departments = Department::orderBy('name')->get();
        $roles = Role::where('name', '!=', 'Super Admin')->get();

        return view('users.bekleyen_basvurular', compact('bekleyenler', 'departments', 'roles'));
    }

    /**
     * BAŞVURUYU ONAYLA VE MERKEZE BİLDİR
     * DİKKAT: P1132 Hatası çözümü için 'int $id' tip belirtimi eklendi!
     */
    public function basvuruOnayla(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'role' => 'required|exists:roles,name',
            'department_id' => 'required|exists:departments,id'
        ]);

        if ($validated['role'] === 'Super Admin' && !Auth::user()->hasRole('Super Admin')) {
            abort(403, 'Bu rolü atama yetkiniz yok.');
        }

        try {
            // İş mantığı ve Dış API çağrısı tamamen Servise devredildi.
            $user = $this->userService->approveApplication($id, $validated);

            return redirect()->route('users.onay_bekleyenler')
                ->with('success', $user->name . ' başarıyla onaylandı ve Merkez ile eşitlendi!');
        } catch (Exception $e) {
            return redirect()->route('users.onay_bekleyenler')
                ->with('error', "Kullanıcı DMS'te onaylandı FAKAT Merkez API güncellenemedi! Sebep: " . $e->getMessage());
        }
    }

    /**
     * BAŞVURUYU REDDET VE SİL
     */
    public function basvuruReddet(int $id): RedirectResponse
    {
        try {
            $user = $this->userService->rejectApplication($id);

            return redirect()->route('users.onay_bekleyenler')
                ->with('success', $user->name . ' başvurusu reddedildi ve listeden kaldırıldı.');
        } catch (Exception $e) {
            return redirect()->route('users.onay_bekleyenler')
                ->with('error', 'Başvuru reddedilirken hata oluştu: ' . $e->getMessage());
        }
    }

    /**
     * YÖNETİCİ KASA ŞİFRESİ SIFIRLAMA (Super Admin / Admin)
     * Kurumsal e-postasına erişemeyen veya kasa şifresini unutan personelin vault_password alanını sıfırlar.
     */
    public function resetVaultPassword(Request $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = Auth::user();

        if (!$actor->hasAnyRole(['Super Admin', 'Admin'])) {
            abort(403, 'Bu işlem için yalnızca Super Admin veya Admin yetkilidir.');
        }

        // Hiyerarşi Kalkanı: Normal Admin bir Super Admin'in kasa şifresini sıfırlayamaz
        if ($user->hasRole('Super Admin') && !$actor->hasRole('Super Admin')) {
            abort(403, 'Güvenlik İhlali: Bir Super Admin hesabının kasa şifresini yalnızca Super Admin sıfırlayabilir.');
        }

        if (empty($user->vault_password)) {
            return back()->with('info', "{$user->name} kullanıcısının zaten tanımlı bir özel kasa şifresi bulunmuyor.");
        }

        $user->update(['vault_password' => null]);

        if ((int) $user->id === (int) $actor->id) {
            $request->session()->forget('vault_unlocked_until');
        }

        \App\Models\AuditLog::create([
            'user_id'        => $actor->id,
            'event'          => 'vault_password_reset_by_admin',
            'auditable_type' => User::class,
            'auditable_id'   => $user->id,
            'new_values'     => [
                'target_user_id'    => $user->id,
                'target_user_name'  => $user->name,
                'target_user_email' => $user->email,
                'reset_by'          => $actor->name,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', "🔐 {$user->name} kullanıcısının özel kasa şifresi sıfırlandı. Kullanıcı bir sonraki girişinde /profile/vault-security sayfasından yeni şifresini belirleyebilir.");
    }
}
