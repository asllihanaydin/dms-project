<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentType;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    /**
     * Departmanlar listesini personel sayılarıyla birlikte getirir.
     */
    public function index()
    {
        $departments = Department::withCount('users')
            ->orderBy('unit')
            ->orderBy('name')
            ->get();

        $units = $departments->pluck('unit')
            ->filter(fn ($u) => is_string($u) && trim($u) !== '')
            ->unique()
            ->sort()
            ->values();

        return view('admin.departments.index', compact('departments', 'units'));
    }

    /**
     * Yeni departman ekler.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:255',
        ], [
            'name.required' => 'Departman adı zorunludur.',
            'unit.required' => 'Tesis (Ünite) adı zorunludur.',
        ]);

        $name = trim($validated['name']);
        $unit = trim($validated['unit']);

        $exists = Department::where('unit', $unit)
            ->where('name', $name)
            ->exists();

        if ($exists) {
            return back()->withInput()->with('error', "'{$unit}' tesisinde '{$name}' isimli departman zaten mevcut.");
        }

        Department::create([
            'name'                        => $name,
            'unit'                        => $unit,
            'requires_approval_on_upload' => false,
        ]);

        return back()->with('success', "Yeni departman ({$unit} / {$name}) başarıyla eklendi.");
    }

    /**
     * Departman bilgilerini günceller.
     */
    public function update(Request $request, Department $department)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:255',
        ], [
            'name.required' => 'Departman adı zorunludur.',
            'unit.required' => 'Tesis (Ünite) adı zorunludur.',
        ]);

        $name = trim($validated['name']);
        $unit = trim($validated['unit']);

        $duplicate = Department::where('unit', $unit)
            ->where('name', $name)
            ->where('id', '!=', $department->id)
            ->exists();

        if ($duplicate) {
            return back()->withInput()->with('error', "'{$unit}' tesisinde '{$name}' isimli başka bir departman zaten mevcut.");
        }

        $department->update([
            'name' => $name,
            'unit' => $unit,
        ]);

        return back()->with('success', 'Departman bilgileri başarıyla güncellendi.');
    }

    /**
     * Departmanı siler (Personel, belge ve doküman tipi ilişkilerini kontrol ederek).
     */
    public function destroy(Department $department)
    {
        $userCount = $department->users()->count();
        if ($userCount > 0) {
            return back()->with('error', "Bu departmana kayıtlı {$userCount} personel bulunduğu için silinemez. Önce personellerin departmanını değiştirin.");
        }

        $docCount = Document::where('related_department_id', $department->id)->count();
        if ($docCount > 0) {
            return back()->with('error', "Bu departmanla ilişkili {$docCount} belge bulunduğu için silinemez.");
        }

        $typeCount = DocumentType::where('department_id', $department->id)->count();
        if ($typeCount > 0) {
            return back()->with('error', "Bu departmana özel tanımlanmış {$typeCount} doküman tipi bulunduğu için silinemez.");
        }

        $department->delete();

        return back()->with('success', 'Departman sistemden başarıyla silindi.');
    }

    /**
     * AJAX ile departman bazlı belge yükleme onay zorunluluğunu günceller.
     */
    public function toggleApproval(Request $request, Department $department)
    {
        $validated = $request->validate([
            'is_active' => 'required|boolean',
        ]);

        $department->update([
            'requires_approval_on_upload' => (bool) $validated['is_active'],
        ]);

        return response()->json([
            'success'   => true,
            'is_active' => (bool) $department->requires_approval_on_upload,
            'message'   => "{$department->name} departmanı için zorunlu belge onayı " . ($department->requires_approval_on_upload ? 'açıldı.' : 'kapatıldı.'),
        ]);
    }
}
