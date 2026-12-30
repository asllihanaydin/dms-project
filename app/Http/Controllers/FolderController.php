<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FolderController extends Controller
{
    /**
     * ANA DİZİN: Sadece Parent'ı olmayan kök klasörleri getirir.
     */
    public function index()
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        // Klasörleri çekerken departments ilişkisini de alıyoruz (N+1 problemi olmasın diye)
        $folders = Folder::visibleTo($user)
            ->whereNull('parent_id')
            ->with('departments')
            ->orderBy('name')
            ->get();
        $departments = \App\Models\Department::orderBy('name')->get();
        $frequentEmails = app(\App\Services\DocumentService::class)->getFrequentExternalEmails($user->id);

        return view('folders.index', compact('folders', 'departments', 'frequentEmails'));
    }

    /**
     * KLASÖR İÇİ: Alt klasörleri ve içindeki belgeleri getirir.
     */
    public function show(Folder $folder)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $folder->load('departments');

        // --- VEKALET KİMLİK KARTLARINI ÇIKART ---
        $delegatorIds = $user->getActiveDelegatorIds();
        $allUserIds = array_merge([$user->id], $delegatorIds);
        $delegators = \App\Models\User::with('roles')->whereIn('id', $delegatorIds)->get();

        $allDeptIds = array_filter(array_merge([$user->department_id], $delegators->pluck('department_id')->toArray()));
        $allRoleIds = array_merge($user->roles->pluck('id')->toArray(), $delegators->flatMap->roles->pluck('id')->toArray());

        // 1. GÜÇ KONTROLLERİ (Closure içine \App\Models\User ekledik)
        $isAdmin = $user->id === 1 || $user->hasAnyRole(['Super Admin', 'Admin']) ||
            $delegators->contains(function (\App\Models\User $d) {
                return $d->id === 1 || $d->hasAnyRole(['Super Admin', 'Admin']);
            });

        $safeHasViewAll = static function (\App\Models\User $u): bool {
            try {
                return $u->hasPermissionTo('document.view_all');
            } catch (\Throwable) {
                return false;
            }
        };

        $hasViewAll = $safeHasViewAll($user) || $delegators->contains($safeHasViewAll);

        $isGlobalFolder = $folder->departments->isEmpty();
        $isMyDepartment = $folder->departments->whereIn('id', $allDeptIds)->isNotEmpty();

        // Zırh Delici 1: Granular Yetki
        $hasGranularAccess = $folder->specificUsers()->whereIn('users.id', $allUserIds)->exists();

        // Zırh Delici 2: Matris Kontrolü (Varsa)
        $hasRoleRestrictions = $folder->rolePermissions()->exists();
        $hasMatrixAccess = false;

        if ($hasRoleRestrictions) {
            $hasMatrixAccess = $folder->rolePermissions()
                ->whereIn('role_id', $allRoleIds)
                ->where('can_view', true)
                ->exists();
        }

        // --- ERİŞİM KARARI (KARAR AĞACI) ---
        $canAccess = false;

        if ($isAdmin || $hasViewAll) {
            $canAccess = true; // Yöneticiler ve Süper Okuyucular her yere girer
        } elseif ($hasGranularAccess) {
            $canAccess = true; // VIP (Özel yetkili) biletliler her yere girer
        } else {
            // DEPARTMAN İZOLASYONU (Ana Kapı)
            if ($isGlobalFolder || $isMyDepartment) {
                // Departman engeli aşıldı! Şimdi iç kilit olan Matrise bak.
                if ($hasRoleRestrictions) {
                    $canAccess = $hasMatrixAccess; // Matris varsa ona uy
                } else {
                    $canAccess = true; // Matris yoksa serbest
                }
            } else {
                // Departman uymuyor, granular izin de yok. KESİN RET! Matrise bakmaya gerek bile yok.
                $canAccess = false;
            }
        }

        if (!$canAccess) {
            abort(403, 'Bu klasöre erişim yetkiniz bulunmuyor (Departman İzolasyonu veya Yetki Matrisi Kısıtlaması).');
        }

        // Kişisel "Son Baktıklarım" geçmişine kaydet
        app(\App\Services\UserWorkspaceService::class)->recordVisit($user, 'folder', $folder->id);

        // 2. Alt Klasörler (N+1 önlemek için withCount('children') eklendi)
        $subfolders = $folder->children()
            ->visibleTo($user)
            ->withCount('children')
            ->orderBy('name')
            ->get();

        // 3. İçindeki Belgeler (Sayfalandırılmış ve Eager Loaded)
        $documents = $folder->documents()
            ->with(['documentType', 'currentVersion.createdBy'])
            ->authorizedForUser($user)
            ->latest()
            ->paginate(24)
            ->withQueryString();

        // 4. Breadcrumb (Yol İzi)
        $breadcrumbs = $folder->getBreadcrumbs();

        // 5. EKLENEN KISIM: Alt klasör oluşturma formundaki Checkbox'lar için tüm departmanlar
        $departments = \App\Models\Department::orderBy('name')->get();
        $flatFolders = app(\App\Services\FolderService::class)->getFlatFolderList();
        $tags = \App\Models\Tag::orderBy('name')->get();
        $frequentEmails = app(\App\Services\DocumentService::class)->getFrequentExternalEmails($user->id);

        $canViewFolderExternalShares = $isAdmin
            || $user->hasAnyRole(['Direktör', 'Müdür'])
            || $user->can('update', $folder)
            || $folder->externalShares()->where('created_by', $user->id)->exists();

        $folderExternalShares = $canViewFolderExternalShares
            ? $folder->externalShares()->with(['creator', 'revokedBy'])->latest()->get()
            : collect();

        return view('folders.show', compact(
            'folder',
            'subfolders',
            'documents',
            'breadcrumbs',
            'departments',
            'flatFolders',
            'tags',
            'frequentEmails',
            'canViewFolderExternalShares',
            'folderExternalShares'
        ));
    }

    /**
     * Klasörü (ve isteğe bağlı tüm alt klasör ağacını) dış paydaş(lar) ile güvenli link üzerinden paylaşır.
     */
    public function shareExternal(Request $request, Folder $folder)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        // Kullanıcının bu klasörü görme yetkisi var mı?
        $canAccess = Folder::visibleTo($user)->where('id', $folder->id)->exists();
        if (!$canAccess) {
            abort(403, 'Bu klasörü paylaşma yetkiniz bulunmuyor.');
        }

        $validated = $request->validate([
            'external_emails' => ['required', 'array', 'min:1'],
            'external_emails.*' => ['email'],
            'include_subfolders' => ['nullable', 'boolean'],
            'external_note' => ['nullable', 'string', 'max:1000'],
            'external_expires_at' => ['nullable', 'date', 'after:today'],
            'external_pin' => ['nullable', 'string', 'min:4', 'max:12'],
            'external_max_views' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ], [
            'external_emails.required' => __('Lütfen en az bir geçerli e-posta adresi girin.'),
            'external_emails.*.email' => __('Girdiğiniz değerlerden biri geçerli bir e-posta adresi değil.'),
            'external_expires_at.after' => __('Geçerlilik tarihi bugünden sonraki bir tarih olmalıdır.'),
            'external_pin.min' => __('PIN kodu en az 4 karakter olmalıdır.'),
            'external_pin.max' => __('PIN kodu en fazla 12 karakter olmalıdır.'),
            'external_max_views.min' => __('Maksimum görüntüleme limiti en az 1 olmalıdır.'),
        ]);

        $includeSubfolders = $request->boolean('include_subfolders', true);
        $parsedExpiry = !empty($validated['external_expires_at'])
            ? \Illuminate\Support\Carbon::parse($validated['external_expires_at'])
            : null;
        $cleanPin = !empty($validated['external_pin']) ? trim((string) $validated['external_pin']) : null;
        $hashedPin = $cleanPin !== null ? \Illuminate\Support\Facades\Hash::make($cleanPin) : null;
        $encryptedPin = $cleanPin !== null ? \Illuminate\Support\Facades\Crypt::encryptString($cleanPin) : null;
        $maxViews = !empty($validated['external_max_views']) ? (int) $validated['external_max_views'] : null;
        $note = $validated['external_note'] ?? null;

        foreach ($validated['external_emails'] as $email) {
            $token = \Illuminate\Support\Str::random(64);

            $share = \App\Models\DocumentExternalShare::create([
                'document_id' => null,
                'folder_id' => $folder->id,
                'include_subfolders' => $includeSubfolders,
                'email' => $email,
                'token' => $token,
                'personal_note' => $note,
                'access_pin' => $hashedPin,
                'access_pin_encrypted' => $encryptedPin,
                'max_views' => $maxViews,
                'expires_at' => $parsedExpiry,
                'created_by' => $user->id,
            ]);

            \App\Models\AuditLog::create([
                'user_id' => $user->id,
                'event' => 'folder_external_shared',
                'auditable_type' => Folder::class,
                'auditable_id' => $folder->id,
                'new_values' => [
                    'share_id' => $share->id,
                    'email' => $email,
                    'include_subfolders' => $includeSubfolders,
                    'has_pin' => $cleanPin !== null,
                    'max_views' => $maxViews,
                    'expires_at' => $parsedExpiry?->toDateTimeString(),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            \Illuminate\Support\Facades\Notification::route('mail', $email)
                ->notify(new \App\Notifications\ExternalFolderSharedNotification(
                    $folder,
                    $token,
                    $note,
                    $cleanPin !== null,
                    $includeSubfolders
                ));
        }

        $scopeLabel = $includeSubfolders ? __('tüm alt klasörleri ve belgeleriyle birlikte') : __('içindeki belgelerle birlikte');
        $successMsg = "\"{$folder->name}\" klasörü ({$scopeLabel}) dış paydaş(lar) ile başarıyla paylaşıldı.";

        if ($cleanPin !== null) {
            return back()
                ->with('success', $successMsg)
                ->with('shared_pin_notice', [
                    'pin' => $cleanPin,
                    'emails' => implode(', ', $validated['external_emails']),
                    'doc_title' => $folder->name . ' (Klasör)',
                ]);
        }

        return back()->with('success', $successMsg);
    }

    /**
     * YENİ KLASÖR OLUŞTURMA (Akıllı Kalıtım ve Departman İzolasyonu)
     */
    public function store(Request $request)
    {
        // 1. Gelen Veriyi Sıkı Bir Şekilde Doğrula
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:folders,id',
            'prefix' => 'nullable|string|max:20', // Prefix alanını unutmuyoruz!
            'department_ids' => 'nullable|array', // Çoklu seçim (Checkbox) için
            'department_ids.*' => 'exists:departments,id' // Seçilen ID'ler gerçek mi?
        ]);

        // Yetki Kontrolü: Alt klasör ise parent klasörde createSubfolder yetkisi, kök klasör ise Admin/ACL yetkisi aranır
        if (!empty($validatedData['parent_id'])) {
            $parentFolder = Folder::findOrFail($validatedData['parent_id']);
            \Illuminate\Support\Facades\Gate::authorize('createSubfolder', $parentFolder);
        } else {
            /** @var \App\Models\User $currentUser */
            $currentUser = Auth::user();
            if ($currentUser->id !== 1 && !$currentUser->hasAnyRole(['Super Admin', 'Admin']) && !$currentUser->can_manage_acl) {
                abort(403, 'Ana dizinde (kök) klasör oluşturma yetkiniz bulunmamaktadır.');
            }
        }

        try {
            // 2. Klasörün Temel Bilgilerini Kaydet
            $folder = Folder::create([
                'name' => $validatedData['name'],
                'parent_id' => $validatedData['parent_id'] ?? null,
                'prefix' => $validatedData['prefix'] ?? null,
            ]);

            // 3. MİRAS ALMA VEYA YENİ ATAMA MANTIĞI (Pivot Tablo Senkronizasyonu)
            if (!empty($validatedData['parent_id'])) {
                // ALT KLASÖR İŞLEMİ:
                $parent = Folder::with('departments')->find($validatedData['parent_id']);

                // Eğer üst klasör kısıtlıysa (İzole ise), alt klasör de ZORUNLU olarak o kısıtlamayı miras alır.
                if ($parent && $parent->departments->count() > 0) {
                    $folder->departments()->sync($parent->departments->pluck('id')->toArray());
                }
                // Eğer üst klasör genel/açık ise ama bu alt klasöre özel departman seçildiyse:
                else if (!empty($validatedData['department_ids'])) {
                    $folder->departments()->sync($validatedData['department_ids']);
                }
            } else {
                // ANA DİZİN (KÖK KLASÖR) İŞLEMİ:
                // Modaldan (index.blade.php) seçilen departmanları Pivot Tabloya yaz (Sync)
                if (!empty($validatedData['department_ids'])) {
                    $folder->departments()->sync($validatedData['department_ids']);
                }
            }

            return back()->with('success', '📁 Klasör ve erişim kuralları başarıyla oluşturuldu.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Klasör oluşturma hatası: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Klasör oluşturulurken bir hata meydana geldi: ' . $e->getMessage());
        }
    }
    /**
     * Klasör düzenleme formunu gösterir.
     */
    public function edit(Folder $folder, \App\Services\FolderService $folderService)
    {
        // Sadece yetkili kişiler klasör düzenleyebilir
        \Illuminate\Support\Facades\Gate::authorize('update', $folder);

        // ZIRHLI LİSTEYİ SERVİSTEN ÇEK
        $flatFolders = $folderService->getFlatFolderList();

        // Kendisini (Inception/Sonsuz Döngü) engellemek için listeden çıkart
        if (isset($flatFolders[$folder->id])) {
            unset($flatFolders[$folder->id]);
        }

        $departments = \App\Models\Department::orderBy('name')->get();
        $folderDepartmentIds = $folder->departments->pluck('id')->toArray();

        return view('folders.edit', compact('folder', 'flatFolders', 'departments', 'folderDepartmentIds'));
    }

    /**
     * Klasör bilgilerini günceller.
     */
    public function update(Request $request, Folder $folder)
    {
        \Illuminate\Support\Facades\Gate::authorize('update', $folder);

        $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:folders,id',
            'prefix' => 'nullable|string|max:20',
            'department_ids' => 'nullable|array',
            'department_ids.*' => 'exists:departments,id'
        ]);

        // Mantık Kalkanı: Klasör kendisinin veya kendi alt klasörünün içine taşınamaz
        if ($request->filled('parent_id')) {
            if ((int) $request->parent_id === (int) $folder->id) {
                return back()->with('error', 'Bir klasör kendisinin alt klasörü yapılamaz.');
            }

            $ancestor = Folder::find($request->parent_id);
            while ($ancestor) {
                if ((int) $ancestor->id === (int) $folder->id) {
                    return back()->with('error', 'Bir klasör kendi alt klasörlerinden birinin içine taşınamaz.');
                }
                $ancestor = $ancestor->parent;
            }
        }

        $folder->update([
            'name' => $request->name,
            'parent_id' => $request->parent_id,
            'prefix' => $request->prefix,
        ]);


        // DEPARTMAN SENKRONİZASYONU VE ALT KLASÖRLERE KASKAT AKTARIM (Güvenlik Mirası)
        $syncedDeptIds = [];
        if (empty($request->parent_id)) {
            // Sadece kök klasörse departmanları güncelle
            if ($request->has('department_ids') && is_array($request->department_ids)) {
                $syncedDeptIds = array_values(array_unique(array_map('intval', $request->department_ids)));
                $folder->departments()->sync($syncedDeptIds);
            } else {
                $folder->departments()->detach(); // Hiçbir şey seçilmediyse global yap
            }
        } else {
            // Alt klasörse üst klasörün departmanlarını ZORLA miras al
            $parent = Folder::with('departments')->find($request->parent_id);
            if ($parent && $parent->departments->count() > 0) {
                $syncedDeptIds = $parent->departments->pluck('id')->map(fn($id) => (int) $id)->all();
                $folder->departments()->sync($syncedDeptIds);
            } else {
                $folder->departments()->detach();
            }
        }

        // Alt klasörlerde eski/farklı departman kalıntısı (sızıntı) bırakmamak için tüm alt ağaca senkronize et
        $descendantIds = $folder->getDescendantFolderIds(false);
        if (!empty($descendantIds)) {
            $descendants = Folder::whereIn('id', $descendantIds)->get();
            foreach ($descendants as $descendant) {
                if (!empty($syncedDeptIds)) {
                    $descendant->departments()->sync($syncedDeptIds);
                } else {
                    $descendant->departments()->detach();
                }
            }
        }

        return redirect()->route('folders.show', $folder->id)
            ->with('success', '📁 Klasör başarıyla güncellendi.');
    }
    /**
     * Klasörü güvenli bir şekilde siler (Soft Delete).
     * Dolu klasörlerin silinmesini engeller.
     */
    public function destroy(Folder $folder)
    {
        // 1. Yetki Kontrolü (Policy)
        \Illuminate\Support\Facades\Gate::authorize('delete', $folder);

        // 2. KORUMA KALKANI: Klasör dolu mu?
        if ($folder->children()->count() > 0 || $folder->documents()->count() > 0) {
            return back()->with('error', '⛔ Bu klasör silinemez çünkü içinde alt klasörler veya belgeler bulunuyor. Lütfen önce içeriği boşaltın.');
        }

        try {
            $parentId = $folder->parent_id;

            // 3. Soft Delete İşlemi
            $folder->delete();

            // 4. Akıllı Yönlendirme (Kök klasörse ana sayfaya, alt klasörse üst klasöre dön)
            if ($parentId) {
                return redirect()->route('folders.show', $parentId)->with('success', '🗑️ Klasör başarıyla sistem arşivine kaldırıldı.');
            }
            return redirect()->route('folders.index')->with('success', '🗑️ Ana klasör başarıyla sistem arşivine kaldırıldı.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Klasör Silme Hatası: ' . $e->getMessage());
            return back()->with('error', 'Klasör silinirken bir hata oluştu: ' . $e->getMessage());
        }
    }
}
