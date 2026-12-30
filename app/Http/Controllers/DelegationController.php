<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserDelegation;
use App\Notifications\DelegationCancelled;
use App\Notifications\NewDelegationAssigned;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DelegationController extends Controller
{
    public function index(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $isAdmin = $user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']);

        $given = $user->givenDelegations()
            ->with(['proxy' => fn ($q) => $q->withTrashed()->with('department:id,name')])
            ->orderByDesc('created_at')
            ->get();

        $received = $user->receivedDelegations()
            ->with(['delegator' => fn ($q) => $q->withTrashed()->with('department:id,name')])
            ->orderByDesc('created_at')
            ->get();

        $users = User::with('department:id,name')
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'department_id']);

        // Admin / Super Admin kurum genelindeki aktif ve ileri tarihli vekaletleri denetleyip sonlandırabilir
        $allActiveDelegations = $isAdmin
            ? UserDelegation::with([
                'delegator' => fn ($q) => $q->withTrashed()->with('department:id,name'),
                'proxy'     => fn ($q) => $q->withTrashed()->with('department:id,name'),
            ])
                ->where('is_active', true)
                ->where('end_date', '>=', now())
                ->orderBy('end_date')
                ->get()
            : collect();

        return view('profile.delegations', compact('given', 'received', 'users', 'isAdmin', 'allActiveDelegations'));
    }

    public function store(Request $request): RedirectResponse
    {
        $delegatorId = (int) Auth::id();

        $validated = $request->validate([
            'proxy_id' => [
                'required',
                'integer',
                Rule::notIn([$delegatorId]),
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('is_active', true)->whereNull('deleted_at');
                }),
            ],
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after:start_date|after:now',
            'reason'     => 'required|string|max:255',
            'include_strictly_confidential' => 'nullable|boolean',
        ], [
            'proxy_id.required'   => 'Lütfen vekalet vereceğiniz personeli seçin.',
            'proxy_id.not_in'     => 'Kendi kendinize vekalet tanımlayamazsınız.',
            'proxy_id.exists'     => 'Vekil olarak seçilen kullanıcı aktif değil veya sistemde bulunmuyor.',
            'start_date.required' => 'Vekalet başlangıç tarihi zorunludur.',
            'end_date.required'   => 'Vekalet bitiş tarihi zorunludur.',
            'end_date.after'      => 'Bitiş tarihi, hem başlangıç tarihinden hem de şu andan daha ileri bir zaman olmalıdır.',
            'reason.required'     => 'Vekalet sebebi boş geçilemez (Örn: Yıllık İzin, Sağlık Raporu).',
        ]);

        $proxyId = (int) $validated['proxy_id'];
        $startDate = Carbon::parse($validated['start_date']);
        $endDate = Carbon::parse($validated['end_date']);

        // 0. Tarih güvenlik sınırları: geçmişe dönük eski tarih ve 180 günden uzun süresiz vekalet engeli
        if ($startDate->lt(now()->subHour())) {
            return back()->withInput()->withErrors([
                'start_date' => 'Vekalet başlangıç tarihi geçmişe dönük (1 saatten daha eski) olamaz.',
            ]);
        }

        if ($startDate->diffInDays($endDate) > 180) {
            return back()->withInput()->withErrors([
                'end_date' => 'Güvenlik politikası gereği tek seferde en fazla 180 günlük (6 ay) vekalet tanımlanabilir.',
            ]);
        }

        // 1. Aynı tarih aralığında mevcut bir vekaletle çakışma kontrolü
        $overlappingOwn = UserDelegation::where('delegator_id', $delegatorId)
            ->where('is_active', true)
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->first();

        if ($overlappingOwn) {
            return back()->withInput()->with(
                'error',
                'Seçilen tarih aralığında zaten tanımlı bir vekaletiniz bulunuyor (' .
                $overlappingOwn->start_date->format('d.m.Y H:i') . ' - ' . $overlappingOwn->end_date->format('d.m.Y H:i') .
                '). Önce mevcut vekaleti iptal edin veya çakışmayan bir aralık seçin.'
            );
        }

        // 2. Döngüsel vekalet kontrolü (A → B ve B → A aynı dönem için engellenir)
        $circularDelegation = UserDelegation::where('delegator_id', $proxyId)
            ->where('proxy_id', $delegatorId)
            ->where('is_active', true)
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->exists();

        if ($circularDelegation) {
            return back()->withInput()->with(
                'error',
                'Döngüsel vekalet engellendi: Seçtiğiniz personel bu tarih aralığında zaten size vekalet vermiş durumda.'
            );
        }

        // 3. Vekil seçilen kişi aynı tarih aralığında başka birine vekalet vermişse (izinli/raporluysa) engelle
        $proxyAlreadyAway = UserDelegation::with('proxy:id,name')
            ->where('delegator_id', $proxyId)
            ->where('is_active', true)
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->first();

        if ($proxyAlreadyAway) {
            return back()->withInput()->with(
                'error',
                'Vekil olarak seçtiğiniz personel bu tarih aralığında (' .
                $proxyAlreadyAway->start_date->format('d.m.Y H:i') . ' - ' . $proxyAlreadyAway->end_date->format('d.m.Y H:i') .
                ') zaten başka birine vekalet vermiş görünüyor. Lütfen müsait bir personel seçin.'
            );
        }

        // 3.5. Zincirleme vekalet koruması: İzne çıkmak isteyen kişi bu aralıkta zaten başka birinin vekili ise uyar/engelle
        $delegatorAlreadyProxy = UserDelegation::with('delegator:id,name')
            ->where('proxy_id', $delegatorId)
            ->where('is_active', true)
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->first();

        if ($delegatorAlreadyProxy) {
            $ownerName = $delegatorAlreadyProxy->delegator?->name ?? 'başka bir personel';
            return back()->withInput()->with(
                'error',
                "Zincirleme vekalet engellendi: Seçilen tarih aralığında ({$delegatorAlreadyProxy->start_date->format('d.m.Y H:i')} - {$delegatorAlreadyProxy->end_date->format('d.m.Y H:i')}) zaten {$ownerName} için vekil olarak atanmış durumdasınız. Vekalet yetkileri zincirleme aktarılamaz; izne çıkmadan önce ilgili vekaletin güncellenmesi veya iptal edilmesi gerekir."
            );
        }

        // 4. Vekaleti kaydet
        $includeVault = $request->boolean('include_strictly_confidential', false);

        $delegation = UserDelegation::create([
            'delegator_id'                  => $delegatorId,
            'proxy_id'                      => $proxyId,
            'start_date'                    => $startDate,
            'end_date'                      => $endDate,
            'reason'                        => trim($validated['reason']),
            'include_strictly_confidential' => $includeVault,
            'is_active'                     => true,
        ]);

        $delegation->load(['delegator:id,name', 'proxy:id,name']);
        $proxyUser = User::find($proxyId);

        // 5. Denetim İzi (AuditLog) kaydı
        AuditLog::create([
            'user_id'        => $delegatorId,
            'event'          => 'delegation_created',
            'auditable_type' => UserDelegation::class,
            'auditable_id'   => $delegation->id,
            'new_values'     => [
                'delegator_id'                  => $delegatorId,
                'proxy_id'                      => $proxyId,
                'proxy_name'                    => $proxyUser?->name,
                'start_date'                    => $startDate->toDateTimeString(),
                'end_date'                      => $endDate->toDateTimeString(),
                'reason'                        => $delegation->reason,
                'include_strictly_confidential' => $includeVault,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        // 6. Vekile bildirim gönder
        if ($proxyUser) {
            $proxyUser->notify(new NewDelegationAssigned($delegation));
        }

        return back()
            ->with('success', 'Vekalet başarıyla tanımlandı. İş akışlarınız bu tarihler arasında vekilinize yönlendirilecektir.')
            ->with('active_tab', 'tab-given');
    }

    public function destroy(Request $request, UserDelegation $delegation): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $isAdmin = $user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']);

        // Vekaleti veren kişi veya Super Admin / Admin iptal edebilir
        $isOwnDelegation = (int) $delegation->delegator_id === (int) $user->id;
        if (!$isOwnDelegation && !$isAdmin) {
            abort(403, 'Bu vekaleti iptal etme yetkiniz bulunmamaktadır.');
        }

        // Hiyerarşi Kalkanı: Normal Admin bir Super Admin'in vekaletini sonlandıramaz
        $delegation->loadMissing('delegator.roles');
        if (!$isOwnDelegation && $delegation->delegator?->hasRole('Super Admin') && !$user->hasRole('Super Admin')) {
            abort(403, 'Güvenlik İhlali: Bir Super Admin hesabının vekaletini yalnızca Super Admin sonlandırabilir.');
        }

        $returnTab = $request->input('active_tab', (int) $delegation->delegator_id === (int) $user->id ? 'tab-given' : 'tab-admin-all');

        if (!$delegation->is_active) {
            return back()->with('error', 'Bu vekalet zaten iptal edilmiş durumda.')->with('active_tab', $returnTab);
        }

        if ($delegation->end_date && now()->gt($delegation->end_date)) {
            return back()->with('error', 'Süresi dolmuş geçmiş vekalet kayıtları denetim izi gereği iptal edilemez veya silinemez.')->with('active_tab', $returnTab);
        }

        $delegation->loadMissing([
            'delegator' => fn ($q) => $q->withTrashed(),
            'proxy'     => fn ($q) => $q->withTrashed(),
        ]);

        $oldValues = [
            'delegator_id'   => $delegation->delegator_id,
            'delegator_name' => $delegation->delegator?->name,
            'proxy_id'       => $delegation->proxy_id,
            'proxy_name'     => $delegation->proxy?->name,
            'start_date'     => $delegation->start_date?->toDateTimeString(),
            'end_date'       => $delegation->end_date?->toDateTimeString(),
            'reason'         => $delegation->reason,
            'is_active'      => true,
        ];

        // ISO izlenebilirliği için kaydı fiziksel silmek yerine pasife (iptal) alıyoruz
        $delegation->update(['is_active' => false]);

        $cancelledByAdmin = (int) $oldValues['delegator_id'] !== (int) $user->id;

        AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'delegation_cancelled',
            'auditable_type' => UserDelegation::class,
            'auditable_id'   => $delegation->id,
            'old_values'     => $oldValues,
            'new_values'     => [
                'is_active'          => false,
                'cancelled_by_admin' => $cancelledByAdmin,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        // Vekile (ve yönetici iptal ettiyse asıl vekalet verene de) iptal bildirimi gönder
        if ($delegation->proxy && $delegation->proxy->is_active && (int) $delegation->proxy->id !== (int) $user->id) {
            $delegation->proxy->notify(new DelegationCancelled($delegation, $user->name, $cancelledByAdmin));
        }
        if ($cancelledByAdmin && $delegation->delegator && $delegation->delegator->is_active && (int) $delegation->delegator->id !== (int) $user->id) {
            $delegation->delegator->notify(new DelegationCancelled($delegation, $user->name, true));
        }

        return back()
            ->with('success', 'Vekalet başarıyla iptal edildi ve denetim geçmişine işlendi.')
            ->with('active_tab', $returnTab);
    }
}
