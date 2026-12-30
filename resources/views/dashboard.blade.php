@extends('layouts.app')

@section('content')
    <div class="dashboard-welcome mb-20 flex-between"
        style="background: linear-gradient(135deg, var(--primary-color) 0%, #0f172a 100%); padding: 30px 40px; border-radius: 16px; color: #fff; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.2); margin-bottom: 30px;">
        <div>
            <h1 style="font-size: 2rem; font-weight: 700; color: #f8fafc; margin-bottom: 8px; letter-spacing: -0.5px;">
                {{ __('Hoş Geldin,') }} {{ auth()->user()->name }} 👋
            </h1>
            <p style="font-size: 1rem; color: #94a3b8; margin: 0;">
                {!! __(
                    'Bugün sizi bekleyen <strong style="color: #f87171; font-size: 1.1rem; padding: 0 4px;">:count</strong> adet acil işlem var.',
                    ['count' => $totalPendingTasks],
                ) !!}
            </p>
        </div>
        <div class="date-badge"
            style="background: rgba(255, 255, 255, 0.1); backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.2); padding: 12px 24px; border-radius: 30px; font-weight: 600; color: #f8fafc; display: flex; align-items: center; gap: 10px;">
            <i data-lucide="calendar" style="color: #38bdf8; width: 20px; height: 20px;"></i>
            {{ \Carbon\Carbon::now()->locale(app()->getLocale())->translatedFormat('d F Y') }}
        </div>
    </div>

    <div class="quick-actions mb-30" style="display: flex; gap: 15px; flex-wrap: wrap;">
        <a href="{{ route('documents.create') }}" class="btn btn-primary"
            style="display: flex; align-items: center; gap: 8px; padding: 12px 24px; border-radius: 8px; font-weight: 600; box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2);">
            <i data-lucide="upload-cloud" style="width: 18px;"></i> {{ __('Yeni Belge Yükle') }}
        </a>
        <a href="{{ route('documents.index') }}" class="btn"
            style="display: flex; align-items: center; gap: 8px; padding: 12px 24px; border-radius: 8px; background: #fff; color: var(--text-color); border: 1px solid var(--border-color); font-weight: 600; box-shadow: var(--card-shadow);">
            <i data-lucide="search" style="width: 18px; color: var(--accent-color);"></i> {{ __('Gelişmiş Arama') }}
        </a>
        <a href="{{ route('folders.index') }}" class="btn"
            style="display: flex; align-items: center; gap: 8px; padding: 12px 24px; border-radius: 8px; background: #fff; color: var(--text-color); border: 1px solid var(--border-color); font-weight: 600; box-shadow: var(--card-shadow);">
            <i data-lucide="folder-tree" style="width: 18px; color: var(--warning-color);"></i> {{ __('Klasörlere Git') }}
        </a>
        <a href="{{ route('approvals.index') }}" class="btn"
            style="display: flex; align-items: center; gap: 8px; padding: 12px 24px; border-radius: 8px; background: #fff; color: var(--text-color); border: 1px solid var(--border-color); font-weight: 600; box-shadow: var(--card-shadow);">
            <i data-lucide="check-square" style="width: 18px; color: #16a34a;"></i> {{ __('Onay Merkezim') }}
        </a>
    </div>

    {{-- KİŞİSEL ÇALIŞMA MASAM: SABİTLENEN KLASÖRLERİM & SON BAKTIKLARIM --}}
    @php
        $dashWorkspace = app(\App\Services\UserWorkspaceService::class)->getWorkspaceData(auth()->user());
        $dashPinnedFolders = $dashWorkspace['pinned_folders'] ?? [];
        $dashRecentItems = $dashWorkspace['recent_items'] ?? [];
    @endphp
    @if (!empty($dashPinnedFolders) || !empty($dashRecentItems))
        <div class="dms-workspace-strip">
            @if (!empty($dashPinnedFolders))
                <div class="dms-ws-row">
                    <span class="dms-ws-label">
                        <i data-lucide="pin" style="width: 14px; height: 14px; color: #f59e0b;"></i>
                        {{ __('Sabitlenen Klasörler') }}
                    </span>
                    <div class="dms-ws-chips">
                        @foreach ($dashPinnedFolders as $pf)
                            <a href="{{ $pf['url'] }}" class="dms-ws-chip chip-pinned"
                                title="{{ $pf['parent_name'] ? ($pf['parent_name'] . ' › ' . $pf['name']) : $pf['name'] }}">
                                <i data-lucide="folder" style="width: 14px; height: 14px; flex-shrink: 0;"></i>
                                <span class="chip-text">{{ $pf['name'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if (!empty($dashRecentItems))
                <div id="dmsDashboardRecentRow" class="dms-ws-row" style="{{ !empty($dashPinnedFolders) ? 'padding-top: 10px; border-top: 1px solid var(--border-color);' : '' }}">
                    <span class="dms-ws-label">
                        <i data-lucide="history" style="width: 14px; height: 14px; color: var(--primary-color);"></i>
                        {{ __('Son Baktıklarım') }}
                    </span>
                    <div class="dms-ws-chips">
                        @foreach (array_slice($dashRecentItems, 0, 6) as $rec)
                            <a href="{{ $rec['url'] }}" class="dms-ws-chip"
                                title="{{ !empty($rec['code']) ? ('[' . $rec['code'] . '] ') : '' }}{{ $rec['title'] }}">
                                <i data-lucide="{{ $rec['type'] === 'folder' ? 'folder' : 'file-text' }}"
                                    style="width: 14px; height: 14px; flex-shrink: 0; color: {{ $rec['type'] === 'folder' ? '#d97706' : '#2563eb' }};"></i>
                                @if (!empty($rec['code']))
                                    <strong style="font-size: 0.74rem; color: var(--primary-color); flex-shrink: 0;">{{ $rec['code'] }}</strong>
                                @endif
                                <span class="chip-text">{{ $rec['title'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- ONAY / TEBLİĞ BEKLEYEN BELGELERİM (İK / İSG / ISO DAĞITIM KUTUSU) --}}
    @if (!empty($totalPendingAcknowledgments) && $totalPendingAcknowledgments > 0)
        <div class="widget-card mb-20" style="border: 1px solid #c4b5fd; border-left: 5px solid #7c3aed; border-radius: 14px; overflow: hidden; margin-bottom: 24px; background: #fff;">
            <div class="widget-header" style="background: linear-gradient(135deg, #f5f3ff 0%, #eff6ff 100%); border-bottom: 1px solid #e2e8f0; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <h3 style="margin: 0; font-size: 1rem; color: #5b21b6; display: flex; align-items: center; gap: 8px; font-weight: 800;">
                    <i data-lucide="clipboard-check" style="width: 20px; color: #7c3aed;"></i>
                    {{ __('Onay / Tebliğ Bekleyen Belgelerim (Okudum–Anladım)') }}
                </h3>
                <span class="pulse-badge" style="background: #7c3aed;">
                    {{ $totalPendingAcknowledgments }} {{ __('Belge Bekliyor') }}
                </span>
            </div>
            <div style="padding: 14px 20px; display: grid; grid-template-columns: repeat(auto-fill, minmax(310px, 1fr)); gap: 12px; background: #faf5ff;">
                @foreach ($pendingAcknowledgments as $ack)
                    @php
                        $ackDoc = $ack->document;
                        if (!$ackDoc) continue;
                        $isAckOverdue = $ack->isOverdue();
                        $dueStr = $ack->due_date ? $ack->due_date->format('d.m.Y') : null;
                    @endphp
                    <a href="{{ route('documents.show', $ackDoc->id) }}"
                        style="display: flex; flex-direction: column; justify-content: space-between; gap: 8px; padding: 12px 14px; border-radius: 10px; background: #fff; border: 1px solid {{ $isAckOverdue ? '#fca5a5' : '#ddd6fe' }}; border-left: 4px solid {{ $isAckOverdue ? '#dc2626' : '#7c3aed' }}; text-decoration: none; color: inherit; transition: transform 0.15s, box-shadow 0.15s;"
                        onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 6px 16px rgba(124,58,237,0.12)';"
                        onmouseout="this.style.transform='none'; this.style.boxShadow='none';">
                        <div>
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 4px;">
                                <span style="font-size: 0.74rem; font-weight: 800; color: #1e40af;">
                                    {{ $ackDoc->document_number }} · v{{ $ackDoc->currentVersion?->version_number ?? '1.0' }}
                                </span>
                                @if ($isAckOverdue)
                                    <span style="font-size: 0.68rem; font-weight: 800; background: #fee2e2; color: #991b1b; padding: 2px 7px; border-radius: 999px;">
                                        ⚠️ {{ __('GECİKTİ') }} ({{ $dueStr }})
                                    </span>
                                @elseif ($dueStr)
                                    <span style="font-size: 0.68rem; font-weight: 700; background: #fef3c7; color: #92400e; padding: 2px 7px; border-radius: 999px;">
                                        📅 {{ __('Son:') }} {{ $dueStr }}
                                    </span>
                                @else
                                    <span style="font-size: 0.68rem; font-weight: 700; background: #ede9fe; color: #5b21b6; padding: 2px 7px; border-radius: 999px;">
                                        📌 {{ __('Tebliğ') }}
                                    </span>
                                @endif
                            </div>
                            <div style="font-weight: 700; font-size: 0.88rem; color: #0f172a; line-height: 1.35;">
                                {{ \Illuminate\Support\Str::limit($ackDoc->title, 70) }}
                            </div>
                            @if ($ack->campaign?->note)
                                <div style="font-size: 0.75rem; color: #475569; margin-top: 4px;">
                                    {{ \Illuminate\Support\Str::limit($ack->campaign->note, 90) }}
                                </div>
                            @endif
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; font-size: 0.74rem; padding-top: 6px; border-top: 1px solid #f1f5f9;">
                            <span style="color: #64748b;">
                                {{ $ack->assignedBy ? __('Gönderen:') . ' ' . $ack->assignedBy->name : ($ackDoc->documentType?->name ?? '') }}
                            </span>
                            <span style="font-weight: 700; color: #7c3aed;">{{ __('Aç ve Onayla →') }}</span>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="dashboard-grid">

        {{-- 1. BEKLEYEN ONAY / KONTROL İŞLEMLERİ (Kontrol Eden / Onaylayan Rol Etiketiyle) --}}
        @php $approvalPhysCount = $totalApprovalPhysicalTasks ?? ($displayPendingApprovals->count() + $displayPhysicalReceipts->count()); @endphp
        <div class="widget-card urgent-widget">
            <div class="widget-header" style="gap: 8px;">
                <h3 style="color: var(--danger-color);">
                    <i data-lucide="alert-circle" style="width: 20px; margin-right: 8px;"></i> {{ __('Bekleyen Onay & Kontrol İşlemleri') }}
                </h3>
                <div style="display: flex; align-items: center; gap: 8px;">
                    @if ($approvalPhysCount > 0)
                        <span class="pulse-badge" style="background: var(--danger-color);">
                            {{ $approvalPhysCount }} {{ __('Görev') }}
                        </span>
                    @endif
                    <a href="{{ route('approvals.index') }}" class="btn btn-sm btn-outline-secondary"
                        style="background: #fff; font-weight: 600;">{{ __('Onay Merkezi →') }}</a>
                </div>
            </div>
            <div class="widget-body" style="background: #f8fafc; display: flex; flex-direction: column;">
                @if ($approvalPhysCount == 0)
                    <div class="empty-state">
                        <i data-lucide="check-circle-2"
                            style="color: var(--success-color); width: 48px; height: 48px; margin: 0 auto 10px; opacity: 1;"></i>
                        <p>{{ __('Harika! Bekleyen acil bir onay veya kontrol göreviniz yok.') }}</p>
                    </div>
                @else
                    <ul class="action-list">
                        @foreach ($displayPendingApprovals as $approval)
                            @php
                                $isReviewerRole = ($approval->role_type ?? 'approver') === 'reviewer';
                                $roleLabel = $approval->role_type_text;
                            @endphp
                            <a href="{{ route('documents.show', $approval->document_id) }}"
                                class="action-item workflow-item">
                                <div class="action-icon" style="background: {{ $isReviewerRole ? '#e0f2fe' : '#fef3c7' }}; color: {{ $isReviewerRole ? '#0369a1' : '#d97706' }};">
                                    <i data-lucide="zap" style="width: 18px;"></i>
                                </div>
                                <div class="action-content">
                                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                        <strong>{{ $approval->document->document_number }}</strong>
                                        <span style="font-size: 0.68rem; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: {{ $isReviewerRole ? '#e0f2fe' : '#ede9fe' }}; color: {{ $isReviewerRole ? '#0369a1' : '#6d28d9' }};">
                                            {{ $roleLabel }}
                                        </span>
                                    </div>
                                    <span style="font-size: 0.82rem; color: #334155; font-weight: 500;">
                                        {{ \Illuminate\Support\Str::limit($approval->document->title, 42) }}
                                    </span>
                                    @if ($approval->user_id !== auth()->id())
                                        <span style="color: var(--danger-color); font-weight: bold; margin-top: 3px;">
                                            🤝 {{ __('Vekaleten (:name adına)', ['name' => $approval->user->name]) }}
                                        </span>
                                    @else
                                        <span>{{ $isReviewerRole ? __('Teknik kontrolünüzü bekliyor') : __('Nihai onayınızı bekliyor') }}</span>
                                    @endif
                                </div>
                                <div class="action-arrow"><i data-lucide="chevron-right"></i></div>
                            </a>
                        @endforeach

                        @foreach ($displayPhysicalReceipts as $doc)
                            <a href="{{ route('documents.show', $doc->id) }}" class="action-item physical-item">
                                <div class="action-icon" style="background: #fee2e2; color: #b91c1c;">
                                    <i data-lucide="inbox" style="width: 18px;"></i>
                                </div>
                                <div class="action-content">
                                    <strong>{{ $doc->document_number }}</strong>
                                    <span>{{ __('Islak İmzalı Kopyayı Teslim Alın') }}</span>
                                </div>
                                <div class="action-arrow"><i data-lucide="chevron-right"></i></div>
                            </a>
                        @endforeach
                    </ul>

                    @if ($approvalPhysCount > $displayPendingApprovals->count() + $displayPhysicalReceipts->count())
                        <div
                            style="margin-top: 15px; padding-top: 15px; border-top: 1px solid var(--border-color); text-align: center;">
                            <a href="{{ route('approvals.index') }}"
                                class="btn btn-sm btn-outline-danger" style="background: #fff; width: 100%; padding: 8px;">
                                {{ __('Tüm Bekleyen Görevleri Onay Merkezinde Gör (:count)', ['count' => $approvalPhysCount]) }}
                            </a>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        {{-- 2. GÖZDEN GEÇİRME TARİHİ (review_at) YAKLAŞAN / GEÇMİŞ BELGELER --}}
        <div class="widget-card">
            <div class="widget-header flex-between">
                <h3 style="color: #1d4ed8;">
                    <i data-lucide="calendar-clock" style="width: 20px; margin-right: 8px; color: #2563eb;"></i>
                    {{ __('Periyodik Gözden Geçirme Takibi') }}
                </h3>
                <a href="{{ route('documents.index', ['review_due' => 1]) }}" class="btn btn-sm btn-outline-secondary"
                    style="background: #fff;">{{ __('Tümünü Gör') }}</a>
            </div>
            <div class="widget-body" style="background: #f8fafc;">
                @php
                    $reviewDueList = $reviewDueDocuments ?? collect();
                @endphp
                @if ($reviewDueList->isEmpty() && $expiringDocuments->isEmpty())
                    <div class="empty-state">
                        <i data-lucide="shield-check"
                            style="width: 48px; height: 48px; margin: 0 auto 10px; color: var(--success-color); opacity: 0.8;"></i>
                        <p>{{ __('Önümüzdeki 30 gün içinde gözden geçirme veya geçerlilik süresi dolacak belge bulunmuyor.') }}</p>
                    </div>
                @else
                    <ul class="action-list">
                        @foreach ($reviewDueList as $doc)
                            @php
                                $revDate = \Carbon\Carbon::parse($doc->review_at)->startOfDay();
                                $today = now()->startOfDay();
                                $isOverdue = $revDate->lt($today);
                                $diffDays = (int) $today->diffInDays($revDate, false);
                            @endphp
                            <a href="{{ route('documents.show', $doc->id) }}" class="action-item"
                                style="border-left: 4px solid {{ $isOverdue ? '#dc2626' : '#2563eb' }};">
                                <div class="action-icon" style="background: {{ $isOverdue ? '#fee2e2' : '#eff6ff' }}; color: {{ $isOverdue ? '#b91c1c' : '#1d4ed8' }};">
                                    <i data-lucide="calendar-clock" style="width: 18px;"></i>
                                </div>
                                <div class="action-content">
                                    <strong>{{ $doc->document_number }} — {{ $doc->title }}</strong>
                                    <span style="color: {{ $isOverdue ? '#dc2626' : '#1e40af' }}; font-weight: 700;">
                                        {{ __('Gözden Geçirme:') }} {{ $revDate->format('d.m.Y') }}
                                        @if ($diffDays < 0)
                                            ({{ __(':days gün gecikti!', ['days' => abs($diffDays)]) }})
                                        @elseif ($diffDays === 0)
                                            ({{ __('BUGÜN!') }})
                                        @else
                                            ({{ __(':days gün kaldı', ['days' => $diffDays]) }})
                                        @endif
                                    </span>
                                </div>
                                <div class="action-arrow"><i data-lucide="chevron-right"></i></div>
                            </a>
                        @endforeach

                        @foreach ($expiringDocuments as $doc)
                            @php
                                $expDate = \Carbon\Carbon::parse($doc->expire_at)->startOfDay();
                                $daysLeft = (int) now()->startOfDay()->diffInDays($expDate, false);
                            @endphp
                            <a href="{{ route('documents.show', $doc->id) }}" class="action-item"
                                style="border-left: 4px solid #f59e0b;">
                                <div class="action-icon" style="background: #fef3c7; color: #b45309;">
                                    <i data-lucide="calendar-off" style="width: 18px;"></i>
                                </div>
                                <div class="action-content">
                                    <strong>{{ $doc->document_number }} — {{ $doc->title }}</strong>
                                    <span style="color: var(--danger-color); font-weight: bold;">
                                        {{ __('Geçerlilik Bitiş:') }} {{ $expDate->format('d.m.Y') }}
                                        @if ($daysLeft == 0)
                                            ({{ __('BUGÜN BİTİYOR!') }})
                                        @elseif($daysLeft < 0)
                                            ({{ __('Süresi geçti!') }})
                                        @else
                                            ({{ __(':count gün kaldı', ['count' => $daysLeft]) }})
                                        @endif
                                    </span>
                                </div>
                                <div class="action-arrow"><i data-lucide="chevron-right"></i></div>
                            </a>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        {{-- 3. ŞU AN KİLİTLİ OLAN BELGELER (Kilit Sahibi ve locked_at Süresiyle) --}}
        <div class="widget-card">
            <div class="widget-header flex-between">
                <h3 style="color: var(--primary-color);">
                    <i data-lucide="lock" style="width: 20px; margin-right: 8px; color: #d97706;"></i>
                    {{ __('Şu An Kilitli Olan Belgeler') }}
                </h3>
                <a href="{{ route('documents.index', ['is_locked' => 1]) }}" class="btn btn-sm btn-outline-secondary"
                    style="background: #fff;">{{ __('Tümünü Gör') }}</a>
            </div>
            <div class="widget-body" style="background: #f8fafc; display: flex; flex-direction: column;">
                @php
                    $lockedList = $authorizedLockedDocuments ?? $myLockedDocuments ?? collect();
                @endphp
                @if ($lockedList->isEmpty())
                    <div class="empty-state">
                        <i data-lucide="unlock"
                            style="width: 48px; height: 48px; margin: 0 auto 10px; opacity: 0.3;"></i>
                        <p>{{ __('Yetki kapsamınızda şu an revizyon için kilitlenmiş belge bulunmuyor.') }}</p>
                    </div>
                @else
                    <ul class="action-list">
                        @foreach ($lockedList as $doc)
                            @php
                                $isMine = (int) $doc->locked_by === (int) auth()->id();
                            @endphp
                            <a href="{{ route('documents.show', $doc->id) }}" class="action-item locked-item"
                                style="border-left: 4px solid {{ $isMine ? '#0284c7' : '#d97706' }};">
                                <div class="action-icon" style="background: {{ $isMine ? '#e0f2fe' : '#fef3c7' }}; color: {{ $isMine ? '#0284c7' : '#b45309' }};">
                                    <i data-lucide="lock" style="width: 18px;"></i>
                                </div>
                                <div class="action-content">
                                    <strong>{{ $doc->document_number }} — {{ $doc->title }}</strong>
                                    <span class="text-muted">
                                        v{{ $doc->currentVersion?->version_number ?? '1.0' }} •
                                        <strong>{{ $isMine ? __('Sizin Üzerinizde') : ($doc->lockedBy?->name ?? __('Bilinmiyor')) }}</strong>
                                        @if ($doc->locked_at)
                                            ({{ $doc->locked_at->diffForHumans() }})
                                        @endif
                                    </span>
                                </div>
                                <div class="action-arrow" style="color: #0ea5e9; font-size: 0.85rem;">
                                    <i data-lucide="chevron-right" style="width: 16px;"></i>
                                </div>
                            </a>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        {{-- 4. HESAP ÖZETİ VE DEPARTMAN BAZLI BELGE DAĞILIMI --}}
        <div class="widget-card">
            <div class="widget-header">
                <h3>
                    <i data-lucide="pie-chart" style="width: 20px; margin-right: 8px; color: var(--accent-color);"></i>
                    {{ __('Kurumsal Belge & Departman Özeti') }}
                </h3>
            </div>
            <div class="widget-body" style="display: flex; flex-direction: column; gap: 18px;">
                <div class="stats-grid">
                    <div class="stat-box"
                        style="background: #f0fdfa; border-color: #ccfbf1; position: relative; overflow: hidden; padding: 16px;">
                        <div class="stat-value" style="color: #0f766e; font-size: 2rem;">{{ $totalAccessible }}</div>
                        <div class="stat-label" style="color: #0d9488; font-size: 0.75rem;">{{ __('Erişilebilir Belge') }}</div>
                    </div>
                    <div class="stat-box"
                        style="background: #fef2f2; border-color: #fee2e2; position: relative; overflow: hidden; padding: 16px;">
                        <div class="stat-value" style="color: #b91c1c; font-size: 2rem;">{{ $totalArchived }}</div>
                        <div class="stat-label" style="color: #ef4444; font-size: 0.75rem;">{{ __('Sistem Arşivi') }}</div>
                    </div>
                    <div class="stat-box"
                        style="grid-column: span 2; background: #fffbeb; border-color: #fef3c7; position: relative; overflow: hidden; flex-direction: row; justify-content: flex-start; align-items: center; gap: 16px; padding: 14px 20px;">
                        <div class="stat-value" style="color: #b45309; margin: 0; font-size: 1.8rem;">{{ $myDrafts }}</div>
                        <div class="stat-label" style="color: #d97706; text-align: left; font-size: 0.78rem;">
                            {{ __('Taslak ve Reddedilmiş Belgelerim') }}
                        </div>
                    </div>
                </div>

                {{-- Departman Bazlı Belge Dağılımı --}}
                @if (isset($departmentDistribution) && $departmentDistribution->isNotEmpty())
                    <div style="border-top: 1px solid #e2e8f0; padding-top: 14px;">
                        <div style="font-size: 0.78rem; font-weight: 800; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 10px;">
                            {{ __('Departman Bazlı Belge Dağılımı') }}
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 8px; max-height: 190px; overflow-y: auto;">
                            @foreach ($departmentDistribution->take(6) as $dist)
                                <a href="{{ $dist->department_id ? route('documents.index', ['department_id' => $dist->department_id]) : route('documents.index') }}"
                                    style="text-decoration: none; color: inherit; display: flex; flex-direction: column; gap: 4px; padding: 6px 8px; border-radius: 6px; background: #f8fafc; border: 1px solid #f1f5f9;">
                                    <div style="display: flex; justify-content: space-between; font-size: 0.8rem; font-weight: 600;">
                                        <span style="color: #1e293b;">{{ $dist->name }}</span>
                                        <span style="color: var(--primary-color);">{{ $dist->count }} {{ __('Belge') }} (%{{ $dist->percentage }})</span>
                                    </div>
                                    <div style="width: 100%; height: 6px; background: #e2e8f0; border-radius: 999px; overflow: hidden;">
                                        <div style="width: {{ min(100, max(4, $dist->percentage)) }}%; height: 100%; background: var(--primary-color); border-radius: 999px;"></div>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- 5. FAVORİ BELGELERİM --}}
        <div class="card glass-card mt-10" style="border-top: 4px solid var(--warning-color); grid-column: 1 / -1;">
            <div class="card-header flex-between"
                style="padding: 20px; border-bottom: 1px solid rgba(255,255,255,0.2); flex-wrap: wrap; gap: 15px;">

                <h3 style="margin: 0; display: flex; align-items: center; gap: 8px; color: var(--text-color);">
                    <i data-lucide="star" style="fill: var(--warning-color); color: var(--warning-color);"></i>
                    {{ __('Favori Belgelerim') }}
                </h3>

                <form id="favSearchForm" onsubmit="return false;"
                    style="display: flex; flex: 1; max-width: 250px; min-width: 150px;">
                    <div class="search-box" style="position: relative; width: 100%;">
                        <i data-lucide="search"
                            style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); width: 16px; color: var(--text-muted);"></i>

                        <input type="text" id="liveFavSearchInput" name="fav_search" value="{{ $keyword ?? '' }}"
                            placeholder="{{ __('Favorilerde ara...') }}"
                            style="width: 100%; padding: 8px 30px 8px 32px; border-radius: 20px; border: 1px solid var(--border-color); background: rgba(255,255,255,0.5); outline: none; transition: border-color 0.2s;">

                        <i data-lucide="loader" id="favSearchSpinner" class="spin"
                            style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); width: 16px; color: var(--warning-color); display: none;"></i>
                    </div>
                </form>
            </div>

            <div class="card-body p-0" id="favorites-list-container" style="transition: opacity 0.2s ease;">
                @include('dashboard.partials.favorites-list')
            </div>
        </div>

        {{-- 6. SON YAYINLANAN / REVİZE EDİLEN BELGELER --}}
        <div class="widget-card" style="grid-column: 1 / -1;">
            <div class="widget-header flex-between">
                <h3>
                    <i data-lucide="activity" style="width: 20px; margin-right: 8px; color: var(--primary-color);"></i>
                    {{ __('Son Yayınlanan ve Revize Edilen Belgeler') }}
                </h3>
                <a href="{{ route('documents.index') }}" class="btn btn-sm btn-outline-secondary"
                    style="background: #fff;">{{ __('Tümünü Gör') }}</a>
            </div>
            <div class="widget-body" style="background: #f8fafc;">
                @php
                    $recentDocsList = $recentPublishedOrRevised ?? $myRecentUploads ?? collect();
                @endphp
                @if ($recentDocsList->isEmpty())
                    <div class="empty-state">
                        <i data-lucide="file-x" style="width: 48px; height: 48px; margin: 0 auto 10px; opacity: 0.3;"></i>
                        <p>{{ __('Henüz görüntülenecek bir belge bulunmuyor.') }}</p>
                    </div>
                @else
                    <ul class="action-list"
                        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 15px; flex-direction: row;">
                        @foreach ($recentDocsList as $doc)
                            <a href="{{ route('documents.show', $doc->id) }}" class="action-item"
                                style="border-left: 4px solid var(--accent-color);">
                                <div class="action-icon" style="background: #eef2ff; color: #4f46e5;">
                                    <i data-lucide="file-text" style="width: 18px;"></i>
                                </div>
                                <div class="action-content">
                                    <strong>{{ $doc->document_number }} — {{ $doc->title }}</strong>
                                    <div style="display: flex; align-items: center; gap: 8px; margin-top: 5px; flex-wrap: wrap;">
                                        <span class="badge badge-secondary" style="font-size: 0.68rem; padding: 2px 6px;">
                                            v{{ $doc->currentVersion?->version_number ?? '1.0' }}
                                        </span>
                                        <span class="badge {{ $doc->status_color }}" style="font-size: 0.65rem; padding: 2px 6px;">
                                            {{ mb_strtoupper($doc->status_text) }}
                                        </span>
                                        <span class="text-muted" style="font-size: 0.75rem;">
                                            {{ $doc->updated_at?->diffForHumans() ?? $doc->created_at->diffForHumans() }}
                                        </span>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        lucide.createIcons();

        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const favButtons = document.querySelectorAll('.toggle-fav-btn');

        favButtons.forEach(btn => {
            btn.addEventListener('click', async function() {
                const docId = this.getAttribute('data-id');
                const icon = this.querySelector('.fav-icon');

                const isCurrentlyFav = icon.style.fill !== 'none';
                icon.style.fill = isCurrentlyFav ? 'none' : 'var(--warning-color)';
                this.style.transform = "scale(1.2)";
                setTimeout(() => this.style.transform = "scale(1)", 200);

                try {
                    const response = await fetch(
                        `{{ url('/documents') }}/${docId}/favorite`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json'
                            }
                        });

                    const data = await response.json();

                    if (!response.ok) throw new Error(data.message || 'Hata oluştu');

                    icon.style.fill = data.is_favorited ? 'var(--warning-color)' : 'none';

                    if (!data.is_favorited && window.location.pathname.includes('dashboard')) {
                        this.closest('li').style.display = 'none';
                    }

                } catch (error) {
                    icon.style.fill = isCurrentlyFav ? 'var(--warning-color)' : 'none';
                    alert('İşlem başarısız: ' + error.message);
                }
            });
        });

        // --- FAVORİLER CANLI ARAMA (LIVE SEARCH) ---
        const favSearchInput = document.getElementById('liveFavSearchInput');
        const favListContainer = document.getElementById('favorites-list-container');
        const favSpinner = document.getElementById('favSearchSpinner');
        let favDebounceTimer;

        if (favSearchInput && favListContainer) {
            favSearchInput.addEventListener('input', function() {
                clearTimeout(favDebounceTimer);

                if (favSpinner) favSpinner.style.display = 'block';
                favListContainer.style.opacity = '0.5';

                favDebounceTimer = setTimeout(() => {
                    const query = this.value;
                    const url = new URL(window.location.href);

                    if (query) url.searchParams.set('fav_search', query);
                    else url.searchParams.delete('fav_search');

                    window.history.pushState({}, '', url);

                    fetch(url, {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'text/html'
                            }
                        })
                        .then(res => {
                            if (!res.ok) throw new Error('Arama hatası');
                            return res.text();
                        })
                        .then(html => {
                            favListContainer.innerHTML = html;
                            lucide.createIcons();
                        })
                        .finally(() => {
                            if (favSpinner) favSpinner.style.display = 'none';
                            favListContainer.style.opacity = '1';
                        });
                }, 400);
            });

            favListContainer.addEventListener('click', async function(e) {
                const btn = e.target.closest('.toggle-fav-btn');
                if (!btn) return;

                e.preventDefault();
                const docId = btn.getAttribute('data-id');
                const icon = btn.querySelector('.fav-icon');

                icon.style.fill = 'none';
                btn.style.transform = "scale(1.2)";
                setTimeout(() => btn.style.transform = "scale(1)", 200);

                try {
                    const response = await fetch(`/documents/${docId}/favorite`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json'
                        }
                    });

                    const data = await response.json();
                    if (!response.ok) throw new Error(data.message);

                    if (!data.is_favorited) {
                        btn.closest('li').style.display = 'none';
                    }

                } catch (error) {
                    icon.style.fill = 'var(--warning-color)';
                    console.error(error);
                }
            });
        }
    });
