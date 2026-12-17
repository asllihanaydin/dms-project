<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentType;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DocumentCalendarController extends Controller
{
    private const TURKISH_MONTHS = [
        1 => 'Ocak',
        2 => 'Şubat',
        3 => 'Mart',
        4 => 'Nisan',
        5 => 'Mayıs',
        6 => 'Haziran',
        7 => 'Temmuz',
        8 => 'Ağustos',
        9 => 'Eylül',
        10 => 'Ekim',
        11 => 'Kasım',
        12 => 'Aralık',
    ];

    /**
     * Kurumsal Belge & Sözleşme Takvimi (Aylık Görünüm + Yaklaşan/Geciken Özet Paneli).
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $today = Carbon::today();

        $year = (int) $request->query('year', $today->year);
        $month = (int) $request->query('month', $today->month);
        if ($year < 2000 || $year > 2100) {
            $year = $today->year;
        }
        if ($month < 1 || $month > 12) {
            $month = $today->month;
        }

        $eventType = $request->query('event_type', 'all');
        if (!in_array($eventType, ['all', 'expire', 'review'], true)) {
            $eventType = 'all';
        }

        $departmentId = $request->query('department_id') ? (int) $request->query('department_id') : null;
        $documentTypeId = $request->query('document_type_id') ? (int) $request->query('document_type_id') : null;

        $currentMonth = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $prevMonth = $currentMonth->copy()->subMonth();
        $nextMonth = $currentMonth->copy()->addMonth();

        // Pazartesi başlangıçlı aylık takvim ızgarası sınırları
        $gridStart = $currentMonth->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $currentMonth->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        // Temel yetkili sorgu (Arşivlenmiş ve reddedilmiş belgeler takvimi kirletmez)
        $baseQuery = Document::with(['documentType', 'relatedDepartment', 'folder'])
            ->authorizedForUser($user)
            ->whereNotIn('status', ['archived', 'rejected'])
            ->when($departmentId, fn($q) => $q->where('related_department_id', $departmentId))
            ->when($documentTypeId, fn($q) => $q->where('document_type_id', $documentTypeId));

        // 1. Seçili Ay Izgarasındaki Etkinlikler
        $gridStartStr = $gridStart->toDateString();
        $gridEndStr = $gridEnd->toDateString();

        $monthDocs = (clone $baseQuery)
            ->where(function ($q) use ($eventType, $gridStartStr, $gridEndStr) {
                if ($eventType === 'all' || $eventType === 'expire') {
                    $q->orWhereBetween('expire_at', [$gridStartStr, $gridEndStr]);
                }
                if ($eventType === 'all' || $eventType === 'review') {
                    $q->orWhereBetween('review_at', [$gridStartStr, $gridEndStr]);
                }
            })
            ->get();

        $eventsByDate = [];
        $monthExpireCount = 0;
        $monthReviewCount = 0;

        foreach ($monthDocs as $doc) {
            if (($eventType === 'all' || $eventType === 'expire') && $doc->expire_at) {
                $expDate = Carbon::parse($doc->expire_at)->startOfDay();
                if ($expDate->betweenIncluded($gridStart, $gridEnd)) {
                    $key = $expDate->toDateString();
                    $eventsByDate[$key][] = $this->formatEvent($doc, 'expire', $expDate, $today);
                    if ($expDate->month === $month && $expDate->year === $year) {
                        $monthExpireCount++;
                    }
                }
            }

            if (($eventType === 'all' || $eventType === 'review') && $doc->review_at) {
                $revDate = Carbon::parse($doc->review_at)->startOfDay();
                if ($revDate->betweenIncluded($gridStart, $gridEnd)) {
                    $key = $revDate->toDateString();
                    $eventsByDate[$key][] = $this->formatEvent($doc, 'review', $revDate, $today);
                    if ($revDate->month === $month && $revDate->year === $year) {
                        $monthReviewCount++;
                    }
                }
            }
        }

        // Her günün etkinliklerini önceliğe göre sırala (önce süresi geçen / bitişler, sonra gözden geçirmeler)
        foreach ($eventsByDate as $dateKey => &$dayEvents) {
            usort($dayEvents, function ($a, $b) {
                if ($a['type'] !== $b['type']) {
                    return $a['type'] === 'expire' ? -1 : 1;
                }
                return strcmp($a['title'], $b['title']);
            });
        }
        unset($dayEvents);

        // Takvim gün hücrelerini oluştur
        $calendarDays = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $dateKey = $cursor->toDateString();
            $calendarDays[] = [
                'date' => $dateKey,
                'day' => $cursor->day,
                'in_month' => $cursor->month === $month,
                'is_today' => $cursor->isSameDay($today),
                'is_weekend' => $cursor->isWeekend(),
                'events' => $eventsByDate[$dateKey] ?? [],
            ];
            $cursor->addDay();
        }

        // 2. Gecikmiş ve Önümüzdeki 60 Günlük Yaklaşan Tarihler Özeti
        $limit60Str = $today->copy()->addDays(60)->toDateString();

        $upcomingDocs = (clone $baseQuery)
            ->where(function ($q) use ($eventType, $limit60Str) {
                if ($eventType === 'all' || $eventType === 'expire') {
                    $q->orWhere(function ($sq) use ($limit60Str) {
                        $sq->whereNotNull('expire_at')->whereDate('expire_at', '<=', $limit60Str);
                    });
                }
                if ($eventType === 'all' || $eventType === 'review') {
                    $q->orWhere(function ($sq) use ($limit60Str) {
                        $sq->whereNotNull('review_at')->whereDate('review_at', '<=', $limit60Str);
                    });
                }
            })
            ->get();

        $allUpcomingEvents = [];
        foreach ($upcomingDocs as $doc) {
            if (($eventType === 'all' || $eventType === 'expire') && $doc->expire_at) {
                $expDate = Carbon::parse($doc->expire_at)->startOfDay();
                if ($expDate->lte($today->copy()->addDays(60))) {
                    $allUpcomingEvents[] = $this->formatEvent($doc, 'expire', $expDate, $today);
                }
            }
            if (($eventType === 'all' || $eventType === 'review') && $doc->review_at) {
                $revDate = Carbon::parse($doc->review_at)->startOfDay();
                if ($revDate->lte($today->copy()->addDays(60))) {
                    $allUpcomingEvents[] = $this->formatEvent($doc, 'review', $revDate, $today);
                }
            }
        }

        usort($allUpcomingEvents, fn($a, $b) => strcmp($a['date'], $b['date']));

        $buckets = [
            'overdue' => [],
            'next7' => [],
            'next30' => [],
            'next60' => [],
        ];

        foreach ($allUpcomingEvents as $evt) {
            $diff = $evt['days_diff'];
            if ($diff < 0) {
                $buckets['overdue'][] = $evt;
            } elseif ($diff <= 7) {
                $buckets['next7'][] = $evt;
            } elseif ($diff <= 30) {
                $buckets['next30'][] = $evt;
            } else {
                $buckets['next60'][] = $evt;
            }
        }

        $departments = Department::orderBy('name')->get();
        $documentTypes = DocumentType::where('is_active', true)->orderBy('name')->get();
        $monthTitle = (self::TURKISH_MONTHS[$month] ?? '') . ' ' . $year;

        return view('documents.calendar', compact(
            'year',
            'month',
            'monthTitle',
            'prevMonth',
            'nextMonth',
            'eventType',
            'departmentId',
            'documentTypeId',
            'calendarDays',
            'eventsByDate',
            'monthExpireCount',
            'monthReviewCount',
            'buckets',
            'departments',
            'documentTypes'
        ));
    }

    private function formatEvent(Document $doc, string $type, Carbon $date, Carbon $today): array
    {
        $daysDiff = (int) $today->diffInDays($date, false);

        return [
            'id' => $doc->id,
            'document_number' => $doc->document_number,
            'title' => $doc->title,
            'url' => route('documents.show', $doc->id),
            'type' => $type,
            'type_label' => $type === 'expire' ? 'Sözleşme / Geçerlilik Bitiş' : 'Periyodik Gözden Geçirme',
            'date' => $date->toDateString(),
            'date_formatted' => $date->format('d.m.Y'),
            'days_diff' => $daysDiff,
            'is_overdue' => $daysDiff < 0,
            'is_today' => $daysDiff === 0,
            'department' => $doc->relatedDepartment?->name ?? 'Genel',
            'document_type' => $doc->documentType?->name ?? 'Genel Doküman',
            'folder_name' => $doc->folder?->name ?? 'Ana Dizin',
            'ics_url' => route('documents.calendar.ics', ['document' => $doc->id, 'type' => $type]),
        ];
    }

    /**
     * Aktif takvim filtrelerine uyan yaklaşan/seçili ay belge tarihlerini Outlook/Google/Apple uyumlu .ics dosyası olarak indirir.
     */
    public function exportIcs(Request $request): Response
    {
        $user = Auth::user();
        $today = Carbon::today();

        $eventType = $request->query('event_type', 'all');
        if (!in_array($eventType, ['all', 'expire', 'review'], true)) {
            $eventType = 'all';
        }

        $departmentId = $request->query('department_id') ? (int) $request->query('department_id') : null;
        $documentTypeId = $request->query('document_type_id') ? (int) $request->query('document_type_id') : null;

        $year = (int) $request->query('year', $today->year);
        $month = (int) $request->query('month', $today->month);
        if ($year < 2000 || $year > 2100) {
            $year = $today->year;
        }
        if ($month < 1 || $month > 12) {
            $month = $today->month;
        }

        // Seçili ayın başından itibaren en az 1 yıl ileriye kadar (veya geçmiş 30 gün dahil) ilgili etkinlikleri topla
        $selectedMonthStart = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $rangeStart = $selectedMonthStart->lt($today->copy()->subDays(30))
            ? $selectedMonthStart
            : $today->copy()->subDays(30);
        $rangeEnd = $selectedMonthStart->copy()->endOfMonth()->gt($today->copy()->addYear())
            ? $selectedMonthStart->copy()->endOfMonth()
            : $today->copy()->addYear();

        $startStr = $rangeStart->toDateString();
        $endStr = $rangeEnd->toDateString();

        $docs = Document::with(['documentType', 'relatedDepartment', 'folder'])
            ->authorizedForUser($user)
            ->whereNotIn('status', ['archived', 'rejected'])
            ->when($departmentId, fn($q) => $q->where('related_department_id', $departmentId))
            ->when($documentTypeId, fn($q) => $q->where('document_type_id', $documentTypeId))
            ->where(function ($q) use ($eventType, $startStr, $endStr) {
                if ($eventType === 'all' || $eventType === 'expire') {
                    $q->orWhereBetween('expire_at', [$startStr, $endStr]);
                }
                if ($eventType === 'all' || $eventType === 'review') {
                    $q->orWhereBetween('review_at', [$startStr, $endStr]);
                }
            })
            ->limit(500)
            ->get();

        $events = [];
        foreach ($docs as $doc) {
            if (($eventType === 'all' || $eventType === 'expire') && $doc->expire_at) {
                $d = Carbon::parse($doc->expire_at)->startOfDay();
                if ($d->betweenIncluded($rangeStart, $rangeEnd)) {
                    $events[] = ['doc' => $doc, 'type' => 'expire', 'date' => $d];
                }
            }
            if (($eventType === 'all' || $eventType === 'review') && $doc->review_at) {
                $d = Carbon::parse($doc->review_at)->startOfDay();
                if ($d->betweenIncluded($rangeStart, $rangeEnd)) {
                    $events[] = ['doc' => $doc, 'type' => 'review', 'date' => $d];
                }
            }
        }

        $icsBody = $this->buildIcsCalendar($events, 'KÖKSAN DMS Belge ve Sözleşme Takvimi');
        $fileName = 'koksan_dms_takvim_' . now()->format('Ymd') . '.ics';

        return response($icsBody, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Tek bir belgenin geçerlilik bitiş ve/veya gözden geçirme tarihini Outlook uyumlu .ics dosyası olarak indirir.
     */
    public function exportDocumentIcs(Request $request, Document $document): Response
    {
        Gate::authorize('view', $document);
        $document->loadMissing(['documentType', 'relatedDepartment', 'folder']);

        $requestedType = $request->query('type', 'all');
        if (!in_array($requestedType, ['all', 'expire', 'review'], true)) {
            $requestedType = 'all';
        }

        $events = [];
        if (($requestedType === 'all' || $requestedType === 'expire') && $document->expire_at) {
            $events[] = [
                'doc' => $document,
                'type' => 'expire',
                'date' => Carbon::parse($document->expire_at)->startOfDay(),
            ];
        }
        if (($requestedType === 'all' || $requestedType === 'review') && $document->review_at) {
            $events[] = [
                'doc' => $document,
                'type' => 'review',
                'date' => Carbon::parse($document->review_at)->startOfDay(),
            ];
        }

        if (empty($events)) {
            abort(404, 'Bu belge için takvime aktarılacak geçerlilik bitiş veya gözden geçirme tarihi tanımlı değil.');
        }

        $icsBody = $this->buildIcsCalendar($events, 'KÖKSAN DMS — ' . $document->document_number);
        $slug = Str::slug($document->document_number ?: ('belge-' . $document->id));
        $fileName = "koksan_dms_{$slug}.ics";

        return response($icsBody, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * RFC 5545 standardına tam uyumlu (CRLF satır sonlu, 7 gün ve 1 gün VALARM hatırlatmalı) .ics metni üretir.
     *
     * @param array<int, array{doc: Document, type: string, date: Carbon}> $events
     */
    private function buildIcsCalendar(array $events, string $calendarName): string
    {
        $nowUtc = now()->utc()->format('Ymd\THis\Z');
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//KOKSAN DMS//Kurumsal Belge Takvimi//TR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . $this->escapeIcsText($calendarName),
        ];

        foreach ($events as $item) {
            /** @var Document $doc */
            $doc = $item['doc'];
            $type = $item['type'];
            /** @var Carbon $date */
            $date = $item['date'];

            $dtStart = $date->format('Ymd');
            $dtEnd = $date->copy()->addDay()->format('Ymd');
            $prefix = $type === 'expire' ? '[Vade / Bitiş]' : '[Gözden Geçirme]';
            $summary = "{$prefix} {$doc->document_number} — {$doc->title}";
            $docUrl = route('documents.show', $doc->id);

            $descParts = [
                'Belge Kodu: ' . ($doc->document_number ?: '-'),
                'Belge Adı: ' . ($doc->title ?: '-'),
                'Belge Türü: ' . ($doc->documentType?->name ?? 'Genel Doküman'),
                'Departman: ' . ($doc->relatedDepartment?->name ?? 'Genel'),
                'Klasör: ' . ($doc->folder?->name ?? 'Ana Dizin'),
                'Etkinlik: ' . ($type === 'expire' ? 'Sözleşme / Geçerlilik Bitiş Tarihi' : 'ISO Periyodik Gözden Geçirme Tarihi'),
                'DMS Bağlantısı: ' . $docUrl,
            ];

            $uid = sprintf('dms-doc-%d-%s-%s@koksan.dms', $doc->id, $type, $dtStart);

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $uid;
            $lines[] = 'DTSTAMP:' . $nowUtc;
            $lines[] = 'DTSTART;VALUE=DATE:' . $dtStart;
            $lines[] = 'DTEND;VALUE=DATE:' . $dtEnd;
            $lines[] = 'SUMMARY:' . $this->escapeIcsText($summary);
            $lines[] = 'DESCRIPTION:' . $this->escapeIcsText(implode("\n", $descParts));
            $lines[] = 'URL:' . $docUrl;
            $lines[] = 'STATUS:CONFIRMED';
            $lines[] = 'TRANSP:TRANSPARENT';

            // 7 gün önce Outlook hatırlatması
            $lines[] = 'BEGIN:VALARM';
            $lines[] = 'TRIGGER:-P7D';
            $lines[] = 'ACTION:DISPLAY';
            $lines[] = 'DESCRIPTION:' . $this->escapeIcsText("7 gün kaldı: {$summary}");
            $lines[] = 'END:VALARM';

            // 1 gün önce Outlook hatırlatması
            $lines[] = 'BEGIN:VALARM';
            $lines[] = 'TRIGGER:-P1D';
            $lines[] = 'ACTION:DISPLAY';
            $lines[] = 'DESCRIPTION:' . $this->escapeIcsText("Yarın son gün: {$summary}");
            $lines[] = 'END:VALARM';

            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines) . "\r\n";
    }

    private function escapeIcsText(string $text): string
    {
        $text = str_replace('\\', '\\\\', $text);
        $text = str_replace(["\r\n", "\r", "\n"], '\n', $text);
        $text = str_replace(',', '\,', $text);
        $text = str_replace(';', '\;', $text);
        return $text;
    }
}
