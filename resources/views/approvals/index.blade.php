@extends('layouts.app')

@section('content')
    @php
        $docsBaseUrl = url('/documents');
        $statusBadges = [
            'pending_approval' => ['label' => 'Onay Bekliyor', 'bg' => '#fef3c7', 'color' => '#92400e', 'border' => '#fde68a'],
            'approved'         => ['label' => 'Onaylandı', 'bg' => '#dbeafe', 'color' => '#1d4ed8', 'border' => '#bfdbfe'],
            'published'        => ['label' => 'Yayında', 'bg' => '#dcfce7', 'color' => '#166534', 'border' => '#bbf7d0'],
            'rejected'         => ['label' => 'Reddedildi', 'bg' => '#fee2e2', 'color' => '#991b1b', 'border' => '#fecaca'],
            'draft'            => ['label' => 'Taslak', 'bg' => '#f1f5f9', 'color' => '#475569', 'border' => '#cbd5e1'],
            'archived'         => ['label' => 'Arşivlendi', 'bg' => '#e2e8f0', 'color' => '#475569', 'border' => '#cbd5e1'],
        ];
    @endphp

    <div class="dms-ap-shell">
        {{-- ÜST BAŞLIK --}}
        <div class="page-header flex-between" style="margin-bottom: 20px; flex-wrap: wrap; gap: 14px;">
            <div>
                <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0;">
                    <i data-lucide="check-square" style="width: 26px; height: 26px; color: var(--primary-color);"></i>
                    {{ __('Onay Merkezim') }}
                </h1>
                <p class="text-muted" style="margin: 4px 0 0 0; font-size: 0.9rem;">
                    {{ __('Size ve vekaletlerinize gelen onay görevlerini hızlıca inceleyip karara bağlayın, başlattığınız akışları takip edin.') }}
                </p>
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <a href="{{ route('profile.delegations') }}" class="btn btn-sm btn-outline-secondary"
                    style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                    <i data-lucide="users" style="width: 15px; height: 15px;"></i> {{ __('Vekaletlerim') }}
                </a>
                @can('menu.documents')
                    <a href="{{ route('documents.create') }}" class="btn btn-sm btn-primary"
                        style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                        <i data-lucide="upload-cloud" style="width: 15px; height: 15px;"></i> {{ __('Yeni Belge Yükle') }}
                    </a>
                @endcan
            </div>
        </div>

        {{-- KPI ÖZET KARTLARI --}}
        <div class="dms-ap-kpi-grid">
            <a href="{{ route('approvals.index', ['tab' => 'pending']) }}"
                class="dms-ap-kpi-card {{ $kpis['pending_count'] > 0 ? 'kpi-amber' : 'kpi-green' }}">
                <div class="dms-ap-kpi-icon">
                    <i data-lucide="inbox" style="width: 22px; height: 22px;"></i>
                </div>
                <div>
                    <div class="dms-ap-kpi-val">{{ $kpis['pending_count'] }}</div>
                    <div class="dms-ap-kpi-lbl">{{ __('Benden Onay Bekleyen') }}</div>
                </div>
            </a>

            <a href="{{ route('approvals.index', ['tab' => 'pending']) }}"
                class="dms-ap-kpi-card {{ $kpis['overdue_count'] > 0 ? 'kpi-red' : 'kpi-slate' }}">
                <div class="dms-ap-kpi-icon">
                    <i data-lucide="flame" style="width: 22px; height: 22px;"></i>
                </div>
                <div>
                    <div class="dms-ap-kpi-val">{{ $kpis['overdue_count'] }}</div>
                    <div class="dms-ap-kpi-lbl">{{ __('Gecikmiş (3+ Gün)') }}</div>
                </div>
            </a>

            <a href="{{ route('approvals.index', ['tab' => 'initiated']) }}" class="dms-ap-kpi-card kpi-blue">
                <div class="dms-ap-kpi-icon">
                    <i data-lucide="send" style="width: 22px; height: 22px;"></i>
                </div>
                <div>
                    <div class="dms-ap-kpi-val">{{ $kpis['initiated_active_count'] }}</div>
                    <div class="dms-ap-kpi-lbl">{{ __('Takibimdeki Aktif Akış') }}</div>
                </div>
            </a>

            <a href="{{ route('approvals.index', ['tab' => 'history']) }}" class="dms-ap-kpi-card kpi-purple">
                <div class="dms-ap-kpi-icon">
                    <i data-lucide="history" style="width: 22px; height: 22px;"></i>
                </div>
                <div>
                    <div class="dms-ap-kpi-val">{{ $kpis['monthly_decisions_count'] }}</div>
                    <div class="dms-ap-kpi-lbl">{{ __('Bu Ay Verdiğim Karar') }}</div>
                </div>
            </a>
        </div>

        {{-- SEKME ÇUBUĞU VE ARAMA --}}
        <div class="dms-ap-toolbar">
            <div class="dms-ap-tabs" role="tablist">
                <a href="{{ route('approvals.index', ['tab' => 'pending']) }}"
                    class="dms-ap-tab {{ $tab === 'pending' ? 'is-active' : '' }}">
                    <i data-lucide="zap" style="width: 15px; height: 15px;"></i>
                    <span>{{ __('Benden Onay Bekleyenler') }}</span>
                    <span class="dms-ap-tab-pill {{ $kpis['pending_count'] > 0 ? 'pill-alert' : '' }}">
                        {{ $kpis['pending_count'] }}
                    </span>
                </a>

                <a href="{{ route('approvals.index', ['tab' => 'initiated']) }}"
                    class="dms-ap-tab {{ $tab === 'initiated' ? 'is-active' : '' }}">
                    <i data-lucide="git-branch" style="width: 15px; height: 15px;"></i>
                    <span>{{ __('Başlattığım Onaylar') }}</span>
                    @if ($kpis['initiated_active_count'] > 0)
                        <span class="dms-ap-tab-pill">{{ $kpis['initiated_active_count'] }}</span>
                    @endif
                </a>

                <a href="{{ route('approvals.index', ['tab' => 'history']) }}"
                    class="dms-ap-tab {{ $tab === 'history' ? 'is-active' : '' }}">
                    <i data-lucide="history" style="width: 15px; height: 15px;"></i>
                    <span>{{ __('Onay Geçmişim') }}</span>
                </a>
            </div>

            <form action="{{ route('approvals.index') }}" method="GET" class="dms-ap-search-form">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @if ($tab === 'initiated')
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                    @if ($scopeAll)
                        <input type="hidden" name="all" value="1">
                    @endif
                @endif
                @if ($tab === 'history')
                    <input type="hidden" name="decision" value="{{ $decisionFilter }}">
                @endif
                <div style="position: relative; flex: 1; min-width: 200px;">
                    <i data-lucide="search" style="position: absolute; left: 11px; top: 50%; transform: translateY(-50%); width: 15px; height: 15px; color: var(--text-muted);"></i>
                    <input type="text" name="q" value="{{ $q }}" class="form-control"
                        placeholder="{{ __('Belge kodu veya başlık ara...') }}"
                        style="padding: 7px 12px 7px 34px; font-size: 0.85rem;">
                </div>
                <button type="submit" class="btn btn-sm btn-outline-primary" style="font-weight: 600;">{{ __('Ara') }}</button>
                @if ($q !== '')
                    <a href="{{ route('approvals.index', ['tab' => $tab]) }}" class="btn btn-sm btn-outline-secondary">{{ __('Temizle') }}</a>
                @endif
            </form>
        </div>

        {{-- =================================================================
             SEKME 1: BENDEN ONAY BEKLEYENLER
             ================================================================= --}}
        @if ($tab === 'pending')
            @if ($pendingItems->isEmpty())
                <div class="dms-ap-empty">
                    <div class="dms-ap-empty-icon">
                        <i data-lucide="check-circle-2" style="width: 44px; height: 44px; color: #16a34a;"></i>
                    </div>
                    <h3>{{ $q !== '' ? __('Aramanıza uygun bekleyen onay bulunamadı') : __('Harika! Bekleyen onay göreviniz yok') }}</h3>
                    <p>{{ $q !== '' ? __('Farklı bir belge kodu veya başlık deneyebilirsiniz.') : __('Size veya vekaletlerinize atanmış, sırası gelmiş bir onay ya da kontrol görevi bulunmuyor.') }}</p>
                </div>
            @else
                {{-- Toplu Onay Çubuğu --}}
                @if ($pendingItems->count() >= 2)
                    <form id="dmsBulkApproveForm" action="{{ route('approvals.bulk-approve') }}" method="POST"
                        data-dms-confirm-title="{{ __('Toplu Onay İşlemi') }}"
                        data-dms-confirm="{{ __('Seçtiğiniz tüm belgeleri tek seferde onaylamak istediğinize emin misiniz?') }}"
                        data-dms-confirm-ok="{{ __('Evet, Toplu Onayla') }}"
                        data-dms-confirm-danger="0"
                        class="dms-ap-bulk-bar">
                        @csrf
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.85rem; font-weight: 700; color: var(--text-color);">
                            <input type="checkbox" id="dmsApSelectAll" style="width: 16px; height: 16px; cursor: pointer;">
                            <span>{{ __('Tümünü Seç') }} ({{ $pendingItems->count() }})</span>
                        </label>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <span id="dmsApSelectedLabel" style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">
                                {{ __('0 belge seçili') }}
                            </span>
                            <button type="submit" id="dmsBulkApproveBtn" class="btn btn-sm btn-success" disabled
                                style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                                <i data-lucide="check-check" style="width: 15px; height: 15px;"></i>
                                <span>{{ __('Seçilenleri Onayla') }}</span>
                            </button>
                        </div>
                    </form>
                @endif

                <div class="dms-ap-list">
                    @foreach ($pendingItems as $approval)
                        @php
                            $doc = $approval->document;
                            $isReviewer = ($approval->role_type ?? 'approver') === 'reviewer';
                            $sla = $approval->sla_level ?? 'normal';
                            $slaClass = $sla === 'urgent' ? 'sla-urgent' : ($sla === 'warning' ? 'sla-warning' : 'sla-normal');
                            $actionVerb = $isReviewer ? __('Kontrol Et ve Onayla') : __('Onayla');
                        @endphp
                        <div class="dms-ap-card {{ $sla === 'urgent' ? 'is-urgent' : '' }}">
                            <div class="dms-ap-card-main">
                                @if ($pendingItems->count() >= 2)
                                    <label style="padding-top: 3px; cursor: pointer; flex-shrink: 0;">
                                        <input type="checkbox" class="dms-ap-row-check" value="{{ $doc->id }}"
                                            style="width: 17px; height: 17px; cursor: pointer;">
                                    </label>
                                @endif

                                <div style="min-width: 0; flex: 1;">
                                    <div class="dms-ap-meta-row">
                                        <span class="dms-ap-doc-code">{{ $doc->document_number }}</span>
                                        <span class="dms-ap-role-pill {{ $isReviewer ? 'role-reviewer' : 'role-approver' }}">
                                            {{ $approval->role_type_text }}
                                        </span>
                                        <span class="dms-ap-step-pill">
                                            {{ __('Adım') }} {{ $approval->step_index }}/{{ $approval->total_steps }}
                                        </span>
                                        <span class="dms-ap-sla-pill {{ $slaClass }}">
                                            {{ $sla === 'urgent' ? '🔥' : '⏳' }} {{ $approval->waiting_label }}
                                        </span>
                                        @if ($approval->is_delegated)
                                            <span class="dms-ap-delegate-pill">
                                                🤝 {{ $approval->user?->name }} {{ __('adına vekaleten') }}
                                            </span>
                                        @endif
                                    </div>

                                    <h3 class="dms-ap-doc-title">
                                        <a href="{{ route('documents.show', $doc->id) }}">{{ $doc->title }}</a>
                                    </h3>

                                    <div class="dms-ap-sub-row">
                                        <span>
                                            <i data-lucide="folder" style="width: 13px; height: 13px;"></i>
                                            {{ $doc->folder?->name ?? __('Ana Dizin') }}
                                        </span>
                                        @if ($doc->documentType)
                                            <span>
                                                <i data-lucide="file-type" style="width: 13px; height: 13px;"></i>
                                                {{ $doc->documentType->name }}
                                            </span>
                                        @endif
                                        <span>
                                            <i data-lucide="user" style="width: 13px; height: 13px;"></i>
                                            {{ __('Yükleyen:') }} {{ $doc->currentVersion?->createdBy?->name ?? __('Sistem') }}
                                        </span>
                                        <span>
                                            <i data-lucide="calendar" style="width: 13px; height: 13px;"></i>
                                            {{ $approval->waiting_since->format('d.m.Y H:i') }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="dms-ap-card-actions">
                                <button type="button" onclick="openDocumentQuickPreview({{ (int) $doc->id }})"
                                    class="btn btn-sm btn-outline-secondary"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;"
                                    title="{{ __('Sayfadan ayrılmadan önizle') }}">
                                    <i data-lucide="panel-right-open" style="width: 15px; height: 15px;"></i>
                                    <span>{{ __('Önizle') }}</span>
                                </button>

                                <a href="{{ route('documents.show', $doc->id) }}"
                                    class="btn btn-sm btn-outline-primary"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                    <i data-lucide="external-link" style="width: 14px; height: 14px;"></i>
                                    <span>{{ __('Detay') }}</span>
                                </a>

                                <form action="{{ route('documents.approve', $doc->id) }}" method="POST" style="margin: 0;"
                                    data-dms-confirm-title="{{ $actionVerb }}"
                                    data-dms-confirm="{{ $doc->document_number }} ({{ $doc->title }}) belgesini {{ $approval->is_delegated ? ($approval->user?->name . ' adına vekaleten ') : '' }}onaylamak istediğinize emin misiniz?"
                                    data-dms-confirm-ok="{{ __('Evet, Onayla') }}"
                                    data-dms-confirm-danger="0">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-success"
                                        style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700;">
                                        <i data-lucide="check" style="width: 15px; height: 15px;"></i>
                                        <span>{{ $isReviewer ? __('Kontrol Et') : __('Onayla') }}</span>
                                    </button>
                                </form>

                                <button type="button" class="btn btn-sm btn-outline-danger"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700;"
                                    onclick="openApprovalRejectModal({{ (int) $doc->id }}, @json($doc->document_number), @json($doc->title))">
                                    <i data-lucide="x" style="width: 15px; height: 15px;"></i>
                                    <span>{{ __('Reddet') }}</span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

        {{-- =================================================================
             SEKME 2: BAŞLATTIĞIM / TAKİP ETTİĞİM ONAYLAR
             ================================================================= --}}
        @elseif ($tab === 'initiated')
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 14px;">
                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                    @foreach ([
                        'pending_approval' => 'Onay Bekleyenler',
                        'rejected'         => 'Reddedilenler',
                        'approved'         => 'Onaylananlar',
                        'published'        => 'Yayında',
                        'all'              => 'Tümü',
                    ] as $stKey => $stLabel)
                        <a href="{{ route('approvals.index', array_filter(['tab' => 'initiated', 'status' => $stKey, 'q' => $q ?: null, 'all' => $scopeAll ? 1 : null])) }}"
                            class="dms-ap-filter-chip {{ $statusFilter === $stKey ? 'is-active' : '' }}">
                            {{ __($stLabel) }}
                        </a>
                    @endforeach
                </div>

                @if ($isAdmin)
                    <a href="{{ route('approvals.index', array_filter(['tab' => 'initiated', 'status' => $statusFilter, 'q' => $q ?: null, 'all' => $scopeAll ? null : 1])) }}"
                        class="dms-ap-filter-chip {{ $scopeAll ? 'is-active' : '' }}"
                        style="display: inline-flex; align-items: center; gap: 5px;">
                        <i data-lucide="globe" style="width: 13px; height: 13px;"></i>
                        {{ $scopeAll ? __('Yalnızca Benimkileri Göster') : __('Tüm Şirket Akışlarını Göster') }}
                    </a>
                @endif
            </div>

            @if (!$initiatedDocs || $initiatedDocs->isEmpty())
                <div class="dms-ap-empty">
                    <div class="dms-ap-empty-icon">
                        <i data-lucide="git-branch" style="width: 42px; height: 42px; color: #64748b;"></i>
                    </div>
                    <h3>{{ __('Bu filtreye uygun onay akışı bulunamadı') }}</h3>
                    <p>{{ __('Başlattığınız veya yüklediğiniz belgelerin onay durumunu ve hangi adımda beklediğini buradan takip edebilirsiniz.') }}</p>
                </div>
            @else
                <div class="dms-ap-list">
                    @foreach ($initiatedDocs as $doc)
                        @php
                            $stInfo = $statusBadges[$doc->status] ?? $statusBadges['draft'];
                            $stepsGrouped = $doc->steps_grouped ?? collect();
                            $activeStep = $doc->active_step_order;
                            $blockingNames = $doc->blocking_names ?? [];
                            $cooldownUntil = $doc->remind_cooldown_until;
                            $inCooldown = $cooldownUntil && $cooldownUntil->isFuture();
                        @endphp
                        <div class="dms-ap-card">
                            <div style="flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 10px;">
                                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                                    <div style="min-width: 0; flex: 1;">
                                        <div class="dms-ap-meta-row">
                                            <span class="dms-ap-doc-code">{{ $doc->document_number }}</span>
                                            <span style="font-size: 0.7rem; font-weight: 800; padding: 2px 9px; border-radius: 999px; background: {{ $stInfo['bg'] }}; color: {{ $stInfo['color'] }}; border: 1px solid {{ $stInfo['border'] }};">
                                                {{ __($stInfo['label']) }}
                                            </span>
                                            @if ($doc->status === 'pending_approval' && !empty($blockingNames))
                                                <span class="dms-ap-sla-pill {{ ($doc->waiting_hours ?? 0) >= 72 ? 'sla-urgent' : (($doc->waiting_hours ?? 0) >= 24 ? 'sla-warning' : 'sla-normal') }}">
                                                    ⏳ {{ __('Beklenen:') }} {{ implode(', ', $blockingNames) }}
                                                    @if ($doc->waiting_label)
                                                        · {{ $doc->waiting_label }}
                                                    @endif
                                                </span>
                                            @endif
                                        </div>

                                        <h3 class="dms-ap-doc-title">
                                            <a href="{{ route('documents.show', $doc->id) }}">{{ $doc->title }}</a>
                                        </h3>

                                        <div class="dms-ap-sub-row">
                                            <span><i data-lucide="folder" style="width: 13px; height: 13px;"></i> {{ $doc->folder?->name ?? __('Ana Dizin') }}</span>
                                            <span><i data-lucide="user" style="width: 13px; height: 13px;"></i> {{ $doc->currentVersion?->createdBy?->name ?? __('Sistem') }}</span>
                                            <span><i data-lucide="clock" style="width: 13px; height: 13px;"></i> {{ $doc->updated_at?->format('d.m.Y H:i') }}</span>
                                        </div>
                                    </div>

                                    <div class="dms-ap-card-actions">
                                        <button type="button" onclick="openDocumentQuickPreview({{ (int) $doc->id }})"
                                            class="btn btn-sm btn-outline-secondary"
                                            style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                            <i data-lucide="panel-right-open" style="width: 14px; height: 14px;"></i> {{ __('Önizle') }}
                                        </button>
                                        <a href="{{ route('documents.show', $doc->id) }}" class="btn btn-sm btn-outline-primary"
                                            style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                            <i data-lucide="eye" style="width: 14px; height: 14px;"></i> {{ __('Detay') }}
                                        </a>
                                        @if ($doc->status === 'pending_approval')
                                            <form action="{{ route('approvals.remind', $doc->id) }}" method="POST" style="margin: 0;">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-warning"
                                                    {{ $inCooldown ? 'disabled' : '' }}
                                                    title="{{ $inCooldown ? __('Yakın zamanda hatırlatma gönderildi') : __('Sıradaki onaycıya bildirim ve e-posta hatırlatması gönder') }}"
                                                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 700; color: #78350f; background: #fef3c7; border: 1px solid #fcd34d;">
                                                    <i data-lucide="bell-ring" style="width: 14px; height: 14px;"></i>
                                                    @if ($inCooldown)
                                                        <span>{{ __('Hatırlatıldı') }} ({{ max(1, (int) now()->diffInMinutes($cooldownUntil)) }} dk)</span>
                                                    @else
                                                        <span>{{ __('Hatırlatma Gönder') }}</span>
                                                    @endif
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </div>

                                {{-- GÖRSEL ADIM İLERLEME ÇUBUĞU --}}
                                <div class="dms-ap-timeline">
                                    @foreach ($stepsGrouped as $stepNo => $stepRows)
                                        @php
                                            $hasRejected = $stepRows->contains('status', 'rejected');
                                            $allApproved = $stepRows->every(fn ($r) => $r->status === 'approved');
                                            $isCurrent = $doc->status === 'pending_approval' && (int) $stepNo === (int) $activeStep;
                                            $stepStateClass = $hasRejected ? 'step-rejected' : ($allApproved ? 'step-done' : ($isCurrent ? 'step-active' : 'step-waiting'));
                                        @endphp
                                        @if (!$loop->first)
                                            <span class="dms-ap-step-arrow">→</span>
                                        @endif
                                        <div class="dms-ap-step-box {{ $stepStateClass }}">
                                            <div class="dms-ap-step-head">
                                                <span>{{ $stepNo }}. {{ __('Adım') }} {{ $stepRows->count() > 1 ? '(' . __('Paralel') . ')' : '' }}</span>
                                                @if ($isCurrent)
                                                    <span class="dms-ap-now-dot">{{ __('Sırada') }}</span>
                                                @endif
                                            </div>
                                            @foreach ($stepRows as $row)
                                                @php
                                                    $icon = $row->status === 'approved' ? '✅' : ($row->status === 'rejected' ? '❌' : ($isCurrent ? '⏳' : '⚪'));
                                                @endphp
                                                <div class="dms-ap-step-person">
                                                    <span>{{ $icon }}</span>
                                                    <strong>{{ $row->user?->name ?? __('Bilinmiyor') }}</strong>
                                                    <span style="opacity: 0.72; font-size: 0.7rem;">({{ $row->role_type === 'reviewer' ? __('Kontrol') : __('Onay') }})</span>
                                                    @if ($row->action_date)
                                                        <span style="opacity: 0.65; font-size: 0.68rem;">· {{ $row->action_date->format('d.m H:i') }}</span>
                                                    @endif
                                                </div>
                                                @if ($row->status === 'rejected' && !empty($row->comment))
                                                    <div style="font-size: 0.72rem; color: #991b1b; background: rgba(239,68,68,0.08); padding: 4px 7px; border-radius: 6px; margin-top: 4px;">
                                                        <strong>{{ __('Red Gerekçesi:') }}</strong> {{ \Illuminate\Support\Str::limit($row->comment, 140) }}
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($initiatedDocs->hasPages())
                    <div style="margin-top: 18px; display: flex; justify-content: flex-end;">
                        {{ $initiatedDocs->links() }}
                    </div>
                @endif
            @endif

        {{-- =================================================================
             SEKME 3: ONAY GEÇMİŞİM
             ================================================================= --}}
        @else
            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 14px;">
                @foreach ([
                    'all'      => 'Tüm Kararlarım',
                    'approved' => 'Onayladıklarım',
                    'rejected' => 'Reddettiklerim',
                ] as $decKey => $decLabel)
                    <a href="{{ route('approvals.index', array_filter(['tab' => 'history', 'decision' => $decKey, 'q' => $q ?: null])) }}"
                        class="dms-ap-filter-chip {{ $decisionFilter === $decKey ? 'is-active' : '' }}">
                        {{ __($decLabel) }}
                    </a>
                @endforeach
            </div>

            @if (!$historyItems || $historyItems->isEmpty())
                <div class="dms-ap-empty">
                    <div class="dms-ap-empty-icon">
                        <i data-lucide="history" style="width: 42px; height: 42px; color: #64748b;"></i>
                    </div>
                    <h3>{{ __('Henüz kayıtlı onay kararınız bulunmuyor') }}</h3>
                    <p>{{ __('Verdiğiniz tüm onay ve ret kararları tarih, saat ve açıklamalarıyla burada arşivlenir.') }}</p>
                </div>
            @else
                <div class="dms-ap-list">
                    @foreach ($historyItems as $hist)
                        @php
                            $doc = $hist->document;
                            $isApproved = $hist->status === 'approved';
                            $docSt = $statusBadges[$doc->status] ?? $statusBadges['draft'];
                        @endphp
                        <div class="dms-ap-card">
                            <div style="min-width: 0; flex: 1;">
                                <div class="dms-ap-meta-row">
                                    <span style="font-size: 0.72rem; font-weight: 800; padding: 2px 9px; border-radius: 999px; background: {{ $isApproved ? '#dcfce7' : '#fee2e2' }}; color: {{ $isApproved ? '#166534' : '#991b1b' }};">
                                        {{ $isApproved ? '✅ ' . $hist->status_text : '❌ ' . __('Reddedildi') }}
                                    </span>
                                    <span class="dms-ap-doc-code">{{ $doc->document_number }}</span>
                                    <span class="dms-ap-step-pill">{{ $hist->step_order }}. {{ __('Adım') }} · {{ $hist->role_type_text }}</span>
                                    <span style="font-size: 0.7rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: {{ $docSt['bg'] }}; color: {{ $docSt['color'] }};">
                                        {{ __('Belge:') }} {{ __($docSt['label']) }}
                                    </span>
                                    @if ((int) $hist->user_id !== (int) auth()->id())
                                        <span class="dms-ap-delegate-pill">🤝 {{ $hist->user?->name }} {{ __('adına vekaleten') }}</span>
                                    @endif
                                </div>

                                <h3 class="dms-ap-doc-title">
                                    <a href="{{ route('documents.show', $doc->id) }}">{{ $doc->title }}</a>
                                </h3>

                                @if (!empty($hist->comment))
                                    <div style="font-size: 0.8rem; color: var(--text-muted); background: var(--bg-color); border: 1px solid var(--border-color); border-radius: 8px; padding: 8px 11px; margin: 6px 0; line-height: 1.45;">
                                        {{ $hist->comment }}
                                    </div>
                                @endif

                                <div class="dms-ap-sub-row">
                                    <span><i data-lucide="calendar-check" style="width: 13px; height: 13px;"></i> {{ __('Karar Tarihi:') }} {{ $hist->action_date?->format('d.m.Y H:i') ?? '-' }}</span>
                                    <span><i data-lucide="folder" style="width: 13px; height: 13px;"></i> {{ $doc->folder?->name ?? __('Ana Dizin') }}</span>
                                </div>
                            </div>

                            <div class="dms-ap-card-actions">
                                <button type="button" onclick="openDocumentQuickPreview({{ (int) $doc->id }})"
                                    class="btn btn-sm btn-outline-secondary"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                    <i data-lucide="panel-right-open" style="width: 14px; height: 14px;"></i> {{ __('Önizle') }}
                                </button>
                                <a href="{{ route('documents.show', $doc->id) }}" class="btn btn-sm btn-outline-primary"
                                    style="display: inline-flex; align-items: center; gap: 5px; font-weight: 600;">
                                    <i data-lucide="eye" style="width: 14px; height: 14px;"></i> {{ __('Detay') }}
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($historyItems->hasPages())
                    <div style="margin-top: 18px; display: flex; justify-content: flex-end;">
                        {{ $historyItems->links() }}
                    </div>
                @endif
            @endif
        @endif
    </div>

    {{-- HIZLI REDDETME GEREKÇESİ MODALI --}}
    <div id="dmsApprovalRejectModal"
        style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.62); z-index: 12100; justify-content: center; align-items: center; padding: 16px; backdrop-filter: blur(3px);"
        onclick="if (event.target === this) closeApprovalRejectModal();">
        <div style="background: var(--surface-color); border: 1px solid var(--border-color); border-radius: 14px; width: 100%; max-width: 520px; overflow: hidden; box-shadow: 0 25px 55px rgba(15, 23, 42, 0.35);">
            <div style="padding: 15px 20px; background: #dc2626; color: #fff; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                <h3 style="margin: 0; font-size: 1.02rem; display: flex; align-items: center; gap: 8px; color: #fff;">
                    <i data-lucide="x-circle" style="width: 19px; height: 19px;"></i>
                    {{ __('Belgeyi Reddet') }}
                </h3>
                <button type="button" onclick="closeApprovalRejectModal()"
                    style="background: rgba(255,255,255,0.18); border: none; color: #fff; width: 30px; height: 30px; border-radius: 8px; font-size: 1.25rem; cursor: pointer; line-height: 1;">&times;</button>
            </div>
            <form id="dmsApprovalRejectForm" method="POST" action="">
                @csrf
                <div style="padding: 18px 20px;">
                    <div id="dmsRejectTargetInfo"
                        style="background: var(--bg-color); border: 1px solid var(--border-color); border-radius: 9px; padding: 10px 12px; margin-bottom: 14px; font-size: 0.85rem;"></div>
                    <label for="dmsRejectCommentInput" style="display: block; font-size: 0.84rem; font-weight: 700; margin-bottom: 6px; color: var(--text-color);">
                        {{ __('Reddetme Gerekçesi') }} <span class="text-danger">*</span>
                    </label>
                    <textarea id="dmsRejectCommentInput" name="comment" class="form-control" rows="4" required minlength="5" maxlength="1000"
                        placeholder="{{ __('Lütfen belgenin neden reddedildiğini veya hangi düzeltmelerin gerektiğini yazın (en az 5 karakter)...') }}"></textarea>
                </div>
                <div style="padding: 12px 20px; background: var(--bg-color); border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline-secondary" onclick="closeApprovalRejectModal()">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="btn btn-danger" style="font-weight: 700;">{{ __('Reddi Onayla') }}</button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                const DOCS_BASE = @json($docsBaseUrl);

                window.openApprovalRejectModal = function (docId, docNumber, docTitle) {
                    const modal = document.getElementById('dmsApprovalRejectModal');
                    const form = document.getElementById('dmsApprovalRejectForm');
                    const info = document.getElementById('dmsRejectTargetInfo');
                    const textarea = document.getElementById('dmsRejectCommentInput');
                    if (!modal || !form) return;

                    form.action = DOCS_BASE + '/' + encodeURIComponent(docId) + '/reject';
                    if (info) {
                        info.textContent = docNumber + ' — ' + docTitle;
                    }
                    if (textarea) {
                        textarea.value = '';
                        setTimeout(() => textarea.focus(), 60);
                    }
                    modal.style.display = 'flex';
                    if (window.lucide) window.lucide.createIcons();
                };

                window.closeApprovalRejectModal = function () {
                    const modal = document.getElementById('dmsApprovalRejectModal');
                    if (modal) modal.style.display = 'none';
                };

                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') window.closeApprovalRejectModal();
                });

                // Toplu Onay Checkbox Yönetimi
                const bulkForm = document.getElementById('dmsBulkApproveForm');
                const selectAll = document.getElementById('dmsApSelectAll');
                const rowChecks = document.querySelectorAll('.dms-ap-row-check');
                const selectedLbl = document.getElementById('dmsApSelectedLabel');
                const bulkBtn = document.getElementById('dmsBulkApproveBtn');

                function syncBulkState() {
                    if (!bulkForm) return;
                    const checkedIds = Array.from(rowChecks).filter(c => c.checked).map(c => c.value);
                    if (selectedLbl) selectedLbl.textContent = checkedIds.length + ' belge seçili';
                    if (bulkBtn) bulkBtn.disabled = checkedIds.length === 0;
                    if (selectAll) {
                        selectAll.checked = rowChecks.length > 0 && checkedIds.length === rowChecks.length;
                    }

                    bulkForm.querySelectorAll('input[name="document_ids[]"]').forEach(el => el.remove());
                    checkedIds.forEach(id => {
                        const inp = document.createElement('input');
                        inp.type = 'hidden';
                        inp.name = 'document_ids[]';
                        inp.value = id;
                        bulkForm.appendChild(inp);
                    });

                    bulkForm.setAttribute(
                        'data-dms-confirm',
                        'Seçtiğiniz ' + checkedIds.length + ' belgeyi tek seferde onaylamak istediğinize emin misiniz?'
                    );
                }

                if (selectAll) {
                    selectAll.addEventListener('change', function () {
                        rowChecks.forEach(c => { c.checked = this.checked; });
                        syncBulkState();
                    });
                }
                rowChecks.forEach(c => c.addEventListener('change', syncBulkState));
                syncBulkState();
            })();
        </script>
    @endpush
@endsection
