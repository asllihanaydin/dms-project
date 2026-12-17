@extends('layouts.app')

@section('title', __('Belge & Sözleşme Takvimi'))

@section('content')
    @php
        $queryBase = array_filter([
            'event_type' => $eventType !== 'all' ? $eventType : null,
            'department_id' => $departmentId,
            'document_type_id' => $documentTypeId,
        ]);

        $prevUrl = route('documents.calendar', array_merge($queryBase, [
            'year' => $prevMonth->year,
            'month' => $prevMonth->month,
        ]));
        $nextUrl = route('documents.calendar', array_merge($queryBase, [
            'year' => $nextMonth->year,
            'month' => $nextMonth->month,
        ]));
        $todayUrl = route('documents.calendar', $queryBase);

        $overdueCount = count($buckets['overdue']);
        $next7Count = count($buckets['next7']);
        $next30Count = count($buckets['next30']);
        $next60Count = count($buckets['next60']);

        $calendarEventsMap = $eventsByDate;
    @endphp

    <style>
        .cal-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        @media (max-width: 960px) {
            .cal-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .cal-kpi-card {
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
        }
        .cal-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 340px;
            gap: 20px;
            align-items: start;
        }
        @media (max-width: 1180px) {
            .cal-layout { grid-template-columns: 1fr; }
        }
        .cal-weekdays {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .cal-weekday {
            padding: 10px 8px;
            text-align: center;
            font-size: 0.76rem;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .cal-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            background: #e2e8f0;
            gap: 1px;
        }
        .cal-cell {
            background: #fff;
            min-height: 118px;
            padding: 8px;
            display: flex;
            flex-direction: column;
            gap: 4px;
            min-width: 0;
        }
        .cal-cell.outside {
            background: #f8fafc;
            color: #94a3b8;
        }
        .cal-cell.weekend:not(.outside) {
            background: #fcfdff;
        }
        .cal-cell.today {
            background: #eff6ff;
            box-shadow: inset 0 0 0 2px #2563eb;
        }
        .cal-day-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 2px;
        }
        .cal-day-num {
            font-size: 0.82rem;
            font-weight: 700;
            color: #334155;
            width: 24px;
            height: 24px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
        }
        .cal-cell.outside .cal-day-num {
            color: #94a3b8;
            font-weight: 500;
        }
        .cal-cell.today .cal-day-num {
            background: #2563eb;
            color: #fff;
        }
        .cal-event-chip {
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 3px 6px;
            border-radius: 6px;
            font-size: 0.72rem;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            border: 1px solid transparent;
            transition: transform 0.12s, box-shadow 0.12s;
        }
        .cal-event-chip:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.12);
        }
        .cal-chip-overdue {
            background: #fef2f2;
            color: #b91c1c;
            border-color: #fecaca;
        }
        .cal-chip-expire {
            background: #fffbeb;
            color: #b45309;
            border-color: #fde68a;
        }
        .cal-chip-review {
            background: #eff6ff;
            color: #1d4ed8;
            border-color: #bfdbfe;
        }
        .cal-more-btn {
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 0.7rem;
            font-weight: 700;
            padding: 2px 6px;
            cursor: pointer;
            text-align: center;
        }
        .cal-more-btn:hover {
            background: #e2e8f0;
        }
        .cal-tab-btn {
            flex: 1;
            padding: 7px 6px;
            border: none;
            background: transparent;
            font-size: 0.74rem;
            font-weight: 700;
            color: #64748b;
            border-radius: 7px;
            cursor: pointer;
            transition: all 0.15s;
        }
        .cal-tab-btn.active {
            background: #fff;
            color: #0f172a;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12);
        }
        .cal-upcoming-item {
            display: block;
            padding: 10px 12px;
            border-radius: 9px;
            border: 1px solid #e2e8f0;
            text-decoration: none;
            color: inherit;
            background: #fff;
            transition: border-color 0.15s, background 0.15s;
        }
        .cal-upcoming-item:hover {
            border-color: #93c5fd;
            background: #f8fafc;
        }
        .cal-modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(2px);
            z-index: 2300;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
    </style>

    {{-- ÜST BAŞLIK --}}
    <div class="flex-between mb-20" style="flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 style="font-size: 1.55rem; font-weight: 800; margin: 0; display: flex; align-items: center; gap: 10px; color: var(--text-color);">
                <i data-lucide="calendar-range" style="color: var(--primary-color); width: 26px; height: 26px;"></i>
                {{ __('Kurumsal Belge & Sözleşme Takvimi') }}
            </h1>
            <p class="text-muted" style="margin: 4px 0 0 0; font-size: 0.88rem;">
                {{ __('Yetkili olduğunuz belgelerin sözleşme/geçerlilik bitiş tarihlerini ve ISO periyodik gözden geçirme takvimini tek ekranda izleyin.') }}
            </p>
        </div>

        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('documents.calendar.export-ics', array_merge($queryBase, ['year' => $year, 'month' => $month])) }}"
                class="btn btn-outline-primary"
                style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;"
                title="{{ __('Aktif filtrelere uyan belge tarihlerini Outlook / Google / Apple Takvimine (.ics) aktar') }}">
                <i data-lucide="calendar-plus" style="width: 16px;"></i> {{ __('Outlook\'a Aktar (.ics)') }}
            </a>
            <a href="{{ route('documents.index') }}" class="btn btn-outline-secondary" style="display: inline-flex; align-items: center; gap: 6px;">
                <i data-lucide="list" style="width: 16px;"></i> {{ __('Liste Görünümü') }}
            </a>
            <a href="{{ route('documents.create') }}" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 6px;">
                <i data-lucide="plus" style="width: 16px;"></i> {{ __('Yeni Belge Yükle') }}
            </a>
        </div>
    </div>

    {{-- ÖZET KPI KARTLARI --}}
    <div class="cal-kpi-grid">
        <div class="cal-kpi-card" style="border-left: 4px solid #dc2626;">
            <div>
                <div style="font-size: 0.76rem; font-weight: 700; color: #991b1b; text-transform: uppercase;">{{ __('Süresi Geçmiş') }}</div>
                <div style="font-size: 1.6rem; font-weight: 800; color: #dc2626; line-height: 1.2;">{{ $overdueCount }}</div>
            </div>
            <div style="background: #fef2f2; color: #dc2626; padding: 10px; border-radius: 10px;">
                <i data-lucide="alert-triangle" style="width: 22px; height: 22px;"></i>
            </div>
        </div>

        <div class="cal-kpi-card" style="border-left: 4px solid #d97706;">
            <div>
                <div style="font-size: 0.76rem; font-weight: 700; color: #92400e; text-transform: uppercase;">{{ __('Önümüzdeki 7 Gün') }}</div>
                <div style="font-size: 1.6rem; font-weight: 800; color: #d97706; line-height: 1.2;">{{ $next7Count }}</div>
            </div>
            <div style="background: #fffbeb; color: #d97706; padding: 10px; border-radius: 10px;">
                <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
            </div>
        </div>

        <div class="cal-kpi-card" style="border-left: 4px solid #2563eb;">
            <div>
                <div style="font-size: 0.76rem; font-weight: 700; color: #1e40af; text-transform: uppercase;">{{ __('8 - 30 Gün') }}</div>
                <div style="font-size: 1.6rem; font-weight: 800; color: #2563eb; line-height: 1.2;">{{ $next30Count }}</div>
            </div>
            <div style="background: #eff6ff; color: #2563eb; padding: 10px; border-radius: 10px;">
                <i data-lucide="calendar-clock" style="width: 22px; height: 22px;"></i>
            </div>
        </div>

        <div class="cal-kpi-card" style="border-left: 4px solid #059669;">
            <div>
                <div style="font-size: 0.76rem; font-weight: 700; color: #065f46; text-transform: uppercase;">{{ __('31 - 60 Gün') }}</div>
                <div style="font-size: 1.6rem; font-weight: 800; color: #059669; line-height: 1.2;">{{ $next60Count }}</div>
            </div>
            <div style="background: #ecfdf5; color: #059669; padding: 10px; border-radius: 10px;">
                <i data-lucide="calendar-check-2" style="width: 22px; height: 22px;"></i>
            </div>
        </div>
    </div>

    {{-- FİLTRE VE AY GEZİNTİ ÇUBUĞU --}}
    <div class="card glass-card mb-20" style="padding: 14px 18px; border-radius: 12px;">
        <form method="GET" action="{{ route('documents.calendar') }}"
            style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="month" value="{{ $month }}">

            {{-- Ay Navigasyonu --}}
            <div style="display: flex; align-items: center; gap: 8px;">
                <a href="{{ $prevUrl }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Önceki Ay') }}" style="padding: 6px 10px;">
                    <i data-lucide="chevron-left" style="width: 16px;"></i>
                </a>
                <h2 style="margin: 0; font-size: 1.15rem; font-weight: 800; min-width: 155px; text-align: center; color: #0f172a;">
                    {{ $monthTitle }}
                </h2>
                <a href="{{ $nextUrl }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Sonraki Ay') }}" style="padding: 6px 10px;">
                    <i data-lucide="chevron-right" style="width: 16px;"></i>
                </a>
                <a href="{{ $todayUrl }}" class="btn btn-sm btn-outline-primary" style="font-weight: 600;">
                    {{ __('Bugün') }}
                </a>
            </div>

            {{-- Filtreler --}}
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <select name="event_type" onchange="this.form.submit()" class="form-control"
                    style="height: 36px; padding: 4px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.84rem;">
                    <option value="all" {{ $eventType === 'all' ? 'selected' : '' }}>{{ __('Tüm Etkinlikler') }}</option>
                    <option value="expire" {{ $eventType === 'expire' ? 'selected' : '' }}>{{ __('Sadece Sözleşme / Bitiş') }}</option>
                    <option value="review" {{ $eventType === 'review' ? 'selected' : '' }}>{{ __('Sadece Gözden Geçirme') }}</option>
                </select>

                <select name="department_id" onchange="this.form.submit()" class="form-control"
                    style="height: 36px; padding: 4px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.84rem;">
                    <option value="">{{ __('Tüm Departmanlar') }}</option>
                    @foreach ($departments as $dept)
                        <option value="{{ $dept->id }}" {{ (int) $departmentId === (int) $dept->id ? 'selected' : '' }}>
                            {{ $dept->name }}
                        </option>
                    @endforeach
                </select>

                <select name="document_type_id" onchange="this.form.submit()" class="form-control"
                    style="height: 36px; padding: 4px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.84rem;">
                    <option value="">{{ __('Tüm Doküman Tipleri') }}</option>
                    @foreach ($documentTypes as $dt)
                        <option value="{{ $dt->id }}" {{ (int) $documentTypeId === (int) $dt->id ? 'selected' : '' }}>
                            {{ $dt->name }}
                        </option>
                    @endforeach
                </select>

                @if ($eventType !== 'all' || $departmentId || $documentTypeId)
                    <a href="{{ route('documents.calendar', ['year' => $year, 'month' => $month]) }}" class="btn btn-sm btn-outline-secondary">
                        {{ __('Temizle') }}
                    </a>
                @endif
            </div>
        </form>

        {{-- Renk Açıklaması (Legend) --}}
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-top: 12px; padding-top: 10px; border-top: 1px solid #f1f5f9; font-size: 0.78rem; color: #475569;">
            <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                <span style="display: inline-flex; align-items: center; gap: 5px;">
                    <span style="width: 10px; height: 10px; border-radius: 3px; background: #dc2626; display: inline-block;"></span>
                    {{ __('Süresi Geçmiş') }}
                </span>
                <span style="display: inline-flex; align-items: center; gap: 5px;">
                    <span style="width: 10px; height: 10px; border-radius: 3px; background: #d97706; display: inline-block;"></span>
                    {{ __('Sözleşme / Geçerlilik Bitiş') }}
                </span>
                <span style="display: inline-flex; align-items: center; gap: 5px;">
                    <span style="width: 10px; height: 10px; border-radius: 3px; background: #2563eb; display: inline-block;"></span>
                    {{ __('ISO Periyodik Gözden Geçirme') }}
                </span>
            </div>
            <div>
                {{ __('Bu ay:') }}
                <strong>{{ $monthExpireCount }}</strong> {{ __('bitiş') }},
                <strong>{{ $monthReviewCount }}</strong> {{ __('gözden geçirme') }}
            </div>
        </div>
    </div>

    {{-- ANA TAKVİM + SAĞ YAKLAŞANLAR PANELİ --}}
    <div class="cal-layout">
        {{-- SOL: AYLIK IZGARA --}}
        <div class="card" style="border-radius: 12px; overflow: hidden; border: 1px solid var(--border-color); background: #fff;">
            <div class="cal-weekdays">
                <div class="cal-weekday">{{ __('Pzt') }}</div>
                <div class="cal-weekday">{{ __('Sal') }}</div>
                <div class="cal-weekday">{{ __('Çar') }}</div>
                <div class="cal-weekday">{{ __('Per') }}</div>
                <div class="cal-weekday">{{ __('Cum') }}</div>
                <div class="cal-weekday" style="color: #64748b;">{{ __('Cmt') }}</div>
                <div class="cal-weekday" style="color: #64748b;">{{ __('Paz') }}</div>
            </div>

            <div class="cal-grid">
                @foreach ($calendarDays as $cell)
                    @php
                        $cellClasses = 'cal-cell';
                        if (!$cell['in_month']) $cellClasses .= ' outside';
                        if ($cell['is_today']) $cellClasses .= ' today';
                        if ($cell['is_weekend']) $cellClasses .= ' weekend';

                        $dayEvents = $cell['events'];
                        $visibleEvents = array_slice($dayEvents, 0, 3);
                        $extraCount = count($dayEvents) - count($visibleEvents);
                    @endphp
                    <div class="{{ $cellClasses }}">
                        <div class="cal-day-head">
                            <span class="cal-day-num">{{ $cell['day'] }}</span>
                            @if (count($dayEvents) > 0)
                                <span style="font-size: 0.68rem; font-weight: 700; color: #64748b;">
                                    {{ count($dayEvents) }}
                                </span>
                            @endif
                        </div>

                        @foreach ($visibleEvents as $evt)
                            @php
                                $chipClass = $evt['is_overdue']
                                    ? 'cal-chip-overdue'
                                    : ($evt['type'] === 'expire' ? 'cal-chip-expire' : 'cal-chip-review');
                            @endphp
                            <a href="{{ $evt['url'] }}" class="cal-event-chip {{ $chipClass }}"
                                title="{{ $evt['type_label'] }} — {{ $evt['document_number'] }}: {{ $evt['title'] }}">
                                <span style="flex-shrink: 0;">{{ $evt['type'] === 'expire' ? '●' : '◆' }}</span>
                                <span style="overflow: hidden; text-overflow: ellipsis;">{{ $evt['title'] }}</span>
                            </a>
                        @endforeach

                        @if ($extraCount > 0)
                            <button type="button" class="cal-more-btn" data-cal-date="{{ $cell['date'] }}">
                                +{{ $extraCount }} {{ __('daha') }}
                            </button>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        {{-- SAĞ: YAKLAŞAN & GECİKENLER PANELİ --}}
        <div class="card" style="border-radius: 12px; border: 1px solid var(--border-color); background: #fff; overflow: hidden;">
            <div style="padding: 14px 16px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
                <h3 style="margin: 0 0 10px 0; font-size: 0.96rem; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 7px;">
                    <i data-lucide="bell-ring" style="width: 17px; color: var(--primary-color);"></i>
                    {{ __('Takip Listesi') }}
                </h3>
                <div style="display: flex; gap: 4px; background: #e2e8f0; padding: 3px; border-radius: 9px;">
                    <button type="button" class="cal-tab-btn {{ $overdueCount > 0 ? 'active' : '' }}" data-bucket="overdue">
                        {{ __('Geciken') }} ({{ $overdueCount }})
                    </button>
                    <button type="button" class="cal-tab-btn {{ $overdueCount === 0 ? 'active' : '' }}" data-bucket="next7">
                        7g ({{ $next7Count }})
                    </button>
                    <button type="button" class="cal-tab-btn" data-bucket="next30">
                        30g ({{ $next30Count }})
                    </button>
                    <button type="button" class="cal-tab-btn" data-bucket="next60">
                        60g ({{ $next60Count }})
                    </button>
                </div>
            </div>

            <div style="padding: 14px; max-height: 620px; overflow-y: auto;">
                @foreach (['overdue', 'next7', 'next30', 'next60'] as $bucketKey)
                    @php
                        $isActiveBucket = ($overdueCount > 0 && $bucketKey === 'overdue') || ($overdueCount === 0 && $bucketKey === 'next7');
                        $items = array_slice($buckets[$bucketKey], 0, 30);
                    @endphp
                    <div class="cal-bucket-panel" data-bucket-panel="{{ $bucketKey }}" style="display: {{ $isActiveBucket ? 'flex' : 'none' }}; flex-direction: column; gap: 8px;">
                        @forelse ($items as $item)
                            @php
                                $badgeBg = $item['is_overdue'] ? '#fef2f2' : ($item['type'] === 'expire' ? '#fffbeb' : '#eff6ff');
                                $badgeColor = $item['is_overdue'] ? '#b91c1c' : ($item['type'] === 'expire' ? '#b45309' : '#1d4ed8');
                                $diffLabel = $item['days_diff'] < 0
                                    ? abs($item['days_diff']) . ' gün gecikti'
                                    : ($item['days_diff'] === 0 ? 'Bugün' : $item['days_diff'] . ' gün kaldı');
                            @endphp
                            <div class="cal-upcoming-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                                    <span style="font-size: 0.7rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; background: {{ $badgeBg }}; color: {{ $badgeColor }};">
                                        {{ $item['type'] === 'expire' ? __('Bitiş') : __('Gözden Geçirme') }}
                                    </span>
                                    <div style="display: inline-flex; align-items: center; gap: 6px;">
                                        <span style="font-size: 0.72rem; font-weight: 700; color: {{ $item['is_overdue'] ? '#dc2626' : '#475569' }};">
                                            {{ $item['date_formatted'] }} · {{ $diffLabel }}
                                        </span>
                                        <a href="{{ $item['ics_url'] }}" title="{{ __('Outlook Takvimime Ekle (.ics)') }}"
                                            style="display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; border-radius: 6px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; text-decoration: none;">
                                            <i data-lucide="calendar-plus" style="width: 13px; height: 13px;"></i>
                                        </a>
                                    </div>
                                </div>
                                <a href="{{ $item['url'] }}" style="font-size: 0.86rem; font-weight: 700; color: #0f172a; text-decoration: none;">
                                    {{ $item['title'] }}
                                </a>
                                <div style="font-size: 0.74rem; color: #64748b; display: flex; justify-content: space-between; gap: 6px;">
                                    <span>{{ $item['document_number'] }}</span>
                                    <span>{{ $item['department'] }}</span>
                                </div>
                            </div>
                        @empty
                            <div style="text-align: center; padding: 36px 12px; color: #94a3b8; font-size: 0.85rem;">
                                <i data-lucide="check-circle-2" style="width: 32px; height: 32px; margin-bottom: 8px; opacity: 0.5;"></i>
                                <div>{{ __('Bu aralıkta yaklaşan bir belge tarihi bulunmuyor.') }}</div>
                            </div>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- GÜN DETAY MODALI (+X daha tıklandığında) --}}
    <div id="calDayModal" class="cal-modal-backdrop">
        <div style="background: #fff; border-radius: 14px; width: 100%; max-width: 520px; max-height: 80vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 20px 45px rgba(15,23,42,0.3);">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 15px 18px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
                <h3 id="calDayModalTitle" style="margin: 0; font-size: 1rem; font-weight: 800; color: #0f172a;"></h3>
                <button type="button" id="calDayModalClose" style="background: none; border: none; cursor: pointer; color: #64748b;">
                    <i data-lucide="x" style="width: 18px;"></i>
                </button>
            </div>
            <div id="calDayModalBody" style="padding: 16px; overflow-y: auto; display: flex; flex-direction: column; gap: 8px;"></div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof lucide !== 'undefined') lucide.createIcons();

    const eventsByDate = @json($calendarEventsMap);

    // Sağ panel sekme geçişi
    document.querySelectorAll('.cal-tab-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const target = this.dataset.bucket;
            document.querySelectorAll('.cal-tab-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            document.querySelectorAll('.cal-bucket-panel').forEach(panel => {
                panel.style.display = panel.dataset.bucketPanel === target ? 'flex' : 'none';
            });
        });
    });

    // Gün detay modalı
    const modal = document.getElementById('calDayModal');
    const modalTitle = document.getElementById('calDayModalTitle');
    const modalBody = document.getElementById('calDayModalBody');
    const modalClose = document.getElementById('calDayModalClose');

    function closeModal() {
        if (modal) modal.style.display = 'none';
    }

    if (modalClose) modalClose.addEventListener('click', closeModal);
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) closeModal();
        });
    }

    document.querySelectorAll('.cal-more-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const dateKey = this.dataset.calDate;
            const list = eventsByDate[dateKey] || [];
            if (list.length === 0) return;

            modalTitle.textContent = list[0].date_formatted + ' Tarihli Belgeler (' + list.length + ')';
            modalBody.innerHTML = '';

            list.forEach(item => {
                const a = document.createElement('a');
                a.href = item.url;
                a.className = 'cal-upcoming-item';

                const topRow = document.createElement('div');
                topRow.style.cssText = 'display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;';

                const badge = document.createElement('span');
                badge.style.cssText = 'font-size:0.7rem;font-weight:700;padding:2px 7px;border-radius:999px;';
                if (item.is_overdue) {
                    badge.style.background = '#fef2f2';
                    badge.style.color = '#b91c1c';
                } else if (item.type === 'expire') {
                    badge.style.background = '#fffbeb';
                    badge.style.color = '#b45309';
                } else {
                    badge.style.background = '#eff6ff';
                    badge.style.color = '#1d4ed8';
                }
                badge.textContent = item.type_label;

                const num = document.createElement('span');
                num.style.cssText = 'font-size:0.74rem;font-weight:700;color:#475569;';
                num.textContent = item.document_number;

                topRow.appendChild(badge);
                topRow.appendChild(num);

                const titleEl = document.createElement('div');
                titleEl.style.cssText = 'font-size:0.88rem;font-weight:700;color:#0f172a;margin-bottom:2px;';
                titleEl.textContent = item.title;

                const metaEl = document.createElement('div');
                metaEl.style.cssText = 'font-size:0.74rem;color:#64748b;';
                metaEl.textContent = item.department + ' • ' + item.document_type;

                a.appendChild(topRow);
                a.appendChild(titleEl);
                a.appendChild(metaEl);
                modalBody.appendChild(a);
            });

            modal.style.display = 'flex';
        });
    });
});
</script>
@endpush
