<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserDelegation;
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

        $given = $user->givenDelegations()->with('proxy')->orderByDesc('created_at')->get();
        $received = $user->receivedDelegations()->with('delegator')->orderByDesc('created_at')->get();
        $users = User::where('is_active', true)->where('id', '!=', $user->id)->orderBy('name')->get();

        // Admin / Super Admin unutulmuş veya çakışan aktif/gelecek vekaletleri denetleyip sonlandırabilir
        $allActiveDelegations = $isAdmin
            ? UserDelegation::with(['delegator', 'proxy'])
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
            'end_date'   => 'required|date|after:start_date',
            'reason'     => 'required|string|max:255',
        ], [
            'proxy_id.required'   => 'Lütfen vekalet vereceğiniz personeli seçin.',
            'proxy_id.not_in'     => 'Kendi kendinize vekalet tanımlayamazsınız.',
            'proxy_id.exists'     => 'Vekil olarak seçilen kullanıcı aktif değil veya sistemde bulunmuyor.',
            'start_date.required' => 'Vekalet başlangıç tarihi zorunludur.',
            'end_date.after'      => 'Bitiş tarihi, başlangıç tarihinden daha ileri bir zaman olmalıdır.',
            'reason.required'     => 'Vekalet sebebi boş geçilemez (Örn: Yıllık İzin, Sağlık Raporu).',
        ]);

        $proxyId = (int) $validated['proxy_id'];
        $startDate = Carbon::parse($validated['start_date']);
        $endDate = Carbon::parse($validated['end_date']);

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

        // 3. Vekaleti kaydet
        $delegation = UserDelegation::create([
            'delegator_id' => $delegatorId,
            'proxy_id'     => $proxyId,
            'start_date'   => $startDate,
            'end_date'     => $endDate,
            'reason'       => $validated['reason'],
            'is_active'    => true,
        ]);

        $proxyUser = User::find($proxyId);

        // 4. Denetim İzi (AuditLog) kaydı
        AuditLog::create([
            'user_id'        => $delegatorId,
            'event'          => 'delegation_created',
            'auditable_type' => UserDelegation::class,
            'auditable_id'   => $delegation->id,
            'new_values'     => [
                'delegator_id' => $delegatorId,
                'proxy_id'     => $proxyId,
                'proxy_name'   => $proxyUser?->name,
                'start_date'   => $startDate->toDateTimeString(),
                'end_date'     => $endDate->toDateTimeString(),
                'reason'       => $validated['reason'],
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        // 5. Vekile bildirim gönder
        if ($proxyUser) {
            $proxyUser->notify(new NewDelegationAssigned($delegation));
        }

        return back()->with('success', 'Vekalet başarıyla tanımlandı. İş akışlarınız bu tarihler arasında vekilinize yönlendirilecektir.');
    }

    public function destroy(Request $request, UserDelegation $delegation): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $isAdmin = $user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']);

        // Vekaleti veren kişi veya Super Admin / Admin iptal edebilir
        if ((int) $delegation->delegator_id !== (int) $user->id && !$isAdmin) {
            abort(403, 'Bu vekaleti iptal etme yetkiniz bulunmamaktadır.');
        }

        $delegation->loadMissing(['delegator', 'proxy']);
        $delegationId = $delegation->id;

        $oldValues = [
            'delegator_id'   => $delegation->delegator_id,
            'delegator_name' => $delegation->delegator?->name,
            'proxy_id'       => $delegation->proxy_id,
            'proxy_name'     => $delegation->proxy?->name,
            'start_date'     => $delegation->start_date?->toDateTimeString(),
            'end_date'       => $delegation->end_date?->toDateTimeString(),
            'reason'         => $delegation->reason,
        ];

        $delegation->delete();

        AuditLog::create([
            'user_id'        => $user->id,
            'event'          => 'delegation_cancelled',
            'auditable_type' => UserDelegation::class,
            'auditable_id'   => $delegationId,
            'old_values'     => $oldValues,
            'new_values'     => [
                'cancelled_by_admin' => (int) $oldValues['delegator_id'] !== (int) $user->id,
            ],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return back()->with('success', 'Vekalet başarıyla iptal edildi.');
    }
}
