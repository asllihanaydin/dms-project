<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ApprovalWorkflowTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ApprovalWorkflowTemplateController extends Controller
{
    public function __construct(
        protected ApprovalWorkflowTemplateService $templateService
    ) {}

    public function index(): View
    {
        $templates = $this->templateService->all();
        $departments = Department::orderBy('name')->get(['id', 'name']);
        $departmentMap = $departments->pluck('name', 'id')->toArray();
        $documentTypes = DocumentType::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $docTypeMap = $documentTypes->pluck('name', 'id')->toArray();

        $users = User::with(['department:id,name', 'roles:id,name'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'department_id']);

        $usersForJs = $users->map(static fn (User $u) => [
            'id'         => $u->id,
            'name'       => $u->name,
            'department' => $u->department?->name ?? '',
            'role'       => $u->roles->pluck('name')->first() ?? 'Personel',
        ])->values()->all();

        $userMap = $users->pluck('name', 'id')->toArray();

        return view('admin.approval-templates.index', compact(
            'templates',
            'departments',
            'departmentMap',
            'documentTypes',
            'docTypeMap',
            'usersForJs',
            'userMap'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatePayload($request);
        if (empty($payload['steps'])) {
            return back()->withInput()->with('error', 'Şablonda en az 1 geçerli onay/kontrol adımı bulunmalıdır.');
        }

        $saved = $this->templateService->saveTemplate($payload, null);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'approval_template_created',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'new_values'     => ['id' => $saved['id'], 'name' => $saved['name'], 'steps_count' => count($saved['steps'])],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.approval-templates.index')
            ->with('success', "Yeni onay akışı şablonu ({$saved['name']}) başarıyla oluşturuldu.");
    }

    public function update(Request $request, string $templateId): RedirectResponse
    {
        if (!$this->templateService->find($templateId)) {
            return redirect()->route('admin.approval-templates.index')
                ->with('error', 'Güncellenmek istenen onay şablonu bulunamadı.');
        }

        $payload = $this->validatePayload($request);
        if (empty($payload['steps'])) {
            return back()->withInput()->with('error', 'Şablonda en az 1 geçerli onay/kontrol adımı bulunmalıdır.');
        }

        $saved = $this->templateService->saveTemplate($payload, $templateId);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'approval_template_updated',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'new_values'     => ['id' => $saved['id'], 'name' => $saved['name'], 'steps_count' => count($saved['steps'])],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.approval-templates.index')
            ->with('success', "{$saved['name']} şablonu başarıyla güncellendi.");
    }

    public function toggle(Request $request, string $templateId): RedirectResponse
    {
        $updated = $this->templateService->toggleTemplate($templateId);
        if (!$updated) {
            return redirect()->route('admin.approval-templates.index')
                ->with('error', 'Onay şablonu bulunamadı.');
        }

        $stateLabel = !empty($updated['is_active']) ? 'aktif' : 'pasif';
        return redirect()->route('admin.approval-templates.index')
            ->with('success', "{$updated['name']} {$stateLabel} duruma getirildi.");
    }

    public function destroy(Request $request, string $templateId): RedirectResponse
    {
        $existing = $this->templateService->find($templateId);
        if (!$existing) {
            return redirect()->route('admin.approval-templates.index')
                ->with('error', 'Silinmek istenen onay şablonu bulunamadı.');
        }

        $this->templateService->deleteTemplate($templateId);

        AuditLog::create([
            'user_id'        => Auth::id(),
            'event'          => 'approval_template_deleted',
            'auditable_type' => SystemSetting::class,
            'auditable_id'   => 0,
            'old_values'     => ['id' => $existing['id'], 'name' => $existing['name']],
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
        ]);

        return redirect()->route('admin.approval-templates.index')
            ->with('success', "{$existing['name']} onay şablonu silindi.");
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'name'                => 'required|string|max:140',
            'description'         => 'nullable|string|max:500',
            'is_active'           => 'nullable|boolean',
            'auto_publish_on_approval' => 'nullable|boolean',
            'department_ids'      => 'nullable|array',
            'department_ids.*'    => 'integer',
            'document_type_ids'   => 'nullable|array',
            'document_type_ids.*' => 'integer',
            'steps_json'          => 'required|string',
        ]);

        $decodedSteps = json_decode((string) $validated['steps_json'], true);
        $validSteps = [];
        if (is_array($decodedSteps)) {
            $activeIds = User::where('is_active', true)->pluck('id')->flip();
            foreach ($decodedSteps as $st) {
                $uid = (int) ($st['user_id'] ?? 0);
                if ($uid > 0 && $activeIds->has($uid)) {
                    $validSteps[] = [
                        'user_id'    => $uid,
                        'role_type'  => ($st['role_type'] ?? 'approver') === 'reviewer' ? 'reviewer' : 'approver',
                        'step_order' => max(1, (int) ($st['step_order'] ?? 1)),
                    ];
                }
            }
        }

        return [
            'name'                     => $validated['name'],
            'description'              => $validated['description'] ?? '',
            'is_active'                => $request->boolean('is_active'),
            'auto_publish_on_approval' => $request->boolean('auto_publish_on_approval'),
            'department_ids'           => $validated['department_ids'] ?? [],
            'document_type_ids'        => $validated['document_type_ids'] ?? [],
            'steps'                    => $validSteps,
        ];
    }
}
