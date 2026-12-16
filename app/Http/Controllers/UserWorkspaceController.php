<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use App\Models\User;
use App\Services\UserWorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserWorkspaceController extends Controller
{
    public function __construct(
        protected UserWorkspaceService $workspaceService
    ) {}

    /**
     * Klasörü kullanıcının kişisel çalışma masasına sabitler veya kaldırır.
     */
    public function togglePinFolder(Request $request, Folder $folder): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $canSee = Folder::visibleTo($user)->where('id', $folder->id)->exists();
        if (!$canSee) {
            abort(403, 'Bu klasörü sabitleme yetkiniz bulunmuyor.');
        }

        $result = $this->workspaceService->togglePinnedFolder($user, $folder);

        if ($request->expectsJson() || $request->ajax()) {
            $status = !empty($result['limit_reached']) ? 422 : 200;
            return response()->json($result, $status);
        }

        $flashType = !empty($result['limit_reached']) ? 'warning' : 'success';
        return back()->with($flashType, $result['message']);
    }

    /**
     * Kullanıcının "Son Baktıklarım" geçmişini temizler.
     */
    public function clearRecent(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $this->workspaceService->clearRecent($user);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['cleared' => true, 'message' => 'Son baktıklarınız temizlendi.']);
        }

        return back()->with('success', 'Son baktıklarınız temizlendi.');
    }
}
