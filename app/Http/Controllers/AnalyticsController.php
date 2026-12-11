<?php

namespace App\Http\Controllers;

use App\Services\UniversalAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AnalyticsController extends Controller
{
    protected UniversalAnalyticsService $universalService;

    public function __construct(UniversalAnalyticsService $universalService)
    {
        $this->universalService = $universalService;
    }

    public function index()
    {
        $modulesConfig = $this->universalService->getAvailableModules();
        $kpis = $this->universalService->getSummaryKpis(Auth::user());

        return view('analytics.index', compact('modulesConfig', 'kpis'));
    }

    public function getChartData(Request $request)
    {
        $validated = $request->validate([
            'module'     => 'required|string|max:60',
            'group'      => 'required|string|max:60',
            'date_start' => 'nullable|date',
            'date_end'   => 'nullable|date' . ($request->filled('date_start') ? '|after_or_equal:date_start' : ''),
        ], [
            'date_end.after_or_equal' => 'Bitiş tarihi, başlangıç tarihinden önce olamaz.',
        ]);

        try {
            $chartData = $this->universalService->generateChartData(
                $validated['module'],
                $validated['group'],
                $validated['date_start'] ?? null,
                $validated['date_end'] ?? null
            );

            return response()->json($chartData);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Grafik verisi üretilirken bir sunucu hatası oluştu.'], 500);
        }
    }
}
