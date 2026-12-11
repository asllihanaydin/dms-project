<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\SystemSetting;
use App\Services\PermissionSettingsService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SettingController extends Controller
{
    public function __construct(protected PermissionSettingsService $settingsService) {}

    public function index()
    {
        $privacyLevels = SystemSetting::getByKey('privacy_levels', [
            'public'                => 'Herkese Açık',
            'confidential'          => 'Departmana Özel',
            'strictly_confidential' => 'Çok Gizli',
        ]);

        $corePrivacyLevels = (array) config('dms.security.core_privacy_levels', [
            'public',
            'confidential',
            'strictly_confidential',
        ]);

        $usageCounts = Document::select('privacy_level', DB::raw('COUNT(*) as total'))
            ->groupBy('privacy_level')
            ->pluck('total', 'privacy_level');

        return view('admin.settings.index', compact(
            'privacyLevels',
            'corePrivacyLevels',
            'usageCounts'
        ));
    }

    public function storePrivacyLevel(Request $request)
    {
        $validated = $request->validate([
            'key'   => 'required|string|alpha_dash|max:50',
            'label' => 'required|string|max:255',
        ], [
            'key.required'   => 'Anahtar kod zorunludur.',
            'key.alpha_dash' => 'Anahtar kod yalnızca İngilizce harf, rakam, tire (-) ve alt çizgi (_) içerebilir.',
            'label.required' => 'Görünen etiket zorunludur.',
        ]);

        try {
            $normalizedKey = strtolower(trim($validated['key']));
            $label = trim($validated['label']);

            $this->settingsService->createPrivacyLevel($normalizedKey, $label);

            AuditLog::create([
                'user_id'        => Auth::id(),
                'event'          => 'privacy_level_created',
                'auditable_type' => SystemSetting::class,
                'auditable_id'   => 0,
                'new_values'     => ['key' => $normalizedKey, 'label' => $label],
                'ip_address'     => $request->ip(),
                'user_agent'     => $request->userAgent(),
            ]);

            return back()->with('success', "Yeni gizlilik seviyesi ({$label}) başarıyla eklendi ve rol yetkisine tanımlandı.");
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function destroyPrivacyLevel(Request $request, string $key)
    {
        try {
            $this->settingsService->deletePrivacyLevel($key);

            AuditLog::create([
                'user_id'        => Auth::id(),
                'event'          => 'privacy_level_deleted',
                'auditable_type' => SystemSetting::class,
                'auditable_id'   => 0,
                'old_values'     => ['key' => $key],
                'ip_address'     => $request->ip(),
                'user_agent'     => $request->userAgent(),
            ]);

            return back()->with('success', 'Gizlilik seviyesi ve bağlı görüntüleme yetkisi başarıyla silindi.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
