<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;


class TaskClosureController extends Controller
{
    /**
     * 1. Personelin Görevi Kapatma ve Onaya Sunma Talebi
     */
    public function requestClosure(Request $request, Task $task)
    {
        Gate::authorize('requestClosure', $task);

        $rules = ['closure_note' => 'nullable|string|max:1000'];

        $closureFileRule = [
            'file',
            'max:10240',
            function ($attribute, $value, $fail) {
                if ($value instanceof \Illuminate\Http\UploadedFile) {
                    $err = app(\App\Services\UploadFileSecurityService::class)->validateUploadedFile($value);
                    if ($err !== null) {
                        $fail($err);
                    }
                }
            },
        ];

        // Şablonda "Belge Zorunlu" işaretlendiyse Validasyon kurallarını dinamik olarak sıkılaştır!
        if ($task->template->requires_document_on_closure) {
            $rules['closure_document'] = array_merge(['required'], $closureFileRule);
        } else {
            $rules['closure_document'] = array_merge(['nullable'], $closureFileRule);
        }

        $validated = $request->validate($rules);

        // Zararlı betikleri önleyen güvenli ve şifreli dosya yükleme (Public olmayan klasöre)
        $path = $task->closure_document_path;
        if ($request->hasFile('closure_document')) {
            $path = app(\App\Services\SecureStorageService::class)->storeUploadedFile(
                $request->file('closure_document'),
                'documents/tasks'
            );
        }

        $task->update([
            'status' => 'pending_closure_approval',
            'closure_note' => $validated['closure_note'] ?? null,
            'closure_document_path' => $path
        ]);
        $managers = $task->managers()->get(); // Task modelindeki managers() scope'unu kullanıyoruz
        if ($managers->isNotEmpty()) {
            /** @var \App\Models\User $user */
            $user = $request->user();

            $recipients = collect($managers);
            $activeDelegations = \App\Models\UserDelegation::with('proxy')
                ->whereIn('delegator_id', $managers->pluck('id')->all())
                ->where('is_active', true)
                ->where('start_date', '<=', now())
                ->where('end_date', '>=', now())
                ->get();

            foreach ($activeDelegations as $del) {
                if ($del->proxy && $del->proxy->is_active) {
                    $recipients->push($del->proxy);
                }
            }

            \Illuminate\Support\Facades\Notification::send($recipients->unique('id')->values(), new \App\Notifications\TaskClosureRequested($task, $user));
        }

        return back()->with('success', '✅ Kapatma talebiniz başarıyla oluşturuldu ve yönetici onayına sunuldu.');
    }

    /**
     * 2. Proje Yöneticisinin Talebi Onaylaması (Kalıcı Kapanış)
     */
    public function approveClosure(Task $task)
    {
        $delegatedManager = $this->authorizeManager($task);

        $lastStage = $task->template->stages()->reorder('sort_order', 'desc')->first();

        $updateData = ['status' => 'completed'];

        // Eğer bir son aşama tanımlıysa, görevi otomatik olarak oraya konumlandır
        if ($lastStage) {
            $updateData['current_stage_id'] = $lastStage->id;
        }

        $task->update($updateData);

        if ($delegatedManager) {
            $actorName = e(Auth::user()->name);
            $mgrName = e($delegatedManager->name);
            \App\Models\TaskLog::create([
                'task_id'     => $task->id,
                'user_id'     => Auth::id(),
                'action'      => 'closure_approved_delegated',
                'description' => "<strong>[VEKALETEN KAPANIŞ ONAYI]</strong> {$actorName}, bu görevin kapanışını izinde olan proje yöneticisi <strong>{$mgrName}</strong> adına onayladı.",
            ]);
        }

        return back()->with('success', '🏆 Süreç onaylandı, son sütuna taşındı ve başarıyla arşive kaldırıldı.');
    }

