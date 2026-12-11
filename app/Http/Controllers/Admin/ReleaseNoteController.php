<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Services\ReleaseNoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class ReleaseNoteController extends Controller
{
    public function __construct(
        protected ReleaseNoteService $releaseNoteService
    ) {}

    public function index(): View
    {
        $notes = $this->releaseNoteService->all();
        $roles = Role::orderBy('hierarchy_level', 'desc')->orderBy('name')->get(['id', 'name']);
        $roleMap = $roles->pluck('name', 'id')->toArray();

        return view('admin.release-notes.index', compact('notes', 'roles', 'roleMap'));
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatePayload($request);
        if (empty($payload['items'])) {
            return back()->withInput()->with('error', 'Duyuruda en az 1 yenilik maddesi bulunmalıdır.');
        }

        $saved = $this->releaseNoteService->saveNote($payload, null);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'release_note_created',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'new_values'     => ['id' => $saved['id'], 'version' => $saved['version'], 'title' => $saved['title']],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.release-notes.index')
            ->with('success', "Yeni sürüm duyurusu ({$saved['version']} — {$saved['title']}) başarıyla oluşturuldu.");
    }

    public function update(Request $request, string $noteId): RedirectResponse
    {
        if (!$this->releaseNoteService->find($noteId)) {
            return redirect()->route('admin.release-notes.index')
                ->with('error', 'Güncellenmek istenen sürüm duyurusu bulunamadı.');
        }

        $payload = $this->validatePayload($request);
        if (empty($payload['items'])) {
            return back()->withInput()->with('error', 'Duyuruda en az 1 yenilik maddesi bulunmalıdır.');
        }

        $saved = $this->releaseNoteService->saveNote($payload, $noteId);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'release_note_updated',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'new_values'     => ['id' => $saved['id'], 'version' => $saved['version'], 'title' => $saved['title']],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.release-notes.index')
            ->with('success', "{$saved['version']} sürüm duyurusu başarıyla güncellendi.");
    }

    public function toggle(string $noteId): RedirectResponse
    {
        $updated = $this->releaseNoteService->toggleNote($noteId);
        if (!$updated) {
            return redirect()->route('admin.release-notes.index')
                ->with('error', 'Sürüm duyurusu bulunamadı.');
        }

        $stateLabel = !empty($updated['is_active']) ? 'yayına alındı' : 'taslağa (pasife) alındı';
        return redirect()->route('admin.release-notes.index')
            ->with('success', "{$updated['version']} duyurusu {$stateLabel}.");
    }

    public function destroy(Request $request, string $noteId): RedirectResponse
    {
        $existing = $this->releaseNoteService->find($noteId);
        if (!$existing) {
            return redirect()->route('admin.release-notes.index')
                ->with('error', 'Silinmek istenen sürüm duyurusu bulunamadı.');
        }

        $this->releaseNoteService->deleteNote($noteId);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'release_note_deleted',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'old_values'     => ['id' => $existing['id'], 'version' => $existing['version'], 'title' => $existing['title']],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.release-notes.index')
            ->with('success', "{$existing['version']} sürüm duyurusu silindi.");
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'version'           => 'required|string|max:30',
            'title'             => 'required|string|max:160',
            'summary'           => 'nullable|string|max:400',
            'published_at'      => 'required|date',
            'target_role_ids'   => 'nullable|array',
            'target_role_ids.*' => 'integer',
            'items_json'        => 'required|string',
        ], [
            'version.required'      => 'Sürüm kodu zorunludur (Örn: v2.6).',
            'title.required'        => 'Duyuru başlığı zorunludur.',
            'published_at.required' => 'Yayın tarihi zorunludur.',
        ]);

        $decoded = json_decode((string) $validated['items_json'], true);
        $items = is_array($decoded) ? $decoded : [];

        return [
            'version'         => $validated['version'],
            'title'           => $validated['title'],
            'summary'         => $validated['summary'] ?? '',
            'published_at'    => $validated['published_at'],
            'is_active'       => $request->boolean('is_active'),
            'show_popup'      => $request->boolean('show_popup'),
            'target_role_ids' => $validated['target_role_ids'] ?? [],
            'items'           => $items,
        ];
    }
}
