@extends('layouts.app')

@section('content')
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 20px;">
        <div>
            <h1 class="page-title" style="font-size: 1.65rem; color: var(--primary-color); margin: 0;">
                📊 {{ __('Özel Rapor ve Gösterge Paneli') }}
            </h1>
            <p class="text-muted" style="margin: 6px 0 0 0; font-size: 0.9rem;">
                {{ __('Seçtiğiniz kriterlere göre dinamik grafikler oluşturun; paneliniz tarayıcınızda otomatik kaydedilir.') }}
            </p>
        </div>
        <button type="button" class="btn btn-outline-primary" onclick="DashboardEngine.loadExecutivePreset()"
            style="display: inline-flex; align-items: center; gap: 7px; font-weight: 700;">
            <i data-lucide="sparkles" style="width: 16px;"></i> {{ __('Hazır Yönetici Özeti Yükle') }}
        </button>
    </div>

    {{-- CANLI KPI ÖZET KARTLARI --}}
    <div class="an-kpi-grid">
        <div class="an-kpi-card" style="border-left: 4px solid #2563eb;">
            <div class="an-kpi-label">{{ __('Yetkili Toplam Belge') }}</div>
            <div class="an-kpi-value" style="color: #1d4ed8;">{{ number_format($kpis['total_documents'] ?? 0, 0, ',', '.') }}</div>
        </div>
        <div class="an-kpi-card" style="border-left: 4px solid #16a34a;">
            <div class="an-kpi-label">{{ __('Yayında / Onaylı Belge') }}</div>
            <div class="an-kpi-value" style="color: #15803d;">{{ number_format($kpis['published_documents'] ?? 0, 0, ',', '.') }}</div>
        </div>
        <div class="an-kpi-card" style="border-left: 4px solid #d97706;">
            <div class="an-kpi-label">{{ __('Onay Bekleyen Belge') }}</div>
            <div class="an-kpi-value" style="color: #b45309;">{{ number_format($kpis['pending_documents'] ?? 0, 0, ',', '.') }}</div>
        </div>
        <div class="an-kpi-card" style="border-left: 4px solid #7c3aed;">
            <div class="an-kpi-label">{{ __('Aktif Görev / Süreç') }}</div>
            <div class="an-kpi-value" style="color: #6d28d9;">{{ number_format($kpis['active_tasks'] ?? 0, 0, ',', '.') }}</div>
        </div>
    </div>

    {{-- RAPOR OLUŞTURUCU ARAÇ ÇUBUĞU --}}
    <div class="card" style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px 22px; border-top: 4px solid var(--accent-color); margin-bottom: 22px;">
        <form id="widgetBuilderForm" class="an-builder-grid">
            <div>
                <label class="an-field-label">1. {{ __('Veri Kaynağı') }}</label>
                <select id="moduleSelect" class="form-control an-input" required>
                    <option value="">{{ __('-- Modül Seçin --') }}</option>
                    @foreach ($modulesConfig as $key => $module)
                        <option value="{{ $key }}">{{ $module['label'] }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="an-field-label">2. {{ __('Gruplama') }}</label>
                <select id="groupSelect" class="form-control an-input" required disabled>
                    <option value="">{{ __('-- Önce Modül Seçin --') }}</option>
                </select>
            </div>

            <div>
                <label class="an-field-label">3. {{ __('Grafik Türü') }}</label>
                <select id="chartType" class="form-control an-input" required>
                    <option value="bar">{{ __('Sütun Grafik') }}</option>
                    <option value="pie">{{ __('Pasta Grafik') }}</option>
                    <option value="donut">{{ __('Halka Grafik') }}</option>
                    <option value="line">{{ __('Çizgi Grafik') }}</option>
                </select>
            </div>

            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px; gap: 6px;">
                    <label class="an-field-label" style="margin: 0;">4. {{ __('Tarih Aralığı') }}</label>
                    <div style="display: flex; gap: 4px;">
                        <button type="button" class="an-date-chip" onclick="setAnalyticsDatePreset('all')">{{ __('Tümü') }}</button>
                        <button type="button" class="an-date-chip" onclick="setAnalyticsDatePreset('30d')">30G</button>
                        <button type="button" class="an-date-chip" onclick="setAnalyticsDatePreset('90d')">90G</button>
                        <button type="button" class="an-date-chip" onclick="setAnalyticsDatePreset('year')">{{ __('Bu Yıl') }}</button>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 6px;">
                    <input type="date" id="dateStart" class="form-control an-input" title="{{ __('Başlangıç Tarihi') }}">
                    <input type="date" id="dateEnd" class="form-control an-input" title="{{ __('Bitiş Tarihi') }}">
                </div>
            </div>

            <div>
                <button type="submit" class="btn btn-primary"
                    style="width: 100%; border-radius: 8px; font-weight: 700; display: flex; align-items: center; justify-content: center; gap: 6px; padding: 10px 14px; height: 42px;">
                    <i data-lucide="plus-circle" style="width: 16px;"></i> {{ __('Panele Ekle') }}
                </button>
            </div>
        </form>
    </div>

    {{-- DIŞA AKTAR & PANEL İŞLEMLERİ --}}
    <div id="exportActionArea"
        style="display: none; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
        <h3 style="font-size: 1.15rem; color: #0f172a; margin: 0; font-weight: 700;">{{ __('Benim Gösterge Panelim') }}</h3>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <button type="button" onclick="DashboardEngine.refreshAll()" class="btn btn-sm btn-outline-primary"
                style="border-radius: 6px; display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                <i data-lucide="refresh-cw" style="width: 15px;"></i> {{ __('Tümünü Yenile') }}
            </button>
            <button type="button" onclick="DashboardEngine.clearAll()" class="btn btn-sm btn-outline-danger"
                style="border-radius: 6px; display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                <i data-lucide="trash-2" style="width: 15px;"></i> {{ __('Paneli Temizle') }}
            </button>
            <button type="button" onclick="downloadPDF()" class="btn btn-sm btn-danger"
                style="border-radius: 6px; display: inline-flex; align-items: center; gap: 5px; font-weight: 700;">
                <i data-lucide="file-text" style="width: 15px;"></i> {{ __('Paneli PDF İndir (A4)') }}
            </button>
        </div>
    </div>

    {{-- DİNAMİK GRAFİK IZGARASI --}}
    <div id="printableReportArea" style="background: #f8fafc; padding: 14px; border-radius: 12px; border: 1px solid #e2e8f0;">
        <div id="dynamicChartsGrid" style="display: grid; grid-template-columns: repeat(12, 1fr); gap: 18px;">
            <div id="emptyStateMsg"
                style="grid-column: span 12; text-align: center; padding: 54px 20px; background: #fff; border-radius: 12px; border: 2px dashed #cbd5e1;">
                <i data-lucide="layout-dashboard"
                    style="width: 46px; height: 46px; opacity: 0.35; margin-bottom: 12px; color: var(--primary-color);"></i>
                <h4 style="color: #0f172a; margin: 0 0 6px 0;">{{ __('Paneliniz Şu An Boş') }}</h4>
                <p style="color: #64748b; font-size: 0.9rem; margin: 0 0 16px 0;">
                    {{ __('Yukarıdaki araç çubuğundan grafik ekleyebilir veya tek tıkla hazır yönetici özetini yükleyebilirsiniz.') }}
                </p>
                <button type="button" class="btn btn-primary" onclick="DashboardEngine.loadExecutivePreset()" style="font-weight: 700;">
                    ⚡ {{ __('Hazır Yönetici Özetini Yükle (4 Grafik)') }}
                </button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

    <style>
        .an-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        @media (max-width: 900px) {
            .an-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 520px) {
            .an-kpi-grid {
                grid-template-columns: 1fr;
            }
        }
        .an-kpi-card {
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 15px 18px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }
        .an-kpi-label {
            font-size: 0.78rem;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .an-kpi-value {
            font-size: 1.75rem;
            font-weight: 800;
            margin-top: 4px;
            line-height: 1.1;
        }
        .an-builder-grid {
            display: grid;
            grid-template-columns: 1.1fr 1.3fr 0.9fr 1.6fr 145px;
            gap: 12px;
            align-items: end;
        }
        @media (max-width: 1120px) {
            .an-builder-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 640px) {
            .an-builder-grid {
                grid-template-columns: 1fr;
            }
        }
        .an-field-label {
            font-weight: 700;
            font-size: 0.8rem;
            color: #334155;
            margin-bottom: 5px;
            display: block;
        }
        .an-input {
            width: 100%;
            border-radius: 8px;
            padding: 9px 10px;
            border: 1px solid #cbd5e1;
            background: #fff;
            font-size: 0.86rem;
        }
        .an-date-chip {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            color: #334155;
            font-size: 0.69rem;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 5px;
            cursor: pointer;
        }
        .an-date-chip:hover {
            background: #e2e8f0;
        }
        .spin {
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            100% { transform: rotate(360deg); }
        }
        .widget-card {
            background: #fff;
            border-radius: 12px;
            padding: 18px 20px;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
            position: relative;
            border: 1px solid var(--border-color);
        }
        .widget-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 12px;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 10px;
        }
        .widget-title {
            font-size: 0.98rem;
            color: #0f172a;
            margin: 0;
            font-weight: 700;
        }
        .widget-meta {
            font-size: 0.75rem;
            color: #64748b;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 3px;
            flex-wrap: wrap;
        }
        .widget-actions {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-shrink: 0;
        }
        .widget-icon-btn {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #475569;
            cursor: pointer;
            padding: 4px 7px;
            border-radius: 6px;
            font-size: 0.74rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .widget-icon-btn:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        .widget-icon-btn.danger {
            color: #dc2626;
        }
        .widget-icon-btn.danger:hover {
            background: #fee2e2;
            border-color: #fecaca;
        }
        @media (max-width: 820px) {
            .widget-card {
                grid-column: span 12 !important;
            }
        }
    </style>

    <script>
        (function () {
            const MODULES_CONFIG = @json($modulesConfig);
            const GENERATE_URL = @json(route('analytics.generate'));
            const STORAGE_KEY = 'koksan_analytics_widgets_u' + @json((int) auth()->id());

            function escapeHtml(val) {
                return String(val ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function fmtDateInput(d) {
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return `${y}-${m}-${day}`;
            }

            window.setAnalyticsDatePreset = function (preset) {
                const startEl = document.getElementById('dateStart');
                const endEl = document.getElementById('dateEnd');
                const today = new Date();

                if (preset === 'all') {
                    startEl.value = '';
                    endEl.value = '';
                } else if (preset === '30d') {
                    const d = new Date(today);
                    d.setDate(d.getDate() - 30);
                    startEl.value = fmtDateInput(d);
                    endEl.value = fmtDateInput(today);
                } else if (preset === '90d') {
                    const d = new Date(today);
                    d.setDate(d.getDate() - 90);
                    startEl.value = fmtDateInput(d);
                    endEl.value = fmtDateInput(today);
                } else if (preset === 'year') {
                    startEl.value = `${today.getFullYear()}-01-01`;
                    endEl.value = fmtDateInput(today);
                }
            };

            const DashboardEngine = {
                widgetOrder: [],
                widgets: {},
                chartInstances: {},
                chartDataCache: {},

                persist: function () {
                    try {
                        const list = this.widgetOrder
                            .map(id => this.widgets[id])
                            .filter(Boolean);
                        localStorage.setItem(STORAGE_KEY, JSON.stringify(list));
                    } catch (e) {}
                },

                restoreSaved: function () {
                    try {
                        const raw = localStorage.getItem(STORAGE_KEY);
                        if (!raw) return;
                        const list = JSON.parse(raw);
                        if (!Array.isArray(list) || list.length === 0) return;

                        // Eski sırayı koruyarak sondan başa ekle (insertAdjacentHTML afterbegin olduğu için)
                        list.slice().reverse().forEach(cfg => {
                            if (cfg && cfg.module && cfg.group && MODULES_CONFIG[cfg.module]?.groupings?.[cfg.group]) {
                                this.mountWidget(cfg, false);
                            }
                        });
                    } catch (e) {}
                },

                syncEmptyState: function () {
                    const hasCards = document.querySelectorAll('#dynamicChartsGrid .widget-card').length > 0;
                    const emptyEl = document.getElementById('emptyStateMsg');
                    const exportEl = document.getElementById('exportActionArea');
                    if (emptyEl) emptyEl.style.display = hasCards ? 'none' : 'block';
                    if (exportEl) exportEl.style.display = hasCards ? 'flex' : 'none';
                },

                addWidgetConfig: function () {
                    const module = document.getElementById('moduleSelect').value;
                    const group = document.getElementById('groupSelect').value;
                    const chartType = document.getElementById('chartType').value;
                    const start = document.getElementById('dateStart').value;
                    const end = document.getElementById('dateEnd').value;

                    if (start && end && end < start) {
                        alert('Bitiş tarihi başlangıç tarihinden önce olamaz.');
                        return;
                    }

                    const colSpan = (chartType === 'pie' || chartType === 'donut') ? 6 : 6;
                    this.mountWidget({ module, group, chartType, start, end, colSpan }, true);
                },

                loadExecutivePreset: function () {
                    const presets = [
                        { module: 'documents', group: 'monthly', chartType: 'line', start: '', end: '', colSpan: 6 },
                        { module: 'documents', group: 'department', chartType: 'bar', start: '', end: '', colSpan: 6 },
                        { module: 'documents', group: 'type', chartType: 'bar', start: '', end: '', colSpan: 6 },
                        { module: 'documents', group: 'status', chartType: 'donut', start: '', end: '', colSpan: 6 },
                    ];
                    presets.forEach(p => {
                        if (MODULES_CONFIG[p.module]?.groupings?.[p.group]) {
                            this.mountWidget(p, true);
                        }
                    });
                },

                mountWidget: function (cfg, shouldSave) {
                    const modDef = MODULES_CONFIG[cfg.module];
                    const grpDef = modDef?.groupings?.[cfg.group];
                    if (!modDef || !grpDef) return;

                    const widgetId = 'widget_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6);
                    const fullCfg = {
                        id: widgetId,
                        module: cfg.module,
                        group: cfg.group,
                        chartType: cfg.chartType || 'bar',
                        start: cfg.start || '',
                        end: cfg.end || '',
                        colSpan: Number(cfg.colSpan) === 12 ? 12 : 6,
                        title: `${modDef.label} — ${grpDef.label}`
                    };

                    this.widgets[widgetId] = fullCfg;
                    this.widgetOrder.unshift(widgetId);
                    if (shouldSave) this.persist();

                    this.renderWidgetPlaceholder(fullCfg);
                    this.syncEmptyState();
                    this.fetchDataAndRender(fullCfg);
                },

                renderWidgetPlaceholder: function (cfg) {
                    const grid = document.getElementById('dynamicChartsGrid');

                    let dateText = 'Tüm Zamanlar';
                    if (cfg.start && cfg.end) {
                        dateText = `${cfg.start.split('-').reverse().join('.')} – ${cfg.end.split('-').reverse().join('.')}`;
                    } else if (cfg.start) {
                        dateText = `${cfg.start.split('-').reverse().join('.')} sonrası`;
                    } else if (cfg.end) {
                        dateText = `${cfg.end.split('-').reverse().join('.')} öncesi`;
                    }

                    const html = `
                        <div id="container_${cfg.id}" class="widget-card" style="grid-column: span ${cfg.colSpan};">
                            <div class="widget-header">
                                <div>
                                    <h4 class="widget-title">${escapeHtml(cfg.title)}</h4>
                                    <div class="widget-meta">
                                        <span>📅 ${escapeHtml(dateText)}</span>
                                        <span id="total_${cfg.id}" style="background:#eff6ff; color:#1d4ed8; font-weight:700; padding:1px 7px; border-radius:999px; display:none;"></span>
                                    </div>
                                </div>
                                <div class="widget-actions" data-html2canvas-ignore="true">
                                    <button type="button" class="widget-icon-btn" onclick="DashboardEngine.toggleWidth('${cfg.id}')" title="Genişliği Değiştir (Yarım / Tam)">↔</button>
                                    <button type="button" class="widget-icon-btn" onclick="DashboardEngine.exportWidgetCsv('${cfg.id}')" title="Veriyi CSV İndir">CSV</button>
                                    <button type="button" class="widget-icon-btn" onclick="DashboardEngine.refreshWidget('${cfg.id}')" title="Yenile">
                                        <i data-lucide="refresh-cw" style="width: 13px;"></i>
                                    </button>
                                    <button type="button" class="widget-icon-btn danger" onclick="DashboardEngine.removeWidget('${cfg.id}')" title="Kaldır">
                                        <i data-lucide="x" style="width: 14px;"></i>
                                    </button>
                                </div>
                            </div>
                            <div id="chart_${cfg.id}" style="min-height: 290px; display: flex; align-items: center; justify-content: center;">
                                <i data-lucide="loader-2" class="spin" style="width: 24px; color: var(--primary-color);"></i>
                            </div>
                        </div>
                    `;

                    grid.insertAdjacentHTML('afterbegin', html);
                    if (window.lucide) lucide.createIcons();
                },

                fetchDataAndRender: function (cfg) {
                    const chartEl = document.getElementById(`chart_${cfg.id}`);
                    if (!chartEl) return;

                    if (this.chartInstances[cfg.id]) {
                        this.chartInstances[cfg.id].destroy();
                        delete this.chartInstances[cfg.id];
                    }

                    chartEl.innerHTML = '<i data-lucide="loader-2" class="spin" style="width: 24px; color: var(--primary-color);"></i>';
                    if (window.lucide) lucide.createIcons();

                    fetch(GENERATE_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                        },
                        body: JSON.stringify({
                            module: cfg.module,
                            group: cfg.group,
                            date_start: cfg.start || null,
                            date_end: cfg.end || null
                        })
                    })
                        .then(async res => {
                            const data = await res.json().catch(() => null);
                            if (!res.ok) {
                                const msg = (data && (data.error || data.message)) || `Sunucu hatası (HTTP ${res.status})`;
                                throw new Error(msg);
                            }
                            return data;
                        })
                        .then(data => {
                            if (!data || !Array.isArray(data.data)) {
                                throw new Error('Geçersiz grafik verisi döndü.');
                            }
                            this.chartDataCache[cfg.id] = data;

                            const totalEl = document.getElementById(`total_${cfg.id}`);
                            if (totalEl) {
                                const sum = Number(data.total ?? data.data.reduce((a, b) => a + Number(b || 0), 0));
                                totalEl.textContent = `Toplam: ${sum.toLocaleString('tr-TR')}`;
                                totalEl.style.display = 'inline-block';
                            }

                            chartEl.innerHTML = '';
                            this.drawChart(cfg.id, data, cfg.chartType);
                        })
                        .catch(err => {
                            chartEl.innerHTML =
                                `<div style="color:#dc2626; font-weight:600; font-size:0.86rem; text-align:center; padding:16px;">⚠️ ${escapeHtml(err.message)}</div>`;
                        });
                },

                drawChart: function (id, apiData, chartType) {
                    const chartEl = document.getElementById(`chart_${id}`);
                    if (!chartEl) return;

                    if (!apiData.data || apiData.data.length === 0) {
                        chartEl.innerHTML =
                            '<div style="color:#64748b; font-size:0.88rem; text-align:center;">Bu kriterlere uygun kayıt bulunamadı.</div>';
                        return;
                    }

                    const options = {
                        chart: {
                            type: chartType,
                            height: 295,
                            toolbar: { show: false },
                            fontFamily: 'inherit',
                            background: '#fff'
                        },
                        colors: ['#ce1126', '#2563eb', '#16a34a', '#d97706', '#7c3aed', '#0891b2', '#ec4899', '#475569'],
                        dataLabels: { enabled: true },
                        legend: { position: 'bottom', fontSize: '12px' }
                    };

                    if (chartType === 'pie' || chartType === 'donut') {
                        options.series = apiData.data;
                        options.labels = apiData.labels;
                    } else {
                        options.series = [{
                            name: 'Kayıt Sayısı',
                            data: apiData.data
                        }];
                        options.xaxis = {
                            categories: apiData.labels,
                            labels: { rotate: -25, trim: true }
                        };
                        options.yaxis = {
                            labels: { formatter: val => Math.round(val) }
                        };
                        if (chartType === 'bar') {
                            options.plotOptions = {
                                bar: { borderRadius: 5, horizontal: false, distributed: true }
                            };
                            options.legend = { show: false };
                        } else if (chartType === 'line') {
                            options.stroke = { curve: 'smooth', width: 3 };
                            options.markers = { size: 4 };
                        }
                    }

                    const chart = new ApexCharts(chartEl, options);
                    chart.render();
                    this.chartInstances[id] = chart;
                },

                toggleWidth: function (id) {
                    const cfg = this.widgets[id];
                    const container = document.getElementById(`container_${id}`);
                    if (!cfg || !container) return;
                    cfg.colSpan = cfg.colSpan === 12 ? 6 : 12;
                    container.style.gridColumn = `span ${cfg.colSpan}`;
                    this.persist();
                    if (this.chartInstances[id]) {
                        setTimeout(() => window.dispatchEvent(new Event('resize')), 80);
                    }
                },

                refreshWidget: function (id) {
                    const cfg = this.widgets[id];
                    if (cfg) this.fetchDataAndRender(cfg);
                },

                refreshAll: function () {
                    this.widgetOrder.forEach(id => this.refreshWidget(id));
                },

                exportWidgetCsv: function (id) {
                    const cfg = this.widgets[id];
                    const data = this.chartDataCache[id];
                    if (!cfg || !data || !Array.isArray(data.labels)) {
                        alert('İndirilecek veri bulunamadı.');
                        return;
                    }
                    const lines = ['"Kategori";"Adet"'];
                    data.labels.forEach((lbl, idx) => {
                        const cleanLbl = String(lbl ?? '').replace(/"/g, '""');
                        const val = Number(data.data[idx] ?? 0);
                        lines.push(`"${cleanLbl}";${val}`);
                    });
                    const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = `koksan_analitik_${cfg.module}_${cfg.group}.csv`;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    URL.revokeObjectURL(url);
                },

                removeWidget: function (id) {
                    if (this.chartInstances[id]) {
                        this.chartInstances[id].destroy();
                        delete this.chartInstances[id];
                    }
                    delete this.widgets[id];
                    delete this.chartDataCache[id];
                    this.widgetOrder = this.widgetOrder.filter(x => x !== id);

                    const container = document.getElementById(`container_${id}`);
                    if (container) container.remove();

                    this.persist();
                    this.syncEmptyState();
                },

                clearAll: function () {
                    if (!confirm('Tüm paneli temizlemek istediğinize emin misiniz?')) return;

                    for (const id in this.chartInstances) {
                        this.chartInstances[id].destroy();
                    }
                    this.chartInstances = {};
                    this.widgets = {};
                    this.chartDataCache = {};
                    this.widgetOrder = [];
                    this.persist();

                    document.querySelectorAll('#dynamicChartsGrid .widget-card').forEach(el => el.remove());
                    this.syncEmptyState();
                }
            };

            window.DashboardEngine = DashboardEngine;

            window.downloadPDF = function () {
                const element = document.getElementById('printableReportArea');
                if (!element || typeof html2pdf === 'undefined') {
                    alert('PDF dışa aktarma kütüphanesi yüklenemedi.');
                    return;
                }
                const dateStr = new Date().toISOString().slice(0, 10);
                const opt = {
                    margin: [0.35, 0.35, 0.35, 0.35],
                    filename: `KOKSAN_DMS_Analitik_Panel_${dateStr}.pdf`,
                    image: { type: 'jpeg', quality: 0.96 },
                    html2canvas: { scale: 2, useCORS: true, backgroundColor: '#f8fafc' },
                    jsPDF: { unit: 'in', format: 'a4', orientation: 'landscape' }
                };
                html2pdf().set(opt).from(element).save();
            };

            document.addEventListener('DOMContentLoaded', function () {
                if (window.lucide) lucide.createIcons();

                const moduleSelect = document.getElementById('moduleSelect');
                const groupSelect = document.getElementById('groupSelect');

                moduleSelect.addEventListener('change', function () {
                    const selectedModule = this.value;
                    groupSelect.innerHTML = '<option value="">-- Gruplama Seçin --</option>';

                    if (selectedModule && MODULES_CONFIG[selectedModule]) {
                        const groupings = MODULES_CONFIG[selectedModule].groupings || {};
                        for (const [groupKey, groupData] of Object.entries(groupings)) {
                            if (!groupData.label || !groupData.col) continue;
                            groupSelect.innerHTML += `<option value="${escapeHtml(groupKey)}">${escapeHtml(groupData.label)}</option>`;
                        }
                        groupSelect.disabled = false;
                    } else {
                        groupSelect.disabled = true;
                    }
                });

                document.getElementById('widgetBuilderForm').addEventListener('submit', function (e) {
                    e.preventDefault();
                    DashboardEngine.addWidgetConfig();
                });

                // Kaydedilmiş paneli otomatik geri yükle
                DashboardEngine.restoreSaved();
            });
        })();
    </script>
@endpush