</script>
@endpush

@push('styles')
    <style>
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 25px;
        }

        .widget-card {
            border-radius: 12px;
            border: 1px solid var(--border-color);
            background: var(--surface-color);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .widget-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border-color);
            background: #fff;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .widget-header h3 {
            margin: 0;
            font-size: 1.05rem;
            color: var(--text-color);
            display: flex;
            align-items: center;
            font-weight: 600;
        }

        .widget-body {
            padding: 24px;
            flex: 1;
        }

        .action-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .action-item {
            display: flex;
            align-items: center;
            padding: 14px 16px;
            background: #fff;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            text-decoration: none;
            color: inherit;
            transition: all 0.2s ease;
        }

        .action-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05);
            border-color: #cbd5e1;
        }

        .workflow-item {
            border-left: 4px solid var(--warning-color);
        }

        .physical-item {
            border-left: 4px solid var(--danger-color);
        }

        .locked-item {
            border-left: 4px solid var(--accent-color);
        }

        .action-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 14px;
            flex-shrink: 0;
        }

        .action-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .action-content strong {
            font-size: 0.92rem;
            color: var(--text-color);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .action-content span {
            font-size: 0.78rem;
            color: var(--text-muted);
            margin-top: 3px;
        }

        .action-arrow {
            color: #94a3b8;
            display: flex;
            align-items: center;
            transition: transform 0.2s ease;
        }

        .action-item:hover .action-arrow {
            transform: translateX(4px);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .stat-box {
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            display: flex;
            flex-direction: column;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .stat-box:hover {
            transform: scale(1.02);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05);
        }

        .stat-value {
            font-size: 2.2rem;
            font-weight: 800;
            line-height: 1;
            margin-bottom: 6px;
            letter-spacing: -1px;
        }

        .stat-label {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 700;
        }

        .empty-state {
            text-align: center;
            color: var(--text-muted);
            padding: 36px 20px;
        }

        .pulse-badge {
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            animation: pulse-red 2s infinite;
        }

        @keyframes pulse-red {
            0% {
                box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7);
            }

            70% {
                box-shadow: 0 0 0 8px rgba(239, 68, 68, 0);
            }

            100% {
                box-shadow: 0 0 0 0 rgba(239, 68, 68, 0);
            }
        }

        .spin {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            100% {
                transform: translateY(-50%) rotate(360deg);
            }
        }
    </style>
@endpush