    /**
     * 3. Proje Yöneticisinin Talebi Reddetmesi (Aktife Geri Dönüş)
     */
    public function rejectClosure(Task $task)
    {
        $delegatedManager = $this->authorizeManager($task);

        $task->update([
            'status' => 'active',
            // İsteğe bağlı: Kapanış evraklarını sıfırlayabilirsin -> 'closure_document_path' => null
        ]);

        if ($delegatedManager) {
            $actorName = e(Auth::user()->name);
            $mgrName = e($delegatedManager->name);
            \App\Models\TaskLog::create([
                'task_id'     => $task->id,
                'user_id'     => Auth::id(),
                'action'      => 'closure_rejected_delegated',
                'description' => "<strong>[VEKALETEN KAPANIŞ REDDİ]</strong> {$actorName}, bu görevin kapanış talebini izinde olan proje yöneticisi <strong>{$mgrName}</strong> adına reddetti.",
            ]);
        }

        return back()->with('success', '⛔ Kapatma talebi reddedildi. Süreç tekrar Kanban tahtasına (Aktif) alındı.');
    }

    /**
     * 4. Kanıt Niteliğindeki Evrakı Güvenli İndirme/Görüntüleme
     */
    public function downloadDocument(Task $task)
    {
        // Yetki: İşi görebilenler indirebilir (Policy kalkanı)
        Gate::authorize('view', $task);

        $secureStorage = app(\App\Services\SecureStorageService::class);
        if (!$task->closure_document_path || !$secureStorage->exists($task->closure_document_path)) {
            abort(404, 'Belge sunucuda bulunamadı.');
        }

        $mime = $secureStorage->resolveMimeType($task->closure_document_path);
        return $secureStorage->downloadResponse(
            $task->closure_document_path,
            basename($task->closure_document_path),
            ['Content-Type' => $mime]
        );
    }

    /**
     * Helper: İşlemi yapan kişi bu Ad-Hoc ekibin Yöneticisi (Manager) veya aktif vekili mi?
     * Vekaleten işlem yapılıyorsa asıl yönetici User modelini döner, aksi halde null.
     */
    private function authorizeManager(Task $task): ?\App\Models\User
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user->hasRole('Super Admin') || $task->managers()->where('user_id', $user->id)->exists()) {
            return null;
        }

        $delegatorIds = $user->getActiveDelegatorIds();
        if (!empty($delegatorIds)) {
            $delegatedManager = $task->managers()->whereIn('user_id', $delegatorIds)->first();
            if ($delegatedManager) {
                return $delegatedManager;
            }
        }

        abort(403, 'Güvenlik İhlali: Bu işi sadece projenin atanan Yöneticisi (veya aktif vekili) onaylayabilir veya reddedebilir.');
    }
    /**
     * GÖREVİ YENİDEN AÇMA (RE-OPEN) MEKANİZMASI
     */
    public function reopenTask(Request $request, Task $task)
    {
        // 1. Zaten var olan kendi metodumuzu kullanıyoruz (DRY Prensibi)
        $this->authorizeManager($task);

        // 2. Sistemsel Mantık Kontrolü (Sadece arşivdekiler açılabilir)
        if ($task->status !== 'completed') {
            return back()->with('error', 'Sadece tamamlanmış ve arşivlenmiş görevler yeniden açılabilir.');
        }

        // 3. Durum Değişimi ve İlk Aşamaya Döndürme
        $oldStatus = $task->status;
        $firstStage = $task->template->stages()->orderBy('sort_order', 'asc')->first();

        // TaskObserver ile mükerrer log oluşmaması için updateQuietly kullanılır; task_reopened logu aşağıda yazılır
        $task->updateQuietly([
            'status' => 'active',
            'current_stage_id' => $firstStage ? $firstStage->id : $task->current_stage_id,
        ]);

        // 4. Denetim İzi (Audit Log) - Yalan Söylemez Kurumsal Ayak İzi
        \App\Models\TaskLog::create([
            'task_id' => $task->id,
            'user_id' => Auth::id(), // SOLID: Global auth() yerine $request->user()->id de yazılabilir
            'action' => 'task_reopened',
            'description' => "Süreç Yönetici (<strong>" . Auth::user()->name . "</strong>) tarafından arşivden çıkarılarak yeniden aktifleştirildi.",
            'old_data' => ['status' => $oldStatus],
            'new_data' => ['status' => 'active', 'stage_id' => $task->current_stage_id],
            'ip_address' => $request->ip()
        ]);

        return back()->with('success', '🔄 Süreç başarıyla arşivden çıkarıldı ve Kanban tahtasına geri alındı.');
    }
}
