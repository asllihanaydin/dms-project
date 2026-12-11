<?php

namespace App\Services;

use App\Models\Document;
use App\Models\SystemSetting;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UniversalAnalyticsService
{
    /**
     * Frontend'deki Dropdown'ları doldurmak için konfigürasyonu döner
     */
    public function getAvailableModules(): array
    {
        return config('analytics.modules', []);
    }

    /**
     * Kullanıcının yetkili olduğu veriler üzerinden özet KPI sayaçlarını döndürür.
     *
     * @return array<string, int>
     */
    public function getSummaryKpis(?User $user): array
    {
        $docQuery = Document::query();
        $taskQuery = Task::query();

        if ($user) {
            $docQuery->authorizedForUser($user);
            $taskQuery->visibleTo($user);
        }

        $totalDocs = (clone $docQuery)->count();
        $publishedDocs = (clone $docQuery)->whereIn('status', ['published', 'approved'])->count();
        $pendingDocs = (clone $docQuery)->whereIn('status', ['pending_approval', 'pending'])->count();
        $activeTasks = (clone $taskQuery)->where('status', 'active')->count();

        return [
            'total_documents'     => $totalDocs,
            'published_documents' => $publishedDocs,
            'pending_documents'   => $pendingDocs,
            'active_tasks'        => $activeTasks,
        ];
    }

    /**
     * Dinamik Grafik Verisi Üretici
     */
    public function generateChartData(string $moduleKey, string $groupKey, ?string $startDate, ?string $endDate): array
    {
        $config = config("analytics.modules.{$moduleKey}");
        if (!$config) {
            throw new \InvalidArgumentException('Seçilen modül bulunamadı.');
        }

        $groupConfig = $config['groupings'][$groupKey] ?? null;
        if (!$groupConfig) {
            throw new \InvalidArgumentException('Seçilen gruplama kriteri bulunamadı.');
        }

        $modelClass = $config['model'];
        $dateColumn = $config['date_column'];

        $query = $modelClass::query();

        // Tarih filtresi: Boş bırakıldığında gerçekten "Tüm Zamanlar" sorgulanır
        if (!empty($startDate)) {
            $query->where($dateColumn, '>=', Carbon::parse($startDate)->startOfDay());
        }
        if (!empty($endDate)) {
            $query->where($dateColumn, '<=', Carbon::parse($endDate)->endOfDay());
        }

        $currentUser = Auth::user();
        if ($currentUser) {
            if ($modelClass === Document::class) {
                $query->authorizedForUser($currentUser);
            } elseif ($modelClass === Task::class) {
                $query->visibleTo($currentUser);
            }
        }

        // 1. AYLIK TREND (ZAMAN SERİSİ) MODU
        if (($groupConfig['mode'] ?? null) === 'monthly') {
            $monthlyRows = $query
                ->selectRaw("DATE_FORMAT({$dateColumn}, '%Y-%m') as ym, COUNT(*) as total")
                ->groupBy('ym')
                ->orderBy('ym')
                ->get();

            $monthNamesTr = [
                '01' => 'Oca', '02' => 'Şub', '03' => 'Mar', '04' => 'Nis',
                '05' => 'May', '06' => 'Haz', '07' => 'Tem', '08' => 'Ağu',
                '09' => 'Eyl', '10' => 'Eki', '11' => 'Kas', '12' => 'Ara',
            ];

            $labels = [];
            $data = [];
            foreach ($monthlyRows as $row) {
                $ym = (string) ($row->ym ?? '');
                if (preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
                    $labels[] = ($monthNamesTr[$m[2]] ?? $m[2]) . ' ' . $m[1];
                } else {
                    $labels[] = $ym ?: 'Tarihsiz';
                }
                $data[] = (int) $row->total;
            }

            return [
                'labels' => $labels,
                'data'   => $data,
                'total'  => array_sum($data),
            ];
        }

        // 2. BELGE YÜKLEYEN PERSONEL (NESTED RELATION) MODU
        $isNestedUser = ($groupKey === 'user' && $moduleKey === 'documents');
        if ($isNestedUser) {
            $rawRecords = $query->with([
                'currentVersion:id,document_id,created_by',
                'currentVersion.createdBy' => fn ($q) => $q->withTrashed()->select('id', 'name'),
            ])->get(['id']);

            $grouped = $rawRecords->groupBy(function ($doc) {
                return $doc->currentVersion?->createdBy?->name ?? 'Bilinmeyen Kullanıcı';
            })->map->count()->sortByDesc(fn ($count) => $count)->take(10);

            $vals = array_map('intval', $grouped->values()->all());

            return [
                'labels' => $grouped->keys()->all(),
                'data'   => $vals,
                'total'  => array_sum($vals),
            ];
        }

        // 3. STANDART GRUPLAMA MODU
        $groupColumn = $groupConfig['col'];

        if (isset($groupConfig['relation'])) {
            $relationName = $groupConfig['relation'];
            $query->with($relationName);
        }

        $groupedQuery = $query->select($groupColumn, DB::raw('COUNT(*) as total'))
            ->groupBy($groupColumn)
            ->orderByDesc('total');

        if (!empty($groupConfig['limit'])) {
            $groupedQuery->limit((int) $groupConfig['limit']);
        }

        $results = $groupedQuery->get();

        // Dinamik Gizlilik Seviyesi Etiketleri
        $privacyMap = [];
        if ($groupColumn === 'privacy_level') {
            $rawPrivacy = SystemSetting::getByKey('privacy_levels', [
                'public'                => 'Herkese Açık',
                'internal'              => 'Kurum İçi',
                'confidential'          => 'Departmana Özel',
                'strictly_confidential' => 'Çok Gizli',
            ]);
            foreach ((array) $rawPrivacy as $pk => $pv) {
                $privacyMap[strtolower((string) $pk)] = (string) $pv;
            }
        }

        $universalMap = [
            'active'                   => 'Aktif Süreçler',
            'pending_closure_approval' => 'Kapanış Onayı Bekliyor',
            'completed'                => 'Tamamlandı',
            'draft'                    => 'Taslak',
            'pending_approval'         => 'Onay Bekliyor',
            'pending'                  => 'Onay Bekliyor',
            'approved'                 => 'Onaylandı',
            'published'                => 'Yayında',
            'rejected'                 => 'Reddedildi',
            'archived'                 => 'Arşivlendi',
        ];

        $labels = [];
        $data = [];

        foreach ($results as $item) {
            $labelName = 'Belirtilmemiş';

            if (isset($groupConfig['relation'])) {
                $relationName = $groupConfig['relation'];
                $displayCol = $groupConfig['display_col'];

                if ($item->$relationName) {
                    $labelName = (string) $item->$relationName->$displayCol;
                }
            } else {
                $rawVal = $item->getRawOriginal($groupColumn) ?? $item->$groupColumn;
                $searchKey = is_string($rawVal) ? trim(strtolower($rawVal)) : $rawVal;

                if ($groupColumn === 'privacy_level' && isset($privacyMap[$searchKey])) {
                    $labelName = $privacyMap[$searchKey];
                } elseif (isset($groupConfig['map']) && isset($groupConfig['map'][$searchKey])) {
                    $labelName = $groupConfig['map'][$searchKey];
                } elseif (isset($universalMap[$searchKey])) {
                    $labelName = $universalMap[$searchKey];
                } elseif ($rawVal !== null && $rawVal !== '') {
                    $labelName = ucfirst(str_replace('_', ' ', (string) $rawVal));
                }
            }

            $labels[] = __($labelName);
            $data[] = (int) $item->total;
        }

        return [
            'labels' => $labels,
            'data'   => $data,
            'total'  => array_sum($data),
        ];
    }
}
