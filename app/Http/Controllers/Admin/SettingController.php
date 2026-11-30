<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PermissionSettingsService;
use Illuminate\Http\Request;
use Exception;

class SettingController extends Controller
{
    public function __construct(protected PermissionSettingsService $settingsService) {}

    public function index()
    {
        $data = $this->settingsService->getSettingsPageData();
        return view('admin.settings.index', $data);
    }

    public function storePrivacyLevel(Request $request)
    {
        $validated = $request->validate([
            'key' => 'required|string|alpha_dash|max:50',
            'label' => 'required|string|max:255',
        ]);

        $this->settingsService->createPrivacyLevel($validated['key'], $validated['label']);

        return back()->with('success', "🛡️ Yeni gizlilik seviyesi ({$validated['label']}) başarıyla eklendi.");
    }

    public function destroyPrivacyLevel(string $key)
    {
        try {
            $this->settingsService->deletePrivacyLevel($key);
            return back()->with('success', 'Gizlilik seviyesi başarıyla silindi.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
