<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;


class DocumentPermissionController extends Controller
{
    /**
     * Belgeye yeni bir istisna yetki ekler ve AuditLog'a yazar.
     */
    public function store(Request $request, Document $document)
    {
        // Yetki: Bu belgenin yetkilerini yönetmeye hakkı var mı? (Admin veya Owner)
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin']) && ($document->currentVersion?->created_by !== Auth::id()) && !Auth::user()->can_manage_acl) {
            abort(403, 'Bu belgenin yetkilerini yönetme izniniz yok.');
        }

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'access_level' => 'required|in:read,edit'
        ]);

        $existing = $document->specificUsers()->where('users.id', $request->user_id)->first();
        $targetUser = User::find($request->user_id);

        // syncWithoutDetaching, aynı kullanıcı varsa üzerine yazar (update), yoksa ekler
        $document->specificUsers()->syncWithoutDetaching([
            $request->user_id => ['access_level' => $request->access_level]
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => $existing ? 'permission_updated' : 'permission_granted',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'old_values' => $existing ? [
                'user_id' => (int) $request->user_id,
                'user_name' => $targetUser?->name,
                'access_level' => $existing->pivot->access_level,
            ] : null,
            'new_values' => [
                'user_id' => (int) $request->user_id,
                'user_name' => $targetUser?->name,
                'access_level' => $request->access_level,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', 'Kullanıcıya belge için özel yetki başarıyla tanımlandı.');
    }

    /**
     * Belgeden istisna yetkisini siler ve AuditLog'a yazar.
     */
    public function destroy(Request $request, Document $document, User $user)
    {
        if (!Auth::user()->hasAnyRole(['Super Admin', 'Admin']) && ($document->currentVersion?->created_by !== Auth::id()) && !Auth::user()->can_manage_acl) {
            abort(403, 'Bu belgenin yetkilerini yönetme izniniz yok.');
        }

        $existing = $document->specificUsers()->where('users.id', $user->id)->first();
        $document->specificUsers()->detach($user->id);

        AuditLog::create([
            'user_id' => Auth::id(),
            'event' => 'permission_revoked',
            'auditable_type' => Document::class,
            'auditable_id' => $document->id,
            'old_values' => [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'access_level' => $existing?->pivot?->access_level ?? 'read',
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return back()->with('success', 'Özel yetki başarıyla kaldırıldı.');
    }
}
